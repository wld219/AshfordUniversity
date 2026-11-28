<?php
declare(strict_types=1);
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/helpers.php';
require_once __DIR__ . '/academic_course_helpers.php';
require_role(['Admin']);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

$security = one($pdo, 'SELECT security_Level FROM Admin WHERE user_ID = ?', [(int) $_SESSION['user_id']]);
if (($security['security_Level'] ?? '') !== 'Full-Access') {
	http_response_code(403);
	echo json_encode(['status' => 'forbidden', 'message' => 'Full-Access is required.']);
	exit;
}

try {
	$name = academic_normalize_course_name((string) ($_GET['name'] ?? ''));
	$description = (string) ($_GET['description'] ?? '');
	$deptID = filter_input(INPUT_GET, 'department', FILTER_VALIDATE_INT) ?: 0;
	$level = (string) ($_GET['level'] ?? '');
	$excludeID = trim((string) ($_GET['course_id'] ?? ''));
	$original = $excludeID !== '' ? one($pdo, 'SELECT course_ID, dept_ID, course_Type, course_Name, course_DSC FROM Course WHERE course_ID = ?', [$excludeID]) : null;
	if ($excludeID !== '' && $original === null) {
		http_response_code(404);
		echo json_encode(['status' => 'invalid', 'message' => 'Course not found.']);
		exit;
	}
	$unchanged = $original !== null
		&& (int) $original['dept_ID'] === $deptID
		&& (string) $original['course_Type'] === $level
		&& mb_strtolower(academic_normalize_course_name((string) $original['course_Name']), 'UTF-8') === mb_strtolower($name, 'UTF-8')
		&& (string) $original['course_DSC'] === $description;
	$review = academic_course_name_review($pdo, $name, $deptID, $level, $description, $excludeID !== '' ? $excludeID : null, $unchanged);
	if ($review['errors'] !== []) {
		echo json_encode(['status' => 'invalid', 'errors' => $review['errors']]);
		exit;
	}
	if ($review['duplicate'] !== null) {
		echo json_encode(['status' => 'duplicate', 'duplicate' => $review['duplicate']]);
		exit;
	}
	echo json_encode([
		'status' => $review['warnings'] === [] ? 'ok' : 'review',
		'warnings' => $review['warnings'],
		'similar' => $review['similar'],
		'unchanged' => $review['unchanged'],
	]);
} catch (Throwable $e) {
	http_response_code(500);
	echo json_encode(['status' => 'error', 'message' => 'Course name could not be checked.']);
}
