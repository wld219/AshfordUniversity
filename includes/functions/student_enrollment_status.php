<?php

declare(strict_types=1);

/** Credit totals above this value are surfaced to Admin for review. */
const STUDENT_SEMESTER_CREDIT_REVIEW_THRESHOLD = 20;

/**
 * Classify a term load using the existing university thresholds.
 * Undergraduate full-time begins at 12 credits; the configured graduate
 * threshold is 9. The approved 16-credit ceiling is shared by both levels.
 */
function student_semester_credit_status(string $academicLevel, int $registeredCredits): string
{
	if ($registeredCredits <= 0) return 'Not Enrolled';
	if ($registeredCredits > 16) return 'Overloaded';
	$fullTimeThreshold = $academicLevel === 'Graduate'
		? GRADUATE_SEMESTER_FULL_TIME_CREDITS
		: 12;
	return $registeredCredits >= $fullTimeThreshold ? 'Full-Time' : 'Part-Time';
}

/**
 * Calculate semester enrollment status from active Enrollment records.
 * Duplicate registrations remain represented as recorded; this function does
 * not alter or silently deduplicate academic records.
 */
function student_semester_enrollment_status(
	PDO $pdo,
	int $studentID,
	int $semesterID
): ?array {
	$row = one(
		$pdo,
		"SELECT st.student_Type,
				COALESCE((
					SELECT SUM(c.course_Credits)
					FROM Enrollment e
					JOIN Course_Section cs
						ON cs.CRN = e.CRN
						AND cs.semester_ID = e.semester_ID
					JOIN Course c ON c.course_ID = cs.course_ID
					WHERE e.student_ID = st.student_ID
						AND e.semester_ID = ?
						AND cs.is_Cancelled = 0
				), 0) AS registered_credits
		FROM Student st
		WHERE st.student_ID = ?",
		[$semesterID, $studentID]
	);

	if ($row === null) {
		return null;
	}

	$registeredCredits = (int) $row['registered_credits'];
	$academicLevel = (string) $row['student_Type'];
	$status = student_semester_credit_status($academicLevel, $registeredCredits);
	$fullTimeThreshold = $academicLevel === 'Graduate'
		? GRADUATE_SEMESTER_FULL_TIME_CREDITS
		: 12;

	return [
		'academic_level' => $academicLevel,
		'registered_credits' => $registeredCredits,
		'status' => $status,
		'full_time_threshold' => $fullTimeThreshold,
		'part_time_max' => $fullTimeThreshold - 1,
		'needs_admin_review' => $registeredCredits > 16,
	];
}

/**
 * Return one row per active enrollment for a student and semester.
 * Enrollment rows are deliberately not deduplicated.
 */
function student_semester_registered_courses(
	PDO $pdo,
	int $studentID,
	int $semesterID,
	bool $ungradedOnly = false
): array {
	$ungradedFilter = $ungradedOnly
		? ' AND e.Grade IS NULL AND NOT EXISTS (SELECT 1 FROM Overall_Grade og WHERE og.student_ID=e.student_ID AND og.CRN=e.CRN AND og.is_Published=1)'
		: '';
	$courses = all_rows(
		$pdo,
		"SELECT e.CRN,
				c.course_ID,
				c.course_Name,
				c.course_Credits,
				cs.time_Slot_ID,
				CONCAT_WS(' ', u.first_Name, u.last_Name) AS faculty_Name,
				COALESCE((
					SELECT GROUP_CONCAT(d.day_Of_Week ORDER BY d.day_ID SEPARATOR ', ')
					FROM Time_Slot_Day tsd
					JOIN Day d ON d.day_ID = tsd.day_ID
					WHERE tsd.time_Slot_ID = cs.time_Slot_ID
				), '') AS meeting_days
		FROM Enrollment e
		JOIN Course_Section cs
			ON cs.CRN = e.CRN
			AND cs.semester_ID = e.semester_ID
		JOIN Course c ON c.course_ID = cs.course_ID
		LEFT JOIN Faculty f ON f.faculty_ID = cs.faculty_ID
		LEFT JOIN User u ON u.user_ID = f.faculty_ID
		WHERE e.student_ID = ?
			AND e.semester_ID = ?
			AND cs.is_Cancelled = 0
			{$ungradedFilter}
		ORDER BY c.course_ID, e.CRN",
		[$studentID, $semesterID]
	);

	$meetingTimes = [];
	foreach ($courses as &$course) {
		$timeSlotID = (int) $course['time_Slot_ID'];
		if (!array_key_exists($timeSlotID, $meetingTimes)) {
			$periods = all_rows(
				$pdo,
				"SELECT p.start_Time, p.end_Time
				 FROM Time_Slot_Period tsp
				 JOIN Period p ON p.period_ID = tsp.period_ID
				 WHERE tsp.time_Slot_ID = ?
				 ORDER BY p.period_ID",
				[$timeSlotID]
			);
			$meetingTimes[$timeSlotID] = $periods
				? format_time_range(
					(string) $periods[0]['start_Time'],
					(string) $periods[count($periods) - 1]['end_Time']
				)
				: 'TBA';
		}
		$course['meeting_days'] = $course['meeting_days'] !== ''
			? (string) $course['meeting_days']
			: 'To be announced';
		$course['meeting_time'] = $meetingTimes[$timeSlotID];
		$course['registration_status'] = 'Registered';
	}
	unset($course);

	return $courses;
}
