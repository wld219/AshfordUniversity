<?php

declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);


require_write_access();
require_once __DIR__ . '/../sections_helpers.php';

$crn = post_int('crn') ?? 0;
$section = $crn > 0 ? one($pdo, 'SELECT * FROM Course_Section WHERE CRN = ?', [$crn]) : null;
if (!$section) {
	$error = 'Section not found.';
	return;
}

$semesterRow = one($pdo, 'SELECT semester_Name FROM Semester WHERE semester_ID = ?', [(int) $section['semester_ID']]);
if ((string) ($semesterRow['semester_Name'] ?? '') === 'Fall 2026') {
	$error = 'Fall 2026 is locked. Section scheduling is view-only.';
	return;
}
$semesterID = (int) $section['semester_ID'];
$postedSemesterID = post_int('semester_id') ?? $semesterID;
if ($postedSemesterID !== $semesterID) {
	$error = 'Changing a section semester is not supported; create a new section instead.';
	return;
}

$courseID = trim(post_str('course_id', 10)) ?: (string) $section['course_ID'];
$facultyID = post_int('faculty_id') ?? (int) $section['faculty_ID'];
$timeSlotID = post_int('time_slot_id') ?? (int) $section['time_Slot_ID'];
$timeSlotID2 = post_int('time_slot_id_2') ?? (int) ($section['time_Slot_ID_2'] ?? 0);
$sectionNo = post_int('section_no') ?? (int) $section['section_No'];
$roomType = post_str('room_type', 10) ?: ($section['lecture_ID'] !== null ? 'lecture' : 'lab');
$roomID = post_int('room_id') ?? (int) ($section['lecture_ID'] ?? $section['lab_ID'] ?? 0);
$oldRoomType = $section['lecture_ID'] !== null ? 'lecture' : 'lab';
$oldRoomID = (int) ($section['lecture_ID'] ?? $section['lab_ID'] ?? 0);
$scheduleChanged = $courseID !== (string) $section['course_ID']
	|| $facultyID !== (int) $section['faculty_ID']
	|| $timeSlotID !== (int) $section['time_Slot_ID']
	|| $timeSlotID2 !== (int) ($section['time_Slot_ID_2'] ?? 0)
	|| $sectionNo !== (int) $section['section_No']
	|| $roomType !== $oldRoomType
	|| $roomID !== $oldRoomID;

$scheduleLocked = semester_schedule_locked($pdo, $semesterID);
if ($scheduleLocked && $scheduleChanged) {
	$error = 'This semester has started. Course, instructor, section, meeting time, and classroom cannot be changed.';
	return;
}

$lockName = 'ashford_section_form_write';
$lock = one($pdo, 'SELECT GET_LOCK(?, 5) AS acquired', [$lockName]);
if ((int) ($lock['acquired'] ?? 0) !== 1) {
	$error = 'Section scheduling is busy. Please try again.';
	return;
}

