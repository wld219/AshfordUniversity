<?php

declare(strict_types=1);

// All queries in this file are scoped to the authenticated Student session ID.
$studentAuditProfile = one(
	$pdo,
	"SELECT u.user_ID, u.first_Name, u.middle_Name, u.last_Name,
			st.student_Type, st.student_Year, st.major_ID, m.major_Name,
			gs.Program AS graduate_Program
	 FROM Student st
	 JOIN User u ON u.user_ID = st.student_ID AND u.user_Type = 'Student'
	 LEFT JOIN Major m ON m.major_ID = st.major_ID
	 LEFT JOIN Graduate_Student gs ON gs.student_ID = st.student_ID
	 WHERE st.student_ID = ?",
	[$studentID]
);

$studentAuditFullName = trim(implode(' ', array_filter([
	(string) ($studentAuditProfile['first_Name'] ?? ''),
	(string) ($studentAuditProfile['middle_Name'] ?? ''),
	(string) ($studentAuditProfile['last_Name'] ?? ''),
], static fn(string $part): bool => $part !== '')));

$studentAcademicProgram = resolve_student_academic_program($pdo, $studentID);
$studentAuditPrimaryMajorID = $studentAcademicProgram['primary_major_ID'];
$studentAuditProfile['major_ID'] = $studentAuditPrimaryMajorID;
$studentAuditProfile['major_Name'] = $studentAcademicProgram['major_display'];
$studentAuditDegreeProgram = (string) $studentAcademicProgram['degree_program_display'];
$studentAuditDeclaredMajors = $studentAcademicProgram['additional_major_names'];
$studentAuditDeclaredMinors = $studentAcademicProgram['minor_names'];
$studentAuditAdvisor = one(
	$pdo,
	"SELECT CONCAT_WS(' ', u.first_Name, u.last_Name) AS advisor_Name
	 FROM Advisor a JOIN User u ON u.user_ID = a.faculty_ID
	 WHERE a.student_ID = ?
	 ORDER BY a.date_Of_Appnt DESC, a.faculty_ID
	 LIMIT 1",
	[$studentID]
);
$studentAuditAdvisorName = trim((string) ($studentAuditAdvisor['advisor_Name'] ?? '')) ?: 'Not assigned';

$studentAuditSemesters = student_portal_semesters($pdo);
$studentAuditRequestedSemesterID = filter_input(INPUT_GET, 'semester', FILTER_VALIDATE_INT);
if ($studentAuditRequestedSemesterID === null && isset($_GET['semester']) && is_scalar($_GET['semester'])) {
	$studentAuditRequestedSemesterID = filter_var($_GET['semester'], FILTER_VALIDATE_INT);
}
$studentAuditSemesterID = student_portal_selected_semester_id(
	$studentAuditSemesters,
	is_int($studentAuditRequestedSemesterID) ? $studentAuditRequestedSemesterID : null
);
$studentAuditSemesterName = '';
foreach ($studentAuditSemesters as $term) {
	if ((int)$term['semester_ID'] === (int)$studentAuditSemesterID) {
		$studentAuditSemesterName = (string)$term['semester_Name'];
		break;
	}
}
$studentAuditRegisteredCourses = $studentAuditSemesterID !== null
	? student_semester_registered_courses($pdo, $studentID, $studentAuditSemesterID)
	: [];
$studentAuditSemesterStatus = $studentAuditSemesterID !== null
	? student_semester_enrollment_status($pdo, $studentID, $studentAuditSemesterID)
	: null;
