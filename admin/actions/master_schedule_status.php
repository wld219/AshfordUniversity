<?php

declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);


// Master schedule status actions: create, publish, reopen.
// Uses $pdo, $adminID, $isFullAccess from the entry point. Redirects on
// success, or leaves $error set for the view.
//
// Read-only users (StatStaff) are blocked from all write operations.
require_write_access();

if (!$isFullAccess) {
	redirect_with_flash(
		url('admin/master-schedule.php'),
		'error',
		'You have read-only access and cannot change the master schedule.'
	);
}

$semesterID = post_int('semester_id') ?? 0;
$expectedVersion = post_int('version');

if ($semesterID > 0) {
	$semesterDates = one(
		$pdo,
		'SELECT semester_Start, semester_Name FROM Semester WHERE semester_ID = ?',
		[$semesterID]
	);
	if (!$semesterDates || $semesterDates['semester_Start'] === null) {
		redirect_with_flash(
			url('admin/master-schedule.php') . '?semester=' . $semesterID,
			'error',
			'No schedule changes were saved because this semester has no verified start date.'
		);
	}
	if ($action === 'reopen' && (string) $semesterDates['semester_Name'] === 'Fall 2026') {
		redirect_with_flash(
			url('admin/master-schedule.php') . '?semester=' . $semesterID,
			'error',
			'Fall 2026 is locked for schedule editing.'
		);
	}
}

// Create the schedule record for a semester
if ($action === 'create') {

	[$ok, $message] = master_schedule_create($pdo, $semesterID, $adminID);

	redirect_with_flash(
		url('admin/master-schedule.php') . '?semester=' . $semesterID,
		$ok ? 'success' : 'error',
		$message
	);
}

// Publish a validated schedule
if ($action === 'publish') {

	[$ok, $message] = master_schedule_publish(
		$pdo,
		$semesterID,
		$adminID,
		$expectedVersion
	);

	redirect_with_flash(
		url('admin/master-schedule.php') . '?semester=' . $semesterID,
		$ok ? 'success' : 'error',
		$message
	);
}

// Reopen a published schedule for editing
if ($action === 'reopen') {

	try {

		$pdo->beginTransaction();

		[$ok, $message] = master_schedule_touch(
			$pdo,
			$semesterID,
			$adminID,
			$expectedVersion
		);

		if ($ok) {

			$pdo->prepare(
				"UPDATE Master_Schedule
				SET status = 'Draft'
				WHERE semester_ID = ?"
			)->execute([$semesterID]);

			audit_log($pdo, 'Update', 'Master_Schedule', (string) $semesterID, 'Schedule reopened for editing');

			$pdo->commit();

			$message = 'Schedule reopened for editing.';

		} else {

			$pdo->rollBack();
		}

	} catch (Throwable $e) {

		if ($pdo->inTransaction()) {
			$pdo->rollBack();
		}

		error_log('Schedule reopen failed: ' . $e->getMessage());

		[$ok, $message] = [false, 'The schedule could not be reopened.'];
	}

	redirect_with_flash(
		url('admin/master-schedule.php') . '?semester=' . $semesterID,
		$ok ? 'success' : 'error',
		$message
	);
}
