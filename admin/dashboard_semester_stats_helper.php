<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions/faculty_teaching_load.php';

/**
 * Return the live Semester Overview counts for one validated semester.
 * Student categories mirror student_semester_enrollment_status():
 * undergraduate FT is 12–16 credits and PT is 4–10; graduate FT is 9+
 * credits (the existing provisional threshold) and PT is 1–8.
 */
function dashboard_semester_overview_stats(PDO $pdo, int $semesterID): array
{
	$sections = one(
		$pdo,
		' SELECT COALESCE(SUM(CASE WHEN is_Cancelled = 0 THEN 1 ELSE 0 END), 0) AS active,
				COALESCE(SUM(CASE WHEN is_Cancelled = 1 THEN 1 ELSE 0 END), 0) AS cancelled
		  FROM Course_Section
		  WHERE semester_ID = ?',
		[$semesterID]
	) ?? ['active' => 0, 'cancelled' => 0];

	$students = one(
		$pdo,
		' SELECT COALESCE(SUM(CASE
				WHEN (load_by_student.student_Type = \'Undergraduate\'
					AND load_by_student.registered_credits BETWEEN 12 AND 16)
					OR (load_by_student.student_Type = \'Graduate\'
					AND load_by_student.registered_credits >= ?)
				THEN 1 ELSE 0 END), 0) AS full_time,
				COALESCE(SUM(CASE
				WHEN (load_by_student.student_Type = \'Undergraduate\'
					AND load_by_student.registered_credits BETWEEN 4 AND 10)
					OR (load_by_student.student_Type = \'Graduate\'
					AND load_by_student.registered_credits BETWEEN 1 AND ?)
				THEN 1 ELSE 0 END), 0) AS part_time
		  FROM (
			SELECT st.student_ID, st.student_Type,
				COALESCE(SUM(c.course_Credits), 0) AS registered_credits
			FROM Student st
			LEFT JOIN Enrollment e
				ON e.student_ID = st.student_ID AND e.semester_ID = ?
			LEFT JOIN Course_Section cs
				ON cs.CRN = e.CRN
				AND cs.semester_ID = e.semester_ID
				AND cs.is_Cancelled = 0
			LEFT JOIN Course c ON c.course_ID = cs.course_ID
			GROUP BY st.student_ID, st.student_Type
		  ) AS load_by_student',
		[
			GRADUATE_SEMESTER_FULL_TIME_CREDITS,
			GRADUATE_SEMESTER_FULL_TIME_CREDITS - 1,
			$semesterID,
		]
	) ?? ['full_time' => 0, 'part_time' => 0];

	$facultyDirectory = faculty_workload_directory($pdo, $semesterID);
	$facultyCounts = ['full_time' => 0, 'part_time' => 0];
	foreach ($facultyDirectory['by_faculty'] as $workload) {
		$credits = $workload['teaching_credits'];
		if ($credits === null) {
			continue;
		}
		if ($credits >= 12) {
			$facultyCounts['full_time']++;
		} elseif ($credits >= 1 && $credits <= 11) {
			$facultyCounts['part_time']++;
		}
	}

	return [
		'sections' => [
			'active' => (int) $sections['active'],
			'cancelled' => (int) $sections['cancelled'],
		],
		'students' => [
			'full_time' => (int) $students['full_time'],
			'part_time' => (int) $students['part_time'],
		],
		'faculty' => $facultyCounts,
	];
}
