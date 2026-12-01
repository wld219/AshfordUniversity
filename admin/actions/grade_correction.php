<?php

declare(strict_types=1);

require_once '../../config/database.php';
require_once '../../includes/functions.php';
require_once '../../includes/helpers.php';
require_once '../../includes/admin_security.php';

require_role(['Admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	http_response_code(405);
	header('Allow: POST');
	exit('Method not allowed.');
}

csrf_verify();
ashford_admin_require_level($pdo, 1);

$adminID = (int)($_SESSION['user_id'] ?? 0);
$studentID = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT);
$crn = filter_var($_POST['crn'] ?? null, FILTER_VALIDATE_INT);
$semesterID = filter_var($_POST['semester_id'] ?? null, FILTER_VALIDATE_INT);
$stage = trim((string)($_POST['grade_stage'] ?? ''));
$gradeValue = trim((string)($_POST['grade_value'] ?? ''));
$reason = trim((string)($_POST['reason'] ?? ''));
$returnParams = [];
if ($semesterID !== false && $semesterID > 0) $returnParams['semester'] = (int)$semesterID;
if ($studentID !== false && $studentID > 0) $returnParams['student_search'] = (string)(int)$studentID;
foreach (['student_search', 'faculty_search'] as $field) {
	$value = trim(substr((string) ($_POST[$field] ?? ''), 0, 100));
	if ($value !== '') $returnParams[$field] = $value;
}
$returnTo = url('admin/enrollments.php') . ($returnParams ? '?' . http_build_query($returnParams) : '');

$finish = static function (string $type, string $message) use ($returnTo): never {
	redirect_with_flash($returnTo, $type, $message);
};

if ($studentID === false || $studentID <= 0 || $crn === false || $crn <= 0
	|| $semesterID === false || $semesterID <= 0 || !in_array($stage, ['midterm', 'final'], true)) {
	$finish('error', 'Select a valid student, course section, and grade component.');
}
if ($reason === '' || mb_strlen($reason) > 500) {
	$finish('error', 'Enter a correction reason of 1 to 500 characters.');
}
$removeGrade = $gradeValue === '__REMOVE__';
if (!$removeGrade && !array_key_exists(strtoupper($gradeValue), grade_point_scale())) {
	$finish('error', 'Choose a grade from the existing grading scale or select Remove grade.');
}
$gradeValue = $removeGrade ? '' : strtoupper($gradeValue);

$stageTable = $stage === 'midterm' ? 'Midterm_Grade' : 'Final_Grade';
$stageColumn = $stage === 'midterm' ? 'midterm_Grade' : 'final_Grade';
$legacyColumn = $stage === 'midterm' ? 'midterm_Grade' : 'Grade';
$stageLabel = $stage === 'midterm' ? 'Midterm' : 'Final';

