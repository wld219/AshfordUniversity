<?php
declare(strict_types=1);
require_once __DIR__ . '/internal_access_guard.php';
admin_block_direct_include(__FILE__);


/** Return department prefixes that are evidenced by existing catalog IDs. */
function academic_department_prefixes(PDO $pdo): array
{
	$frequencies = [];
	foreach (all_rows($pdo, 'SELECT dept_ID, course_ID FROM Course ORDER BY dept_ID, course_ID') as $row) {
		if (preg_match('/^([A-Za-z]+)[0-9]+$/', (string) $row['course_ID'], $matches) !== 1) continue;
		$deptID = (int) $row['dept_ID'];
		$prefix = strtoupper($matches[1]);
		$frequencies[$deptID][$prefix] = ($frequencies[$deptID][$prefix] ?? 0) + 1;
	}
	$result = [];
	foreach ($frequencies as $deptID => $prefixes) {
		arsort($prefixes, SORT_NUMERIC);
		$result[(int) $deptID] = (string) array_key_first($prefixes);
	}
	return $result;
}

function academic_course_number_valid(string $number, string $level): bool
{
	if (!preg_match('/^[0-9]{3,4}$/', $number)) return false;
	$value = (int) $number;
	return $level === 'Undergraduate'
		? $value >= 1000 && $value <= 4999
		: ($level === 'Graduate' && $value >= 5000 && $value <= 9999);
}

function academic_course_id_available(PDO $pdo, string $courseID, ?string $excludeCourseID = null): bool
{
	$sql = 'SELECT course_ID FROM Course WHERE UPPER(course_ID) = UPPER(?)';
	$params = [$courseID];
	if ($excludeCourseID !== null && $excludeCourseID !== '') {
		$sql .= ' AND course_ID <> ?';
		$params[] = $excludeCourseID;
	}
	return one($pdo, $sql, $params) === null;
}

function academic_course_description_is_placeholder(string $description): bool
{
	$normalized = mb_strtolower(preg_replace('/[\pZ\s]+/u', ' ', trim($description)) ?? trim($description), 'UTF-8');
	$normalized = preg_replace('/^[\pP\pZ\s]+|[\pP\pZ\s]+$/u', '', $normalized) ?? $normalized;
	return preg_match('/^(?:(?:this is )?(?:a )?test(?:ing)?(?: course| description)?|sample(?: course| description)?|dummy(?: course| description)?|placeholder(?: course| description)?|t\.?b\.?d\.?|to be determined|n\/?a|none|no description|course description|lorem ipsum|asdf)$/u', $normalized) === 1;
}

function academic_normalize_course_name(string $name): string
{
	$name = preg_replace('/[\pZ\s]+/u', ' ', trim($name)) ?? trim($name);
	return mb_substr($name, 0, 255, 'UTF-8');
}

/** Remove only generic English/function words; topic terms come from the catalog itself. */
function academic_course_tokens(string $text): array
{
	$text = mb_strtolower($text, 'UTF-8');
	preg_match_all('/[\pL\pM]{2,}|[0-9]+/u', $text, $matches);
	$generic = array_fill_keys([
		'a','an','and','are','as','at','be','by','for','from','in','into','is','of','on','or','the','to','with',
		'course','courses','introduction','intro','foundations','foundation','principles','advanced','basic','basics',
		'fundamentals','fundamental','topics','selected','study','studies','survey','seminar','capstone','research','applications'
	], true);
	return array_values(array_unique(array_filter($matches[0], static fn($token) => !isset($generic[$token]))));
}