$studentAuditCurrentCourseStatuses = [];
$studentAuditCurrentCourseStatusByCourse = [];
if ($studentAuditSemesterID !== null) {
	$currentEnrollmentRows = all_rows(
		$pdo,
		"SELECT e.CRN, og.overall_Grade AS official_Grade,
				c.course_ID, sem.semester_Name
		 FROM Enrollment e
		 JOIN Course_Section cs
			ON cs.CRN = e.CRN
			AND cs.semester_ID = e.semester_ID
			AND cs.is_Cancelled = 0
		 JOIN Course c ON c.course_ID = cs.course_ID
		 JOIN Semester sem ON sem.semester_ID = e.semester_ID
		 LEFT JOIN Overall_Grade og
			ON og.student_ID = e.student_ID AND og.CRN = e.CRN AND og.is_Published = 1
		 WHERE e.student_ID = ? AND e.semester_ID = ?
		 ORDER BY c.course_ID, e.CRN",
		[$studentID, $studentAuditSemesterID]
	);
	$currentRowsByCRN = [];
	foreach ($currentEnrollmentRows as $row) {
		$currentRowsByCRN[(int) $row['CRN']] = $row;
	}
	foreach ($studentAuditRegisteredCourses as $registeredCourse) {
		$crn = (int) $registeredCourse['CRN'];
		$currentRow = $currentRowsByCRN[$crn] ?? null;
		if ($currentRow === null) continue;
		$officialGrade = trim((string) ($currentRow['official_Grade'] ?? ''));
		// The selected current/upcoming semester displays only a published
		// Overall_Grade. Draft component grades and legacy Enrollment values
		// are not official grades for this view.
		$grade = $officialGrade !== '' ? $officialGrade : null;
		$gradeIsOfficial = $officialGrade !== '';
		$status = student_course_status(
			$grade,
			(string) $currentRow['semester_Name'],
			!$gradeIsOfficial
		);
		$registeredCourse['Grade'] = $grade;
		$registeredCourse['grade_is_official'] = $gradeIsOfficial;
		$registeredCourse['status'] = $status;
		$studentAuditCurrentCourseStatuses[] = $registeredCourse;
		$studentAuditCurrentCourseStatusByCourse[(string) $registeredCourse['course_ID']][] = [
			'status' => $status,
			'grade' => trim((string) ($grade ?? '')),
			'term' => (string) $currentRow['semester_Name'],
		];
	}
}

// Student_History is the sole completed-course source. Keep the existing
// best-grade behavior and preserve history rows regardless of section status.
$studentAuditHistory = $studentAuditProfile
	? student_official_grade_records($pdo, $studentID)
	: [];

$studentAuditBestGrades = [];
$studentAuditLatestOutcomes = [];
foreach ($studentAuditHistory as $historyRow) {
	$courseID = (string) $historyRow['course_ID'];
	$grade = trim((string) $historyRow['Grade']);
	$points = grade_points($grade);
	if (!isset($studentAuditLatestOutcomes[$courseID])) {
		$studentAuditLatestOutcomes[$courseID] = [
			'status' => student_course_status($grade, (string) $historyRow['semester_Name'], false),
			'grade' => $grade,
			'term' => (string) $historyRow['semester_Name'],
			'semester_Start' => (string) ($historyRow['semester_Start'] ?? ''),
		];
	}

	if (
		$points !== null
		&& (
			!isset($studentAuditBestGrades[$courseID])
			|| $points > $studentAuditBestGrades[$courseID]['points']
		)
	) {
		$studentAuditBestGrades[$courseID] = [
			'grade' => (string) $historyRow['Grade'],
			'points' => $points,
			'term' => (string) $historyRow['semester_Name'],
		];
	}
}

$studentAuditEarnedCourses = [];
$studentAuditGpaPoints = 0.0;
$studentAuditGpaCredits = 0;
foreach ($studentAuditHistory as $historyRow) {
	$points = grade_points((string) $historyRow['Grade']);
	$credits = (int) $historyRow['course_Credits'];
	if ($points === null) continue;
	$studentAuditGpaPoints += $points * $credits;
	$studentAuditGpaCredits += $credits;
	$courseID = (string) $historyRow['course_ID'];
	if ($points >= 1.0 && !isset($studentAuditEarnedCourses[$courseID])) {
		$studentAuditEarnedCourses[$courseID] = $credits;
	}
}
$studentAuditEarnedCredits = student_earned_credits_from_records($studentAuditHistory);
$studentAuditGpa = $studentAuditGpaCredits > 0
	? round($studentAuditGpaPoints / $studentAuditGpaCredits, 2)
	: null;
$studentAuditAcademicStanding = $studentAuditGpa === null
	? 'N/A'
	: ($studentAuditGpa >= 3.5 ? 'Dean\'s List' : ($studentAuditGpa >= 2.0 ? 'Good Standing' : 'Academic Probation'));

