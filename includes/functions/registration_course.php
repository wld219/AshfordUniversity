<?php

declare(strict_types=1);

// Course-side registration checks: level, prerequisites, credits, time.

// An old attendance or grade row keyed to this CRN must not become attached
// to a newly inserted enrollment. Attendance is rendered by student and CRN,
// so re-enrolling a student with an orphaned record could expose stale marks
// as part of the current roster. Leave the protected row untouched and route
// the case for registrar review.
function check_prior_section_records(PDO $pdo, int $studentID, int $crn): ?string
{
	$record = one(
		$pdo,
		"SELECT 1 FROM Attendance WHERE student_ID = ? AND CRN = ?
		 UNION ALL SELECT 1 FROM Student_History WHERE student_ID = ? AND CRN = ?
		 UNION ALL SELECT 1 FROM Midterm_Grade WHERE student_ID = ? AND CRN = ?
		 UNION ALL SELECT 1 FROM Final_Grade WHERE student_ID = ? AND CRN = ?
		 UNION ALL SELECT 1 FROM Overall_Grade WHERE student_ID = ? AND CRN = ?
		 UNION ALL SELECT 1 FROM Grade_Exception WHERE student_ID = ? AND CRN = ?
		 UNION ALL SELECT 1 FROM Final_Grade_Correction_Request WHERE student_ID = ? AND CRN = ?
		 LIMIT 1",
		[$studentID, $crn, $studentID, $crn, $studentID, $crn, $studentID, $crn,
		 $studentID, $crn, $studentID, $crn, $studentID, $crn]
	);

	return $record
		? 'Registration blocked: prior attendance or grade records exist for this section and require registrar review.'
		: null;
}

// Undergraduate and graduate levels cannot mix.
function check_course_level(PDO $pdo, int $studentID, array $section): ?string
{
	$student = one(
		$pdo,
		"SELECT student_Type
		FROM Student
		WHERE student_ID = ?",
		[$studentID]
	);

	if (!$student) {
		return null;
	}

	if (
		$student['student_Type'] === 'Undergraduate' &&
		$section['course_Type'] === 'Graduate'
	) {
		return 'Undergraduate students cannot register for graduate courses.';
	}

	if (
		$student['student_Type'] === 'Graduate' &&
		$section['course_Type'] === 'Undergraduate'
	) {
		return 'Graduate students cannot register for undergraduate courses.';
	}

	return null;
}

/** Return a sortable key for the university's named academic terms. */
function registration_term_order_key(?string $semesterName): ?int
{
	if (!preg_match('/^(Spring|Fall)\s+(\d{4})$/i', trim((string) $semesterName), $matches)) {
		return null;
	}
	$seasonOrder = strcasecmp($matches[1], 'Spring') === 0 ? 0 : 1;
	return ((int) $matches[2] * 2) + $seasonOrder;
}

/** Compare historical completion against a target term without inventing dates. */
function registration_record_precedes_term(array $record, array $targetSemester): bool
{
	$recordKey = registration_term_order_key((string) ($record['semester_Name'] ?? ''));
	$targetKey = registration_term_order_key((string) ($targetSemester['semester_Name'] ?? ''));
	if ($recordKey !== null && $targetKey !== null) {
		return $recordKey < $targetKey;
	}

	$recordStart = $record['semester_Start'] ?? null;
	$targetStart = $targetSemester['semester_Start'] ?? null;
	return $recordStart !== null && $targetStart !== null
		&& (string) $recordStart < (string) $targetStart;
}

/** Use the same historical-grade rule in registration and its course list. */
function student_has_qualifying_prerequisite(
	array $completedRecords,
	string $prerequisiteCourseID,
	string $minimumGrade,
	array $targetSemester
): bool {
	foreach ($completedRecords as $record) {
		if ((string) ($record['course_ID'] ?? '') !== $prerequisiteCourseID
			|| !registration_record_precedes_term($record, $targetSemester)) {
			continue;
		}
		if (grade_meets((string) ($record['Grade'] ?? ''), $minimumGrade)) {
			return true;
		}
	}
	return false;
}

