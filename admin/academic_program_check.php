<?php

declare(strict_types=1);

require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/helpers.php';
require_once '../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

try {
	require_role(['Admin', 'StatStaff']);
	$adminID = (int) ($_SESSION['user_id'] ?? 0);
	$securityLevel = one($pdo, 'SELECT security_Level FROM Admin WHERE user_ID = ?', [$adminID])['security_Level'] ?? 'Read-Only';
	if ($securityLevel !== 'Full-Access') {
		http_response_code(403);
		echo json_encode(['error' => 'Full-Access administrator required.']);
		exit;
	}

	$type = get_str('type', 10);
	$definitions = [
		'major' => ['Major', 'major_ID', 'major_Name'],
		'minor' => ['Minor', 'minor_ID', 'minor_Name'],
	];
	if (!isset($definitions[$type])) {
		http_response_code(400);
		echo json_encode(['error' => 'Choose Major or Minor.']);
		exit;
	}
	[$table, $idColumn, $nameColumn] = $definitions[$type];
	$departmentID = get_int('dept_id') ?? 0;
	if ($departmentID < 1 || one($pdo, 'SELECT dept_ID FROM Department WHERE dept_ID = ?', [$departmentID]) === null) {
		http_response_code(400);
		echo json_encode(['error' => 'Choose a valid department.']);
		exit;
	}

	$idRaw = trim((string) ($_GET['id'] ?? ''));
	$idValid = $idRaw === '' || preg_match('/^[1-9][0-9]{0,9}$/', $idRaw) === 1;
	$id = $idValid && $idRaw !== '' ? (int) $idRaw : 0;
	$idAvailable = null;
	if (!$idValid || ($idRaw !== '' && ($id < 1 || $id > 2147483647))) {
		$idAvailable = false;
	} elseif ($id > 0) {
		$idAvailable = one($pdo, "SELECT {$idColumn} FROM {$table} WHERE {$idColumn} = ?", [$id]) === null;
	}

	$maximum = (int) (one($pdo, "SELECT COALESCE(MAX({$idColumn}), 0) AS max_id FROM {$table}")['max_id'] ?? 0);
	$suggestions = [];
	$cursor = max(1, $maximum + 1);
	while (count($suggestions) < 3 && $cursor <= 2147483647) {
		if (one($pdo, "SELECT {$idColumn} FROM {$table} WHERE {$idColumn} = ?", [$cursor]) === null) $suggestions[] = $cursor;
		$cursor++;
	}
	$nameRows = all_rows($pdo, "SELECT {$nameColumn} AS program_Name FROM {$table} WHERE dept_ID = ? ORDER BY {$nameColumn}, {$idColumn} LIMIT 12", [$departmentID]);
	echo json_encode([
		'id_available' => $idAvailable,
		'id_suggestions' => $suggestions,
		'next_id' => $suggestions[0] ?? null,
		'name_suggestions' => array_column($nameRows, 'program_Name'),
	]);
} catch (Throwable $error) {
	http_response_code(500);
	echo json_encode(['error' => 'Program data is temporarily unavailable.']);
}
