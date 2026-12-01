<?php
declare(strict_types=1);

/**
 * Compatibility wrapper for legacy attendance callers.
 * Attendance is date-scoped in America/New_York and is not limited by class time.
 *
 * @return array{0: bool, 1: string, 2: null}
 */
function ashford_attendance_window(PDO $pdo, int $crn): array
{
    $today = new DateTimeImmutable('today', new DateTimeZone('America/New_York'));
    [$allowed, $message] = attendance_date_allowed($pdo, $crn, $today->format('Y-m-d'));
    return [$allowed, $allowed ? 'Attendance is available for the full scheduled class date.' : $message, null];
}
