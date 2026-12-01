<?php
declare(strict_types=1);

require_once '../config/database.php';
require_once '../includes/layout.php';
require_once '../includes/functions.php';
require_once '../includes/helpers.php';
require_once '../includes/functions/faculty_teaching_load.php';

require_role(['Faculty']);
$facultyID = (int) $_SESSION['user_id'];

// Include the current terms and terms with this faculty member's historical
// assignments. Historical rosters are displayed read-only below.
$semesterOptions = all_rows(
    $pdo,
    "SELECT DISTINCT s.semester_ID, s.semester_Name, s.semester_Start
     FROM Semester s
     WHERE s.semester_Name IN ('Fall 2026', 'Spring 2027')
        OR EXISTS (SELECT 1 FROM Faculty_History fh
                   WHERE fh.faculty_ID=? AND fh.semester_ID=s.semester_ID)
     ORDER BY CASE s.semester_Name
        WHEN 'Fall 2026' THEN 1 WHEN 'Spring 2027' THEN 2 ELSE 3 END,
        s.semester_Start DESC, s.semester_ID DESC",
    [$facultyID]
);
$semesterOptionsById = [];
foreach ($semesterOptions as $option) {
    $semesterOptionsById[(int)$option['semester_ID']] = $option;
}

$termParam = trim((string)($_GET['term'] ?? ''));
$legacyTermNames = [
    'fall' => 'Fall 2026',
    'spring' => 'Spring 2027',
];
$semesterId = 0;
if (ctype_digit($termParam) && isset($semesterOptionsById[(int)$termParam])) {
    $semesterId = (int)$termParam;
} elseif (isset($legacyTermNames[strtolower($termParam)])) {
    $legacyName = $legacyTermNames[strtolower($termParam)];
    foreach ($semesterOptions as $option) {
        if ($option['semester_Name'] === $legacyName) {
            $semesterId = (int)$option['semester_ID'];
            break;
        }
    }
}
if ($semesterId === 0 && $semesterOptions) {
    // Retain Fall 2026 as the original default when it is assigned here.
    foreach ($semesterOptions as $option) {
        if ($option['semester_Name'] === 'Fall 2026') {
            $semesterId = (int)$option['semester_ID'];
            break;
        }
    }
    $semesterId = $semesterId ?: (int)$semesterOptions[0]['semester_ID'];
}
$semesterName = $semesterOptionsById[$semesterId]['semester_Name'] ?? '';
$semester = (string)$semesterId;
$facultyEmployment = one($pdo, 'SELECT faculty_Type FROM Faculty WHERE faculty_ID = ?', [$facultyID]);
$facultyEmploymentType = (string)($facultyEmployment['faculty_Type'] ?? 'Not listed');
$isHistoricalSemester = $semesterName !== ''
    && !in_array($semesterName, ['Fall 2026', 'Spring 2027'], true);
$rosterWorkload = null;
if (in_array($semesterName, ['Fall 2026', 'Spring 2027'], true)) {
    $rosterSectionsForWorkload = faculty_teaching_sections($pdo, $facultyID, $semesterId);
    $rosterWorkload = faculty_teaching_workload_summary($rosterSectionsForWorkload);
}

$sections = [];
$roster = [];
$attendanceHistory = [];
$crn = 0;
$selectedSection = null;

if ($isHistoricalSemester) {
	$sections = faculty_teaching_history_sections($pdo, $facultyID, $semesterId);
} else {
	$sections = faculty_teaching_sections($pdo, $facultyID, $semesterId);
}

$allowedCRNs = array_map(
    static fn(array $s): int => (int)$s['CRN'],
    $sections
);

$requested = filter_input(INPUT_GET, 'crn', FILTER_VALIDATE_INT);
$crn = $requested && in_array($requested, $allowedCRNs, true)
    ? $requested : ($allowedCRNs[0] ?? 0);

foreach ($sections as $section) {
    if ((int)$section['CRN'] === $crn) {
        $selectedSection = $section;
        break;
    }
}