$evaluateStudentAuditRequirements = static function (array $requirements) use (
	$studentAuditBestGrades,
	$studentAuditLatestOutcomes,
	$studentAuditCurrentCourseStatusByCourse,
	$studentAuditSemesterName
): array {
	$completed = 0;
	$rows = [];

	foreach ($requirements as $requirement) {
		$courseID = (string) $requirement['course_ID'];
		$earned = $studentAuditBestGrades[$courseID] ?? null;
		$met = $earned !== null
			&& grade_meets($earned['grade'], (string) $requirement['min_Grade_Req']);
		$latestOutcome = $studentAuditLatestOutcomes[$courseID] ?? null;
		$currentOutcomes = $studentAuditCurrentCourseStatusByCourse[$courseID] ?? [];
		$currentOutcome = null;
		foreach (['In Progress', 'Completed', 'Failed', 'Withdrawn', 'Registered'] as $preferredStatus) {
			foreach ($currentOutcomes as $outcome) {
				if ($outcome['status'] === $preferredStatus) {
					$currentOutcome = $outcome;
					break 2;
				}
			}
		}
		$hasPassingAttempt = $earned !== null && $earned['points'] >= 1.0;
		if ($met || ($hasPassingAttempt && $currentOutcome === null)) {
			$status = 'Completed';
		} elseif ($currentOutcome !== null) {
			$status = (string) $currentOutcome['status'];
		} else {
			$status = (string) ($latestOutcome['status'] ?? 'Not Started');
			if (!in_array($status, ['Failed', 'Withdrawn', 'Completed', 'In Progress'], true)) {
				$status = 'Not Started';
			}
		}
		$inProgress = $status === 'In Progress';
		if ($met || ($status === 'Completed' && $currentOutcome === null)) {
			$displayGrade = $earned['grade'] ?? $latestOutcome['grade'] ?? null;
			$displayTerm = $earned['term'] ?? $latestOutcome['term'] ?? '—';
		} else {
			$displayGrade = $currentOutcome['grade'] ?? $latestOutcome['grade'] ?? $earned['grade'] ?? null;
			$displayTerm = $currentOutcome['term'] ?? $latestOutcome['term'] ?? $earned['term'] ?? '—';
		}
		$minimumNotMet = $status === 'Completed'
			&& $displayGrade !== null
			&& !grade_meets((string) $displayGrade, (string) $requirement['min_Grade_Req']);

		if ($met) {
			$completed++;
		}

		$rows[] = [
			'course_ID' => $courseID,
			'course_Name' => (string) $requirement['course_Name'],
			'course_Credits' => (int) $requirement['course_Credits'],
			'min_Grade_Req' => (string) $requirement['min_Grade_Req'],
			'grade' => $displayGrade,
			'term' => $displayTerm,
			'earned_credits' => $met ? (int) $requirement['course_Credits'] : 0,
			'met' => $met,
			'in_progress' => $inProgress,
			'failed' => $status === 'Failed',
			'withdrawn' => $status === 'Withdrawn',
			'minimum_not_met' => $minimumNotMet,
			'status' => $status,
		];
	}

	return [
		'rows' => $rows,
		'completed' => $completed,
		'total' => count($requirements),
	];
};

$studentAuditPrograms = [];
$studentAuditDeclaredMinors = $studentAcademicProgram['minor_names'];
$studentAuditDeclaredMajors = $studentAcademicProgram['additional_major_names'];
$studentAuditGraduateMessage = null;

if (($studentAuditProfile['student_Type'] ?? null) === 'Undergraduate') {
	foreach ($studentAcademicProgram['audit_major_rows'] as $major) {
		$requirements = all_rows(
			$pdo,
			"SELECT mr.course_ID, mr.min_Grade_Req, c.course_Name, c.course_Credits
			 FROM Major_Requirement mr
			 JOIN Course c ON c.course_ID = mr.course_ID
			 WHERE mr.major_ID = ?
			 ORDER BY mr.course_ID",
			[(int) $major['major_ID']]
		);

		$studentAuditPrograms[] = [
			'type' => 'Major',
			'name' => (string) $major['major_Name'],
			'primary' => (bool) $major['primary'],
		] + $evaluateStudentAuditRequirements($requirements);
	}

	foreach ($studentAcademicProgram['minor_rows'] as $minor) {
		$minorID = (int) $minor['minor_ID'];
		$requirements = all_rows(
			$pdo,
			"SELECT mr.course_ID, mr.min_Grade_Req, c.course_Name, c.course_Credits
			 FROM Minor_Requirement mr
			 JOIN Course c ON c.course_ID = mr.course_ID
			 WHERE mr.minor_ID = ?
			 ORDER BY mr.course_ID",
			[$minorID]
		);

		$studentAuditPrograms[] = [
			'type' => 'Minor',
			'name' => (string) $minor['minor_Name'],
			'primary' => false,
		] + $evaluateStudentAuditRequirements($requirements);
	}
} elseif (($studentAuditProfile['student_Type'] ?? null) === 'Graduate') {
	$studentAuditGraduateMessage = 'Graduate degree requirements not yet configured.';
}
