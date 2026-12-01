<?php

declare(strict_types=1);
require_once __DIR__ . '/internal_access_guard.php';
admin_block_direct_include(__FILE__);


// Filters and section listing for the sections page.

$filterSemester = get_int('semester');
$filterDept = get_int('dept');
$search = get_str('search', 100);
$allowedSectionSemesterIDs = array_map(static fn(array $row): int => (int) $row['semester_ID'], $semesters);
if ($filterSemester !== null && !in_array($filterSemester, $allowedSectionSemesterIDs, true)) {
	$filterSemester = null;
}

$whereSql = " FROM Course_Section cs
		JOIN Course c ON c.course_ID = cs.course_ID
		JOIN Department d ON d.dept_ID = c.dept_ID
		JOIN Semester s ON s.semester_ID = cs.semester_ID
		JOIN User u ON u.user_ID = cs.faculty_ID
		WHERE 1 = 1";

$params = [];

// Respect the semester selected by the Admin.
// Default to Spring 2027 only when no semester is selected.
if ($filterSemester === null && $spring2027SemesterID > 0) {
	$filterSemester = $spring2027SemesterID;
}

if ($filterSemester !== null) {
	$whereSql .= ' AND cs.semester_ID = ?';
	$params[] = $filterSemester;
}

if ($filterDept !== null) {
	$whereSql .= ' AND c.dept_ID = ?';
	$params[] = $filterDept;
}

if ($search !== '') {
	$whereSql .= ' AND (c.course_ID LIKE ? OR c.course_Name LIKE ? OR CAST(cs.CRN AS CHAR) LIKE ? OR CONCAT(u.first_Name, " ", u.last_Name) LIKE ?)';
	$params[] = '%' . $search . '%';
	$params[] = '%' . $search . '%';
	$params[] = '%' . $search . '%';
	$params[] = '%' . $search . '%';
}

$totalSections = (int) (one(
	$pdo,
	'SELECT COUNT(*) AS total' . $whereSql,
	$params
)['total'] ?? 0);
$sectionsPerPage = 20;
$sectionsPage = current_page($sectionsPerPage, $totalSections);
$sectionsTotalPages = max(1, (int) ceil($totalSections / $sectionsPerPage));
$sectionsOffset = ($sectionsPage - 1) * $sectionsPerPage;

$sortColumns = [
	'crn' => 'cs.CRN',
	'course' => 'c.course_ID',
	'section' => 'cs.section_No',
	'instructor' => 'u.last_Name',
	'meeting' => 'cs.time_Slot_ID',
	'location' => 'COALESCE(cs.lecture_ID, cs.lab_ID)',
	'semester' => 's.semester_ID',
	'enrolled' => 'enrolled',
	'seats' => 'cs.available_Seats',
];
$sectionSort = get_str('sort', 20);
if (!isset($sortColumns[$sectionSort])) $sectionSort = '';
$sectionDirection = strtolower(get_str('direction', 4)) === 'desc' ? 'DESC' : 'ASC';
$orderSql = $sectionSort !== ''
	? ' ORDER BY ' . $sortColumns[$sectionSort] . ' ' . $sectionDirection . ', cs.CRN ASC'
	: ' ORDER BY s.semester_ID DESC, d.dept_Name, c.course_ID, cs.section_No';

$sql = "SELECT
			cs.CRN,
			cs.section_No,
			cs.available_Seats,
			cs.is_Cancelled,
			cs.time_Slot_ID,
			cs.lecture_ID,
			cs.lab_ID,
			cs.faculty_ID,
			cs.course_ID,
			cs.semester_ID,
			c.course_Name,
			c.course_Credits,
			d.dept_Name,
			s.semester_Name,
			s.semester_Start,
			CONCAT(u.first_Name, ' ', u.last_Name) AS instructor,
			(SELECT COUNT(*) FROM Enrollment e
			 WHERE e.CRN = cs.CRN AND e.semester_ID = cs.semester_ID) AS enrolled
	{$whereSql}
	{$orderSql}
	LIMIT {$sectionsPerPage} OFFSET {$sectionsOffset}";

$sections = all_rows($pdo, $sql, $params);
$selectedSemesterName = '';
foreach ($semesters as $semesterOption) {
	if ($filterSemester === (int) $semesterOption['semester_ID']) $selectedSemesterName = (string) $semesterOption['semester_Name'];
}

foreach ($sections as &$sectionRow) {
	$facultyLoad = $facultyWorkloadsBySemester[(int) $sectionRow['semester_ID']][(int) $sectionRow['faculty_ID']] ?? null;
	$sectionRow['calculated_employment_type'] = $facultyLoad['employment_type'] ?? 'Unknown';
	$sectionRow['calculated_teaching_credits'] = $facultyLoad['teaching_credits'] ?? null;
}
unset($sectionRow);

$editCRN = null;
$editSection = null;