// Every prerequisite must be completed before the target semester at the
// required minimum grade. Older historical semesters often lack start dates;
// their canonical Fall/Spring labels still provide an unambiguous order.
function check_prerequisites(PDO $pdo, int $studentID, array $section): ?string
{
	$targetSemester = one(
		$pdo,
		'SELECT semester_Start, semester_Name FROM Semester WHERE semester_ID = ?',
		[(int) ($section['semester_ID'] ?? 0)]
	);
	if (!$targetSemester
		|| (registration_term_order_key((string) ($targetSemester['semester_Name'] ?? '')) === null
			&& $targetSemester['semester_Start'] === null)) {
		return 'Registration blocked: the course semester start date is not configured, so prerequisite completion timing cannot be verified.';
	}

	$prerequisites = all_rows(
		$pdo,
		"SELECT prerequisite_course_ID, min_Grade_Req
		FROM Course_Prerequisite
		WHERE course_ID = ?",
		[$section['course_ID']]
	);

	$completedRecords = student_official_grade_records($pdo, $studentID);
	foreach ($prerequisites as $prerequisite) {
		if (!student_has_qualifying_prerequisite(
			$completedRecords,
			(string) $prerequisite['prerequisite_course_ID'],
			(string) $prerequisite['min_Grade_Req'],
			$targetSemester
		)) {
			return 'Registration blocked: prerequisite requirements are not satisfied.';
		}
	}

	return null;
}

// Current credits plus the new course must stay within the configured
// institutional cap. Stored subtype-specific caps conflict with the SRS and
// are reported for policy review rather than silently changing registration.
function check_credit_limit(PDO $pdo, int $studentID, array $section): ?string
{
	$credits = one(
		$pdo,
		"SELECT
			COALESCE(SUM(Course.course_Credits), 0) AS total
		FROM Enrollment
		JOIN Course_Section
			ON Course_Section.CRN = Enrollment.CRN
			AND Course_Section.semester_ID = Enrollment.semester_ID
			AND Course_Section.is_Cancelled = 0
		JOIN Course
			ON Course.course_ID = Course_Section.course_ID
		WHERE Enrollment.student_ID = ?
		AND Enrollment.semester_ID = ?",
		[$studentID, $section['semester_ID']]
	);

	$creditLimit = 16;

	$currentCredits = (int) ($credits['total'] ?? 0);
	$courseCredits = (int) $section['course_Credits'];

	return $currentCredits + $courseCredits > $creditLimit
		? "Registration blocked: this would exceed your {$creditLimit}-credit limit."
		: null;
}

// No overlapping meeting time with an already registered section.
function check_time_conflict(PDO $pdo, int $studentID, array $section): ?string
{
	$sql = "SELECT 1
			FROM Enrollment
			JOIN Course_Section
				ON Course_Section.CRN = Enrollment.CRN
				AND Course_Section.semester_ID = Enrollment.semester_ID
				AND Course_Section.is_Cancelled = 0
			JOIN Time_Slot_Day my_day
				ON my_day.time_Slot_ID = Course_Section.time_Slot_ID
			JOIN Time_Slot_Day new_day
				ON new_day.day_ID = my_day.day_ID
				AND new_day.time_Slot_ID = ?
			WHERE Enrollment.student_ID = ?
				AND Enrollment.semester_ID = ?
				AND EXISTS (
					SELECT 1
					FROM Time_Slot_Period my_period
					JOIN Period my_time
						ON my_time.period_ID = my_period.period_ID
					JOIN Time_Slot_Period new_period
						ON new_period.time_Slot_ID = ?
					JOIN Period new_time
						ON new_time.period_ID = new_period.period_ID
					WHERE my_period.time_Slot_ID = Course_Section.time_Slot_ID
						AND my_time.start_Time < new_time.end_Time
						AND new_time.start_Time < my_time.end_Time
				)
			LIMIT 1";

	$conflict = one(
		$pdo,
		$sql,
		[
			$section['time_Slot_ID'],
			$studentID,
			$section['semester_ID'],
			$section['time_Slot_ID']
		]
	);

	return $conflict
		? 'Registration blocked: this course has a time conflict.'
		: null;
}

// A student cannot register for the same course more than once per semester
// (even under a different section/CRN).
function check_duplicate_course_semester(
	PDO $pdo,
	int $studentID,
	array $section
): ?string {
	$duplicate = one(
		$pdo,
		"SELECT 1
			FROM Enrollment e
			JOIN Course_Section cs ON cs.CRN = e.CRN
			WHERE e.student_ID = ?
				AND e.semester_ID = ?
				AND cs.course_ID = ?
				AND e.CRN <> ?
			LIMIT 1",
		[
			$studentID,
			$section['semester_ID'],
			$section['course_ID'],
			$section['CRN']
		]
	);

	return $duplicate
		? 'Registration blocked: you are already registered for this course this semester.'
		: null;
}
