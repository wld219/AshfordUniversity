<?php
declare(strict_types=1);

require_once '../config/database.php';
require_once '../includes/layout.php';
require_once '../includes/functions.php';
require_once '../includes/helpers.php';
require_once '../includes/advising_appointment_helpers.php';

require_role(['Student']);

$studentID = (int) $_SESSION['user_id'];
$advisors = all_rows(
	$pdo,
	"SELECT a.faculty_ID,
	        CONCAT_WS(' ', u.first_Name, u.middle_Name, u.last_Name) AS advisor_Name,
	        f.faculty_Rank, f.Specialty,
	        GROUP_CONCAT(DISTINCT d.dept_Name ORDER BY d.dept_Name SEPARATOR ', ') AS departments
	 FROM Advisor a
	 JOIN Faculty f ON f.faculty_ID = a.faculty_ID
	 JOIN User u ON u.user_ID = f.faculty_ID AND u.user_Type = 'Faculty'
	 LEFT JOIN Faculty_Department fd ON fd.faculty_ID = f.faculty_ID
	 LEFT JOIN Department d ON d.dept_ID = fd.dept_ID
	 WHERE a.student_ID = ?
	 GROUP BY a.faculty_ID, u.first_Name, u.middle_Name, u.last_Name, f.faculty_Rank, f.Specialty
	 ORDER BY advisor_Name",
	[$studentID]
);
$appointments = all_rows(
	$pdo,
	"SELECT aa.appointment_ID, aa.requested_DateTime, aa.status,
	        aa.student_Reason, aa.advisor_Response,
	        CONCAT_WS(' ', u.first_Name, u.last_Name) AS advisor_Name
	 FROM Advising_Appointment aa
	 JOIN User u ON u.user_ID = aa.faculty_ID
	 WHERE aa.student_ID = ?
	 ORDER BY aa.requested_DateTime DESC, aa.appointment_ID DESC",
	[$studentID]
);

$filter = (string) ($_GET['status'] ?? 'All');
if (!in_array($filter, ['All', 'Upcoming', 'Past', 'Cancelled'], true)) {
	$filter = 'All';
}
$now = new DateTimeImmutable('now');
$filteredAppointments = array_values(array_filter(
	$appointments,
	static function (array $appointment) use ($filter, $now): bool {
		$status = (string) $appointment['status'];
		$requestedAt = new DateTimeImmutable((string) $appointment['requested_DateTime']);
		return match ($filter) {
			'Upcoming' => in_array($status, ['Pending', 'Scheduled'], true) && $requestedAt >= $now,
			'Past' => $requestedAt < $now || in_array($status, ['Completed', 'Denied'], true),
			'Cancelled' => $status === 'Cancelled',
			default => true,
		};
	}
));

$hasActiveRequest = false;
foreach ($appointments as $appointment) {
	if (in_array($appointment['status'], ['Pending', 'Scheduled'], true)) {
		$hasActiveRequest = true;
		break;
	}
}

page_start('Advising & Appointments', 'Student', 'advisor.php');
flash();
require __DIR__ . '/partials/advising_appointments_view.php';
page_end();