try {
	$pdo->beginTransaction();
	$current = one($pdo, 'SELECT * FROM Course_Section WHERE CRN = ? FOR UPDATE', [$crn]);
	if (!$current) {
		$pdo->rollBack();
		$error = 'Section not found.';
		return;
	}
	$currentSemester = one($pdo, 'SELECT semester_Name, semester_Start FROM Semester WHERE semester_ID = ?', [(int) $current['semester_ID']]);
	if ((string) ($currentSemester['semester_Name'] ?? '') === 'Fall 2026') {
		$pdo->rollBack();
		$error = 'Fall 2026 is locked. Section scheduling is view-only.';
		return;
	}
	if ((int) $current['semester_ID'] !== $semesterID) {
		$pdo->rollBack();
		$error = 'The section semester changed while this form was open. Reload and try again.';
		return;
	}
	$countStmt = $pdo->prepare('SELECT COUNT(*) FROM Enrollment WHERE CRN = ? AND semester_ID = ?');
	$countStmt->execute([$crn, $semesterID]);
	$enrolled = (int) $countStmt->fetchColumn();
	$lockedNow = semester_schedule_locked($pdo, $semesterID);

	$postedCourse = trim(post_str('course_id', 10)) ?: (string) $current['course_ID'];
	$postedFaculty = post_int('faculty_id') ?? (int) $current['faculty_ID'];
	$postedSlot = post_int('time_slot_id') ?? (int) $current['time_Slot_ID'];
$postedSlot2 = post_int('time_slot_id_2') ?? (int) ($current['time_Slot_ID_2'] ?? 0);
	$postedSectionNo = post_int('section_no') ?? (int) $current['section_No'];
	$postedRoomType = post_str('room_type', 10) ?: ($current['lecture_ID'] !== null ? 'lecture' : 'lab');
	$postedRoomID = post_int('room_id') ?? (int) ($current['lecture_ID'] ?? $current['lab_ID'] ?? 0);
	$oldCurrentRoomType = $current['lecture_ID'] !== null ? 'lecture' : 'lab';
	$oldCurrentRoomID = (int) ($current['lecture_ID'] ?? $current['lab_ID'] ?? 0);
	$changedNow = $postedCourse !== (string) $current['course_ID']
		|| $postedFaculty !== (int) $current['faculty_ID']
		|| $postedSlot !== (int) $current['time_Slot_ID']
		|| $postedSectionNo !== (int) $current['section_No']
		|| $postedRoomType !== $oldCurrentRoomType
		|| $postedRoomID !== $oldCurrentRoomID;
	if ($lockedNow && $changedNow) {
		$pdo->rollBack();
		$error = 'This semester has started. Course, instructor, section, meeting time, and classroom cannot be changed.';
		return;
	}
	if ($lockedNow) {
		if (!$currentSemester || $currentSemester['semester_Start'] === null) {
			$pdo->rollBack();
			$error = 'No changes can be saved because this semester has no verified start date.';
			return;
		}
		$roomTypeNow = $current['lecture_ID'] !== null ? 'lecture' : 'lab';
		$roomTable = $roomTypeNow === 'lecture' ? 'Lecture' : 'Lab';
		$roomColumn = $roomTypeNow === 'lecture' ? 'lecture_ID' : 'lab_ID';
		$capacityColumn = $roomTypeNow === 'lecture' ? 'avail_Seats' : 'no_Of_Workstations';
		$roomRow = one($pdo, "SELECT {$capacityColumn} AS capacity FROM {$roomTable} WHERE {$roomColumn} = ?", [(int) ($current['lecture_ID'] ?? $current['lab_ID'])]);
		$capacity = min(10, max(0, (int) ($roomRow['capacity'] ?? 0)));
		$availableSeats = max(0, $capacity - $enrolled);
		if ((int) $current['available_Seats'] !== $availableSeats) {
			$pdo->prepare('UPDATE Course_Section SET available_Seats = ? WHERE CRN = ?')->execute([$availableSeats, $crn]);
			audit_log($pdo, 'Update', 'Course_Section', (string) $crn, 'Seat availability recalculated');
		}
		$pdo->commit();
		redirect_with_flash(url('admin/sections.php?' . http_build_query(['semester' => $semesterID, 'search' => (string) $crn]) . '#sections-panel-list'), 'success', 'Schedule fields are locked. Seat availability is calculated from the 10-student limit, room capacity, and actual enrollments.');
	}

	if ($enrolled > 0 && $postedCourse !== (string) $current['course_ID']) {
		$pdo->rollBack();
		$error = 'The course cannot be changed while actual enrollment records are linked to this CRN.';
		return;
	}
$assignment = [
		'course_ID' => $postedCourse,
		'semester_ID' => $semesterID,
		'section_No' => $postedSectionNo,
		'faculty_ID' => $postedFaculty,
		'time_Slot_ID' => $postedSlot,
		'time_Slot_ID_2' => $postedSlot2,
		'room_type' => $postedRoomType,
		'room_ID' => $postedRoomID,
	];
	$validation = validate_section_form_assignment($pdo, $assignment, $crn, $enrolled);
	if (!$validation['ok']) {
		$pdo->rollBack();
		$error = implode(' ', $validation['errors']);
		return;
	}

	$lectureID = $postedRoomType === 'lecture' ? $postedRoomID : null;
	$labID = $postedRoomType === 'lab' ? $postedRoomID : null;
	$pdo->prepare(
'UPDATE Course_Section
		 SET course_ID = ?, section_No = ?, faculty_ID = ?, time_Slot_ID = ?, time_Slot_ID_2 = ?,
		 lecture_ID = ?, lab_ID = ?, available_Seats = ?
 WHERE CRN = ?'
)->execute([$postedCourse, $postedSectionNo, $postedFaculty, $postedSlot, $postedSlot2, $lectureID, $labID, $validation['remaining_seats'], $crn]);
	audit_log($pdo, 'Update', 'Course_Section', (string) $crn, 'Section updated');
	if (master_schedule_get($pdo, $semesterID) !== null) master_schedule_touch($pdo, $semesterID, $adminID);
	$pdo->commit();
	redirect_with_flash(
		url('admin/sections.php?' . http_build_query(['semester' => $semesterID, 'search' => (string) $crn]) . '#sections-panel-list'),
		'success',
		'Course section updated.'
	);
} catch (Throwable $e) {
	if ($pdo->inTransaction()) $pdo->rollBack();
	error_log('Section update failed: ' . $e->getMessage());
	$error = 'The section could not be updated. No changes were saved.';
} finally {
	one($pdo, 'SELECT RELEASE_LOCK(?) AS released', [$lockName]);
}

