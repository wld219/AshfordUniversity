<?php

declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);


require_write_access();
require_once __DIR__ . '/../sections_helpers.php';

$courseID = trim(post_str('course_id', 10));
$facultyID = post_int('faculty_id') ?? 0;
$timeSlotID = post_int('time_slot_id') ?? 0;
	$timeSlotID2 = post_int('time_slot_id_2') ?? 0;
	$semesterID = post_int('semester_id') ?? 0;
$sectionNo = post_int('section_no') ?? 0;
$manualCRN = trim((string) ($_POST['manual_crn'] ?? ''));
$roomType = post_str('room_type', 10);
$roomID = post_int('room_id') ?? 0;

if ($manualCRN !== '' && !preg_match('/^[1-9][0-9]{4}$/', $manualCRN)) {
	$error = 'CRN must contain exactly five numeric digits and cannot start with zero.';
	return;
}
if ($courseID === '' || $facultyID <= 0 || $timeSlotID <= 0 || $semesterID <= 0 || $sectionNo <= 0 || $roomID <= 0) {
	$error = 'Please complete every section field.';
	return;
}

$allowedSemester = one($pdo, "SELECT semester_ID, semester_Name FROM Semester WHERE semester_ID = ? AND semester_Name = 'Spring 2027'", [$semesterID]);
if (!$allowedSemester) {
	$error = 'New course sections can only be created for Spring 2027.';
	return;
}

// One short advisory lock serializes section-number checks and CRN allocation
// across concurrent Create/Edit submissions without changing the schema.
$lockName = 'ashford_section_form_write';
$lock = one($pdo, 'SELECT GET_LOCK(?, 5) AS acquired', [$lockName]);
if ((int) ($lock['acquired'] ?? 0) !== 1) {
	$error = 'Section scheduling is busy. Please try again.';
	return;
}

try {
	$pdo->beginTransaction();
	$nextCRN = $manualCRN !== ''
		? (int) $manualCRN
		: (int) (one($pdo, 'SELECT COALESCE(MAX(CRN), 10000) AS max_crn FROM Course_Section')['max_crn'] ?? 10000) + 1;
	if (one($pdo, 'SELECT CRN FROM Course_Section WHERE CRN = ? FOR UPDATE', [$nextCRN])) {
		throw new DomainException('CRN ' . $manualCRN . ' already exists in another semester or as a canceled section.');
	}
	$assignment = [
		'course_ID' => $courseID,
		'semester_ID' => $semesterID,
		'section_No' => $sectionNo,
		'faculty_ID' => $facultyID,
		'time_Slot_ID' => $timeSlotID,
		'time_Slot_ID_2' => $timeSlotID2,
		'room_type' => $roomType,
		'room_ID' => $roomID,
	];
	// A new section has zero actual Enrollment rows. Keep that factual count at
	// zero; do not treat it as meeting any five-student threshold. The current
	// Course_Section schema has no stored minimum-enrollment field.
	$validation = validate_section_form_assignment($pdo, $assignment, null, 0);
	if (!$validation['ok']) {
		$pdo->rollBack();
		$error = implode(' ', $validation['errors']);
		return;
	}

	$lectureID = $roomType === 'lecture' ? $roomID : null;
	$labID = $roomType === 'lab' ? $roomID : null;
	$pdo->prepare(
		'INSERT INTO Course_Section
			(CRN, course_ID, section_No, faculty_ID, time_Slot_ID, time_Slot_ID_2,
			lecture_ID, lab_ID, semester_ID, available_Seats, is_Cancelled)
		VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)'
	)->execute([
		$nextCRN, $courseID, $sectionNo, $facultyID, $timeSlotID, $timeSlotID2,
		$lectureID, $labID, $semesterID, $validation['remaining_seats'],
	]);
	audit_log($pdo, 'Create', 'Course_Section', (string) $nextCRN, 'Section created');
	if (master_schedule_get($pdo, $semesterID) !== null) master_schedule_touch($pdo, $semesterID, $adminID);
	$pdo->commit();
	redirect_with_flash(
		url('admin/sections.php?' . http_build_query(['semester' => $semesterID, 'search' => (string) $nextCRN]) . '#sections-panel-list'),
		'success',
		"Section {$nextCRN} created."
	);
} catch (Throwable $e) {
	if ($pdo->inTransaction()) $pdo->rollBack();
	if ($e instanceof DomainException) $error = $e->getMessage();
	else { error_log('Section creation failed: ' . $e->getMessage()); $error = 'The section could not be created.'; }
} finally {
	one($pdo, 'SELECT RELEASE_LOCK(?) AS released', [$lockName]);
}

