<?php
declare(strict_types=1);

require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/helpers.php';

require_role(['Faculty']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	http_response_code(405);
	header('Allow: POST');
	exit('Method not allowed.');
}
csrf_verify();

$facultyID = (int)($_SESSION['user_id'] ?? 0);
$studentID = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT);
$crn = filter_var($_POST['crn'] ?? null, FILTER_VALIDATE_INT);
$semesterID = filter_var($_POST['semester_id'] ?? null, FILTER_VALIDATE_INT);
$stage = trim((string)($_POST['grade_stage'] ?? ''));
$requested = trim((string)($_POST['requested_grade'] ?? ''));
$reason = trim((string)($_POST['reason'] ?? ''));
$returnURL = url('faculty/rosters.php?term=' . max(0, (int)$semesterID) . '&crn=' . max(0, (int)$crn));

$finish = static function (string $type, string $message) use ($returnURL): never {
	redirect_with_flash($returnURL, $type, $message);
};

if ($studentID === false || $studentID <= 0 || $crn === false || $crn <= 0
	|| $semesterID === false || $semesterID <= 0 || !in_array($stage, ['midterm', 'final'], true)) {
	$finish('error', 'Select a valid roster student and grade component.');
}
if ($reason === '' || mb_strlen($reason) > 500) {
	$finish('error', 'Enter a reason of 1 to 500 characters.');
}
$remove = $requested === '__REMOVE__';
$requestedGrade = $remove ? null : strtoupper($requested);
if (!$remove && !array_key_exists((string)$requestedGrade, grade_point_scale())) {
	$finish('error', 'Choose a grade from the existing grading scale or select Remove grade.');
}

$stageConfig = $stage === 'midterm'
	? ['table' => 'Midterm_Grade', 'column' => 'midterm_Grade', 'legacy' => 'midterm_Grade', 'label' => 'Midterm']
	: ['table' => 'Final_Grade', 'column' => 'final_Grade', 'legacy' => 'Grade', 'label' => 'Final'];

try {
	$pdo->beginTransaction();
	$enrollment = one(
		$pdo,
		"SELECT e.student_ID,e.CRN,e.semester_ID,e.Grade,e.midterm_Grade,
		        cs.faculty_ID,cs.is_Cancelled,s.semester_Name
		 FROM Enrollment e
		 JOIN Course_Section cs ON cs.CRN=e.CRN AND cs.semester_ID=e.semester_ID
		 JOIN Semester s ON s.semester_ID=e.semester_ID
		 WHERE e.student_ID=? AND e.CRN=? AND e.semester_ID=? AND cs.faculty_ID=?
		 FOR UPDATE",
		[(int)$studentID, (int)$crn, (int)$semesterID, $facultyID]
	);
	if (!$enrollment || (int)$enrollment['is_Cancelled'] !== 0
		|| !in_array((string)$enrollment['semester_Name'], ['Fall 2026', 'Spring 2027'], true)) {
		throw new DomainException('This student is not enrolled in an active section assigned to you.');
	}
	[$correctionOpen, $correctionMessage] = grade_correction_deadline_status($pdo, (int) $crn);
	if (!$correctionOpen) throw new DomainException($correctionMessage);

	$grade = one(
		$pdo,
		"SELECT {$stageConfig['column']} AS current_grade,is_Published
		 FROM {$stageConfig['table']} WHERE student_ID=? AND CRN=? FOR UPDATE",
		[(int)$studentID, (int)$crn]
	);
	if (!$grade || trim((string)($grade['current_grade'] ?? '')) === '') {
		throw new DomainException("There is no saved {$stageConfig['label']} grade to request correction for.");
	}
	$legacy = trim((string)($enrollment[$stageConfig['legacy']] ?? '')) !== ''
		|| one($pdo, 'SELECT 1 FROM Student_History WHERE student_ID=? AND CRN=? AND semester_ID=? LIMIT 1 FOR UPDATE', [(int)$studentID, (int)$crn, (int)$semesterID]);
	if ($legacy) {
		throw new DomainException('This grade is linked to a protected legacy or academic-history record and cannot be changed through a request.');
	}
	[$windowOpen] = grade_submission_status($pdo, (int)$studentID, (int)$crn);
	if ((int)$grade['is_Published'] !== 1 && $windowOpen) {
		throw new DomainException('This grade can still be corrected as a draft in Course Rosters; a request is only needed for a published or locked grade.');
	}
	$currentGrade = strtoupper(trim((string)$grade['current_grade']));
	if ((!$remove && $requestedGrade === $currentGrade) || ($remove && $currentGrade === '')) {
		throw new DomainException('The requested grade must differ from the current grade.');
	}
	$pending = one(
		$pdo,
		"SELECT request_ID FROM Final_Grade_Correction_Request
		 WHERE student_ID=? AND CRN=? AND status='Pending' LIMIT 1 FOR UPDATE",
		[(int)$studentID, (int)$crn]
	);
	if ($pending) {
		throw new DomainException('A grade correction request is already pending for this enrollment.');
	}

	$pdo->prepare(
		"INSERT INTO Final_Grade_Correction_Request
		 (student_ID,CRN,grade_component,requested_By,original_Grade,requested_action,requested_grade,reason,status)
		 VALUES (?,?,?,?,?,?,?,?, 'Pending')"
	)->execute([
		(int)$studentID,(int)$crn,$stageConfig['label'],$facultyID,$currentGrade,
		$remove ? 'Remove' : 'Change',$requestedGrade,$reason,
	]);
	$requestID = (int)$pdo->lastInsertId();
	$audit = $pdo->prepare(
		"INSERT INTO Audit_Log (actor_User_ID,action,entity_Type,entity_ID,details,ip_Address)
		 VALUES (?,?,?,?,?,?)"
	);
	$audit->execute([
		$facultyID,'Request','Grade_Correction',$requestID,
		sprintf('Faculty %d requested %s grade correction for student %d, CRN %d: %s → %s. Reason: %s',
			$facultyID,$stageConfig['label'],(int)$studentID,(int)$crn,$currentGrade,$remove ? 'Remove' : $requestedGrade,$reason),
		(string)($_SERVER['REMOTE_ADDR'] ?? ''),
	]);
	if ($audit->rowCount() !== 1) throw new RuntimeException('Audit log insert failed.');
	$pdo->commit();
	$finish('success', "{$stageConfig['label']} correction request sent to Admin. The grade has not been changed.");
} catch (Throwable $error) {
	if ($pdo->inTransaction()) $pdo->rollBack();
	if (!$error instanceof DomainException) error_log('Faculty grade correction request failed: ' . $error->getMessage());
	$finish('error', $error instanceof DomainException ? $error->getMessage() : 'The request could not be sent. No grade was changed.');
}
