<?php
declare(strict_types=1);
require_once '../config/database.php';
require_once '../includes/layout.php';
require_once '../includes/functions.php';
require_once '../includes/helpers.php';
require_role(['Faculty']);
$semesters = all_rows($pdo, "SELECT semester_ID, semester_Name FROM Semester WHERE semester_Name IN ('Fall 2026', 'Spring 2027') ORDER BY CASE semester_Name WHEN 'Fall 2026' THEN 1 ELSE 2 END");
$semesterIDs = array_map(static fn(array $term): int => (int)$term['semester_ID'], $semesters);
$semesterID = get_int('semester');
if ($semesterID === null || !in_array($semesterID, $semesterIDs, true)) $semesterID = $semesterIDs[0] ?? 0;
$semesterName = '';
foreach ($semesters as $term) if ((int)$term['semester_ID'] === $semesterID) $semesterName = (string)$term['semester_Name'];
$departments = all_rows($pdo, 'SELECT dept_ID, dept_Name FROM Department ORDER BY dept_Name');
$filterDepartment = get_int('dept');
$filterEnrollmentStatus = get_str('enrollment_status', 20);
$filterCourse = get_str('q', 100);
if ($filterCourse === '') $filterCourse = get_str('course', 100);
$rows = $semesterID > 0 ? master_schedule_display_rows($pdo, $semesterID) : [];
if ($filterDepartment !== null) $rows = array_values(array_filter($rows, static fn(array $row): bool => (int)$row['dept_ID'] === $filterDepartment));
if ($filterCourse !== '') $rows = array_values(array_filter($rows, static fn(array $row): bool => stripos((string)$row['course_Name'], $filterCourse) !== false || stripos((string)$row['course_ID'], $filterCourse) !== false || stripos((string)$row['CRN'], $filterCourse) !== false || stripos((string)$row['faculty_Name'], $filterCourse) !== false));
if (in_array($filterEnrollmentStatus, ['Empty','Below Minimum','Open','Full','Canceled'], true)) $rows = array_values(array_filter($rows, static fn(array $row): bool => $row['enrollment_Status'] === $filterEnrollmentStatus));
$sortFields = ['crn'=>'CRN','course_id'=>'course_ID','credits'=>'course_Credits','course_name'=>'course_Name','section'=>'section_No','instructor'=>'faculty_Name','room'=>'room_Label','days'=>'days','time'=>'start_Time','department'=>'dept_Name','minimum'=>'minimum_enrollment','available'=>'remaining_Seats','capacity'=>'maximum_enrollment','enrolled'=>'enrolled','mode'=>'instruction_Mode','status'=>'schedule_Status','enrollment_status'=>'enrollment_Status'];
$sort = get_str('sort', 30);
if (!isset($sortFields[$sort])) $sort = 'crn';
$direction = strtolower(get_str('direction', 4)) === 'desc' ? 'desc' : 'asc';
$field = $sortFields[$sort];
usort($rows, static function(array $a, array $b) use ($field, $direction): int {
    $left = $a[$field] ?? ''; $right = $b[$field] ?? '';
    if (is_array($left)) $left = implode(', ', $left);
    if (is_array($right)) $right = implode(', ', $right);
    $cmp = is_numeric($left) && is_numeric($right) ? ((float)$left <=> (float)$right) : strnatcasecmp((string)$left, (string)$right);
    if ($cmp === 0) $cmp = (int)$a['CRN'] <=> (int)$b['CRN'];
    return $direction === 'desc' ? -$cmp : $cmp;
});
$exportRows = static fn(array $r): array => [
    'CRN'=>$r['CRN'], 'Course ID'=>$r['course_ID'], 'Credits'=>$r['course_Credits'], 'Course Name'=>$r['course_Name'],
    'Section ID'=>str_pad((string)$r['section_No'],2,'0',STR_PAD_LEFT), 'Instructor'=>$r['faculty_Name'], 'Room'=>$r['room_Label'] ?? 'Unassigned',
    'Days'=>implode(', ',$r['days'] ?? []), 'Meeting Time'=>format_time_range($r['start_Time'] ?? null,$r['end_Time'] ?? null),
    'Department'=>$r['dept_Name'], 'Minimum Enrollment'=>5, 'Available Seats'=>$r['remaining_Seats'], 'Seat Capacity'=>$r['maximum_enrollment'],
    'Actual Enrollment'=>$r['enrolled'], 'Mode'=>$r['instruction_Mode'], 'Schedule Status'=>$r['schedule_Status'], 'Enrollment Status'=>$r['enrollment_Status'],
];
if (get_str('export', 10) === 'csv') {
    $exportHeaders = array_keys($exportRows($rows[0] ?? array_fill_keys(['CRN','course_ID','course_Credits','course_Name','section_No','faculty_Name','room_Label','days','start_Time','end_Time','dept_Name','remaining_Seats','maximum_enrollment','enrolled','instruction_Mode','schedule_Status','enrollment_Status'], '')));
    csv_export($exportHeaders, array_map($exportRows, $rows), 'ashford_master_schedule_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $semesterName));
}
$totalRows = count($rows); $perPage = 50; $totalPages = max(1, (int)ceil($totalRows/$perPage));
$page = max(1, min($totalPages, get_int('page') ?? 1));
$pageRows = array_slice($rows, ($page-1)*$perPage, $perPage);
$pageUrl = static function(int $p): string { $q=$_GET; $q['page']=$p; return 'master-schedule.php?'.http_build_query($q); };
$sortUrl = static function(string $key) use ($sort, $direction): string { $q=$_GET; $q['sort']=$key; $q['direction']=($sort===$key && $direction==='asc')?'desc':'asc'; $q['page']=1; return 'master-schedule.php?'.http_build_query($q); };
page_start('Master Schedule','Faculty','master-schedule.php');
require_once __DIR__.'/../includes/demo_schedule_notice.php';
demo_schedule_notice($semesterID);
require __DIR__.'/partials/master_schedule_view.php';
page_end();
