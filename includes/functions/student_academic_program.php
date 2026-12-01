<?php

declare(strict_types=1);

/**
 * Resolve the displayed academic program without changing any declarations.
 * A valid Student.major_ID is the primary major; Student_Major preserves all
 * declared majors, including inconsistent or legacy labels for Admin review.
 *
 * @return array<string, mixed>
 */
function resolve_student_academic_program(PDO $pdo, int $studentID): array
{
	$student = one(
		$pdo,
		"SELECT st.student_ID, st.student_Type, st.major_ID,
				stored_major.major_Name AS stored_major_Name,
				gs.Program AS graduate_Program
		 FROM Student st
		 LEFT JOIN Major stored_major ON stored_major.major_ID = st.major_ID
		 LEFT JOIN Graduate_Student gs ON gs.student_ID = st.student_ID
		 WHERE st.student_ID = ?",
		[$studentID]
	);

	if ($student === null) {
		return [
			'student_ID' => $studentID,
			'academic_level' => 'Unavailable',
			'major_display' => 'Not available',
			'primary_major_ID' => null,
			'minor_names' => [],
			'minor_display' => 'Not declared',
			'degree_program_display' => 'Not available',
			'additional_major_names' => [],
			'candidate_major_names' => [],
			'audit_major_rows' => [],
			'minor_rows' => [],
			'resolution_status' => 'student_not_found',
			'needs_review' => true,
			'review_message' => 'Student academic record is unavailable.',
		];
	}

	$level = (string) ($student['student_Type'] ?? '');
	$minorRows = all_rows(
		$pdo,
		"SELECT DISTINCT mn.minor_ID, mn.minor_Name
		 FROM Student_Minor sm
		 JOIN Minor mn ON mn.minor_ID = sm.minor_ID
		 WHERE sm.student_ID = ?
		 ORDER BY mn.minor_Name, mn.minor_ID",
		[$studentID]
	);
	$minorNames = array_values(array_map(
		static fn(array $row): string => (string) $row['minor_Name'],
		$minorRows
	));

	if ($level === 'Graduate') {
		$program = trim((string) ($student['graduate_Program'] ?? ''));
		return [
			'student_ID' => $studentID,
			'academic_level' => $level,
			'major_display' => 'Not applicable',
			'primary_major_ID' => null,
			'minor_names' => $minorNames,
			'minor_display' => $minorNames ? implode(', ', $minorNames) : 'Not declared',
			'degree_program_display' => $program !== '' ? $program : 'Not recorded',
			'graduate_program' => $program,
			'additional_major_names' => [],
			'candidate_major_names' => [],
			'audit_major_rows' => [],
			'minor_rows' => $minorRows,
			'resolution_status' => $program !== '' ? 'graduate_program' : 'graduate_program_missing',
			'needs_review' => $program === '',
			'review_message' => $program === '' ? 'Graduate_Student.Program is not recorded.' : null,
		];
	}

	$declaredRows = $level === 'Undergraduate'
		? all_rows(
			$pdo,
			"SELECT DISTINCT sm.major_ID, m.major_Name, sm.date_Of_Choice
			 FROM Student_Major sm
			 JOIN Major m ON m.major_ID = sm.major_ID
			 WHERE sm.student_ID = ?
			 ORDER BY sm.date_Of_Choice, sm.major_ID",
			[$studentID]
		)
		: [];
	$validRows = $declaredRows;
	$storedID = (int) ($student['major_ID'] ?? 0);
	$storedName = trim((string) ($student['stored_major_Name'] ?? ''));
	$storedIsMinor = $storedName !== '' && (bool) preg_match('/\bminor\b/i', $storedName);
	$primary = null;
	$status = 'undeclared';
	$review = false;
	$message = null;

	// Student.major_ID is authoritative whenever it resolves to an actual Major
	// row. The name may itself be mislabeled as a minor; preserve and display
	// that stored value, while keeping the inconsistency in Admin diagnostics.
	if ($storedID > 0 && $storedName !== '') {
		$primary = ['major_ID' => $storedID, 'major_Name' => $storedName];
		$primaryIsDeclared = in_array(
			$storedID,
			array_map(static fn(array $row): int => (int) $row['major_ID'], $declaredRows),
			true
		);
		if ($storedIsMinor) {
			$status = 'stored_primary_major_labelled_as_minor';
			$review = true;
			$message = 'Student.major_ID points to a valid Major record whose name is labelled as a minor; the stored primary is displayed pending Admin review.';
		} elseif ($primaryIsDeclared) {
			$status = 'verified_relationship';
		} elseif ($declaredRows === []) {
			$status = 'stored_major_missing_student_major_relationship';
			$review = true;
			$message = 'Student.major_ID identifies the primary major, but Student_Major has no matching declaration row.';
		} else {
			$status = 'conflicting_primary_declarations';
			$review = true;
			$message = 'Student.major_ID identifies the primary major, but Student_Major contains different declared major records.';
		}
	}

	if ($primary === null) {
		if (count($declaredRows) === 1) {
			$primary = $declaredRows[0];
			$status = preg_match('/\bminor\b/i', (string) $primary['major_Name'])
				? 'minor_only_declarations'
				: 'sole_declared_major';
			if ($status === 'minor_only_declarations') {
				$review = true;
				$message = 'Only a minor-labelled Major declaration exists; the declaration is displayed pending Admin review.';
			}
		} elseif (count($declaredRows) > 1) {
			$status = 'ambiguous_multiple_majors';
			$review = true;
			$message = 'Multiple declared majors exist and the primary major is not identified.';
		} elseif ($declaredRows !== []) {
			$status = 'minor_only_declarations';
			$review = true;
			$message = 'Only minor-labeled program declarations are available; a primary major cannot be determined.';
		}
	}

	$primaryID = $primary !== null ? (int) $primary['major_ID'] : null;
	$primaryName = $primary !== null ? (string) $primary['major_Name'] : null;
	$display = $primaryName ?? (($storedID > 0 || $declaredRows !== []) ? 'Not recorded' : 'Not declared');
	$candidateRows = $declaredRows;
	if ($storedID > 0 && $storedName !== '' && !in_array($storedID, array_map(static fn(array $r): int => (int) $r['major_ID'], $candidateRows), true)) {
		$candidateRows[] = ['major_ID' => $storedID, 'major_Name' => $storedName, 'date_Of_Choice' => null];
	}
	usort($candidateRows, static function (array $left, array $right) use ($primaryID): int {
		$leftPrimary = $primaryID !== null && (int) $left['major_ID'] === $primaryID;
		$rightPrimary = $primaryID !== null && (int) $right['major_ID'] === $primaryID;
		return ($rightPrimary <=> $leftPrimary)
			?: (($left['date_Of_Choice'] ?? '') <=> ($right['date_Of_Choice'] ?? ''))
			?: ((int) $left['major_ID'] <=> (int) $right['major_ID']);
	});
	$additionalRows = array_values(array_filter(
		$declaredRows,
		static fn(array $row): bool => $primaryID === null || (int) $row['major_ID'] !== $primaryID
	));
	$auditRowsByID = [];
	foreach ($candidateRows as $row) {
		$id = (int) $row['major_ID'];
		$auditRowsByID[$id] = $row + ['primary' => $primaryID !== null && $id === $primaryID];
	}

	return [
		'student_ID' => $studentID,
		'academic_level' => $level !== '' ? $level : 'Unavailable',
		'major_display' => $display,
		'primary_major_ID' => $primaryID,
		'primary_major' => $primary,
		'minor_names' => $minorNames,
		'minor_display' => $minorNames ? implode(', ', $minorNames) : 'Not declared',
		'degree_program_display' => 'Not separately configured',
		'graduate_program' => null,
		'additional_major_names' => array_values(array_map(static fn(array $row): string => (string) $row['major_Name'], $additionalRows)),
		'candidate_major_names' => $review ? array_values(array_unique(array_map(static fn(array $row): string => (string) $row['major_Name'], $candidateRows))) : [],
		'audit_major_rows' => array_values($auditRowsByID),
		'minor_rows' => $minorRows,
		'resolution_status' => $status,
		'needs_review' => $review,
		'review_message' => $message,
	];
}
