<?php

declare(strict_types=1);
require_once __DIR__ . '/internal_access_guard.php';
admin_block_direct_include(__FILE__);


/** Server-side search, sorting, pagination, and requirement data for programs. */
function academic_program_list(PDO $pdo, string $type, string $search, int $departmentID, string $sort, string $direction, int $page): array
{
	$definitions = [
		'major' => ['Major', 'major_ID', 'major_Name', 'Major_Requirement', 'major_ID'],
		'minor' => ['Minor', 'minor_ID', 'minor_Name', 'Minor_Requirement', 'minor_ID'],
	];
	if (!isset($definitions[$type])) $type = 'major';
	[$table, $idColumn, $nameColumn, $requirementTable, $defaultSort] = $definitions[$type];
	$sortColumns = [
		'id' => "p.{$idColumn}",
		'name' => "p.{$nameColumn}",
		'department' => 'd.dept_Name',
		'requirements' => 'requirement_Count',
	];
	$orderBy = $sortColumns[$sort] ?? $sortColumns['id'];
	$direction = strtolower($direction) === 'desc' ? 'DESC' : 'ASC';
	$where = [];
	$params = [];
	if ($search !== '') {
		$where[] = "(CAST(p.{$idColumn} AS CHAR) LIKE ? OR p.{$nameColumn} LIKE ? OR d.dept_Name LIKE ?)";
		$like = '%' . $search . '%';
		$params[] = $like;
		$params[] = $like;
		$params[] = $like;
	}
	if ($departmentID > 0) {
		$where[] = 'p.dept_ID = ?';
		$params[] = $departmentID;
	}
	$whereSQL = $where ? ' WHERE ' . implode(' AND ', $where) : '';
	$count = one($pdo, "SELECT COUNT(*) AS total FROM {$table} p JOIN Department d ON d.dept_ID=p.dept_ID{$whereSQL}", $params);
	$total = (int) ($count['total'] ?? 0);
	$perPage = 10;
	$totalPages = max(1, (int) ceil($total / $perPage));
	$page = min(max(1, $page), $totalPages);
	$offset = ($page - 1) * $perPage;
	$rows = all_rows(
		$pdo,
		"SELECT p.{$idColumn} AS program_ID, p.{$nameColumn} AS program_Name, p.dept_ID,
			d.dept_Name, (SELECT COUNT(*) FROM {$requirementTable} r WHERE r.{$idColumn}=p.{$idColumn}) AS requirement_Count
		FROM {$table} p JOIN Department d ON d.dept_ID=p.dept_ID{$whereSQL}
		ORDER BY {$orderBy} {$direction}, p.{$idColumn} ASC LIMIT {$perPage} OFFSET {$offset}",
		$params
	);
	return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $totalPages, 'per_page' => $perPage, 'sort' => $sortColumns[$sort] ?? $sortColumns['id'], 'direction' => $direction];
}

$validProgramTabs = ['majors', 'minors', 'create', 'requirements'];
$requestedProgramTab = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $error !== ''
	? post_str('program_tab', 20)
	: get_str('program_tab', 20);
$programTab = in_array($requestedProgramTab, $validProgramTabs, true) ? $requestedProgramTab : 'majors';

$programCreateType = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $error !== ''
	? post_str('program_type', 10)
	: get_str('create_type', 10);