try {
	$pdo->beginTransaction();
	$enrollment = one(
		$pdo,
		"SELECT e.student_ID, e.CRN, e.semester_ID, e.Grade, e.midterm_Grade,
		        cs.course_ID, cs.section_No, c.course_Name, s.semester_Name,
		        u.first_Name, u.last_Name
		 FROM Enrollment e
		 JOIN Course_Section cs ON cs.CRN=e.CRN AND cs.semester_ID=e.semester_ID
		 JOIN Course c ON c.course_ID=cs.course_ID
		 JOIN Semester s ON s.semester_ID=e.semester_ID
		 JOIN Student st ON st.student_ID=e.student_ID
		 JOIN User u ON u.user_ID=st.student_ID AND u.user_Type='Student'
		 WHERE e.student_ID=? AND e.CRN=? AND e.semester_ID=?
		 FOR UPDATE",
		[(int)$studentID, (int)$crn, (int)$semesterID]
	);
	if (!$enrollment) {
		throw new DomainException('The student enrollment and course section do not match.');
	}
	[$correctionOpen, $correctionMessage] = grade_correction_deadline_status($pdo, (int) $crn);
	if (!$correctionOpen) throw new DomainException($correctionMessage);
	$priorOverall = one(
		$pdo,
		'SELECT overall_Grade, is_Published FROM Overall_Grade WHERE student_ID=? AND CRN=? FOR UPDATE',
		[(int)$studentID, (int)$crn]
	);
	$priorOfficialOverall = $priorOverall && (int)$priorOverall['is_Published'] === 1
		? (trim((string)($priorOverall['overall_Grade'] ?? '')) ?: 'blank')
		: 'not published';

	$stageRecord = one(
		$pdo,
		"SELECT {$stageColumn} AS current_grade, is_Published
		 FROM {$stageTable}
		 WHERE student_ID=? AND CRN=?
		 FOR UPDATE",
		[(int)$studentID, (int)$crn]
	);
	if (!$stageRecord) {
		throw new DomainException("No {$stageLabel} grade record exists to correct.");
	}

	$history = one(
		$pdo,
		'SELECT 1 FROM Student_History WHERE student_ID=? AND CRN=? AND semester_ID=? LIMIT 1 FOR UPDATE',
		[(int)$studentID, (int)$crn, (int)$semesterID]
	);
	if (trim((string)($enrollment[$legacyColumn] ?? '')) !== '' || $history) {
		throw new DomainException('This enrollment is linked to a legacy grade or Student History record. It is protected from component correction to prevent an older grade from reappearing.');
	}

	$oldGrade = trim((string)($stageRecord['current_grade'] ?? ''));
	$wasPublished = (int)$stageRecord['is_Published'] === 1;
	if (($removeGrade && $oldGrade === '' && !$wasPublished)
		|| (!$removeGrade && strtoupper($oldGrade) === $gradeValue)) {
		throw new DomainException('The selected correction would not change this grade record.');
	}

	$newPublished = $removeGrade ? 0 : (int)$stageRecord['is_Published'];
	$pdo->prepare(
		"UPDATE {$stageTable}
		 SET {$stageColumn}=?, is_Published=?, updated_At=CURRENT_TIMESTAMP
		 WHERE student_ID=? AND CRN=?"
	)->execute([$removeGrade ? null : $gradeValue, $newPublished, (int)$studentID, (int)$crn]);

	$components = one(
		$pdo,
		"SELECT mg.midterm_Grade, mg.is_Published AS midterm_published, mg.graded_By AS midterm_graded_by,
		        fg.final_Grade, fg.is_Published AS final_published, fg.graded_By AS final_graded_by
		 FROM Midterm_Grade mg
		 JOIN Final_Grade fg ON fg.student_ID=mg.student_ID AND fg.CRN=mg.CRN
		 WHERE mg.student_ID=? AND mg.CRN=?
		 FOR UPDATE",
		[(int)$studentID, (int)$crn]
	);
	$officialOverall = null;
	if ($components
		&& (int)$components['midterm_published'] === 1
		&& (int)$components['final_published'] === 1) {
		$officialOverall = weighted_overall_letter_grade(
			(string)$components['midterm_Grade'],
			(string)$components['final_Grade']
		);
	}

	if ($officialOverall !== null) {
		$pdo->prepare(
			'INSERT INTO Overall_Grade (student_ID, CRN, overall_Grade, is_Published, graded_By)
			 VALUES (?, ?, ?, 1, ?)
			 ON DUPLICATE KEY UPDATE overall_Grade=VALUES(overall_Grade), is_Published=1, updated_At=CURRENT_TIMESTAMP'
		)->execute([
			(int)$studentID,
			(int)$crn,
			$officialOverall,
			$components['final_graded_by'] ?: ($components['midterm_graded_by'] ?: null),
		]);
	} else {
		$pdo->prepare(
			'UPDATE Overall_Grade SET overall_Grade=NULL, is_Published=0, updated_At=CURRENT_TIMESTAMP WHERE student_ID=? AND CRN=?'
		)->execute([(int)$studentID, (int)$crn]);
	}

	$changeDescription = $removeGrade
		? ('removed ' . ($oldGrade !== '' ? $oldGrade : 'blank'))
		: ('changed from ' . ($oldGrade !== '' ? $oldGrade : 'blank') . ' to ' . $gradeValue);
	$details = sprintf(
		'Admin %d corrected %s grade for student %d, CRN %d (%s — %s, %s). Component change: %s. Official Overall: %s → %s. Reason: %s',
		$adminID,
		$stageLabel,
		(int)$studentID,
		(int)$crn,
		(string)$enrollment['course_ID'],
		(string)$enrollment['course_Name'],
		(string)$enrollment['semester_Name'],
		$changeDescription,
		$priorOfficialOverall,
		$officialOverall !== null ? $officialOverall : 'not published; both components must be published',
		$reason
	);
	$audit = $pdo->prepare(
		'INSERT INTO Audit_Log (actor_User_ID, action, entity_Type, entity_ID, details, ip_Address)
		 VALUES (?, ?, ?, ?, ?, ?)'
	);
	$audit->execute([
		$adminID,
		'Correct',
		$stageTable,
		(string)$crn,
		$details,
		(string)($_SERVER['REMOTE_ADDR'] ?? ''),
	]);
	if ($audit->rowCount() !== 1) {
		throw new RuntimeException('The grade correction could not be recorded in the audit log.');
	}

	$pdo->commit();
	$finish('success', $removeGrade
		? "{$stageLabel} grade removed. The official Overall grade was recalculated or withdrawn."
		: "{$stageLabel} grade corrected. The official Overall grade was recalculated when both components were published.");
} catch (Throwable $error) {
	if ($pdo->inTransaction()) $pdo->rollBack();
	if (!$error instanceof DomainException) {
		error_log('Admin grade correction failed: ' . $error->getMessage());
	}
	$finish('error', $error instanceof DomainException
		? $error->getMessage()
		: 'The grade correction was not saved. No academic records were changed.');
}
