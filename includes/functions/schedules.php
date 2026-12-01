<?php

declare(strict_types=1);

// Master schedule data loading.

/**
 * Load every non-cancelled section of a semester for validation, with
 * department, faculty, room, meeting days, times, and capacity attached.
 *
 * @return array<int, array<string, mixed>>
 */
function schedule_section_rows(PDO $pdo, int $semesterID, bool $includeCancelled = false): array
{
	$cancelledFilter = $includeCancelled ? '' : ' AND cs.is_Cancelled = 0';
	$sections = all_rows(
		$pdo,
		"SELECT
			cs.CRN,
			cs.section_No,
			cs.course_ID,
			c.course_Name,
			c.course_Credits,
			c.course_Type,
			c.dept_ID,
			d.dept_Name,
			cs.faculty_ID,
			COALESCE(NULLIF(TRIM(CONCAT_WS(' ', u.first_Name, u.last_Name)), ''), 'Unassigned') AS faculty_Name,
			f.faculty_Type,
			CASE WHEN COALESCE(cs.lecture_ID, cs.lab_ID) IS NOT NULL THEN 'In-Person' ELSE '—' END AS instruction_Mode,
			cs.time_Slot_ID,
			cs.lecture_ID,
			cs.lab_ID,
			cs.available_Seats,
			cs.is_Cancelled,
			COALESCE(l.avail_Seats, b.no_Of_Workstations, 0) AS room_Capacity,
            COALESCE(
                l.avail_Seats,
                b.no_Of_Workstations,
                cs.available_Seats
            ) AS capacity,
            LEAST(10, COALESCE(l.avail_Seats, b.no_Of_Workstations, 0)) AS maximum_enrollment,
            bd.Bldg_Name AS building_Name, rm.room_Number AS room_Number,
            bd.Bldg_Name AS building_Code,
            bd.Bldg_ID AS building_Abbreviation,
			(SELECT COUNT(DISTINCT e.student_ID) FROM Enrollment e
			 WHERE e.CRN = cs.CRN AND e.semester_ID = cs.semester_ID) AS enrolled
		FROM Course_Section cs
		JOIN Course c ON c.course_ID = cs.course_ID
		JOIN Department d ON d.dept_ID = c.dept_ID
		LEFT JOIN User u ON u.user_ID = cs.faculty_ID
		LEFT JOIN Faculty f ON f.faculty_ID = cs.faculty_ID
        LEFT JOIN Lecture l ON l.lecture_ID = cs.lecture_ID
		LEFT JOIN Lab b ON b.lab_ID = cs.lab_ID
        LEFT JOIN Room rm ON rm.room_ID = COALESCE(cs.lecture_ID,cs.lab_ID)
        LEFT JOIN Building bd ON bd.Bldg_ID = rm.Bldg_ID
		WHERE cs.semester_ID = ?
			{$cancelledFilter}
		ORDER BY d.dept_Name, c.course_ID, cs.section_No",
		[$semesterID]
	);

	if (count($sections) === 0) {
		return [];
	}

	// Meeting days and times come from the shared time-slot tables
	$dayMap = [];

	foreach (all_rows(
		$pdo,
		"SELECT tsd.time_Slot_ID, dy.day_Of_Week
		FROM Time_Slot_Day tsd
		JOIN Day dy ON dy.day_ID = tsd.day_ID"
	) as $row) {
		$dayMap[(int) $row['time_Slot_ID']][] = (string) $row['day_Of_Week'];
	}

	$periodMap = [];

	foreach (all_rows(
		$pdo,
		"SELECT tsp.time_Slot_ID,
				MIN(p.start_Time) AS start_Time,
				MAX(p.end_Time) AS end_Time
		FROM Time_Slot_Period tsp
		JOIN Period p ON p.period_ID = tsp.period_ID
		GROUP BY tsp.time_Slot_ID"
	) as $row) {
		$periodMap[(int) $row['time_Slot_ID']] = [
			'start_Time' => (string) $row['start_Time'],
			'end_Time' => (string) $row['end_Time'],
		];
	}

	// Faculty departments (faculty member -> course department authorization)
	$membershipMap = [];

	foreach (all_rows(
		$pdo,
		'SELECT faculty_ID, dept_ID FROM Faculty_Department'
	) as $row) {
		$membershipMap[(int) $row['faculty_ID']][] = (int) $row['dept_ID'];
	}

	// Semester workload per faculty member, based on each active CRN once and
	// the linked course credits. This includes sections across all affiliations.
	$workloadMap = [];

	foreach (all_rows(
		$pdo,
		"SELECT assigned.faculty_ID,
		        COUNT(*) AS total_Sections,
	        COALESCE(SUM(assigned.course_Credits), 0) AS total_Credits
		 FROM (
			SELECT cs.faculty_ID, cs.CRN, MAX(c.course_Credits) AS course_Credits
			FROM Course_Section cs
			JOIN Course c ON c.course_ID = cs.course_ID
			WHERE cs.semester_ID = ? AND cs.is_Cancelled = 0
			GROUP BY cs.faculty_ID, cs.CRN
		 ) assigned
		 GROUP BY assigned.faculty_ID",
		[$semesterID]
	) as $row) {
		$credits = (int) $row['total_Credits'];
		$workloadMap[(int) $row['faculty_ID']] = [
			'sections' => (int) $row['total_Sections'],
			'credits' => $credits,
			'status' => $credits >= 12 ? 'Full-Time (FT)' : 'Part-Time (PT)',
		];
	}

	foreach ($sections as &$section) {

		$slotID = (int) $section['time_Slot_ID'];

		$section['days'] = $dayMap[$slotID] ?? [];
		$section['start_Time'] = $periodMap[$slotID]['start_Time'] ?? null;
		$section['end_Time'] = $periodMap[$slotID]['end_Time'] ?? null;
		$section['faculty_Departments'] = $membershipMap[(int) $section['faculty_ID']] ?? [];
		$facultyWorkload = $workloadMap[(int) $section['faculty_ID']] ?? [
			'sections' => 0,
			'credits' => 0,
			'status' => 'Part-Time (PT)',
		];
		$section['faculty_Section_Count'] = $facultyWorkload['sections'];
		$section['faculty_Teaching_Credits'] = $facultyWorkload['credits'];
		$section['faculty_Workload_Status'] = $facultyWorkload['status'];
		$section['minimum_enrollment'] = 5;
		$section['room_Capacity'] = (int) ($section['room_Capacity'] ?? 0);
		$section['maximum_enrollment'] = max(0, min(10, $section['room_Capacity']));
		$section['stored_available_Seats'] = (int) ($section['available_Seats'] ?? 0);
		$section['enrolled'] = (int) ($section['enrolled'] ?? 0);
		$section['remaining_Seats'] = max(0, $section['maximum_enrollment'] - $section['enrolled']);
		// Display availability from authoritative Enrollment and room capacity,
		// not the legacy available_Seats value that can drift after imports.
		$section['available_Seats'] = $section['remaining_Seats'];

		// Room key identifies the physical room used by the section
		if ($section['lecture_ID'] !== null) {
			$section['room_Key'] = 'lecture-' . (int) $section['lecture_ID'];
			$section['room_Label'] = trim((string)($section['building_Name'] ?? 'Building') . ' ' . (string)($section['room_Number'] ?? ''));
		} elseif ($section['lab_ID'] !== null) {
			$section['room_Key'] = 'lab-' . (int) $section['lab_ID'];
			$section['room_Label'] = trim((string)($section['building_Name'] ?? 'Building') . ' ' . (string)($section['room_Number'] ?? ''));
		} else {
			$section['room_Key'] = null;
			$section['room_Label'] = null;
		}
	}

	unset($section);

	return $sections;
}

/** Shared student-facing enrollment status labels used by every Master Schedule view. */
function master_schedule_enrollment_status(int $enrolled, int $capacity, bool $cancelled = false): string
{
	if ($cancelled) return 'Canceled';
	if ($enrolled <= 0) return 'Empty';
	if ($enrolled < 5) return 'Below Minimum';
	return $enrolled >= $capacity ? 'Full' : 'Open';
}
