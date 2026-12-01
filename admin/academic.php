<?php

declare(strict_types=1);

require_once '../config/database.php';
require_once '../includes/layout.php';
require_once '../includes/functions.php';
require_once '../includes/helpers.php';

require_role(['Admin']);

$adminID = (int) $_SESSION['user_id'];

$securityLevel = one(
	$pdo,
	'SELECT security_Level FROM Admin WHERE user_ID = ?',
	[$adminID]
)['security_Level'] ?? 'Read-Only';

$isFullAccess = $securityLevel === 'Full-Access';

$error = '';
$action = '';

// Dispatch form submissions to the matching action file
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

	csrf_verify();

	require_write_access();

	if (!$isFullAccess) {
		redirect_with_flash(
			url('admin/academic.php'),
			'error',
			'You have read-only access and cannot change academic records.'
		);
	}

	$action = post_str('action', 30);

	if ($action === 'update_department') {
		require_once __DIR__ . '/actions/academic_department.php';
	} elseif (in_array($action, ['save_course', 'delete_course', 'add_prerequisite', 'decide_prerequisite_review', 'remove_prerequisite', 'remove_prerequisites_bulk'], true)) {
		require_once __DIR__ . '/actions/academic_courses.php';
	} elseif (in_array($action, ['save_program', 'delete_program', 'add_requirements', 'update_requirement', 'remove_requirement', 'remove_requirements_bulk'], true)) {
		require_once __DIR__ . '/actions/academic_programs.php';
	}
}

$createDraft = ($error !== '' && $action === 'save_course' && post_str('existing_course_id', 10) === '') ? [
	'dept_id' => post_int('dept_id') ?? 0,
	'course_type' => post_str('course_type', 20),
	'course_number' => post_str('course_number', 4),
	'course_name' => post_str('course_name', 255),
	'credits' => post_int('credits') ?? 0,
	'course_dsc' => post_str('course_dsc', 500),
] : [];
$editDraft = ($error !== '' && $action === 'save_course' && post_str('existing_course_id', 10) !== '') ? [
	'dept_ID' => post_int('dept_id') ?? 0,
	'course_Type' => post_str('course_type', 20),
	'course_ID' => trim((string) ($_POST['course_id'] ?? '')),
	'course_Name' => post_str('course_name', 255),
	'course_Credits' => post_int('credits') ?? 0,
	'course_DSC' => mb_substr(trim((string) ($_POST['course_dsc'] ?? '')), 0, 500, 'UTF-8'),
] : [];

// Page data
require_once __DIR__ . '/academic_data.php';

// Faculty assignment rules are reported, never silently corrected, because
// historical records must not be rewritten.


page_start(
	'Academic Management',
	'Admin',
	'academic.php'
);

flash();

require_once __DIR__ . '/partials/academic_view.php';

page_end();
