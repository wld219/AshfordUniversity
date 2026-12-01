<?php
declare(strict_types=1);

require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/helpers.php';
require_once '../includes/advising_appointment_helpers.php';

require_role(['Student']);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$respond = static function (array $payload, int $status = 200): never {
	http_response_code($status);
	echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
};

$studentID = (int) $_SESSION['user_id'];
$advisorID = filter_var($_GET['advisor_ID'] ?? null, FILTER_VALIDATE_INT);
$date = trim((string) ($_GET['date'] ?? ''));
if (!$advisorID || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
	$respond(['message' => 'Choose an assigned advisor and a valid date.'], 400);
}

$selectedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
$dateErrors = DateTimeImmutable::getLastErrors();
if (!$selectedDate || ($dateErrors !== false && ($dateErrors['warning_count'] || $dateErrors['error_count']))
	|| $selectedDate->format('Y-m-d') !== $date) {
	$respond(['message' => 'The selected date is invalid.'], 400);
}
if ($selectedDate < new DateTimeImmutable('today')) {
	$respond(['message' => 'Past dates do not have available appointment times.'], 400);
}

$advisor = one(
	$pdo,
	'SELECT a.faculty_ID FROM Advisor a JOIN Faculty f ON f.faculty_ID=a.faculty_ID WHERE a.student_ID=? AND a.faculty_ID=? LIMIT 1',
	[$studentID, (int) $advisorID]
);
if (!$advisor) {
	$respond(['message' => 'The selected advisor is not assigned to your account.'], 403);
}

$activeRequest = one(
	$pdo,
	"SELECT appointment_ID FROM Advising_Appointment WHERE student_ID=? AND status IN ('Pending','Scheduled') LIMIT 1",
	[$studentID]
);
if ($activeRequest) {
	$respond(['day_name' => $selectedDate->format('l'), 'available_times' => [], 'message' => 'You already have a pending or scheduled appointment.']);
}

$semesterID = advising_resolve_semester_for_date($pdo, $selectedDate);
if ($semesterID === null) {
	$respond(['day_name' => $selectedDate->format('l'), 'available_times' => [], 'message' => 'This date is outside a semester with published date boundaries.']);
}

$day = one($pdo, 'SELECT day_ID, day_Of_Week FROM Day WHERE day_Of_Week=? LIMIT 1', [$selectedDate->format('l')]);
if (!$day) {
	$respond(['day_name' => $selectedDate->format('l'), 'available_times' => [], 'message' => 'No appointment times are configured for this day.']);
}

$windows = all_rows(
	$pdo,
	' SELECT start_Time, end_Time FROM Faculty_Availability
	  WHERE faculty_ID=? AND semester_ID=? AND day_ID=? AND is_active=1
	  ORDER BY start_Time',
	[(int) $advisorID, $semesterID, (int) $day['day_ID']]
);
$now = new DateTimeImmutable('now');
$duration = advising_appointment_duration_minutes();
$times = [];
$seen = [];

$timeToMinutes = static function (string $time): int {
	[$hours, $minutes] = array_map('intval', explode(':', substr($time, 0, 5)));
	return ($hours * 60) + $minutes;
};
$formatTime = static function (DateTimeImmutable $time): string {
	return $time->format('g:i A');
};

foreach ($windows as $window) {
	$windowStart = $timeToMinutes((string) $window['start_Time']);
	$windowEnd = $timeToMinutes((string) $window['end_Time']);
	for ($start = $windowStart; $start + $duration <= $windowEnd; $start += $duration) {
		$timeValue = sprintf('%02d:%02d', intdiv($start, 60), $start % 60);
		$slot = advising_parse_slot($date, $timeValue);
		if (!$slot || $slot <= $now) {
			continue;
		}
		$end = $slot->modify('+' . $duration . ' minutes');
		if (!advising_slot_matches_active_window($pdo, (int) $advisorID, $semesterID, $slot)) {
			continue;
		}
		if (advising_teaching_conflict(
			$pdo,
			(int) $advisorID,
			$semesterID,
			(int) $day['day_ID'],
			$slot->format('H:i:s'),
			$end->format('H:i:s')
		)) {
			continue;
		}
		if (advising_slot_has_conflict($pdo, (int) $advisorID, $studentID, $slot)) {
			continue;
		}

		$key = $slot->format('H:i');
		if (isset($seen[$key])) {
			continue;
		}
		$seen[$key] = true;
		$times[] = [
			'value' => $key,
			'label' => $formatTime($slot) . ' – ' . $formatTime($end),
		];
	}
}

$respond([
	'day_name' => $selectedDate->format('l'),
	'available_times' => $times,
	'message' => $times ? '' : 'No open 30-minute times are available for this date.',
]);
