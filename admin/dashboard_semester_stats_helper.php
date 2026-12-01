<?php

declare(strict_types=1);
require_once __DIR__ . '/internal_access_guard.php';
admin_block_direct_include(__FILE__);


require_once __DIR__ . '/../includes/functions/faculty_teaching_load.php';

/**
 * Return the live Semester Overview counts for one validated semester.
 * Student categories use the shared term-credit classifier so Dashboard,
 * Degree Audit, Enrollment Management, and Student pages agree.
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

	$studentLoads = all_rows(
		$pdo,
		' SELECT st.student_ID, st.student_Type,
				COALESCE(SUM(c.course_Credits), 0) AS registered_credits
		  FROM Student st
		  LEFT JOIN Enrollment e
			ON e.student_ID = st.student_ID AND e.semester_ID = ?
		  LEFT JOIN Course_Section cs
			ON cs.CRN = e.CRN
			AND cs.semester_ID = e.semester_ID
			AND cs.is_Cancelled = 0
		  LEFT JOIN Course c ON c.course_ID = cs.course_ID
		  GROUP BY st.student_ID, st.student_Type',
		[$semesterID]
	) ?? ['full_time' => 0, 'part_time' => 0];
	$studentCounts = ['full_time' => 0, 'part_time' => 0];
	foreach ($studentLoads as $studentLoad) {
		$status = student_semester_credit_status(
			(string) $studentLoad['student_Type'],
			(int) $studentLoad['registered_credits']
		);
		if ($status === 'Full-Time') $studentCounts['full_time']++;
		if ($status === 'Part-Time') $studentCounts['part_time']++;
	}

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
		'students' => $studentCounts,
		'faculty' => $facultyCounts,
	];
}
