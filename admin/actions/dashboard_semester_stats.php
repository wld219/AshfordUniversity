<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function dashboard_stats_respond(int $status, array $payload): never
{
	http_response_code($status);
	echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

try {
	require_once __DIR__ . '/../../config/database.php';
	require_once __DIR__ . '/../../includes/layout.php';
	require_once __DIR__ . '/../../includes/functions.php';
	require_once __DIR__ . '/../../includes/helpers.php';
	require_once __DIR__ . '/../dashboard_semester_stats_helper.php';

	require_role(['Admin']);
	if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
		dashboard_stats_respond(405, ['success' => false, 'message' => 'GET required.']);
	}

	$semesterID = filter_var(
		$_GET['semester'] ?? null,
		FILTER_VALIDATE_INT,
		['options' => ['min_range' => 1]]
	);
	if (!$semesterID) {
		dashboard_stats_respond(400, ['success' => false, 'message' => 'Invalid semester.']);
	}

	$term = one(
		$pdo,
		"SELECT semester_ID, semester_Name
		 FROM Semester
		 WHERE semester_ID = ?
		   AND semester_Name IN ('Fall 2026', 'Spring 2027')",
		[$semesterID]
	);
	if (!$term) {
		dashboard_stats_respond(404, ['success' => false, 'message' => 'Semester not available.']);
	}

	dashboard_stats_respond(200, [
		'success' => true,
		'semester' => [
			'id' => (int) $term['semester_ID'],
			'name' => (string) $term['semester_Name'],
		],
		'stats' => dashboard_semester_overview_stats($pdo, (int) $term['semester_ID']),
	]);
} catch (Throwable $e) {
	error_log('Dashboard semester statistics: ' . $e->getMessage());
	dashboard_stats_respond(500, ['success' => false, 'message' => 'Unable to load semester statistics.']);
}
