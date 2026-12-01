<?php
declare(strict_types=1);

require_once '../config/database.php';
require_once '../includes/layout.php';
require_once '../includes/functions.php';
require_once '../includes/helpers.php';

require_role(['Admin']);

$studentID = filter_input(INPUT_GET, 'student_id', FILTER_VALIDATE_INT);
$studentID = $studentID ?: 0;
$query = trim((string) ($_GET['q'] ?? ''));
$students = [];
$selectedStudent = null;
$audits = [];

if ($query !== '') {
    $students = all_rows(
        $pdo,
        "SELECT u.user_ID, u.first_Name, u.last_Name
         FROM User u
         JOIN Student s ON s.student_ID = u.user_ID
         WHERE CAST(u.user_ID AS CHAR) LIKE ?
            OR u.first_Name LIKE ?
            OR u.last_Name LIKE ?
         ORDER BY u.last_Name, u.first_Name
         LIMIT 30",
        array_fill(0, 3, '%' . $query . '%')
    );
}

if ($studentID > 0) {
    $selectedStudent = one(
        $pdo,
        "SELECT u.user_ID, u.first_Name, u.last_Name
         FROM User u
         JOIN Student s ON s.student_ID = u.user_ID
         WHERE u.user_ID = ?",
        [$studentID]
    );

    if ($selectedStudent) {
        // Reuse the same academic calculations as the Student Portal.
        require __DIR__ . '/../student/degree_audit_data.php';

        // Use the Student portal's official GPA, earned-credit, and semester
        // enrollment calculations for the shared Student Information panel.
        require __DIR__ . '/../student/degree_audit_student_data.php';
    }
}


// Detect whether this database has the optional course_Code column.
$courseCodeColumn = $pdo->query(
    "SHOW COLUMNS FROM Course LIKE 'course_Code'"
)->fetch();

$courseCodeExpression = $courseCodeColumn
    ? 'c.course_Code'
    : 'CAST(c.course_ID AS CHAR)';

$semesterRecords = [];
$semesterTotals = [];
$cumulativePoints = 0.0;
$cumulativeGpaCredits = 0;
$earnedCredits = 0;

if ($selectedStudent) {
    // Official Overall_Grade takes precedence; historical attempts remain
    // visible and ungraded enrollments fill in the remaining current records.
    $records = all_rows(
        $pdo,
        "SELECT og.CRN, cs.semester_ID, og.overall_Grade AS Grade,
                cs.section_No, {$courseCodeExpression} AS course_Code, c.course_Name,
                c.course_Credits, s.semester_Name,
                0 AS record_priority
         FROM Overall_Grade og
         JOIN Enrollment en ON en.student_ID=og.student_ID AND en.CRN=og.CRN
         JOIN Course_Section cs ON cs.CRN=en.CRN AND cs.semester_ID=en.semester_ID
         JOIN Course c ON c.course_ID=cs.course_ID
         JOIN Semester s ON s.semester_ID=cs.semester_ID
         WHERE og.student_ID=? AND og.is_Published=1

         UNION ALL

         SELECT h.CRN, h.semester_ID, h.Grade,
                cs.section_No, {$courseCodeExpression} AS course_Code, c.course_Name,
                c.course_Credits, s.semester_Name,
                1 AS record_priority
         FROM Student_History h
         JOIN Course_Section cs ON cs.CRN = h.CRN
         JOIN Course c ON c.course_ID = h.course_ID
         JOIN Semester s ON s.semester_ID = h.semester_ID
         WHERE h.student_ID = ?

         UNION ALL

         SELECT en.CRN, en.semester_ID, en.Grade,
                cs.section_No, {$courseCodeExpression} AS course_Code, c.course_Name,
                c.course_Credits, s.semester_Name,
                2 AS record_priority
         FROM Enrollment en
         JOIN Course_Section cs ON cs.CRN = en.CRN
         JOIN Course c ON c.course_ID = cs.course_ID
         JOIN Semester s ON s.semester_ID = en.semester_ID
         WHERE en.student_ID = ?

         ORDER BY semester_ID, CRN, record_priority",
        [$studentID, $studentID, $studentID]
    );

    $seen = [];

    foreach ($records as $record) {
        $semesterKey = (int) $record['semester_ID'];
        $crn = (int) $record['CRN'];
        $key = $semesterKey . ':' . $crn;

        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;

        $semesterRecords[$semesterKey]['name'] = $record['semester_Name'];
        $semesterRecords[$semesterKey]['id'] = $semesterKey;
        $semesterRecords[$semesterKey]['courses'][] = $record;

        $credits = (int) $record['course_Credits'];
        $grade = trim((string) ($record['Grade'] ?? ''));
        $points = $grade !== '' ? grade_points($grade) : null;

        if (!isset($semesterTotals[$semesterKey])) {
            $semesterTotals[$semesterKey] = [
                'points' => 0.0,
                'credits' => 0,
            ];
        }

        if ($points !== null) {
            $semesterTotals[$semesterKey]['points'] += $points * $credits;
            $semesterTotals[$semesterKey]['credits'] += $credits;
            $cumulativePoints += $points * $credits;
            $cumulativeGpaCredits += $credits;

            if ($points > 0) {
                $earnedCredits += $credits;
            }
        }
    }

    // Show both planned semesters, even if the student has no courses yet.
    $terms = all_rows(
        $pdo,
        "SELECT semester_ID, semester_Name
         FROM Semester
         WHERE semester_Name IN ('Fall 2026', 'Spring 2027')
         ORDER BY semester_Start, semester_ID",
        []
    );

    foreach ($terms as $term) {
        $id = (int) $term['semester_ID'];
        if (!isset($semesterRecords[$id])) {
            $semesterRecords[$id] = [
                'id' => $id,
                'name' => $term['semester_Name'],
                'courses' => [],
            ];
        }
    }

    // Registration status is semester-specific and comes only from active
    // Enrollment rows, including records with or without published grades.
    $semesterEnrollmentStatuses = [];
    foreach ($semesterRecords as $semesterKey => $semesterRecord) {
        $semesterEnrollmentStatuses[(int) $semesterKey] = student_semester_enrollment_status(
            $pdo,
            (int) $selectedStudent['user_ID'],
            (int) $semesterKey
        );
    }

    // Put Fall 2026 first, Spring 2027 second, then other recorded terms.
    uasort($semesterRecords, static function ($a, $b) {
        $order = ['Fall 2026' => 0, 'Spring 2027' => 1];
        $aa = $order[$a['name']] ?? 2;
        $bb = $order[$b['name']] ?? 2;
        return ($aa <=> $bb) ?: ($a['id'] <=> $b['id']);
    });
}

