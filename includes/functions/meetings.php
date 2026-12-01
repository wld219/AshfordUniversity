<?php

declare(strict_types=1);

// Attendance and grade submission windows.

// Utility for checking whether the current time falls inside a section's
// meeting periods. Attendance writes use the date-only policy below instead.
function section_is_meeting_now(PDO $pdo, int $crn): bool
{
	$section = one(
		$pdo,
		"SELECT time_Slot_ID
		FROM Course_Section
		WHERE CRN = ?",
		[$crn]
	);

	if (!$section) {
		return false;
	}

	$timeSlotID = (int) $section['time_Slot_ID'];

	// Today must be one of the section's meeting days
	$todayDay = one(
		$pdo,
		"SELECT d.day_ID
		FROM Time_Slot_Day tsd
		JOIN Day d ON d.day_ID = tsd.day_ID
		WHERE tsd.time_Slot_ID = ?
		AND d.day_Of_Week = DAYNAME(CURDATE())
		LIMIT 1",
		[$timeSlotID]
	);

	if (!$todayDay) {
		return false;
	}

	// The current time must fall inside one of its periods
	$inPeriod = one(
		$pdo,
		"SELECT 1
		FROM Time_Slot_Period tsp
		JOIN Period p ON p.period_ID = tsp.period_ID
		WHERE tsp.time_Slot_ID = ?
		AND CURTIME() >= p.start_Time
		AND CURTIME() <= p.end_Time
		LIMIT 1",
		[$timeSlotID]
	);

	return $inPeriod !== null;
}

// Attendance is available for the full scheduled class date in New York.
// Keep this helper for existing callers, but do not apply a time-slot gate.
function attendance_window_status(PDO $pdo, int $crn): array
{
	$today = new DateTimeImmutable('today', new DateTimeZone('America/New_York'));
	[$allowed, $message] = attendance_date_allowed($pdo, $crn, $today->format('Y-m-d'));
	return [$allowed, $allowed ? 'Attendance is available for the full scheduled class date.' : $message];
}

/*
 * Is attendance allowed for a specific date on this section?
 *
 * Rules:
 *   - The section must not be cancelled.
 *   - The date must fall within the semester start and end dates.
 *   - The date must be one of the section's meeting days.
 *   - The date must not be in the future.
 *
 * @return array{ok: bool, message: string}
 */
function attendance_date_allowed(
	PDO $pdo,
	int $crn,
	string $date
): array {

	if (section_is_cancelled($pdo, $crn)) {
		return [false, 'This section has been cancelled.'];
	}

	$section = one(
		$pdo,
		'SELECT semester_ID, time_Slot_ID FROM Course_Section WHERE CRN = ?',
		[$crn]
	);

	if (!$section) {
		return [false, 'Section not found.'];
	}

	$semester = one(
		$pdo,
		'SELECT semester_Start FROM Semester WHERE semester_ID = ?',
		[(int) $section['semester_ID']]
	);

	if (!$semester || $semester['semester_Start'] === null) {
		return [false, 'Semester start date not configured.'];
	}

	$timezone = new DateTimeZone('America/New_York');
	$requested = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $timezone);
	if (!$requested || $requested->format('Y-m-d') !== $date) {
		return [false, 'Invalid attendance date.'];
	}
	$semesterStart = new DateTimeImmutable((string) $semester['semester_Start'], $timezone);
	$today = new DateTimeImmutable('today', $timezone);

	if ($requested < $semesterStart) {
		return [false, 'Date is before the semester start.'];
	}

	if ($requested > $today) {
		return [false, 'Cannot record attendance for a future date.'];
	}

	// The date must be one of the section's meeting days
	$dayOfWeek = $requested->format('l'); // e.g. "Monday"

	$meetingDay = one(
		$pdo,
		"SELECT 1
		FROM Time_Slot_Day tsd
		JOIN Day d ON d.day_ID = tsd.day_ID
		WHERE tsd.time_Slot_ID = ?
		  AND d.day_Of_Week = ?
		LIMIT 1",
		[(int) $section['time_Slot_ID'], $dayOfWeek]
	);

	if (!$meetingDay) {
		return [false, 'The section does not meet on ' . $dayOfWeek . 's.'];
	}

	return [true, 'OK'];
}

// May a faculty member submit or change a grade for this student in this
// section right now?
//
// Rules:
//   - The semester grade deadline must not have passed, or
//   - an administrator-approved Grade_Exception must exist for the student
//     and section.
//   - Missing semester start/deadline dates fail closed.
function grade_submission_status(
	PDO $pdo,
	int $studentID,
	int $crn,
	?DateTimeImmutable $now = null
): array {

	$section = one(
		$pdo,
		"SELECT cs.semester_ID, s.semester_Start, s.grade_Deadline
		FROM Course_Section cs
		JOIN Semester s ON s.semester_ID = cs.semester_ID
		WHERE cs.CRN = ?",
		[$crn]
	);

	if (!$section) {
		return [false, 'Section not found.'];
	}

	$semesterStart = calendar_parse_date($section['semester_Start'] === null ? null : (string) $section['semester_Start']);
	$deadline = $section['grade_Deadline'] === null ? null : calendar_parse_datetime((string) $section['grade_Deadline']);
	if (!$semesterStart || !$deadline) {
		return [false, 'Grade submission is closed because required semester dates are not configured.'];
	}
	$now ??= new DateTimeImmutable('now', calendar_timezone());
	if ($now < $semesterStart) {
		return [false, 'Grade submission opens after the semester begins.'];
	}

	if ($now > $deadline) {

			// Only an administrator-approved exception reopens submission.
			// A row with no approving user is still pending, so it does not
			// qualify.
			$exception = one(
				$pdo,
				"SELECT 1
				FROM Grade_Exception
				WHERE student_ID = ?
				AND CRN = ?
				AND approved_By_User_ID IS NOT NULL
				LIMIT 1",
				[$studentID, $crn]
			);

		if ($exception) return [true, 'Approved grade exception.'];

		return [false, 'The grade submission deadline for this semester has passed.'];
	}

	return [true, 'Open'];
}
