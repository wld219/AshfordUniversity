<?php

declare(strict_types=1);

// Semester schedule locks.

// Are schedule fields (course, faculty, room, time slot) still editable?
// Locked when the semester has started or its start date is unknown. A
// missing date must not make an unverified historical schedule editable.
function semester_schedule_locked(PDO $pdo, int $semesterID): bool
{
	$semester = one(
		$pdo,
		'SELECT semester_Start FROM Semester WHERE semester_ID = ?',
		[$semesterID]
	);

	if (!$semester || $semester['semester_Start'] === null) {
		return true;
	}

	return new DateTimeImmutable('now') >= new DateTimeImmutable((string) $semester['semester_Start']);
}

// How many students are enrolled in a section?
function section_enrolled_count(PDO $pdo, int $crn): int
{
	return (int) (one(
		$pdo,
		'SELECT COUNT(*) AS total FROM Enrollment WHERE CRN = ?',
		[$crn]
	)['total'] ?? 0);
}

/**
 * Return all semesters in chronological academic order:
 * Fall YYYY, Spring YYYY+1, Fall YYYY+1, Spring YYYY+2, ...
 *
 * Semester_IDs are not reliable for ordering because they were inserted
 * out of sequence. This helper extracts the academic year from the name
 * and orders Fall before Spring within the same year.
 *
 * @param PDO $pdo
 * @param string|null $filter Optional IN-list placeholder; pass '' for all.
 * @param array $params Parameters for the filter clause.
 * @return array<string, mixed>[]
 */
function semester_sort_order(PDO $pdo, string $filter = '', array $params = []): array
{
	$sql = "SELECT semester_ID, semester_Name
		FROM Semester";
	if ($filter !== '') {
		$sql .= " WHERE $filter";
	}
	$sql .= "
		ORDER BY
			CASE
				WHEN semester_Name LIKE 'Fall%' THEN CAST(SUBSTRING(semester_Name, -4) AS UNSIGNED)
				WHEN semester_Name LIKE 'Spring%' THEN CAST(SUBSTRING(semester_Name, -4) AS UNSIGNED) - 1
				WHEN semester_Name LIKE 'Summer%' THEN CAST(SUBSTRING(semester_Name, -4) AS UNSIGNED) - 1
				ELSE CAST(SUBSTRING(semester_Name, -4) AS UNSIGNED)
			END ASC,
			CASE
				WHEN semester_Name LIKE 'Fall%' THEN 1
				WHEN semester_Name LIKE 'Spring%' THEN 2
				WHEN semester_Name LIKE 'Summer%' THEN 3
				ELSE 4
			END ASC";

	return all_rows($pdo, $sql, $params);
}

/** Return only current/upcoming registration semesters in academic order. */
function registration_semester_options(PDO $pdo): array
{
	return semester_sort_order(
		$pdo,
		"semester_Name IN ('Fall 2026', 'Spring 2027')"
	);
}

/** Return semesters that have at least one non-cancelled section, in academic order. */
function semester_options_with_sections(PDO $pdo): array
{
	return semester_sort_order(
		$pdo,
		"EXISTS (
			SELECT 1 FROM Course_Section cs
			WHERE cs.semester_ID = Semester.semester_ID
			AND cs.is_Cancelled = 0
		)"
	);
}