if (!in_array($programCreateType, ['major', 'minor'], true)) $programCreateType = 'major';
$programEditType = get_str('edit_program_type', 10);
$programEditID = get_int('edit_program_id') ?? 0;
$programDraft = [
	'program_type' => $programCreateType,
	'program_id' => '',
	'program_name' => '',
	'dept_id' => '',
	'edit_id' => 0,
];
if ($programEditID > 0 && in_array($programEditType, ['major', 'minor'], true)) {
	$table = $programEditType === 'major' ? 'Major' : 'Minor';
	$idColumn = $programEditType === 'major' ? 'major_ID' : 'minor_ID';
	$nameColumn = $programEditType === 'major' ? 'major_Name' : 'minor_Name';
	$existingProgram = one($pdo, "SELECT {$idColumn} AS program_ID, {$nameColumn} AS program_Name, dept_ID FROM {$table} WHERE {$idColumn} = ?", [$programEditID]);
	if ($existingProgram !== null) {
		$programTab = 'create';
		$programDraft = ['program_type' => $programEditType, 'program_id' => (string) $existingProgram['program_ID'], 'program_name' => (string) $existingProgram['program_Name'], 'dept_id' => (string) $existingProgram['dept_ID'], 'edit_id' => (int) $existingProgram['program_ID']];
	}
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $error !== '' && in_array($action, ['save_program'], true)) {
	$programDraft = [
		'program_type' => $programCreateType,
		'program_id' => (string) (post_int('program_id') ?? ''),
		'program_name' => post_str('program_name', 100),
		'dept_id' => (string) (post_int('dept_id') ?? ''),
		'edit_id' => post_int('edit_program_id') ?? 0,
	];
	$programTab = 'create';
}

$majorSearch = get_str('major_q', 100);
$majorDepartment = get_int('major_department') ?? 0;
$majorSort = get_str('major_sort', 20);
$majorDirection = get_str('major_direction', 4);
$majorPage = max(1, get_int('major_page') ?? 1);
$majorList = academic_program_list($pdo, 'major', $majorSearch, $majorDepartment, $majorSort, $majorDirection, $majorPage);
$majors = $majorList['rows'];

$minorSearch = get_str('minor_q', 100);
$minorDepartment = get_int('minor_department') ?? 0;
$minorSort = get_str('minor_sort', 20);
$minorDirection = get_str('minor_direction', 4);
$minorPage = max(1, get_int('minor_page') ?? 1);
$minorList = academic_program_list($pdo, 'minor', $minorSearch, $minorDepartment, $minorSort, $minorDirection, $minorPage);
$minors = $minorList['rows'];

$allMajors = all_rows($pdo, 'SELECT m.major_ID AS program_ID,m.major_Name AS program_Name,m.dept_ID,d.dept_Name FROM Major m JOIN Department d ON d.dept_ID=m.dept_ID ORDER BY m.major_ID');
$allMinors = all_rows($pdo, 'SELECT n.minor_ID AS program_ID,n.minor_Name AS program_Name,n.dept_ID,d.dept_Name FROM Minor n JOIN Department d ON d.dept_ID=n.dept_ID ORDER BY n.minor_ID');
$requirementType = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $error !== ''
	? post_str('requirement_type', 10)
	: get_str('requirement_type', 10);
if (!in_array($requirementType, ['major', 'minor'], true)) $requirementType = 'major';
$selectedProgramID = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $error !== ''
	? (post_int('selected_program_id') ?? 0)
	: (get_int('selected_program_id') ?? 0);
$selectedProgram = null;
$programRequirements = [];
if ($selectedProgramID > 0) {
	$table = $requirementType === 'major' ? 'Major' : 'Minor';
	$idColumn = $requirementType === 'major' ? 'major_ID' : 'minor_ID';
	$nameColumn = $requirementType === 'major' ? 'major_Name' : 'minor_Name';
	$requirementTable = $requirementType === 'major' ? 'Major_Requirement' : 'Minor_Requirement';
	$selectedProgram = one($pdo, "SELECT p.{$idColumn} AS program_ID,p.{$nameColumn} AS program_Name,p.dept_ID,d.dept_Name FROM {$table} p JOIN Department d ON d.dept_ID=p.dept_ID WHERE p.{$idColumn}=?", [$selectedProgramID]);
	if ($selectedProgram !== null) {
		$programRequirements = all_rows($pdo, "SELECT r.{$idColumn} AS program_ID,r.course_ID,r.min_Grade_Req,c.course_Name,c.dept_ID,d.dept_Name FROM {$requirementTable} r JOIN Course c ON c.course_ID=r.course_ID JOIN Department d ON d.dept_ID=c.dept_ID WHERE r.{$idColumn}=? ORDER BY r.course_ID", [$selectedProgramID]);
	} else {
		$selectedProgramID = 0;
	}
}