/** Analyze a course title against the selected department's real catalog entries. */
function academic_course_name_review(
	PDO $pdo,
	string $name,
	int $deptID,
	string $level,
	string $description = '',
	?string $excludeCourseID = null,
	bool $unchanged = false
): array {
	$name = academic_normalize_course_name($name);
	$errors = [];
	$warnings = [];
	$similar = [];

	if ($unchanged) {
		return ['name' => $name, 'errors' => [], 'warnings' => [], 'similar' => [], 'duplicate' => null, 'unchanged' => true];
	}
	if ($name === '') {
		$errors[] = 'Course name is required.';
	} elseif (preg_match('/[^\pL\pM\pN\s&\x{27}\x{2019}().,:\/+-]/u', $name) === 1) {
		$errors[] = 'Use letters, numbers, spaces, and standard academic punctuation in the course name.';
	} elseif (preg_match('/\pL/u', $name) !== 1) {
		$errors[] = 'Course name must include meaningful text, not only numbers or symbols.';
	} elseif (preg_match('/^(?:t\.?b\.?d\.?|n\/?a|none|unknown|pending|test(?:ing)?(?: course)?|sample(?: course)?|dummy(?: course)?|placeholder(?: course)?|untitled|new(?: course)?|course name|lorem ipsum|asdf|foo|bar|course\s+[0-9]+|class\s+[0-9]+)$/iu', $name) === 1) {
		$errors[] = 'Enter a meaningful academic course name instead of a placeholder.';
	} elseif (academic_course_tokens($name) === []) {
		$errors[] = 'Enter a meaningful academic course name.';
	}
	if ($errors !== []) {
		return ['name' => $name, 'errors' => $errors, 'warnings' => [], 'similar' => [], 'duplicate' => null, 'unchanged' => false];
	}
	if (!in_array($level, ['Undergraduate', 'Graduate'], true) || $deptID <= 0) {
		return ['name' => $name, 'errors' => ['Choose a valid department and academic level.'], 'warnings' => [], 'similar' => [], 'duplicate' => null, 'unchanged' => false];
	}

	$department = one($pdo, 'SELECT dept_Name FROM Department WHERE dept_ID = ?', [$deptID]);
	if ($department === null) {
		return ['name' => $name, 'errors' => ['Choose a valid department.'], 'warnings' => [], 'similar' => [], 'duplicate' => null, 'unchanged' => false];
	}
	$sql = 'SELECT course_ID, course_Name, course_DSC FROM Course WHERE dept_ID = ? AND course_Type = ?';
	$params = [$deptID, $level];
	if ($excludeCourseID !== null && $excludeCourseID !== '') {
		$sql .= ' AND course_ID <> ?';
		$params[] = $excludeCourseID;
	}
	$catalogRows = all_rows($pdo, $sql . ' ORDER BY course_Name', $params);
	$normalized = mb_strtolower($name, 'UTF-8');
	$duplicate = null;
	$candidateTokens = academic_course_tokens($name);
	$candidateSet = array_fill_keys($candidateTokens, true);

	foreach ($catalogRows as $row) {
		$existingName = academic_normalize_course_name((string) $row['course_Name']);
		$existingLower = mb_strtolower($existingName, 'UTF-8');
		if ($existingLower === $normalized) {
			$duplicate = ['course_ID' => (string) $row['course_ID'], 'course_Name' => $existingName];
			continue;
		}
		$existingTokens = academic_course_tokens($existingName);
		$intersection = array_intersect($candidateTokens, $existingTokens);
		if ($intersection === []) continue;
		$union = array_unique(array_merge($candidateTokens, $existingTokens));
		$jaccard = count($intersection) / max(1, count($union));
		$ratio = 0.0;
		similar_text($normalized, $existingLower, $ratio);
		$score = max($jaccard, $ratio / 100);
		if ($score >= 0.45) {
			$similar[] = ['course_ID' => (string) $row['course_ID'], 'course_Name' => $existingName, 'score' => $score];
		}
	}
	if ($duplicate !== null) {
		return ['name' => $name, 'errors' => [], 'warnings' => [], 'similar' => [], 'duplicate' => $duplicate, 'unchanged' => false];
	}
	usort($similar, static fn($a, $b) => $b['score'] <=> $a['score']);
	$similar = array_slice($similar, 0, 3);
	if ($similar !== []) $warnings[] = 'Similar course titles already exist in this department and academic level. Review them before saving.';

	$departmentTokens = academic_course_tokens((string) $department['dept_Name']);
	$catalogProfile = $departmentTokens;
	foreach ($catalogRows as $row) {
		$catalogProfile = array_merge($catalogProfile, academic_course_tokens((string) $row['course_Name'] . ' ' . (string) $row['course_DSC']));
	}
	$profile = array_fill_keys(array_unique($catalogProfile), true);
	$relevantHits = count(array_filter($candidateSet, static fn($_, $token) => isset($profile[$token]), ARRAY_FILTER_USE_BOTH));
	$minimumHits = count($candidateTokens) <= 2 ? 1 : (int) ceil(count($candidateTokens) * 0.34);
	if ($relevantHits < $minimumHits) {
		$warnings[] = 'This title has limited wording in common with the department’s existing ' . $level . ' catalog. Review its academic fit; interdisciplinary titles are allowed.';
	}

	$descriptionTokens = academic_course_tokens($description);
	if (count($candidateTokens) >= 2 && count($descriptionTokens) >= 3) {
		$titleCoverage = count(array_intersect($candidateTokens, $descriptionTokens)) / count($candidateTokens);
		if ($titleCoverage < 0.25) $warnings[] = 'The description shares little wording with the course title. Review that they describe the same course.';
	}

	return ['name' => $name, 'errors' => [], 'warnings' => array_values(array_unique($warnings)), 'similar' => $similar, 'duplicate' => null, 'unchanged' => false];
}

/** Counts direct and transitive academic records that make core fields unsafe to alter. */
function academic_course_relationship_counts(PDO $pdo, string $courseID): array
{
	$counts = [
		'sections' => (int) one($pdo, 'SELECT COUNT(*) AS total FROM Course_Section WHERE course_ID = ?', [$courseID])['total'],
		'enrollments' => (int) one($pdo, 'SELECT COUNT(*) AS total FROM Enrollment e JOIN Course_Section cs ON cs.CRN = e.CRN WHERE cs.course_ID = ?', [$courseID])['total'],
		'grades' => (int) one($pdo, 'SELECT COUNT(*) AS total FROM Enrollment e JOIN Course_Section cs ON cs.CRN = e.CRN WHERE cs.course_ID = ? AND e.Grade IS NOT NULL AND e.Grade <> ""', [$courseID])['total'],
		'prerequisites' => (int) one($pdo, 'SELECT COUNT(*) AS total FROM Course_Prerequisite WHERE course_ID = ? OR prerequisite_course_ID = ?', [$courseID, $courseID])['total'],
		'major_requirements' => (int) one($pdo, 'SELECT COUNT(*) AS total FROM Major_Requirement WHERE course_ID = ?', [$courseID])['total'],
		'minor_requirements' => (int) one($pdo, 'SELECT COUNT(*) AS total FROM Minor_Requirement WHERE course_ID = ?', [$courseID])['total'],
		'histories' => (int) one($pdo, 'SELECT (SELECT COUNT(*) FROM Student_History WHERE course_ID = ?) + (SELECT COUNT(*) FROM Faculty_History WHERE course_ID = ?) AS total', [$courseID, $courseID])['total'],
		'attendance' => (int) one($pdo, 'SELECT COUNT(*) AS total FROM Attendance WHERE course_ID = ?', [$courseID])['total'],
	];
	$counts['locks_academic_fields'] = array_sum($counts) > 0;
	return $counts;
}
