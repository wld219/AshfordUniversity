<?php

declare(strict_types=1);
require_once __DIR__ . '/internal_access_guard.php';
admin_block_direct_include(__FILE__);


/** Build one read snapshot used by the prerequisite picker and POST validator. */
function academic_prerequisite_context(PDO $pdo): array
{
	$courses = all_rows(
		$pdo,
		'SELECT c.course_ID, c.course_Name, c.course_Type, c.dept_ID, d.dept_Name
		 FROM Course c JOIN Department d ON d.dept_ID = c.dept_ID
		 ORDER BY c.course_ID'
	);
	$courseMap = [];
	foreach ($courses as $course) $courseMap[(string) $course['course_ID']] = $course;

	$edges = all_rows($pdo, 'SELECT course_ID, prerequisite_course_ID FROM Course_Prerequisite');
	$graph = [];
	$assigned = [];
	foreach ($edges as $edge) {
		$target = (string) $edge['course_ID'];
		$prerequisite = (string) $edge['prerequisite_course_ID'];
		$graph[$target][] = $prerequisite;
		$assigned[$target][$prerequisite] = true;
	}

	$curriculumRules = [];
	$reviewTable = one(
		$pdo,
		"SELECT COUNT(*) AS total FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'Prerequisite_Review'"
	);
	if ((int) ($reviewTable['total'] ?? 0) > 0) {
		foreach (all_rows($pdo, 'SELECT course_ID, prerequisite_course_ID, review_Status FROM Prerequisite_Review') as $rule) {
			$curriculumRules[(string) $rule['course_ID']][(string) $rule['prerequisite_course_ID']] = (string) $rule['review_Status'];
		}
	}

	return [
		'courses' => $courses,
		'course_map' => $courseMap,
		'graph' => $graph,
		'assigned' => $assigned,
		'curriculum_rules' => $curriculumRules,
		'review_table_available' => (int) ($reviewTable['total'] ?? 0) > 0,
	];
}

/** Required audit write for curriculum decisions; errors must abort the transaction. */
function academic_prerequisite_audit(PDO $pdo, string $action, string $courseID, string $prerequisiteID, string $details): void
{
	$pdo->prepare('INSERT INTO Audit_Log (actor_User_ID,action,entity_Type,entity_ID,details,ip_Address) VALUES (?,?,?,?,?,?)')
		->execute([
			$_SESSION['user_id'] ?? null,
			$action,
			'Prerequisite_Review',
			$courseID . '|' . $prerequisiteID,
			$details,
			$_SERVER['REMOTE_ADDR'] ?? null,
		]);
}

/** Return eligibility and a human-readable explanation for one proposed link. */
function academic_prerequisite_eligibility(array $context, string $courseID, string $prerequisiteID): array
{
	$target = $context['course_map'][$courseID] ?? null;
	$prerequisite = $context['course_map'][$prerequisiteID] ?? null;
	if ($target === null || $prerequisite === null) return ['eligible' => false, 'reason' => 'The selected course is no longer in the catalog.'];
	if ($courseID === $prerequisiteID) return ['eligible' => false, 'reason' => 'A course cannot be its own prerequisite.'];
	if (isset($context['assigned'][$courseID][$prerequisiteID])) return ['eligible' => false, 'reason' => 'This prerequisite is already assigned.'];

	$pending = [$prerequisiteID];
	$visited = [];
	while ($pending !== []) {
		$current = array_pop($pending);
		if ($current === $courseID) return ['eligible' => false, 'reason' => 'This link would create a circular prerequisite dependency.'];
		if (isset($visited[$current])) continue;
		$visited[$current] = true;
		foreach ($context['graph'][$current] ?? [] as $next) $pending[] = $next;
	}

	$ruleStatus = $context['curriculum_rules'][$courseID][$prerequisiteID] ?? null;
	$explicitlyApproved = $ruleStatus === 'Approved';
	if (($target['course_Type'] ?? '') === 'Undergraduate' && ($prerequisite['course_Type'] ?? '') === 'Graduate') {
		return ['eligible' => false, 'reason' => 'Undergraduate courses cannot require a graduate course.'];
	}

	if ((int) $target['dept_ID'] !== (int) $prerequisite['dept_ID'] && !$explicitlyApproved) {
		$reason = $ruleStatus === 'Pending'
			? 'Cross-department prerequisites require an Approved curriculum rule; this rule is Pending.'
			: 'Cross-department prerequisites require an Approved curriculum rule.';
		return ['eligible' => false, 'reason' => $reason];
	}

	if (!$explicitlyApproved
		&& (int) $target['dept_ID'] === (int) $prerequisite['dept_ID']
		&& ($target['course_Type'] ?? '') === ($prerequisite['course_Type'] ?? '')
		&& preg_match('/^([A-Za-z]+)([0-9]+)$/', $courseID, $targetCode) === 1
		&& preg_match('/^([A-Za-z]+)([0-9]+)$/', $prerequisiteID, $prerequisiteCode) === 1
		&& strcasecmp($targetCode[1], $prerequisiteCode[1]) === 0
		&& strlen($targetCode[2]) === strlen($prerequisiteCode[2])
		&& (int) $prerequisiteCode[2] >= (int) $targetCode[2]
	) {
		return ['eligible' => false, 'reason' => 'This course is at the same or a later point in the established course sequence.'];
	}

	return [
		'eligible' => true,
		'reason' => $explicitlyApproved ? 'Approved by a curriculum rule.' : '',
		'same_department' => (int) $target['dept_ID'] === (int) $prerequisite['dept_ID'],
		'approved' => $explicitlyApproved,
	];
}

/** Return picker options with eligible recommendations first, same department first. */
function academic_prerequisite_candidates(array $context, string $courseID): array
{
	$candidates = [];
	foreach ($context['courses'] as $candidate) {
		$id = (string) $candidate['course_ID'];
		if ($id === $courseID || isset($context['assigned'][$courseID][$id])) continue;
		$check = academic_prerequisite_eligibility($context, $courseID, $id);
		$candidates[] = $candidate + [
			'eligible' => (bool) $check['eligible'],
			'eligibility_reason' => (string) ($check['reason'] ?? ''),
			'reviewable' => !(bool) $check['eligible']
				&& ($context['curriculum_rules'][$courseID][$id] ?? null) !== 'Pending'
				&& (str_starts_with((string) ($check['reason'] ?? ''), 'Cross-department prerequisites require an Approved curriculum rule')
					|| str_starts_with((string) ($check['reason'] ?? ''), 'This course is at the same or a later point in the established course sequence.')),
			'same_department' => (int) ($candidate['dept_ID'] ?? 0) === (int) (($context['course_map'][$courseID]['dept_ID'] ?? -1)),
			'curriculum_approved' => (bool) ($check['approved'] ?? false),
		];
	}
	usort($candidates, static function (array $left, array $right): int {
		return ((int) $right['eligible'] <=> (int) $left['eligible'])
			?: ((int) $right['same_department'] <=> (int) $left['same_department'])
			?: strnatcasecmp((string) $left['course_ID'], (string) $right['course_ID']);
	});
	return $candidates;
}