if ($crn > 0) {
    if ($isHistoricalSemester) {
        $roster = all_rows($pdo,
            "SELECT
                h.student_ID,
                NULL AS midterm_Grade,
                h.Grade,
                NULL AS final_Grade,
                NULL AS overall_Grade,
                NULL AS midterm_is_Published,
                NULL AS final_is_Published,
                NULL AS overall_is_Published,
                NULL AS legacy_midterm_Grade,
                NULL AS legacy_Grade,
                h.Grade AS protected_history_Grade,
                u.first_Name,
                u.last_Name,
                l.user_Email,
                st.major_ID,
                st.student_Year,
                st.student_Type,
                0 AS present_count,
                0 AS absent_count,
                0 AS record_count
             FROM Faculty_History fh
             JOIN Student_History h
               ON h.CRN = fh.CRN AND h.semester_ID = fh.semester_ID
              AND h.course_ID = fh.course_ID
             JOIN User u ON u.user_ID = h.student_ID
             LEFT JOIN Login l ON l.user_ID = h.student_ID
             LEFT JOIN Student st ON st.student_ID = h.student_ID
             WHERE fh.faculty_ID = ? AND fh.CRN = ? AND fh.semester_ID = ?
             ORDER BY u.last_Name, u.first_Name",
            [$facultyID, $crn, $semesterId]
        );
    } else {
        $roster = all_rows($pdo,
            "SELECT
                e.student_ID,
				 mg.midterm_Grade, mg.is_Published AS midterm_is_Published,
				 fg.final_Grade, fg.is_Published AS final_is_Published,
				 og.overall_Grade, og.is_Published AS overall_is_Published,
				 e.midterm_Grade AS legacy_midterm_Grade, e.Grade AS legacy_Grade,
				 sh.Grade AS protected_history_Grade,
                u.first_Name,
                u.last_Name,
                l.user_Email,
                st.major_ID,
                st.student_Year,
                st.student_Type,
                COALESCE(a.present_count, 0) AS present_count,
                COALESCE(a.absent_count, 0) AS absent_count,
                COALESCE(a.record_count, 0) AS record_count
             FROM Enrollment e
             JOIN User u ON u.user_ID = e.student_ID
             LEFT JOIN Login l ON l.user_ID = e.student_ID
             LEFT JOIN Student st ON st.student_ID = e.student_ID
             JOIN Course_Section cs
               ON cs.CRN = e.CRN AND cs.semester_ID = e.semester_ID
             JOIN Semester sem ON sem.semester_ID = cs.semester_ID
             LEFT JOIN Midterm_Grade mg ON mg.student_ID=e.student_ID AND mg.CRN=e.CRN
             LEFT JOIN Final_Grade fg ON fg.student_ID=e.student_ID AND fg.CRN=e.CRN
             LEFT JOIN Overall_Grade og ON og.student_ID=e.student_ID AND og.CRN=e.CRN
             LEFT JOIN Student_History sh ON sh.student_ID=e.student_ID AND sh.CRN=e.CRN AND sh.semester_ID=e.semester_ID
             LEFT JOIN (
                SELECT student_ID, CRN,
                    SUM(CASE WHEN Present_Absent = 'Present' THEN 1 ELSE 0 END)
                        AS present_count,
                    SUM(CASE WHEN Present_Absent = 'Absent' THEN 1 ELSE 0 END)
                        AS absent_count,
                    COUNT(*) AS record_count
                FROM Attendance
                WHERE attendance_Date <= CURDATE()
                GROUP BY student_ID, CRN
             ) a ON a.student_ID = e.student_ID AND a.CRN = e.CRN
             WHERE e.CRN = ?
               AND cs.faculty_ID = ?
               AND sem.semester_ID = ?
               AND e.semester_ID = cs.semester_ID
               AND cs.is_Cancelled = 0
             ORDER BY u.last_Name, u.first_Name",
            [$crn, $facultyID, $semesterId]
        );
    }

    $historyRows = $isHistoricalSemester ? [] : all_rows($pdo,
            "SELECT a.student_ID, a.attendance_Date, a.Present_Absent
             FROM Attendance a
             JOIN Enrollment e
               ON e.student_ID = a.student_ID AND e.CRN = a.CRN
             JOIN Course_Section cs
               ON cs.CRN = e.CRN AND cs.semester_ID = e.semester_ID
             JOIN Semester s ON s.semester_ID = cs.semester_ID
             WHERE a.CRN = ?
               AND cs.faculty_ID = ?
               AND s.semester_ID = ?
               AND cs.is_Cancelled = 0
               AND a.attendance_Date <= CURDATE()
             ORDER BY a.attendance_Date DESC",
            [$crn, $facultyID, $semesterId]
        );

    foreach ($historyRows as $entry) {
        $attendanceHistory[(int)$entry['student_ID']][] = $entry;
    }
}

