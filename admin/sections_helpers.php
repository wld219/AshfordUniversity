<?php

declare(strict_types=1);
require_once __DIR__ . '/internal_access_guard.php';
admin_block_direct_include(__FILE__);


/** Shared Create/Edit section validation and seat calculations. */
function validate_section_form_assignment(PDO $pdo, array $assignment, ?int $ignoreCRN = null, int $enrolled = 0): array
{
	$errors = [];
	$courseID = trim((string) ($assignment['course_ID'] ?? ''));
	$semesterID = (int) ($assignment['semester_ID'] ?? 0);
	$sectionNo = (int) ($assignment['section_No'] ?? 0);
	$facultyID = (int) ($assignment['faculty_ID'] ?? 0);
	$slotID = (int) ($assignment['time_Slot_ID'] ?? 0);
	$slotID2 = (int) ($assignment['time_Slot_ID_2'] ?? 0);
	$roomType = (string) ($assignment['room_type'] ?? '');
	$roomID = (int) ($assignment['room_ID'] ?? 0);

	$semester = one($pdo, 'SELECT semester_ID, semester_Name FROM Semester WHERE semester_ID = ?', [$semesterID]);
	if (!$semester) {
		$errors[] = 'Choose a valid semester.';
	} elseif ((string) $semester['semester_Name'] === 'Fall 2026') {
		$errors[] = 'Fall 2026 is locked. Section scheduling is view-only.';
	}

	$course = $courseID !== '' ? one($pdo, 'SELECT course_ID, dept_ID, course_Credits FROM Course WHERE course_ID = ?', [$courseID]) : null;
	if (!$course) {
		$errors[] = 'Choose a valid course.';
	}
	if ($sectionNo <= 0) {
		$errors[] = 'Section number must be a positive whole number.';
	} elseif ($course && $semester) {
		$sql = 'SELECT CRN FROM Course_Section WHERE course_ID = ? AND semester_ID = ? AND section_No = ?';
		$params = [$courseID, $semesterID, $sectionNo];
		if ($ignoreCRN !== null) {
			$sql .= ' AND CRN <> ?';
			$params[] = $ignoreCRN;
		}
		if (one($pdo, $sql . ' LIMIT 1', $params)) {
			$errors[] = 'This section number is already used for the selected course and semester.';
		}
	}

	if ($slotID <= 0 || !one($pdo, 'SELECT time_Slot_ID FROM Time_Slot WHERE time_Slot_ID = ?', [$slotID])) {
		$errors[] = 'Choose a valid meeting time.';
	} else {
		validate_time_slot($pdo, $slotID, $errors);
		$slotDays = all_rows(
			$pdo,
			'SELECT d.day_Of_Week FROM Time_Slot_Day tsd JOIN Day d ON d.day_ID = tsd.day_ID WHERE tsd.time_Slot_ID = ? ORDER BY d.day_ID',
			[$slotID]
		);
		$dayNames = array_values(array_map(static fn(array $row): string => (string) $row['day_Of_Week'], $slotDays));
		sort($dayNames);
		$allowedPatterns = [['Monday', 'Wednesday'], ['Thursday', 'Tuesday'], ['Friday']];
		foreach ($allowedPatterns as &$pattern) sort($pattern);
		unset($pattern);
		if (!in_array($dayNames, $allowedPatterns, true)) {
			$errors[] = 'Choose Monday/Wednesday, Tuesday/Thursday, or Friday. Saturday and other meeting patterns are not allowed.';
		}

		if ($course && $semester) {
			$errors = array_merge($errors, validate_friday_saturday_schedule_rule($pdo, $courseID, $slotID, $semesterID, $ignoreCRN));
			if ((int) ($course['course_Credits'] ?? 0) === 4 && count($dayNames) === 2) {
				$period = one(
					$pdo,
					'SELECT MIN(p.start_Time) AS start_Time, MAX(p.end_Time) AS end_Time FROM Time_Slot_Period tsp JOIN Period p ON p.period_ID = tsp.period_ID WHERE tsp.time_Slot_ID = ?',
					[$slotID]
				);
				$start = $period && $period['start_Time'] !== null ? time_to_minutes((string) $period['start_Time']) : null;
				$end = $period && $period['end_Time'] !== null ? time_to_minutes((string) $period['end_Time']) : null;
if ($start === null || $end === null || $end - $start < 100) {
				$errors[] = 'Four-credit twice-weekly courses require at least 100 minutes per meeting.';
			}
		}

		// Friday double-session validation: Friday courses must meet in two
		// consecutive 1h40m sessions; each course meets only once per Friday.
		if ($course && $semester) {
			$slot1Friday = (int) one($pdo,
				'SELECT COUNT(*) FROM Time_Slot_Day tsd JOIN Day d ON d.day_ID = tsd.day_ID
				 WHERE tsd.time_Slot_ID = ? AND d.day_Of_Week = \'Friday\'',
				[$slotID])['COUNT(*)'] ?? 0;
			if ($slot1Friday === 1) {
				if ($slotID2 <= 0) {
					$errors[] = 'Friday courses require a second consecutive session.';
				} else {
					$slot2Friday = (int) one($pdo,
						'SELECT COUNT(*) FROM Time_Slot_Day tsd JOIN Day d ON d.day_ID = tsd.day_ID
						 WHERE tsd.time_Slot_ID = ? AND d.day_Of_Week = \'Friday\'',
						[$slotID2])['COUNT(*)'] ?? 0;
					if ($slot2Friday !== 1) {
						$errors[] = 'The second Friday session must also be a Friday time slot.';
					} elseif (!in_array([$slotID, $slotID2], [[17, 18], [19, 20], [21, 22], [23, 24]], true)) {
						$errors[] = 'Friday sessions must be consecutive pairs: periods 1+2, 3+4, 5+6, or 7+8.';
					}
				}
			} elseif ($slotID2 > 0) {
				$errors[] = 'A second session is only allowed for Friday courses.';
			}

			// Once per week on Friday: a course may have only one Friday section per semester.
			if ($slot1Friday === 1 && $slotID2 > 0) {
				$dup = one($pdo,
					"SELECT cs.CRN FROM Course_Section cs
					 JOIN Time_Slot_Day tsd1 ON cs.time_Slot_ID = tsd1.time_Slot_ID
					 JOIN Day d1 ON d1.day_ID = tsd1.day_ID AND d1.day_Of_Week = 'Friday'
					 WHERE cs.course_ID = ? AND cs.semester_ID = ? AND cs.is_Cancelled = 0 AND cs.CRN <> ?",
					[$courseID, $semesterID, $ignoreCRN ?? 0]);
				if ($dup) {
					$errors[] = 'This course already meets on Fridays this semester. Each class meets only once per week on Fridays.';
				}
			}
		}
	}
}

	$faculty = $facultyID > 0
		? one($pdo, 'SELECT f.faculty_ID FROM Faculty f JOIN User u ON u.user_ID = f.faculty_ID WHERE f.faculty_ID = ? AND u.is_active = 1', [$facultyID])
		: null;
	if (!$faculty) {
		$errors[] = 'Choose an active instructor.';
	} elseif ($course) {
		if (!faculty_teaches_department($pdo, $facultyID, $courseID)) {
			$errors[] = 'Faculty may only be assigned to sections in their departments.';
		}
		[$canTeach, $teachMessage] = faculty_can_teach_section($pdo, $facultyID, $slotID, $ignoreCRN, $semesterID, $courseID);
		if (!$canTeach) $errors[] = $teachMessage;
	}

	$roomTypeMap = [
		'lecture' => ['Lecture', 'lecture_ID', 'avail_Seats'],
		'lab' => ['Lab', 'lab_ID', 'no_Of_Workstations'],
	];
	$roomCapacity = 0;
	if (!isset($roomTypeMap[$roomType]) || $roomID <= 0) {
		$errors[] = 'Choose a valid lecture room or laboratory.';
	} else {
		[$roomTable, $roomColumn, $capacityColumn] = $roomTypeMap[$roomType];
		$room = one($pdo, "SELECT {$capacityColumn} AS capacity FROM {$roomTable} WHERE {$roomColumn} = ?", [$roomID]);
		if (!$room) {
			$errors[] = 'The selected room or laboratory was not found.';
		} else {
			$roomCapacity = max(0, (int) $room['capacity']);
			$conflictCRN = room_conflict_crn($pdo, $slotID, $semesterID, $roomID, $roomColumn, $ignoreCRN);
			if ($conflictCRN !== null) $errors[] = 'Room conflict with CRN ' . $conflictCRN . '.';
		}
	}

	$sectionCapacity = min(10, $roomCapacity);
	if ($enrolled < 0) $errors[] = 'Enrollment count is invalid.';
	if ($enrolled > 10) $errors[] = 'Enrollment exceeds the 10-student section limit.';
	if ($enrolled > $sectionCapacity) $errors[] = 'The selected room cannot hold all actual enrollments within the 10-student section limit.';

	return [
		'ok' => $errors === [],
		'errors' => array_values(array_unique($errors)),
		'room_capacity' => $roomCapacity,
		'section_capacity' => $sectionCapacity,
		'enrolled' => $enrolled,
		'remaining_seats' => max(0, $sectionCapacity - $enrolled),
	];
}

