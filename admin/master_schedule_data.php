<?php

declare(strict_types=1);
require_once __DIR__ . '/internal_access_guard.php';
admin_block_direct_include(__FILE__);


require_once __DIR__ . '/../includes/functions/faculty_teaching_load.php';

// Master schedule reference data and complete result set. Filtering, sorting,
// and pagination are applied in this order so pages remain stable.
$semesters = all_rows(
    $pdo,
    "SELECT s.semester_ID, s.semester_Name
     FROM Semester s
     WHERE s.semester_Name IN ('Fall 2026', 'Spring 2027')
     ORDER BY CASE s.semester_Name WHEN 'Fall 2026' THEN 1 WHEN 'Spring 2027' THEN 2 ELSE 3 END"
);
$semesterIDs = array_map(static fn(array $row): int => (int) $row['semester_ID'], $semesters);
$semesterID = get_int('semester');
if ($semesterID === null || !in_array($semesterID, $semesterIDs, true)) {
    $semesterID = $semesterIDs === [] ? 0 : (int) reset($semesterIDs);
}
$semester = $semesterID > 0 ? one($pdo, 'SELECT * FROM Semester WHERE semester_ID = ?', [$semesterID]) : null;
$semesterStartKnown = $semester !== null && $semester['semester_Start'] !== null;
$schedule = $semester !== null ? master_schedule_get($pdo, $semesterID) : null;
$validation = $semester !== null
    ? validate_semester_schedule($pdo, $semesterID)
    : ['rows' => [], 'stats' => [], 'issues' => [], 'valid' => false];
$scheduleLocked = $semester !== null ? semester_schedule_locked($pdo, $semesterID) : true;
$fall2026Locked = $semester !== null && (string) $semester['semester_Name'] === 'Fall 2026';

$filterDepartment = get_int('dept');
$filterFaculty = get_int('faculty');
$meetingDayOptions = all_rows($pdo, 'SELECT day_ID, day_Of_Week FROM Day ORDER BY day_ID');
$meetingDayValues = array_map(static fn(array $row): string => (string) $row['day_Of_Week'], $meetingDayOptions);
$filterDays = $_GET['days'] ?? [];
if (!is_array($filterDays)) $filterDays = [];
$filterDays = array_values(array_intersect($meetingDayValues, array_filter($filterDays, 'is_string')));
$filterMode = get_str('mode', 20);
$filterPeriod = get_str('period', 30);
$filterCourse = get_str('q', 100);
if ($filterCourse === '') $filterCourse = get_str('course', 100);
$filterRoom = get_str('room', 80);
$filterStatus = get_str('status', 20);
$filterEnrollmentStatus = get_str('enrollment_status', 20);

$departments = all_rows($pdo, 'SELECT dept_ID, dept_Name FROM Department ORDER BY dept_Name');
$facultyList = all_rows($pdo, "SELECT f.faculty_ID, f.faculty_Type, CONCAT(u.first_Name, ' ', u.last_Name) AS name FROM Faculty f JOIN User u ON u.user_ID = f.faculty_ID ORDER BY name");
$facultyWorkloadLabels = $semesterID > 0 ? faculty_workload_directory($pdo, $semesterID)['by_faculty'] : [];
$timeSlots = all_rows($pdo, 'SELECT time_Slot_ID FROM Time_Slot ORDER BY time_Slot_ID');
$lectureRooms = all_rows($pdo, 'SELECT l.lecture_ID, r.room_Number, b.Bldg_Name FROM Lecture l JOIN Room r ON r.room_ID = l.lecture_ID JOIN Building b ON b.Bldg_ID = r.Bldg_ID ORDER BY b.Bldg_Name, r.room_Number');
$labRooms = all_rows($pdo, 'SELECT l.lab_ID, r.room_Number, b.Bldg_Name FROM Lab l JOIN Room r ON r.room_ID = l.lab_ID JOIN Building b ON b.Bldg_ID = r.Bldg_ID ORDER BY b.Bldg_Name, r.room_Number');

$rows = master_schedule_display_rows($pdo, $semesterID);
if ($filterDepartment !== null) $rows = array_values(array_filter($rows, static fn(array $row): bool => (int) $row['dept_ID'] === $filterDepartment));
if ($filterFaculty !== null) $rows = array_values(array_filter($rows, static fn(array $row): bool => (int) $row['faculty_ID'] === $filterFaculty));
if ($filterDays !== []) {
    $rows = array_values(array_filter($rows, static fn(array $row): bool => array_diff($filterDays, $row['days'] ?? []) === []));
}
if (in_array($filterMode, ['In-Person', 'Hybrid', 'Online'], true)) $rows = array_values(array_filter($rows, static fn(array $row): bool => ($row['instruction_Mode'] ?? 'In-Person') === $filterMode));
if ($filterPeriod !== '') $rows = array_values(array_filter($rows, static fn(array $row): bool => stripos((string) ($row['start_Time'] ?? ''), $filterPeriod) !== false || stripos((string) ($row['end_Time'] ?? ''), $filterPeriod) !== false));
if ($filterCourse !== '') $rows = array_values(array_filter($rows, static fn(array $row): bool => stripos((string) $row['course_Name'], $filterCourse) !== false || stripos((string) $row['course_ID'], $filterCourse) !== false || stripos((string) $row['CRN'], $filterCourse) !== false || stripos((string) $row['faculty_Name'], $filterCourse) !== false));
if ($filterRoom !== '') $rows = array_values(array_filter($rows, static fn(array $row): bool => ($row['room_Label'] !== null && stripos((string) $row['room_Label'], $filterRoom) !== false) || stripos((string) ($row['building_Name'] ?? ''), $filterRoom) !== false || stripos((string) ($row['building_Abbreviation'] ?? ''), $filterRoom) !== false));
if (in_array($filterStatus, ['Scheduled', 'Attention', 'Canceled'], true)) $rows = array_values(array_filter($rows, static fn(array $row): bool => $row['schedule_Status'] === $filterStatus));
if (in_array($filterEnrollmentStatus, ['Empty', 'Below Minimum', 'Open', 'Full', 'Canceled'], true)) $rows = array_values(array_filter($rows, static fn(array $row): bool => $row['enrollment_Status'] === $filterEnrollmentStatus));

