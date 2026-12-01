<?php

declare(strict_types=1);

// Semester registration, drop, and grade windows. Active/current terms must
// have the dates needed for a decision; an unconfigured window is closed.

function calendar_timezone(): DateTimeZone
{
	return new DateTimeZone('America/New_York');
}

function calendar_parse_date(?string $value): ?DateTimeImmutable
{
	if ($value === null || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
		return null;
	}
	$date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, calendar_timezone());
	$errors = DateTimeImmutable::getLastErrors();
	if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
		|| $date->format('Y-m-d') !== $value) {
		return null;
	}
	return $date;
}

function calendar_four_week_last_date(DateTimeImmutable $semesterStart): DateTimeImmutable
{
	// Day one is the semester start date, so four calendar weeks ends 27 days later.
	return $semesterStart->modify('+27 days');
}

/** Check calendar chronology. Empty historical fields are permitted here. */
function calendar_date_validation_errors(array $dates, bool $requireAll = false): array
{
	$errors = [];
	$labels = [
		'semester_start' => 'Semester start date',
		'registration_start' => 'Registration opening date',
		'registration_end' => 'Registration closing date',
		'drop_deadline' => 'Drop deadline',
		'grade_deadline' => 'Grade submission deadline',
	];
	$parsed = [];
	foreach ($labels as $key => $label) {
		$value = $dates[$key] ?? null;
		if ($value === null || $value === '') {
			if ($requireAll) {
				$errors[] = $label . ' is required for current and future semesters.';
			}
			$parsed[$key] = null;
			continue;
		}
		$parsed[$key] = $key === 'grade_deadline'
			? calendar_parse_datetime((string) $value)
			: calendar_parse_date((string) $value);
		if ($parsed[$key] === null) {
			$errors[] = $label . ' is invalid.';
		}
	}

	$start = $parsed['semester_start'] ?? null;
	$regStart = $parsed['registration_start'] ?? null;
	$regEnd = $parsed['registration_end'] ?? null;
	$drop = $parsed['drop_deadline'] ?? null;
	$grade = $parsed['grade_deadline'] ?? null;
	if ($regStart && $regEnd && $regStart > $regEnd) {
		$errors[] = 'Registration closing date must be on or after its opening date.';
	}
	if ($start) {
		$lastAddDropDate = calendar_four_week_last_date($start);
		if ($regEnd && $regEnd > $lastAddDropDate) {
			$errors[] = 'Registration must close within four weeks of the semester start date.';
		}
		if ($drop && ($drop < $start || $drop > $lastAddDropDate)) {
			$errors[] = 'The drop deadline must fall within the first four weeks of the semester.';
		}
		if ($grade && $grade < $start) {
			$errors[] = 'The grade submission deadline cannot precede the semester start date.';
		}
	} elseif ($regStart || $regEnd || $drop || $grade) {
		$errors[] = 'A semester start date is required to validate its deadlines.';
	}
	return array_values(array_unique($errors));
}

/** Parse browser datetime-local values, legacy space-separated values, or a date-only deadline. */
function calendar_parse_datetime(string $value): ?DateTimeImmutable
{
	$value = trim($value);
	$formats = [
		['!Y-m-d\\TH:i', 'Y-m-d\\TH:i'],
		['!Y-m-d\\TH:i:s', 'Y-m-d\\TH:i:s'],
		['!Y-m-d H:i', 'Y-m-d H:i'],
		['!Y-m-d H:i:s', 'Y-m-d H:i:s'],
	];
	foreach ($formats as [$format, $roundTrip]) {
		$date = DateTimeImmutable::createFromFormat($format, $value, calendar_timezone());
		$errors = DateTimeImmutable::getLastErrors();
		if ($date !== false
			&& ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
			&& $date->format($roundTrip) === $value) {
			return $date;
		}
	}
	$dateOnly = calendar_parse_date($value);
	return $dateOnly?->setTime(23, 59, 59);
}

function calendar_semester_requires_deadlines(PDO $pdo, string $semesterName, ?string $semesterStart): bool
{
	$today = new DateTimeImmutable('today', calendar_timezone());
	$parsedStart = calendar_parse_date($semesterStart);
	if ($parsedStart !== null && $parsedStart >= $today) {
		return true;
	}

	$seasonOrder = static function (string $name): ?int {
		if (preg_match('/^(Spring|Fall)\s+(\d{4})$/i', trim($name), $matches) !== 1) {
			return null;
		}
		return ((int) $matches[2] * 2) + (strcasecmp($matches[1], 'Fall') === 0 ? 1 : 0);
	};
	$termKey = $seasonOrder($semesterName);
	$current = one(
		$pdo,
		"SELECT semester_Name FROM Semester
		 WHERE semester_Start IS NOT NULL AND semester_Start <= ?
		 ORDER BY semester_Start DESC, semester_ID DESC LIMIT 1",
		[$today->format('Y-m-d')]
	);
	$currentKey = $current ? $seasonOrder((string) $current['semester_Name']) : null;
	return $termKey !== null && $currentKey !== null && $termKey >= $currentKey;
}

