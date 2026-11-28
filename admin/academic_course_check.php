<?php
declare(strict_types=1);
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/helpers.php';
require_once __DIR__ . '/academic_course_helpers.php';
require_role(['Admin']);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

try {
	$deptID = filter_input(INPUT_GET, 'department', FILTER_VALIDATE_INT) ?: 0;
	$number = preg_replace('/[^0-9]/', '', (string) ($_GET['number'] ?? ''));
	$level = (string) ($_GET['level'] ?? '');
	$excludeCourseID = trim((string) ($_GET['course_id'] ?? ''));
	$dept = one($pdo, 'SELECT dept_ID, dept_Name FROM Department WHERE dept_ID = ?', [$deptID]);
	$prefix = academic_department_prefixes($pdo)[$deptID] ?? '';
	if (!$dept || $prefix === '' || !in_array($level, ['Undergraduate','Graduate'], true) || !academic_course_number_valid($number, $level)) {
		http_response_code(422);
		echo json_encode(['status'=>'invalid','message'=>'Choose a department and level, then enter a valid course number.']);
		exit;
	}
	$courseID = $prefix . $number;
	$existingSql = 'SELECT course_Name FROM Course WHERE UPPER(course_ID) = UPPER(?)';
	$existingParams = [$courseID];
	if ($excludeCourseID !== '') {
		$existingSql .= ' AND course_ID <> ?';
		$existingParams[] = $excludeCourseID;
	}
	$existing = one($pdo, $existingSql, $existingParams);
	if ($existing) {
		$min = $level === 'Undergraduate' ? 1000 : 5000;
		$max = $level === 'Undergraduate' ? 4999 : 9999;
		$occupiedRows = all_rows($pdo, 'SELECT course_ID FROM Course');
		$occupied = array_fill_keys(array_map(static fn($row)=>strtoupper((string)$row['course_ID']), $occupiedRows), true);
		$suggestions=[];
		for ($candidate = max($min, (int)$number + 1); $candidate <= $max && count($suggestions) < 3; $candidate++) {
			$id=$prefix.$candidate;
			if (!isset($occupied[strtoupper($id)])) $suggestions[]=$id;
		}
		echo json_encode(['status'=>'exists','course_id'=>$courseID,'course_name'=>$existing['course_Name'],'suggestions'=>$suggestions]);
		exit;
	}
	echo json_encode(['status'=>'available','course_id'=>$courseID]);
} catch (Throwable $e) {
	http_response_code(500);
	echo json_encode(['status'=>'error','message'=>'Course ID availability could not be checked.']);
}
