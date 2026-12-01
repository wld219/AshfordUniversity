<?php

declare(strict_types=1);
require_once __DIR__ . '/internal_access_guard.php';
admin_block_direct_include(__FILE__);


// Data for the academic management page.

$departments = all_rows(
	$pdo,
	"SELECT d.*, CONCAT(u.first_Name, ' ', u.last_Name) AS chair_Name
	FROM Department d
	LEFT JOIN User u ON u.user_ID = d.chair_ID
	ORDER BY d.dept_ID ASC"
);

require_once __DIR__ . '/academic_course_helpers.php';
require_once __DIR__ . '/academic_prerequisite_helpers.php';
$departmentPrefixes = academic_department_prefixes($pdo);

$facultyChairs = all_rows(
	$pdo,
	"SELECT f.faculty_ID, CONCAT(u.first_Name, ' ', u.last_Name) AS name
	FROM Faculty f
	JOIN User u ON u.user_ID = f.faculty_ID
	ORDER BY name"
);

$courses = all_rows(
	$pdo,
	"SELECT c.*, d.dept_Name
	FROM Course c
	JOIN Department d ON d.dept_ID = c.dept_ID
	ORDER BY c.course_ID ASC"
);

$academicCounts = [
	'departments' => (int) one($pdo, 'SELECT COUNT(*) AS total FROM Department')['total'],
	'courses' => (int) one($pdo, 'SELECT COUNT(*) AS total FROM Course')['total'],
	'majors' => (int) one($pdo, 'SELECT COUNT(*) AS total FROM Major')['total'],
	'minors' => (int) one($pdo, 'SELECT COUNT(*) AS total FROM Minor')['total'],
];

$prerequisites = all_rows(
	$pdo,
	"SELECT cp.course_ID, cp.prerequisite_course_ID, cp.min_Grade_Req,
			c1.course_Name AS course_Name, c2.course_Name AS prereq_Name
	FROM Course_Prerequisite cp
	JOIN Course c1 ON c1.course_ID = cp.course_ID
	JOIN Course c2 ON c2.course_ID = cp.prerequisite_course_ID
	ORDER BY cp.course_ID ASC, cp.prerequisite_course_ID ASC"
);

$courseOptions = all_rows(
	$pdo,
	"SELECT c.course_ID, c.course_Name, c.course_Type, c.dept_ID, d.dept_Name
	FROM Course c
	JOIN Department d ON d.dept_ID = c.dept_ID
	ORDER BY d.dept_Name, c.course_ID"
);

$selectedPrereqCourseID = get_str('course_id', 10);
if ($selectedPrereqCourseID === '' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
	$selectedPrereqCourseID = post_str('return_course_id', 10);
}
if ($selectedPrereqCourseID !== '' && !in_array($selectedPrereqCourseID, array_column($courseOptions, 'course_ID'), true)) {
	$selectedPrereqCourseID = '';
}
if ($selectedPrereqCourseID === '' && $courseOptions) {
	$selectedPrereqCourseID = (string) ($prerequisites[0]['course_ID'] ?? $courseOptions[0]['course_ID']);
}
$selectedPrereqCourse = $selectedPrereqCourseID !== ''
	? one($pdo, 'SELECT course_ID, course_Name, course_Type FROM Course WHERE course_ID = ?', [$selectedPrereqCourseID])
	: null;
$selectedPrerequisites = $selectedPrereqCourseID !== ''
	? all_rows($pdo, "SELECT cp.course_ID, cp.prerequisite_course_ID, cp.min_Grade_Req,
		c.course_Name, p.course_Name AS prereq_Name
		FROM Course_Prerequisite cp
		JOIN Course c ON c.course_ID = cp.course_ID
		JOIN Course p ON p.course_ID = cp.prerequisite_course_ID
		WHERE cp.course_ID = ?
		ORDER BY cp.course_ID ASC, cp.prerequisite_course_ID ASC", [$selectedPrereqCourseID])
	: [];
$prerequisiteContext = academic_prerequisite_context($pdo);
$prerequisiteCandidates = $selectedPrereqCourseID !== ''
	? academic_prerequisite_candidates($prerequisiteContext, $selectedPrereqCourseID)
	: [];
$pendingPrerequisiteReviews = [];
if ($selectedPrereqCourseID !== '' && !empty($prerequisiteContext['review_table_available'])) {
	$pendingPrerequisiteReviews = all_rows(
		$pdo,
		"SELECT r.course_ID,r.prerequisite_course_ID,r.min_Grade_Req,
		        target.course_Name AS course_Name, prereq.course_Name AS prereq_Name
		 FROM Prerequisite_Review r
	 JOIN Course target ON target.course_ID=r.course_ID
	 JOIN Course prereq ON prereq.course_ID=r.prerequisite_course_ID
	 WHERE r.course_ID=? AND r.review_Status='Pending'
	 ORDER BY r.prerequisite_course_ID",
		[$selectedPrereqCourseID]
	);
}

$editCourseID = get_str('edit_course', 10);

$editCourse = null;

if ($editCourseID !== '') {
	$editCourse = one(
		$pdo,
		'SELECT * FROM Course WHERE course_ID = ?',
		[$editCourseID]
	);
}

$editRelationshipCounts = $editCourse !== null
	? academic_course_relationship_counts($pdo, (string) $editCourse['course_ID'])
	: [];

require_once __DIR__ . '/academic_program_data.php';