// Is the given datetime inside a configured semester registration window?
function registration_window_status(
	PDO $pdo,
	int $semesterID,
	?DateTimeImmutable $now = null
): array {
	$semester = one(
		$pdo,
		"SELECT semester_Start, registration_Start, registration_End
		 FROM Semester WHERE semester_ID = ?",
		[$semesterID]
	);
	if (!$semester) {
		return [false, false, 'Semester not found.'];
	}
	$semesterStart = calendar_parse_date($semester['semester_Start'] === null ? null : (string) $semester['semester_Start']);
	$start = calendar_parse_date($semester['registration_Start'] === null ? null : (string) $semester['registration_Start']);
	$end = calendar_parse_date($semester['registration_End'] === null ? null : (string) $semester['registration_End']);
	if (!$semesterStart || !$start || !$end) {
		return [false, false, 'Registration is closed because required semester dates are not configured.'];
	}
	if ($start > $end || $end > calendar_four_week_last_date($semesterStart)) {
		return [false, false, 'Registration is closed because the configured dates are inconsistent with the semester calendar.'];
	}
	$now ??= new DateTimeImmutable('now', calendar_timezone());
	$opens = $start;
	$closes = $end->setTime(23, 59, 59);
	if ($now < $opens) {
		return [false, false, 'Registration for this semester has not opened yet.'];
	}
	if ($now > $closes) {
		return [false, false, 'The registration deadline for this semester has passed.'];
	}
	return [true, true, 'Open'];
}

/* Current/upcoming registration term, limited to the two SRS focus terms. */
function current_registration_semester(PDO $pdo): ?int
{
	$semesters = all_rows(
		$pdo,
		"SELECT s.semester_ID
		 FROM Semester s JOIN Course_Section cs
		   ON cs.semester_ID = s.semester_ID AND cs.is_Cancelled = 0
		 WHERE s.semester_Name IN ('Fall 2026', 'Spring 2027')
		 GROUP BY s.semester_ID
		 ORDER BY CASE s.semester_Name WHEN 'Fall 2026' THEN 1 WHEN 'Spring 2027' THEN 2 END"
	);
	$newestWithSections = null;
	foreach ($semesters as $row) {
		$semesterID = (int) $row['semester_ID'];
		$newestWithSections ??= $semesterID;
		[$windowOpen] = registration_window_status($pdo, $semesterID);
		if ($windowOpen) return $semesterID;
	}
	return $newestWithSections;
}

function drop_window_status(
	PDO $pdo,
	int $semesterID,
	?DateTimeImmutable $now = null
): array {
	$semester = one(
		$pdo,
		'SELECT semester_Start, drop_Deadline FROM Semester WHERE semester_ID = ?',
		[$semesterID]
	);
	if (!$semester) return [false, 'Semester not found.'];
	$start = calendar_parse_date($semester['semester_Start'] === null ? null : (string) $semester['semester_Start']);
	$deadline = calendar_parse_date($semester['drop_Deadline'] === null ? null : (string) $semester['drop_Deadline']);
	if (!$start || !$deadline) return [false, 'Dropping is closed because required semester dates are not configured.'];
	if ($deadline < $start || $deadline > calendar_four_week_last_date($start)) {
		return [false, 'Dropping is closed because the configured deadline is outside the four-week period.'];
	}
	$now ??= new DateTimeImmutable('now', calendar_timezone());
	if ($now < $start) return [false, 'Dropping opens when the semester begins.'];
	if ($now > $deadline->setTime(23, 59, 59)) return [false, 'The drop deadline for this semester has passed.'];
	return [true, 'Open'];
}

/** Corrections use the shared semester grade deadline, without grade exceptions. */
function grade_correction_deadline_status(
	PDO $pdo,
	int $crn,
	?string $actionAt = null
): array {
	$section = one(
		$pdo,
		"SELECT s.semester_Start, s.grade_Deadline
		 FROM Course_Section cs JOIN Semester s ON s.semester_ID=cs.semester_ID
		 WHERE cs.CRN = ? AND cs.is_Cancelled = 0",
		[$crn]
	);
	if (!$section) return [false, 'Section not found or canceled.'];
	$start = calendar_parse_date($section['semester_Start'] === null ? null : (string) $section['semester_Start']);
	$deadline = $section['grade_Deadline'] === null ? null : calendar_parse_datetime((string) $section['grade_Deadline']);
	if (!$start || !$deadline) return [false, 'Grade corrections are closed because required semester deadlines are not configured.'];
	$at = $actionAt === null
		? new DateTimeImmutable('now', calendar_timezone())
		: new DateTimeImmutable($actionAt, calendar_timezone());
	if ($at < $start) return [false, 'Grade corrections open when the semester begins.'];
	if ($at > $deadline) return [false, 'The grade correction deadline for this semester has passed.'];
	return [true, 'Open'];
}
