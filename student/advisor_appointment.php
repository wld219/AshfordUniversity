<?php
declare(strict_types=1);

require_once '../config/database.php';
require_once '../includes/layout.php';
require_once '../includes/functions.php';
require_once '../includes/helpers.php';
require_once '../includes/advising_appointment_helpers.php';

require_role(['Student']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	header('Location: ' . url('student/advisor.php'));
	exit;
}

csrf_verify();
$studentID = (int) $_SESSION['user_id'];
$requestedAdvisorID = filter_var($_POST['advisor_ID'] ?? null, FILTER_VALIDATE_INT);
$date = trim((string) ($_POST['appointment_date'] ?? ''));
$time = trim((string) ($_POST['appointment_time'] ?? ''));
$reason = trim((string) ($_POST['reason'] ?? ''));
$comments = trim((string) ($_POST['comments'] ?? ''));
$allowedReasons = ['General Advising', 'Degree Planning', 'Course Selection', 'Academic Progress', 'Other'];
$storedReason = $reason . ($comments !== '' ? "\nComments: " . $comments : '');
$slot = advising_parse_slot($date, $time);

try {
	if ($requestedAdvisorID === false || !in_array($reason, $allowedReasons, true)
		|| mb_strlen($comments) > 250 || mb_strlen($storedReason) > 500
		|| !$slot || $slot <= new DateTimeImmutable('now')) {
		throw new RuntimeException('Choose an eligible advisor, a valid future time, and a reason. Comments must be 250 characters or fewer.');
	}
	$semesterID = advising_resolve_semester_for_date($pdo, $slot);
	if ($semesterID === null) {
		throw new RuntimeException('This appointment date cannot be reliably mapped to a semester. Booking is unavailable until the semester date boundaries are published.');
	}

	$ownTransaction = !$pdo->inTransaction();
	if ($ownTransaction) {
		$pdo->beginTransaction();
	}
	try {
		$advisor = one(
			$pdo,
			'SELECT faculty_ID FROM Advisor WHERE student_ID = ? AND faculty_ID = ? LIMIT 1',
			[$studentID, (int) $requestedAdvisorID]
		);
		if (!$advisor) {
			throw new RuntimeException('The selected advisor is not assigned to your account.');
		}
		$facultyID = (int) $advisor['faculty_ID'];
		$facultyLock = $pdo->prepare('SELECT faculty_ID FROM Faculty WHERE faculty_ID = ? FOR UPDATE');
		$facultyLock->execute([$facultyID]);
		if (!$facultyLock->fetchColumn()) {
			throw new RuntimeException('Your assigned advisor is unavailable.');
		}
		$studentLock = $pdo->prepare('SELECT student_ID FROM Student WHERE student_ID = ? FOR UPDATE');
		$studentLock->execute([$studentID]);
		if (!$studentLock->fetchColumn()) {
			throw new RuntimeException('Student account was not found.');
		}

		if (!advising_slot_matches_active_window($pdo, $facultyID, $semesterID, $slot)) {
			throw new RuntimeException('Choose one of the 30-minute times in your advisor’s current availability.');
		}
		$day = one($pdo, 'SELECT day_ID FROM Day WHERE day_Of_Week = ? LIMIT 1', [$slot->format('l')]);
		if (!$day || advising_teaching_conflict(
			$pdo,
			$facultyID,
			$semesterID,
			(int) $day['day_ID'],
			$slot->format('H:i:s'),
			$slot->modify('+' . advising_appointment_duration_minutes() . ' minutes')->format('H:i:s')
		)) {
			throw new RuntimeException('This time conflicts with the advisor’s teaching schedule. Choose another available time.');
		}
		$activeRequest = one(
			$pdo,
			"SELECT appointment_ID FROM Advising_Appointment WHERE student_ID = ? AND status IN ('Pending','Scheduled') LIMIT 1 FOR UPDATE",
			[$studentID]
		);
		if ($activeRequest) {
			throw new RuntimeException('You already have a pending or scheduled advising appointment.');
		}
		if (advising_slot_has_conflict($pdo, $facultyID, $studentID, $slot)) {
			throw new RuntimeException('The requested time overlaps an existing appointment. Please choose another time.');
		}

		$insert = $pdo->prepare(
			"INSERT INTO Advising_Appointment (student_ID, faculty_ID, requested_DateTime, status, student_Reason)
			 VALUES (?, ?, ?, 'Pending', ?)"
		);
		$insert->execute([$studentID, $facultyID, $slot->format('Y-m-d H:i:s'), $storedReason]);
		audit_log($pdo, 'Create', 'Advising_Appointment', (string) $pdo->lastInsertId(), 'Student requested a 30-minute advising appointment.');
		if ($ownTransaction) {
			$pdo->commit();
		}
		$_SESSION['flash'] = ['type' => 'success', 'message' => 'Appointment request submitted to your advisor.'];
	} catch (Throwable $exception) {
		if ($ownTransaction && $pdo->inTransaction()) {
			$pdo->rollBack();
		}
		throw $exception;
	}
} catch (Throwable $exception) {
	error_log('Student advising appointment request rejected: ' . $exception->getMessage());
	$_SESSION['flash'] = [
		'type' => 'error',
		'message' => $exception instanceof RuntimeException ? $exception->getMessage() : 'Unable to submit your appointment request.',
	];
}

header('Location: ' . url('student/advisor.php'));
exit;
