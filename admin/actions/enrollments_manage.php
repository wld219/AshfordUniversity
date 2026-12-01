<?php
declare(strict_types=1);

require_once '../../config/database.php';
require_once '../../includes/functions.php';
require_once '../../includes/helpers.php';
require_once '../../includes/admin_security.php';
require_role(['Admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	http_response_code(405);
	exit('Method not allowed.');
}

csrf_verify();
ashford_admin_require_level($pdo, 1);

$action = trim((string)($_POST['action'] ?? ''));
$studentID = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT);
$crn = filter_var($_POST['crn'] ?? null, FILTER_VALIDATE_INT);
$semesterID = filter_var($_POST['semester_id'] ?? null, FILTER_VALIDATE_INT);
$returnParams = [];
foreach (['semester' => 'return_semester', 'dept' => 'return_department', 'student_search' => 'return_student_search', 'faculty_search' => 'return_faculty_search', 'page' => 'return_page'] as $key => $field) {
	$value = trim((string)($_POST[$field] ?? ''));
	if ($value !== '') $returnParams[$key] = $value;
}
$returnTo = url('admin/enrollments.php') . ($returnParams ? '?' . http_build_query($returnParams) : '');
$finish = static function (string $type, string $message) use ($returnTo): never {
	$_SESSION['flash'] = ['type' => $type, 'message' => $message];
	header('Location: ' . $returnTo, true, 303);
	exit;
};

if (!in_array($action, ['add', 'remove'], true) || $studentID === false || $studentID <= 0
	|| $crn === false || $crn <= 0 || $semesterID === false || $semesterID <= 0) {
	$finish('error', 'Select a valid student, course section, and semester.');
}