$totalStudents = count($roster);
$gradesPosted = 0;
$midtermPosted = 0;
$totalPresent = 0;
$totalRecorded = 0;
$gradeWindowByStudent = [];
$gradeRequestsByStudent = [];
$gradeWindowOpenForAny = false;
$midtermPublishAvailable = false;
$finalPublishAvailable = false;
$correctionWindow = $isHistoricalSemester
	? [false, 'Historical grade records are read-only.']
	: grade_correction_deadline_status($pdo, $crn);

foreach ($roster as $student) {
    if ((int)($student['final_is_Published'] ?? 0) === 1 && trim((string)($student['final_Grade'] ?? '')) !== '') {
        $gradesPosted++;
    }
    if ((int)($student['midterm_is_Published'] ?? 0) === 1 && trim((string)($student['midterm_Grade'] ?? '')) !== '') {
        $midtermPosted++;
    }
    $totalPresent += (int)$student['present_count'];
    $totalRecorded += (int)$student['record_count'];
    if (!$isHistoricalSemester) {
        [$canGrade, $windowMessage] = grade_submission_status($pdo, (int)$student['student_ID'], $crn);
        $gradeWindowByStudent[(int)$student['student_ID']] = [
            'allowed' => $canGrade,
            'message' => $windowMessage,
            'correction_allowed' => $correctionWindow[0],
            'correction_message' => $correctionWindow[1],
        ];
        $hasProtectedLegacy = trim((string)($student['legacy_Grade'] ?? '')) !== ''
            || trim((string)($student['legacy_midterm_Grade'] ?? '')) !== ''
            || trim((string)($student['protected_history_Grade'] ?? '')) !== '';
        $hasEditableStage = ($student['midterm_Grade'] ?? null) !== null || ($student['final_Grade'] ?? null) !== null;
        $gradeWindowOpenForAny = $gradeWindowOpenForAny || ($canGrade && (!$hasProtectedLegacy || $hasEditableStage));
        if ($canGrade && (!$hasProtectedLegacy || ($student['midterm_Grade'] ?? null) !== null)
            && trim((string)($student['midterm_Grade'] ?? '')) !== '') $midtermPublishAvailable = true;
        if ($canGrade && (!$hasProtectedLegacy || ($student['final_Grade'] ?? null) !== null)
            && trim((string)($student['final_Grade'] ?? '')) !== '') $finalPublishAvailable = true;
    }
}

if (!$isHistoricalSemester && $roster) {
    $rosterStudentIDs = array_values(array_unique(array_map(static fn(array $row): int => (int)$row['student_ID'], $roster)));
    $requestMarks = implode(',', array_fill(0, count($rosterStudentIDs), '?'));
    $requestRows = all_rows(
        $pdo,
        "SELECT request_ID,student_ID,grade_component,requested_action,requested_grade,
                original_Grade,reason,status,review_notes,created_At,reviewed_At
         FROM Final_Grade_Correction_Request
         WHERE CRN=? AND student_ID IN ({$requestMarks})
         ORDER BY created_At DESC,request_ID DESC",
        array_merge([$crn], $rosterStudentIDs)
    );
    foreach ($requestRows as $requestRow) {
        $studentKey = (int)$requestRow['student_ID'];
        if (!isset($gradeRequestsByStudent[$studentKey])) $gradeRequestsByStudent[$studentKey] = $requestRow;
    }
}

$averageAttendance = $totalRecorded > 0
    ? round(($totalPresent / $totalRecorded) * 100, 1)
    : null;

page_start('Course Rosters', 'Faculty', 'rosters.php');
flash();
require_once __DIR__ . '/../includes/demo_schedule_notice.php';
demo_schedule_notice($semesterId);
require_once __DIR__ . '/partials/rosters_view.php';
page_end();
