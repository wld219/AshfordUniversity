<?php

declare(strict_types=1);

// Grade conversion helpers.

// Convert a letter grade to grade points (null for non-grade values)
function grade_points(?string $grade): ?float
{
	$grade = strtoupper(trim((string) $grade));
	$points = grade_point_scale();
	return $points[$grade] ?? null;
}

// Existing grade scale shared by roster editing and academic calculations.
function grade_point_scale(): array
{
	return [
		'A'  => 4.0,
		'A-' => 3.7,
		'B+' => 3.3,
		'B'  => 3.0,
		'B-' => 2.7,
		'C+' => 2.3,
		'C'  => 2.0,
		'C-' => 1.7,
		'D+' => 1.3,
		'D'  => 1.0,
		'F'  => 0.0,
	];
}

/**
 * Convert published component letters to the nearest existing letter value
 * after applying the roster's 40/60 weighting. Missing or non-point grades
 * do not become zero. On an exact midpoint the lower grade point is retained.
 */
function weighted_overall_letter_grade(?string $midterm, ?string $final): ?string
{
	$midtermPoints = grade_points($midterm);
	$finalPoints = grade_points($final);
	if ($midtermPoints === null || $finalPoints === null) {
		return null;
	}

	$weightedPoints = ($midtermPoints * 0.40) + ($finalPoints * 0.60);
	$nearestGrade = null;
	$nearestPoints = null;
	$nearestDistance = INF;
	foreach (grade_point_scale() as $grade => $points) {
		$distance = abs($weightedPoints - $points);
		if ($distance < $nearestDistance - 0.0000001
			|| (abs($distance - $nearestDistance) <= 0.0000001
				&& ($nearestPoints === null || $points < $nearestPoints))) {
			$nearestGrade = $grade;
			$nearestPoints = $points;
			$nearestDistance = $distance;
		}
	}

	return $nearestGrade;
}

/**
 * Resolve a student-facing course status without treating registrations as
 * completed history. Spring 2027 stays Registered because future Enrollment
 * grade values are not transcript results.
 */
function student_course_status(?string $grade, string $semesterName, bool $isEnrollment): string
{
	if ($isEnrollment && $semesterName === 'Spring 2027') {
		return 'Registered';
	}

	$normalizedGrade = strtoupper(trim((string) $grade));
	if ($normalizedGrade === '') {
		if ($isEnrollment && $semesterName === 'Fall 2026') {
			return 'In Progress';
		}

		return $isEnrollment ? 'Registered' : 'Not Started';
	}

	if (in_array($normalizedGrade, ['W', 'WD', 'WITHDRAWN'], true)) {
		return 'Withdrawn';
	}

	$points = grade_points($normalizedGrade);
	if ($points === null) {
		// Incomplete or other non-final grade codes do not become a pass/fail.
		return 'In Progress';
	}

	return $points >= 1.0 ? 'Completed' : 'Failed';
}


// Does a recorded grade satisfy a minimum grade requirement?
function grade_meets(?string $grade, string $minGrade): bool
{
	$earned = grade_points($grade);
	$required = grade_points($minGrade);

	if ($earned === null || $required === null) {
		return false;
	}

	return $earned >= $required;
}

/**
 * Count credits from passing courses once, even when the official ledger
 * contains multiple historical attempts for the same course.
 *
 * @param array<int, array<string, mixed>> $officialRecords
 */
function student_earned_credits_from_records(array $officialRecords): int
{
	$earnedByCourse = [];
	foreach ($officialRecords as $record) {
		$points = grade_points((string) ($record['Grade'] ?? ''));
		if ($points === null || $points < 1.0) {
			continue;
		}
		$courseID = (string) ($record['course_ID'] ?? $record['course_Code'] ?? '');
		if ($courseID === '' || isset($earnedByCourse[$courseID])) continue;
		$earnedByCourse[$courseID] = max(0, (int) ($record['course_Credits'] ?? 0));
	}
	return array_sum($earnedByCourse);
}

/**
 * Return a student's completed-course ledger using the published overall
 * grade as the single current official grade source. Student_History remains
 * the source for pre-existing historical attempts; when an official overall
 * grade exists for the same CRN, that historical row is suppressed so GPA,
 * transcripts, degree audits, and prerequisite checks cannot double-count it.
 */
function student_official_grade_records(PDO $pdo, int $studentID): array
{
	return all_rows(
		$pdo,
		"SELECT sh.CRN, sh.course_ID, sh.semester_ID, sh.Grade,
		        c.course_Name, c.course_Credits,
		        s.semester_Name, s.semester_Start
		 FROM Student_History sh
		 JOIN Course c ON c.course_ID = sh.course_ID
		 JOIN Semester s ON s.semester_ID = sh.semester_ID
		 WHERE sh.student_ID = ?
		   AND NOT EXISTS (
		       SELECT 1 FROM Overall_Grade og
		       WHERE og.student_ID = sh.student_ID
		         AND og.CRN = sh.CRN
		         AND og.is_Published = 1
		   )
		 UNION ALL
		 SELECT og.CRN, cs.course_ID, cs.semester_ID,
		        og.overall_Grade AS Grade,
		        c.course_Name, c.course_Credits,
		        s.semester_Name, s.semester_Start
		 FROM Overall_Grade og
		 JOIN Enrollment e
		   ON e.student_ID = og.student_ID AND e.CRN = og.CRN
		 JOIN Course_Section cs
		   ON cs.CRN = e.CRN AND cs.semester_ID = e.semester_ID
		 JOIN Course c ON c.course_ID = cs.course_ID
		 JOIN Semester s ON s.semester_ID = cs.semester_ID
		 WHERE og.student_ID = ?
		   AND og.is_Published = 1
		   AND og.overall_Grade IS NOT NULL
		 ORDER BY semester_Start, CRN",
		[$studentID, $studentID]
	);
}