try {
	$pdo->beginTransaction();
	$section = one(
		$pdo,
		'SELECT CRN, semester_ID, course_ID, is_Cancelled FROM Course_Section WHERE CRN = ? AND semester_ID = ? FOR UPDATE',
		[(int)$crn, (int)$semesterID]
	);
	$term = one(
		$pdo,
		"SELECT semester_ID, semester_Name FROM Semester WHERE semester_ID = ? AND semester_Name IN ('Fall 2026','Spring 2027')",
		[(int)$semesterID]
	);
	$student = one(
		$pdo,
		"SELECT st.student_ID FROM Student st JOIN User u ON u.user_ID=st.student_ID AND u.user_Type='Student' AND u.is_active=1 WHERE st.student_ID = ? FOR UPDATE",
		[(int)$studentID]
	);
	if (!$section || !$term || !$student || (int)$section['is_Cancelled'] !== 0) {
		throw new DomainException('The active student or course section could not be found for the selected semester.');
	}

	if ($action === 'add') {
		[$eligible, $eligibilityMessage] = registration_check($pdo, (int)$studentID, (int)$crn, false);
		if (!$eligible) throw new DomainException($eligibilityMessage);

		$room = one(
			$pdo,
			'SELECT COALESCE(l.avail_Seats,b.no_Of_Workstations,0) AS room_capacity FROM Course_Section cs LEFT JOIN Lecture l ON l.lecture_ID=cs.lecture_ID LEFT JOIN Lab b ON b.lab_ID=cs.lab_ID WHERE cs.CRN=? AND cs.semester_ID=?',
			[(int)$crn, (int)$semesterID]
		);
		$capacity = min(10, max(0, (int)($room['room_capacity'] ?? 0)));
		$enrolled = (int)(one($pdo, 'SELECT COUNT(*) AS total FROM Enrollment WHERE CRN=? AND semester_ID=?', [(int)$crn, (int)$semesterID])['total'] ?? 0);
		if ($capacity <= 0 || $enrolled >= $capacity) throw new DomainException('This course section is full.');

		// Recheck after both the section and student rows are locked so concurrent
		// admin and student registration requests share the same eligibility rules.
		[$eligible, $eligibilityMessage] = registration_check($pdo, (int)$studentID, (int)$crn, false);
		if (!$eligible) throw new DomainException($eligibilityMessage);
		$pdo->prepare('INSERT INTO Enrollment (student_ID, CRN, semester_ID) VALUES (?, ?, ?)')
			->execute([(int)$studentID, (int)$crn, (int)$semesterID]);
		$pdo->prepare('UPDATE Course_Section SET available_Seats=? WHERE CRN=? AND semester_ID=?')
			->execute([max(0, $capacity - $enrolled - 1), (int)$crn, (int)$semesterID]);
		audit_log($pdo, 'Create', 'Enrollment', (string)$crn, 'Admin enrollment added for student ' . (string)$studentID);
		$pdo->commit();
		$finish('success', 'Student enrollment added successfully.');
	}

	$enrollment = one(
		$pdo,
		'SELECT Grade, midterm_Grade, midterm_Submitted_At FROM Enrollment WHERE student_ID=? AND CRN=? AND semester_ID=? FOR UPDATE',
		[(int)$studentID, (int)$crn, (int)$semesterID]
	);
	if (!$enrollment) throw new DomainException('This student is not enrolled in the selected course section.');
	if (trim((string)($enrollment['Grade'] ?? '')) !== '' || trim((string)($enrollment['midterm_Grade'] ?? '')) !== '' || $enrollment['midterm_Submitted_At'] !== null) {
		throw new DomainException('A recorded grade protects this enrollment from removal.');
	}
	$protected = one($pdo, 'SELECT 1 FROM Attendance WHERE student_ID=? AND CRN=? LIMIT 1', [(int)$studentID, (int)$crn])
		?? one($pdo, 'SELECT 1 FROM Student_History WHERE student_ID=? AND CRN=? LIMIT 1', [(int)$studentID, (int)$crn])
		?? one($pdo, 'SELECT 1 FROM Midterm_Grade WHERE student_ID=? AND CRN=? LIMIT 1', [(int)$studentID, (int)$crn])
		?? one($pdo, 'SELECT 1 FROM Final_Grade WHERE student_ID=? AND CRN=? LIMIT 1', [(int)$studentID, (int)$crn])
		?? one($pdo, 'SELECT 1 FROM Overall_Grade WHERE student_ID=? AND CRN=? LIMIT 1', [(int)$studentID, (int)$crn])
		?? one($pdo, 'SELECT 1 FROM Grade_Exception WHERE student_ID=? AND CRN=? LIMIT 1', [(int)$studentID, (int)$crn])
		?? one($pdo, 'SELECT 1 FROM Final_Grade_Correction_Request WHERE student_ID=? AND CRN=? LIMIT 1', [(int)$studentID, (int)$crn]);
	if ($protected) throw new DomainException('Attendance or academic history protects this enrollment from removal.');

	$delete = $pdo->prepare('DELETE FROM Enrollment WHERE student_ID=? AND CRN=? AND semester_ID=?');
	$delete->execute([(int)$studentID, (int)$crn, (int)$semesterID]);
	if ($delete->rowCount() !== 1) throw new RuntimeException('The enrollment could not be removed.');
	$room = one(
		$pdo,
		'SELECT COALESCE(l.avail_Seats,b.no_Of_Workstations,0) AS room_capacity FROM Course_Section cs LEFT JOIN Lecture l ON l.lecture_ID=cs.lecture_ID LEFT JOIN Lab b ON b.lab_ID=cs.lab_ID WHERE cs.CRN=? AND cs.semester_ID=?',
		[(int)$crn, (int)$semesterID]
	);
	$remainingEnrolled = (int)(one($pdo, 'SELECT COUNT(*) AS total FROM Enrollment WHERE CRN=? AND semester_ID=?', [(int)$crn, (int)$semesterID])['total'] ?? 0);
	$remainingSeats = max(0, min(10, (int)($room['room_capacity'] ?? 0)) - $remainingEnrolled);
	$pdo->prepare('UPDATE Course_Section SET available_Seats=? WHERE CRN=? AND semester_ID=?')
		->execute([$remainingSeats, (int)$crn, (int)$semesterID]);
	audit_log($pdo, 'Delete', 'Enrollment', (string)$crn, 'Admin enrollment removed for student ' . (string)$studentID);
	$pdo->commit();
	$finish('success', 'Student enrollment removed successfully.');
} catch (Throwable $exception) {
	if ($pdo->inTransaction()) $pdo->rollBack();
	if (!$exception instanceof DomainException) error_log('Admin enrollment change failed: ' . $exception->getMessage());
	$finish('error', $exception instanceof DomainException ? $exception->getMessage() : 'The enrollment change could not be completed.');
}
