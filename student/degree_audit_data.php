<?php

declare(strict_types=1);

// Data for the degree audit: declared programs evaluated against the
// student's best recorded grade for each required course.

// Best grade earned per course (for requirement checks)
$history = student_official_grade_records($pdo, $studentID);

$bestGrades = [];

foreach ($history as $row) {

	$courseID = (string) $row['course_ID'];
	$points = grade_points($row['Grade']);

	if ($points === null) {
		continue;
	}

	if (
		!isset($bestGrades[$courseID]) ||
		$points > $bestGrades[$courseID]['points']
	) {
		$bestGrades[$courseID] = [
			'grade' => (string) $row['Grade'],
			'points' => $points,
		];
	}
}

// Evaluate a requirement list against the student's history
function audit_requirements(array $requirements, array $bestGrades): array
{
	$completed = 0;
	$rows = [];

	foreach ($requirements as $requirement) {

		$courseID = (string) $requirement['course_ID'];
		$earned = $bestGrades[$courseID] ?? null;
		$met = $earned !== null
			&& grade_meets($earned['grade'], (string) $requirement['min_Grade_Req']);

		if ($met) {
			$completed++;
		}

		$rows[] = [
			'course_ID' => $courseID,
			'course_Name' => (string) $requirement['course_Name'],
			'min_Grade_Req' => (string) $requirement['min_Grade_Req'],
			'grade' => $earned['grade'] ?? null,
			'met' => $met,
		];
	}

	return [
		'rows' => $rows,
		'completed' => $completed,
		'total' => count($requirements),
	];
}

// Use the shared program resolver so Admin and Student Degree Audit evaluate
// the same stored primary major, additional declarations, and minors.
$studentAcademicProgram = resolve_student_academic_program($pdo, $studentID);
$declaredMajors = $studentAcademicProgram['audit_major_rows'];
$primaryMajorID = (int) ($studentAcademicProgram['primary_major_ID'] ?? 0);
$declaredMinors = $studentAcademicProgram['minor_rows'];

$audits = [];

foreach ($declaredMajors as $major) {

	$requirements = all_rows(
		$pdo,
		"SELECT mr.course_ID, mr.min_Grade_Req, c.course_Name
		FROM Major_Requirement mr
		JOIN Course c ON c.course_ID = mr.course_ID
		WHERE mr.major_ID = ?
		ORDER BY mr.course_ID",
		[(int) $major['major_ID']]
	);

	$audits[] = [
		'type' => 'Major',
		'name' => (string) $major['major_Name'],
		'primary' => (int) $major['major_ID'] === $primaryMajorID,
	] + audit_requirements($requirements, $bestGrades);
}

foreach ($declaredMinors as $declaredMinor) {

	$requirements = all_rows(
		$pdo,
		"SELECT mr.course_ID, mr.min_Grade_Req, c.course_Name
		FROM Minor_Requirement mr
		JOIN Course c ON c.course_ID = mr.course_ID
		WHERE mr.minor_ID = ?
		ORDER BY mr.course_ID",
		[(int) $declaredMinor['minor_ID']]
	);

	$audits[] = [
		'type' => 'Minor',
		'name' => (string) $declaredMinor['minor_Name'],
		'primary' => false,
	] + audit_requirements($requirements, $bestGrades);
}

// What-if analysis removed — only declared majors/minors are shown.