$sortFields = [
    'crn' => 'CRN', 'course_id' => 'course_ID', 'credits' => 'course_Credits', 'course_name' => 'course_Name',
    'section' => 'section_No', 'instructor' => 'faculty_Name', 'room' => null, 'days' => 'days',
    'time' => 'start_Time', 'department' => 'dept_Name', 'minimum' => null,
    'available' => 'available_Seats', 'capacity' => 'maximum_enrollment', 'enrolled' => 'enrolled',
    'mode' => 'instruction_Mode', 'status' => null, 'enrollment_status' => null,
];
$sort = get_str('sort', 30);
if (!array_key_exists($sort, $sortFields)) $sort = 'crn';
$direction = strtolower(get_str('direction', 4)) === 'desc' ? 'desc' : 'asc';
$field = $sortFields[$sort];
usort($rows, static function (array $a, array $b) use ($field, $sort, $direction): int {
    if ($sort === 'status') {
        $left = $a['schedule_Status'];
        $right = $b['schedule_Status'];
    } elseif ($sort === 'enrollment_status') {
        $left = $a['enrollment_Status'];
        $right = $b['enrollment_Status'];
    } elseif ($sort === 'room') {
        $left = (string) ($a['building_Abbreviation'] ?? '') . '-' . (string) ($a['room_Number'] ?? '');
        $right = (string) ($b['building_Abbreviation'] ?? '') . '-' . (string) ($b['room_Number'] ?? '');
    } elseif ($sort === 'days') {
        $left = implode(', ', $a['days'] ?? []); $right = implode(', ', $b['days'] ?? []);
    } elseif ($sort === 'minimum') {
        // The current schema has no minimum-seat field; keep unavailable values tied.
        $left = $right = '';
    } else {
        $left = $a[$field] ?? ''; $right = $b[$field] ?? '';
    }
    $comparison = (is_numeric($left) && is_numeric($right)) ? ((float) $left <=> (float) $right) : strnatcasecmp((string) $left, (string) $right);
    if ($comparison === 0) $comparison = (int) $a['CRN'] <=> (int) $b['CRN'];
    return $direction === 'desc' ? -$comparison : $comparison;
});

if (get_str('export', 10) === 'csv') {
	$exportHeaders = [
		'CRN', 'Course ID', 'Credits', 'Course Name', 'Section ID', 'Instructor', 'Room', 'Days',
		'Meeting Time', 'Department', 'Minimum Enrollment', 'Available Seats', 'Seat Capacity',
		'Actual Enrollment', 'Mode', 'Schedule Status', 'Enrollment Status',
	];
	$exportRows = array_map(static fn(array $row): array => [
		'CRN' => $row['CRN'], 'Course ID' => $row['course_ID'], 'Credits' => $row['course_Credits'],
		'Course Name' => $row['course_Name'], 'Section ID' => str_pad((string)$row['section_No'], 2, '0', STR_PAD_LEFT),
		'Instructor' => $row['faculty_Name'], 'Room' => $row['room_Label'] ?? 'Unassigned',
		'Days' => implode(', ', $row['days'] ?? []),
		'Meeting Time' => format_time_range($row['start_Time'] ?? null, $row['end_Time'] ?? null),
		'Department' => $row['dept_Name'], 'Minimum Enrollment' => 5,
		'Available Seats' => $row['remaining_Seats'], 'Seat Capacity' => $row['maximum_enrollment'],
		'Actual Enrollment' => $row['enrolled'], 'Mode' => $row['instruction_Mode'],
		'Schedule Status' => $row['schedule_Status'], 'Enrollment Status' => $row['enrollment_Status'],
	], $rows);
	$termFile = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)($semester['semester_Name'] ?? 'selected_term'));
	csv_export($exportHeaders, $exportRows, 'ashford_master_schedule_' . $termFile);
}

$perPage = get_int('per_page') ?? 50;
if (!in_array($perPage, [25, 50, 100], true)) $perPage = 50;
$page = max(1, get_int('page') ?? 1);
$totalRows = count($rows);
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$pageRows = array_slice($rows, ($page - 1) * $perPage, $perPage);

$editCRN = get_int('edit');
$editSection = null;
if ($editCRN !== null && !$fall2026Locked) {
    $editSection = one($pdo, 'SELECT cs.*, c.course_Credits FROM Course_Section cs LEFT JOIN Course c ON c.course_ID = cs.course_ID WHERE cs.CRN = ?', [$editCRN]);
}
$auditEntries = all_rows($pdo, "SELECT a.created_At, a.action, a.details, CONCAT(u.first_Name, ' ', u.last_Name) AS actor_Name FROM Audit_Log a LEFT JOIN User u ON u.user_ID = a.actor_User_ID WHERE a.entity_Type = 'Master_Schedule' ORDER BY a.created_At DESC LIMIT 10");