$cumulativeGpa = $cumulativeGpaCredits > 0
    ? number_format($cumulativePoints / $cumulativeGpaCredits, 2)
    : 'N/A';

$majorNames = [];
$minorName = 'Not declared';
$primaryMajorName = 'Not applicable';
$degreeProgramName = 'Not separately configured';
$adminAdvisorName = 'Not assigned';
$adminAcademicProgramSources = null;
$adminAdvisorDiagnostic = null;

if ($selectedStudent) {
	$studentAcademicProgram = resolve_student_academic_program($pdo, (int) $selectedStudent['user_ID']);
	$primaryMajorName = (string) $studentAcademicProgram['major_display'];
	$degreeProgramName = (string) $studentAcademicProgram['degree_program_display'];
	$majorNames = $studentAcademicProgram['additional_major_names'];
	$minorName = $studentAcademicProgram['minor_names']
		? implode(', ', $studentAcademicProgram['minor_names'])
		: 'Not declared';
	$advisorRow = one(
		$pdo,
		"SELECT a.faculty_ID, a.date_Of_Appnt, f.faculty_Type,
		        CONCAT_WS(' ', u.first_Name, u.last_Name) AS advisor_Name
		 FROM Advisor a JOIN User u ON u.user_ID=a.faculty_ID
		 JOIN Faculty f ON f.faculty_ID=a.faculty_ID
		 WHERE a.student_ID=? ORDER BY a.date_Of_Appnt DESC, a.faculty_ID LIMIT 1",
		[(int) $selectedStudent['user_ID']]
	);
	$adminAdvisorName = trim((string) ($advisorRow['advisor_Name'] ?? '')) ?: 'Not assigned';
	if ($advisorRow) {
		$advisorDepartments = all_rows(
			$pdo,
			"SELECT fd.dept_ID, d.dept_Name FROM Faculty_Department fd
			 JOIN Department d ON d.dept_ID=fd.dept_ID WHERE fd.faculty_ID=? ORDER BY d.dept_Name",
			[(int) $advisorRow['faculty_ID']]
		);
		$advisorDepartmentIDs = array_map(static fn(array $department): int => (int) $department['dept_ID'], $advisorDepartments);
		$advisorDepartmentBasis = one(
			$pdo,
			"SELECT CASE WHEN st.student_Type='Graduate' THEN gs.dept_ID ELSE m.dept_ID END AS dept_ID
			 FROM Student st LEFT JOIN Graduate_Student gs ON gs.student_ID=st.student_ID
			 LEFT JOIN Major m ON m.major_ID=st.major_ID WHERE st.student_ID=?",
			[(int) $selectedStudent['user_ID']]
		);
		$basisDepartmentID = isset($advisorDepartmentBasis['dept_ID']) ? (int) $advisorDepartmentBasis['dept_ID'] : 0;
		$adminAdvisorDiagnostic = [
			'faculty_Type' => (string) $advisorRow['faculty_Type'],
			'departments' => array_values(array_map(static fn(array $department): string => (string) $department['dept_Name'], $advisorDepartments)),
			'matches_student_department' => $basisDepartmentID > 0 && in_array($basisDepartmentID, $advisorDepartmentIDs, true),
			'student_department_ID' => $basisDepartmentID,
		];
	}
	$adminAcademicProgramSources = one(
		$pdo,
		"SELECT st.student_Type, st.major_ID AS stored_major_ID,
	        m.major_Name AS stored_major_Name, gs.Program AS graduate_Program,
	        CASE WHEN st.student_Type='Undergraduate' AND us.student_ID IS NULL THEN 1 ELSE 0 END AS missing_undergraduate_subtype,
	        us.dept_ID AS undergraduate_dept_ID,
	        us.undergraduate_student_Type AS undergraduate_subtype_type
		 FROM Student st
		 LEFT JOIN Major m ON m.major_ID=st.major_ID
		 LEFT JOIN Graduate_Student gs ON gs.student_ID=st.student_ID
		 LEFT JOIN Undergraduate us ON us.student_ID=st.student_ID
		 WHERE st.student_ID=?",
		[(int) $selectedStudent['user_ID']]
	);
}

$adminDegreeAuditHolds = [];

if ($selectedStudent) {
    $stmt = $pdo->prepare(
        "SELECT sh.hold_ID, h.hold_Type, sh.hold_Date, NULL AS hold_Reason
         FROM student_hold sh
         INNER JOIN hold h ON h.hold_ID = sh.hold_ID
         WHERE sh.student_ID = ?
         ORDER BY sh.hold_Date DESC, sh.hold_ID"
    );
    $stmt->execute([(int)$selectedStudent['user_ID']]);
    $adminDegreeAuditHolds = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

page_start('Degree Audit', 'Admin', 'degree-audit.php');
require __DIR__ . '/partials/degree_audit_admin_view.php';
page_end();
