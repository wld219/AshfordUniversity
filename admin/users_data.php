<?php

declare(strict_types=1);
require_once __DIR__ . '/internal_access_guard.php';
admin_block_direct_include(__FILE__);


// Data for the users page: search results, edit target, form options.

// Search all university roles, including students and faculty.
$search = get_str('search', 100);
$roleFilter = get_str('role', 20);
$validRoles = ['Student', 'Faculty', 'Admin', 'StatStaff'];
if (!in_array($roleFilter, $validRoles, true)) $roleFilter = '';
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 25;
$where = [];
$params = [];
if ($search !== '') {
    $like = '%' . $search . '%';
    $where[] = '(CAST(u.user_ID AS CHAR) LIKE ? OR u.first_Name LIKE ? OR u.last_Name LIKE ? OR l.user_Email LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
if ($roleFilter !== '') { $where[] = 'u.user_Type = ?'; $params[] = $roleFilter; }
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$countRow = one($pdo, 'SELECT COUNT(*) AS total FROM User u JOIN Login l ON l.user_ID = u.user_ID' . $whereSql, $params);
$totalUsers = (int) ($countRow['total'] ?? 0);
$totalPages = max(1, (int) ceil($totalUsers / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;
// LIMIT/OFFSET are trusted integers derived from page number.
$users = all_rows($pdo, 'SELECT u.user_ID, u.first_Name, u.last_Name, u.user_Type, u.city, u.state, l.user_Email, l.lock_var, l.no_Of_Tries FROM User u JOIN Login l ON l.user_ID = u.user_ID' . $whereSql . ' ORDER BY u.last_Name, u.first_Name, u.user_ID LIMIT ' . $perPage . ' OFFSET ' . $offset, $params);

// Get one user for editing
$editUser = null;

if (isset($_GET['edit'])) {

	$editID = get_int('edit') ?? 0;

	$editUser = one(
		$pdo,
		"SELECT u.*, l.user_Email, l.lock_var, l.no_Of_Tries,
                a.security_Level, a.lock_manager,
                st.major_ID, st.student_Year, st.student_Type
			FROM User u
			JOIN Login l ON l.user_ID = u.user_ID
			LEFT JOIN Admin a ON a.user_ID = u.user_ID
            LEFT JOIN Student st ON st.student_ID = u.user_ID
			WHERE u.user_ID = ?",
		[$editID]
	);
}

// Office list for new faculty records
$offices = all_rows(
	$pdo,
	"SELECT o.office_ID, r.room_Number, b.Bldg_Name
	FROM Office o
	JOIN Room r
		ON r.room_ID = o.office_ID
	JOIN Building b
		ON b.Bldg_ID = r.Bldg_ID
	ORDER BY b.Bldg_Name, r.room_Number"
);

// Majors for new student records
$majors = all_rows(
	$pdo,
	"SELECT major_ID, major_Name
	FROM Major
	ORDER BY major_Name"
);

// Academic selections for student profile editing.
$minors = all_rows($pdo, 'SELECT minor_ID, minor_Name FROM Minor ORDER BY minor_Name');
$studentMajors = [];
$studentMinors = [];
if ($editUser && $editUser['user_Type'] === 'Student') {
    $studentMajors = array_map('intval', array_column(all_rows($pdo, 'SELECT major_ID FROM Student_Major WHERE student_ID = ?', [(int)$editUser['user_ID']]), 'major_ID'));
    $studentMinors = array_map('intval', array_column(all_rows($pdo, 'SELECT minor_ID FROM Student_Minor WHERE student_ID = ?', [(int)$editUser['user_ID']]), 'minor_ID'));
}

// Selected student detail and holds are read-only unless an authorized admin submits an action.
$viewStudent = null;
$viewStudentHolds = [];
$holdTypes = [];
$viewID = get_int('view') ?? 0;
if ($viewID > 0) {
    $viewStudent = one($pdo, "SELECT u.*, l.user_Email, st.student_Type, st.student_Year, st.major_ID, m.major_Name FROM User u JOIN Student st ON st.student_ID = u.user_ID LEFT JOIN Major m ON m.major_ID = st.major_ID LEFT JOIN Login l ON l.user_ID = u.user_ID WHERE u.user_ID = ? AND u.user_Type = 'Student'", [$viewID]);
    if ($viewStudent) {
        $viewStudentHolds = all_rows($pdo, 'SELECT sh.hold_ID, sh.hold_Date, h.hold_Type FROM Student_Hold sh JOIN Hold h ON h.hold_ID = sh.hold_ID WHERE sh.student_ID = ? ORDER BY sh.hold_Date DESC', [$viewID]);
        $holdTypes = all_rows($pdo, 'SELECT hold_ID, hold_Type FROM Hold ORDER BY hold_Type');
    }
}

// Non-student user overview for the directory View action.
$viewOtherUser = null;
if ($viewID > 0 && !$viewStudent) {
    $viewOtherUser = one($pdo, "SELECT u.*, l.user_Email, l.lock_var FROM User u JOIN Login l ON l.user_ID = u.user_ID WHERE u.user_ID = ? AND u.user_Type IN ('Faculty', 'Admin', 'StatStaff')", [$viewID]);
}

// Complete student record: reuse the same academic sources as the Student Portal.
$viewStudentMinor = null;
$viewStudentAdvisor = null;
$viewStudentAcademicProgram = null;
$viewStudentAdditionalMajors = [];
$viewStudentEnrollments = [];
$viewStudentHistory = [];
$viewStudentAudit = [];
$viewStudentSummary = ['attempted'=>0,'earned'=>0,'gpa'=>null];
$viewStudentSemesterStatuses = [];
if ($viewStudent) {
    $sid = (int)$viewStudent['user_ID'];
	$viewStudentAcademicProgram = resolve_student_academic_program($pdo, $sid);
	$viewStudentAdditionalMajors = $viewStudentAcademicProgram['additional_major_names'];
	$statusTerms = all_rows(
		$pdo,
		"SELECT semester_ID, semester_Name
		 FROM Semester
		 WHERE semester_Name IN ('Fall 2026', 'Spring 2027')
		 ORDER BY semester_Start, semester_ID"
	);
	foreach ($statusTerms as $term) {
		$status = student_semester_enrollment_status($pdo, $sid, (int)$term['semester_ID']);
		if ($status !== null) {
			$viewStudentSemesterStatuses[] = $status + ['semester_Name' => (string)$term['semester_Name']];
		}
	}
	$viewStudentMinor = one($pdo, 'SELECT mn.minor_ID, mn.minor_Name FROM Student_Minor sm JOIN Minor mn ON mn.minor_ID=sm.minor_ID WHERE sm.student_ID=? ORDER BY mn.minor_Name, mn.minor_ID LIMIT 1', [$sid]);
	$viewStudentAdvisor = one($pdo, 'SELECT a.faculty_ID, a.date_Of_Appnt, u.first_Name, u.last_Name FROM Advisor a JOIN User u ON u.user_ID=a.faculty_ID WHERE a.student_ID=? ORDER BY a.date_Of_Appnt DESC, a.faculty_ID LIMIT 1', [$sid]);
    $viewStudentEnrollments = all_rows($pdo, 'SELECT en.CRN, COALESCE(CASE WHEN og.is_Published=1 THEN og.overall_Grade END,en.Grade) AS Grade, s.semester_Name, c.course_ID, c.course_Name, c.course_Credits FROM Enrollment en JOIN Course_Section cs ON cs.CRN=en.CRN AND cs.semester_ID=en.semester_ID JOIN Course c ON c.course_ID=cs.course_ID JOIN Semester s ON s.semester_ID=cs.semester_ID LEFT JOIN Overall_Grade og ON og.student_ID=en.student_ID AND og.CRN=en.CRN AND og.is_Published=1 WHERE en.student_ID=? ORDER BY s.semester_ID DESC, c.course_ID', [$sid]);
    $viewStudentHistory = student_official_grade_records($pdo, $sid);
    $viewStudentSummary['earned'] = student_earned_credits_from_records($viewStudentHistory);
    $bestGrades = [];
    $pointsTotal = 0.0; $gradedCredits = 0;
    foreach ($viewStudentHistory as $item) {
        $credits = (int)$item['course_Credits'];
        $viewStudentSummary['attempted'] += $credits;
        $pts = grade_points($item['Grade']);
        if ($pts !== null) {
            $pointsTotal += $pts * $credits;
            $gradedCredits += $credits;
            $courseId = (string)$item['course_ID'];
            if (!isset($bestGrades[$courseId]) || $pts > $bestGrades[$courseId]['points']) $bestGrades[$courseId] = ['grade'=>$item['Grade'], 'points'=>$pts];
        }
    }
    if ($gradedCredits > 0) $viewStudentSummary['gpa'] = round($pointsTotal/$gradedCredits,2);
	$programs = [];
	foreach ($viewStudentAcademicProgram['audit_major_rows'] as $major) {
		$programs[] = ['kind'=>'Major', 'name'=>(string)$major['major_Name'], 'id'=>(int)$major['major_ID']];
	}
	if ($viewStudentMinor) {
		$programs[] = ['kind'=>'Minor', 'name'=>(string)$viewStudentMinor['minor_Name'], 'id'=>(int)$viewStudentMinor['minor_ID']];
	}
    foreach ($programs as $program) {
        $major = $program['kind'] === 'Major';
        $table = $major ? 'Major_Requirement' : 'Minor_Requirement';
        $column = $major ? 'major_ID' : 'minor_ID';
        $requirements = all_rows($pdo, "SELECT r.course_ID, r.min_Grade_Req, c.course_Name FROM {$table} r JOIN Course c ON c.course_ID=r.course_ID WHERE r.{$column}=? ORDER BY r.course_ID", [$program['id']]);
        $items = [];
        foreach ($requirements as $req) {
            $earned = $bestGrades[(string)$req['course_ID']]['grade'] ?? null;
            $items[] = $req + ['earned_grade'=>$earned, 'met'=>$earned !== null && grade_meets((string)$earned,(string)$req['min_Grade_Req'])];
        }
        $viewStudentAudit[] = ['kind'=>$program['kind'], 'name'=>$program['name'], 'requirements'=>$items];
    }
}
