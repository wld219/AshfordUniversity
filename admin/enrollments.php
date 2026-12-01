<?php
declare(strict_types=1);

require_once '../config/database.php';
require_once '../includes/layout.php';
require_once '../includes/functions.php';
require_once '../includes/helpers.php';
require_once '../includes/admin_security.php';
require_role(['Admin']);

// Enrollment Management is a read-only lookup. Modification workflows must
// use Student Registration so every academic rule is applied consistently.
$adminLevel = ashford_admin_level($pdo, (int) $_SESSION['user_id']);
$terms = all_rows(
	$pdo,
	"SELECT semester_ID, semester_Name
	 FROM Semester
	 WHERE semester_Name IN ('Fall 2026', 'Spring 2027')
	 ORDER BY CASE semester_Name WHEN 'Fall 2026' THEN 1 WHEN 'Spring 2027' THEN 2 END"
);
$validSemesterIDs = array_map(static fn(array $row): int => (int) $row['semester_ID'], $terms);
$semesterID = filter_var($_GET['semester'] ?? null, FILTER_VALIDATE_INT);
if ($semesterID === false || $semesterID === null || !in_array((int) $semesterID, $validSemesterIDs, true)) {
	$semesterID = $validSemesterIDs[0] ?? 0;
}
$semesterID = (int) $semesterID;
$studentSearch = trim(substr((string) ($_GET['student_search'] ?? $_GET['search'] ?? ''), 0, 100));
$facultySearch = trim(substr((string) ($_GET['faculty_search'] ?? ''), 0, 100));
$departmentID = filter_var($_GET['dept'] ?? null, FILTER_VALIDATE_INT);
$departmentID = $departmentID === false || $departmentID === null || (int) $departmentID <= 0 ? null : (int) $departmentID;
$departments = all_rows($pdo, 'SELECT dept_ID, dept_Name FROM Department ORDER BY dept_Name');
$pendingGradeRequests = $adminLevel === 1 ? all_rows(
	$pdo,
	"SELECT r.request_ID,r.student_ID,r.CRN,r.grade_component,r.original_Grade,
	        r.requested_action,r.requested_grade,r.reason,r.created_At,
	        r.requested_By,TRIM(CONCAT_WS(' ',fu.first_Name,fu.last_Name)) AS faculty_Name,
	        TRIM(CONCAT_WS(' ',su.first_Name,su.last_Name)) AS student_Name,
	        cs.section_No,c.course_ID,c.course_Name,s.semester_Name,e.semester_ID
	 FROM Final_Grade_Correction_Request r
	 JOIN Enrollment e ON e.student_ID=r.student_ID AND e.CRN=r.CRN
	 JOIN Course_Section cs ON cs.CRN=e.CRN AND cs.semester_ID=e.semester_ID
	 JOIN Course c ON c.course_ID=cs.course_ID
	 JOIN Semester s ON s.semester_ID=e.semester_ID
	 JOIN User fu ON fu.user_ID=r.requested_By
	 JOIN User su ON su.user_ID=r.student_ID
	 WHERE r.status='Pending' AND e.semester_ID=?
	 ORDER BY r.created_At,r.request_ID",
	[$semesterID]
) : [];

$where = ['1=1'];
$params = [];
if ($studentSearch !== '') {
	$where[] = '(CAST(st.student_ID AS CHAR) LIKE ? OR CONCAT_WS(" ", u.first_Name, u.middle_Name, u.last_Name) LIKE ?)';
	$like = '%' . $studentSearch . '%';
	array_push($params, $like, $like);
}
if ($facultySearch !== '') {
	$where[] = "EXISTS (SELECT 1 FROM Enrollment fe JOIN Course_Section fcs ON fcs.CRN=fe.CRN AND fcs.semester_ID=fe.semester_ID JOIN User fuser ON fuser.user_ID=fcs.faculty_ID WHERE fe.student_ID=st.student_ID AND fe.semester_ID=? AND (CAST(fcs.faculty_ID AS CHAR) LIKE ? OR CONCAT_WS(' ',fuser.first_Name,fuser.last_Name) LIKE ?))";
	$like = '%' . $facultySearch . '%';
	array_push($params, $semesterID, $like, $like);
}
if ($departmentID !== null) {
	$where[] = "EXISTS (
		SELECT 1 FROM Enrollment de
		JOIN Course_Section dcs ON dcs.CRN=de.CRN AND dcs.semester_ID=de.semester_ID
		JOIN Course dc ON dc.course_ID=dcs.course_ID
		WHERE de.student_ID=st.student_ID AND de.semester_ID=? AND dc.dept_ID=?
	)";
	$params[] = $semesterID;
	$params[] = $departmentID;
}
$whereSql = implode(' AND ', $where);
$totalRows = (int) (one(
	$pdo,
	"SELECT COUNT(*) total
	 FROM Student st JOIN User u ON u.user_ID=st.student_ID
	 LEFT JOIN Login l ON l.user_ID=st.student_ID
	 WHERE {$whereSql}",
	$params
)['total'] ?? 0);
$perPage = 25;
$page = current_page($perPage, $totalRows);
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$offset = ($page - 1) * $perPage;
$students = all_rows(
	$pdo,
	"SELECT st.student_ID, st.student_Type, st.student_Year,
		TRIM(CONCAT_WS(' ',u.first_Name,u.middle_Name,u.last_Name)) AS student_Name,
		l.user_Email, m.major_Name,
		(SELECT GROUP_CONCAT(DISTINCT mn.minor_Name ORDER BY mn.minor_Name SEPARATOR ', ')
		 FROM Student_Minor sm JOIN Minor mn ON mn.minor_ID=sm.minor_ID
		 WHERE sm.student_ID=st.student_ID) AS minor_Names,
		(SELECT GROUP_CONCAT(DISTINCT CONCAT(h.hold_Type,' (',sh.hold_Date,')') ORDER BY sh.hold_Date DESC SEPARATOR '; ')
		 FROM Student_Hold sh JOIN Hold h ON h.hold_ID=sh.hold_ID
		 WHERE sh.student_ID=st.student_ID) AS holds
	 FROM Student st JOIN User u ON u.user_ID=st.student_ID
	 LEFT JOIN Login l ON l.user_ID=st.student_ID
	 LEFT JOIN Major m ON m.major_ID=st.major_ID
	 WHERE {$whereSql}
	 ORDER BY u.last_Name,u.first_Name,st.student_ID
	 LIMIT {$perPage} OFFSET {$offset}",
	$params
);

$studentIDs = array_map(static fn(array $row): int => (int) $row['student_ID'], $students);
$coursesByStudent = [];
$statusByStudent = [];
if ($studentIDs !== [] && $semesterID > 0) {
	$marks = implode(',', array_fill(0, count($studentIDs), '?'));
	$courseParams = array_merge($studentIDs, [$semesterID]);
	$deptClause = $departmentID === null ? '' : ' AND c.dept_ID=?';
	if ($departmentID !== null) $courseParams[] = $departmentID;
	$facultyClause = '';
	if ($facultySearch !== '') {
		$facultyClause = " AND (CAST(cs.faculty_ID AS CHAR) LIKE ? OR CONCAT_WS(' ',fu.first_Name,fu.last_Name) LIKE ?)";
		$like = '%' . $facultySearch . '%';
		array_push($courseParams, $like, $like);
	}
	$courseRows = all_rows(
		$pdo,
		"SELECT e.student_ID,e.CRN,e.semester_ID,e.Grade,e.midterm_Grade,
			cs.course_ID,cs.section_No,cs.is_Cancelled,cs.semester_ID AS section_semester_ID,
			c.course_Name,c.course_Credits,c.course_Type,d.dept_Name,ss.semester_Start,
			mg.student_ID AS midterm_row_student_ID,mg.midterm_Grade AS stage_midterm_grade,mg.is_Published AS midterm_is_Published,
			fg.student_ID AS final_row_student_ID,fg.final_Grade AS stage_final_grade,fg.is_Published AS final_is_Published,
			og.overall_Grade,og.is_Published AS overall_is_Published,
			EXISTS (SELECT 1 FROM Student_History sh WHERE sh.student_ID=e.student_ID AND sh.CRN=e.CRN AND sh.semester_ID=e.semester_ID) AS has_student_history,
			TRIM(CONCAT_WS(' ',fu.first_Name,fu.last_Name)) AS faculty_Name,
			fl.user_Email AS faculty_Email,
			COALESCE((SELECT GROUP_CONCAT(dy.day_Of_Week ORDER BY dy.day_ID SEPARATOR ', ')
			 FROM Time_Slot_Day tsd JOIN Day dy ON dy.day_ID=tsd.day_ID
			 WHERE tsd.time_Slot_ID=cs.time_Slot_ID),'') AS meeting_Days,
			(SELECT MIN(p.start_Time) FROM Time_Slot_Period tsp JOIN Period p ON p.period_ID=tsp.period_ID WHERE tsp.time_Slot_ID=cs.time_Slot_ID) AS meeting_Start,
			(SELECT MAX(p.end_Time) FROM Time_Slot_Period tsp JOIN Period p ON p.period_ID=tsp.period_ID WHERE tsp.time_Slot_ID=cs.time_Slot_ID) AS meeting_End,
			CONCAT_WS(' ',lb.Bldg_Name,lr.room_Number) AS lecture_Room,
			CONCAT_WS(' ',lbb.Bldg_Name,labr.room_Number) AS lab_Room
		 FROM Enrollment e
		 LEFT JOIN Course_Section cs ON cs.CRN=e.CRN
		 LEFT JOIN Midterm_Grade mg ON mg.student_ID=e.student_ID AND mg.CRN=e.CRN
		 LEFT JOIN Final_Grade fg ON fg.student_ID=e.student_ID AND fg.CRN=e.CRN
		 LEFT JOIN Overall_Grade og ON og.student_ID=e.student_ID AND og.CRN=e.CRN
		 LEFT JOIN Course c ON c.course_ID=cs.course_ID
		 LEFT JOIN Department d ON d.dept_ID=c.dept_ID
		 LEFT JOIN Semester ss ON ss.semester_ID=cs.semester_ID
		 LEFT JOIN User fu ON fu.user_ID=cs.faculty_ID
		 LEFT JOIN Login fl ON fl.user_ID=cs.faculty_ID
		 LEFT JOIN Lecture lec ON lec.lecture_ID=cs.lecture_ID
		 LEFT JOIN Room lr ON lr.room_ID=lec.lecture_ID
		 LEFT JOIN Building lb ON lb.Bldg_ID=lr.Bldg_ID
		 LEFT JOIN Lab lab ON lab.lab_ID=cs.lab_ID
		 LEFT JOIN Room labr ON labr.room_ID=lab.lab_ID
		 LEFT JOIN Building lbb ON lbb.Bldg_ID=labr.Bldg_ID
		 WHERE e.student_ID IN ({$marks}) AND e.semester_ID=? {$deptClause} {$facultyClause}
		 ORDER BY e.student_ID,c.course_ID,cs.section_No,e.CRN",
		$courseParams
	);
	foreach ($courseRows as $course) $coursesByStudent[(int) $course['student_ID']][] = $course;
	foreach ($studentIDs as $id) $statusByStudent[$id] = student_semester_enrollment_status($pdo, $id, $semesterID);
}

$semesterName = '';
foreach ($terms as $term) if ((int) $term['semester_ID'] === $semesterID) $semesterName = (string) $term['semester_Name'];
$queryBase = ['semester' => $semesterID, 'dept' => $departmentID, 'student_search' => $studentSearch, 'faculty_search' => $facultySearch];
$firstRow = $totalRows === 0 ? 0 : $offset + 1;
$lastRow = min($offset + $perPage, $totalRows);

page_start('Enrollment Management', 'Admin', 'enrollments.php');
?>
<style>
.lookup-page{display:grid;gap:14px;max-width:1500px;color:#183654}.lookup-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.lookup-head h1{margin:0;color:#132e5b}.lookup-head p{margin:4px 0;color:#536783}.lookup-badge{border:1px solid #a5d3b8;background:#f2fbf5;border-radius:999px;padding:7px 12px;color:#145b31;font-weight:700}.lookup-panel{background:#fff;border:1px solid #d7e2f0;border-radius:13px;padding:15px;box-shadow:0 2px 8px rgba(21,42,71,.04)}.lookup-panel h2{margin:0 0 11px;color:#153361;font-size:20px}.lookup-grid{display:grid;grid-template-columns:minmax(150px,.8fr) minmax(170px,1fr) minmax(190px,1.2fr) minmax(190px,1.2fr) auto;gap:10px;align-items:end}.lookup-field label{display:block;margin-bottom:5px;color:#243b5c;font-weight:650;font-size:13px}.lookup-field input,.lookup-field select{box-sizing:border-box;width:100%;height:40px;border:1px solid #b9c9dd;border-radius:8px;background:#fff;padding:7px 10px;color:#142b51;font:inherit}.lookup-button{min-height:40px;border:1px solid #13589c;border-radius:8px;background:#145da5;color:#fff;padding:7px 15px;font:inherit;font-weight:700;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center}.lookup-button.secondary{background:#fff;color:#16345f;border-color:#b9c9dd}.lookup-summary{margin:10px 0;color:#536783;font-size:13px}.lookup-scroll{max-width:100%;overflow-x:auto}.lookup-table{width:100%;border-collapse:collapse;min-width:1320px;table-layout:fixed}.lookup-table th{background:#e8f0fa;color:#16345f;text-align:left;font-size:12px;white-space:nowrap}.lookup-table th,.lookup-table td{padding:9px 10px;border-bottom:1px solid #e2e9f2;vertical-align:top}.lookup-table tbody tr:nth-child(even){background:#f7f9fc}.lookup-student{font-weight:700;color:#17365f}.lookup-muted{display:block;color:#596d85;font-size:12px;margin-top:3px}.lookup-courses{display:grid;gap:5px;min-width:220px}.lookup-course{padding:7px 8px;border:1px solid #e1e8f1;border-radius:7px;background:#fff}.lookup-course strong{color:#153b6a}.lookup-chip{display:inline-flex;margin:2px 3px 2px 0;padding:3px 7px;border-radius:999px;background:#eaf1f9;color:#234566;font-size:11px;font-weight:700;white-space:nowrap}.lookup-chip.warn{background:#fff3d6;color:#765300}.lookup-chip.bad{background:#fde9e8;color:#9f261e}.lookup-empty{padding:18px;text-align:center;color:#5a6c80}.lookup-paging{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-top:12px}.lookup-pages{display:flex;gap:5px}.lookup-pages a,.lookup-pages span{display:inline-flex;align-items:center;justify-content:center;min-width:35px;height:35px;padding:0 7px;border:1px solid #cbd8e8;border-radius:8px;color:#14335f;text-decoration:none;background:#fff}.lookup-pages .current{background:#12396a;color:#fff;border-color:#12396a}.lookup-pages .disabled{opacity:.45;pointer-events:none}.lookup-admin-actions{display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-top:8px}.lookup-admin-actions input{box-sizing:border-box;width:100%;height:32px;border:1px solid #b9c9dd;border-radius:6px;padding:5px 8px}.lookup-admin-actions .lookup-button{min-height:32px;padding:4px 8px;font-size:12px}.lookup-admin-actions .lookup-remove-button{border:1px solid #d99b99;border-radius:6px;background:#fff5f4;color:#a32924;font:inherit;font-size:12px;font-weight:700;cursor:pointer}.lookup-admin-actions .sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}@media(max-width:850px){.lookup-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.lookup-grid .lookup-actions{grid-column:1/-1;display:flex;gap:8px}.lookup-grid .lookup-actions>*{flex:1}}@media(max-width:540px){.lookup-panel{padding:11px}.lookup-grid{grid-template-columns:1fr}.lookup-grid .lookup-actions{grid-column:auto}.lookup-head h1{font-size:23px}}
</style>
<style>
.lookup-grade-correction{margin-top:8px;border-top:1px solid #d8e3ef;padding-top:7px}
.lookup-grade-correction summary{color:#174a7b;font-size:12px;font-weight:750;cursor:pointer}
.lookup-grade-correction-content{display:grid;gap:8px;margin-top:8px;padding:9px;border:1px solid #d9e4f0;border-radius:8px;background:#f7f9fc}
.lookup-grade-correction-content p{margin:0;font-size:12px;color:#526780}
.lookup-grade-correction-form{display:grid;grid-template-columns:minmax(105px,.55fr) minmax(170px,1fr) auto;gap:7px;align-items:end}
.lookup-grade-correction-form label{display:block;margin-bottom:3px;color:#314a68;font-size:11px;font-weight:700}
.lookup-grade-correction-form select,.lookup-grade-correction-form input{box-sizing:border-box;width:100%;height:36px;border:1px solid #b7c7da;border-radius:7px;background:#fff;padding:6px 8px;color:#183654;font:inherit;font-size:12px}
.lookup-grade-correction-form button{min-height:36px;border:1px solid #9eafc5;border-radius:7px;background:#fff;color:#173b64;padding:6px 9px;font:inherit;font-size:12px;font-weight:750;cursor:pointer}
.lookup-grade-correction-form button:hover{background:#eaf1fa}
.lookup-grade-correction-blocked{padding:7px;border:1px solid #e5c778;border-radius:7px;background:#fff8e8;color:#73500c;font-size:12px}
@media(max-width:700px){.lookup-grade-correction-form{grid-template-columns:1fr}.lookup-grade-correction-form button{width:100%;min-height:40px}}
.lookup-request-table{width:100%;border-collapse:collapse;min-width:850px}.lookup-request-table th{background:#e8f0fa;color:#16345f;text-align:left;font-size:12px}.lookup-request-table th,.lookup-request-table td{padding:9px 10px;border-bottom:1px solid #e2e9f2;vertical-align:top}.lookup-request-table tbody tr:nth-child(even){background:#f7f9fc}.lookup-request-reason{max-width:330px;white-space:normal;overflow-wrap:anywhere;color:#526780;font-size:12px}.lookup-request-actions{display:grid;gap:6px;min-width:150px}.lookup-request-actions textarea{box-sizing:border-box;width:100%;min-height:52px;border:1px solid #b9c9dd;border-radius:6px;padding:6px 8px;font:inherit;font-size:12px}.lookup-request-actions .reject{border-color:#cb8c88;background:#fff6f5;color:#9d2923}
</style>
<style>
/* Enrollment table density and alignment */
.lookup-scroll{min-width:0;overflow-x:auto;overscroll-behavior-inline:contain}
.lookup-table{width:100%;min-width:0;table-layout:fixed}
.lookup-table col:nth-child(1){width:4.5%}
.lookup-table col:nth-child(2){width:11.5%}
.lookup-table col:nth-child(3){width:13%}
.lookup-table col:nth-child(4){width:14.5%}
.lookup-table col:nth-child(5){width:9%}
.lookup-table col:nth-child(6){width:9%}
.lookup-table col:nth-child(7){width:11.5%}
.lookup-table col:nth-child(8){width:27%}
.lookup-table th,.lookup-table td{padding:6px 7px;vertical-align:top;line-height:1.35}
.lookup-table td{overflow-wrap:anywhere}
.lookup-courses{display:grid;gap:4px;width:100%;min-width:0}
.lookup-course{min-width:0;padding:5px 6px}
.lookup-course strong{display:block;font-size:12px;line-height:1.3;overflow-wrap:anywhere}
.lookup-muted{margin-top:2px;line-height:1.3;overflow-wrap:anywhere}
.lookup-faculty-email{padding:5px 0;color:#334c69;font-size:12px;line-height:1.35;overflow-wrap:anywhere}
.lookup-faculty-email+.lookup-faculty-email{border-top:1px solid #e8edf4}
.lookup-admin-actions{grid-template-columns:minmax(0,.8fr) minmax(0,1fr);gap:5px;align-items:stretch;min-width:0}
.lookup-admin-actions input,.lookup-admin-actions button{box-sizing:border-box;min-width:0;height:31px}
.lookup-admin-actions .lookup-button,.lookup-admin-actions .lookup-remove-button{display:flex;align-items:center;justify-content:center;padding:4px 6px;line-height:1.15;white-space:normal}
@media(max-width:1100px){.lookup-table{min-width:980px}}
</style>
<div class="lookup-page">
 <header class="lookup-head"><div><h1>Student Enrollment Lookup</h1><p>Review student enrollment, academic, and schedule information.</p></div><span class="lookup-badge"><?= $adminLevel === 1 ? 'Full-Access' : 'Read-Only' ?></span></header>
 <?php flash(); ?>
 <?php if ($adminLevel === 1): ?>
 <section class="lookup-panel" aria-labelledby="grade-request-heading">
  <h2 id="grade-request-heading">Faculty grade correction requests <span class="lookup-chip"><?= count($pendingGradeRequests) ?> pending</span></h2>
  <p class="lookup-summary">Review the faculty member’s reason and requested change. Approval updates the component grade and recalculates the official Overall when both components are published.</p>
  <?php if (!$pendingGradeRequests): ?><p class="lookup-empty">No pending grade correction requests for <?= e($semesterName) ?>.</p>
  <?php else: ?><div class="lookup-scroll"><table class="lookup-request-table"><thead><tr><th scope="col">Student / course</th><th scope="col">Requested by</th><th scope="col">Grade change</th><th scope="col">Faculty reason</th><th scope="col">Review</th></tr></thead><tbody>
   <?php foreach ($pendingGradeRequests as $request):
    $requestStage = (string)($request['grade_component'] ?? '');
    $legacyRequest = !in_array($requestStage,['Midterm','Final'],true) || !in_array((string)($request['requested_action']??''),['Change','Remove'],true);
   ?>
    <tr>
     <td><strong><?= e((string)$request['student_ID']) ?> — <?= e($request['student_Name']) ?></strong><span class="lookup-muted"><?= e((string)$request['course_ID']) ?> — <?= e((string)$request['course_Name']) ?> · CRN <?= (int)$request['CRN'] ?> · <?= e($request['semester_Name']) ?></span></td>
     <td><?= e($request['faculty_Name'] ?: ('Faculty '.$request['requested_By'])) ?><span class="lookup-muted"><?= e($request['created_At']) ?></span></td>
     <td><?php if ($legacyRequest): ?><span class="lookup-chip warn">Earlier request format</span><?php else: ?><strong><?= e($requestStage) ?>:</strong> <?= e((string)$request['original_Grade']) ?> → <?= $request['requested_action']==='Remove'?'Remove':e((string)$request['requested_grade']) ?><?php endif; ?></td>
     <td><div class="lookup-request-reason"><?= e((string)$request['reason']) ?></div></td>
     <td>
      <?php if ($legacyRequest): ?><div class="lookup-request-actions"><span class="lookup-muted">This earlier request lacks a grade component and requested value; it cannot be approved automatically.</span><form method="post" action="actions/grade_correction_request_review.php" onsubmit="return confirm('Reject this incomplete earlier request?');"><?= csrf_field() ?><input type="hidden" name="request_id" value="<?= (int)$request['request_ID'] ?>"><input type="hidden" name="semester_id" value="<?= $semesterID ?>"><input type="hidden" name="decision" value="reject"><label class="sr-only" for="request-note-<?= (int)$request['request_ID'] ?>">Reason for rejecting request <?= (int)$request['request_ID'] ?></label><textarea id="request-note-<?= (int)$request['request_ID'] ?>" name="review_notes" maxlength="500" required placeholder="Reason for rejection"></textarea><button class="lookup-remove-button reject" type="submit">Reject</button></form></div>
      <?php else: ?>
       <div class="lookup-request-actions">
        <form method="post" action="actions/grade_correction_request_review.php" onsubmit="return confirm('Approve this faculty correction request and update the grade?');"><?= csrf_field() ?><input type="hidden" name="request_id" value="<?= (int)$request['request_ID'] ?>"><input type="hidden" name="semester_id" value="<?= $semesterID ?>"><input type="hidden" name="decision" value="approve"><button class="lookup-button" type="submit">Approve</button></form>
        <form method="post" action="actions/grade_correction_request_review.php" onsubmit="return confirm('Reject this faculty correction request?');"><?= csrf_field() ?><input type="hidden" name="request_id" value="<?= (int)$request['request_ID'] ?>"><input type="hidden" name="semester_id" value="<?= $semesterID ?>"><input type="hidden" name="decision" value="reject"><label class="sr-only" for="request-note-<?= (int)$request['request_ID'] ?>">Reason for rejecting request <?= (int)$request['request_ID'] ?></label><textarea id="request-note-<?= (int)$request['request_ID'] ?>" name="review_notes" maxlength="500" required placeholder="Reason for rejection"></textarea><button class="lookup-remove-button reject" type="submit">Reject</button></form>
       </div>
      <?php endif; ?>
     </td>
    </tr>
   <?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
 </section>
 <?php endif; ?>
 <section class="lookup-panel" aria-labelledby="lookup-heading"><h2 id="lookup-heading">Search enrollments</h2>
  <form method="get" action="enrollments.php" class="lookup-grid" role="search">
   <div class="lookup-field"><label for="lookup-semester">Semester</label><select id="lookup-semester" name="semester"><?php foreach ($terms as $term): ?><option value="<?= (int)$term['semester_ID'] ?>" <?= (int)$term['semester_ID']===$semesterID?'selected':'' ?>><?= e($term['semester_Name']) ?></option><?php endforeach; ?></select></div>
   <div class="lookup-field"><label for="lookup-dept">Course department</label><select id="lookup-dept" name="dept"><option value="">All departments</option><?php foreach ($departments as $department): ?><option value="<?= (int)$department['dept_ID'] ?>" <?= $departmentID===(int)$department['dept_ID']?'selected':'' ?>><?= e($department['dept_Name']) ?></option><?php endforeach; ?></select></div>
   <div class="lookup-field"><label for="lookup-student-search">Student Search (ID or name)</label><input id="lookup-student-search" type="search" name="student_search" maxlength="100" value="<?= e($studentSearch) ?>" placeholder="Student ID or name"></div>
   <div class="lookup-field"><label for="lookup-faculty-search">Faculty Search (ID or name)</label><input id="lookup-faculty-search" type="search" name="faculty_search" maxlength="100" value="<?= e($facultySearch) ?>" placeholder="Instructor name or ID"></div>
   <div class="lookup-actions"><button class="lookup-button" type="submit">Search</button><a class="lookup-button secondary" href="enrollments.php?semester=<?= $semesterID ?>">Reset</a></div>
  </form>
  <p class="lookup-summary" aria-live="polite">Showing <?= number_format($firstRow) ?>–<?= number_format($lastRow) ?> of <?= number_format($totalRows) ?> students for <?= e($semesterName) ?>. <?= $adminLevel === 1 ? 'Full-Access administrators may add eligible enrollments or remove unprotected enrollments.' : 'Lookup is read-only.' ?></p>
  <div class="lookup-scroll"><table class="lookup-table"><colgroup><col><col><col><col><col><col><col><col></colgroup><thead><tr><th scope="col">ID</th><th scope="col">Student Name</th><th scope="col">Email</th><th scope="col">Academic Information</th><th scope="col">Semester Status</th><th scope="col">Holds</th><th scope="col">Faculty Email</th><th scope="col">Registered Courses</th></tr></thead><tbody>
  <?php if (!$students): ?><tr><td colspan="8" class="lookup-empty">No student records match these filters.</td></tr><?php else: foreach ($students as $student): $id=(int)$student['student_ID'];$status=$statusByStudent[$id]??null;$registered=$coursesByStudent[$id]??[]; ?>
   <tr><td class="lookup-student"><?= e((string)$id) ?></td><td><span class="lookup-student"><?= e($student['student_Name']) ?></span></td><td><?= e($student['user_Email']??'Email unavailable') ?></td>
    <td><?= e($student['student_Type']) ?><span class="lookup-muted">Year <?= e((string)$student['student_Year']) ?> · Major: <?= e($student['major_Name']??'Not listed') ?></span><span class="lookup-muted">Minor: <?= e($student['minor_Names']?:'None listed') ?></span></td>
    <td><span class="lookup-chip <?= ($status['status']??'')==='Overloaded'?'bad':'' ?>"><?= e($status['status']??'Unavailable') ?></span><span class="lookup-muted"><?= number_format((int)($status['registered_credits']??0)) ?> registered credits</span></td>
    <td><?php if (trim((string)($student['holds']??''))===''): ?><span class="lookup-chip">No current hold</span><?php else: ?><span class="lookup-chip warn"><?= e($student['holds']) ?></span><?php endif; ?></td>
    <td>
     <?php if (!$registered): ?><span class="lookup-muted">—</span><?php else: ?><div><?php foreach ($registered as $course): ?><div class="lookup-faculty-email"><?= e(trim((string)($course['faculty_Email']??'')) ?: '—') ?></div><?php endforeach; ?></div><?php endif; ?>
    </td>
    <td>
     <?php if (!$registered): ?><span class="lookup-muted">No matching course enrollments.</span>
     <?php else: ?><div class="lookup-courses">
      <?php foreach ($registered as $course):
       $mismatch=(int)$course['section_semester_ID']!==$semesterID;
       $cancelled=(int)$course['is_Cancelled']===1;
       $officialGrade=(int)($course['overall_is_Published']??0)===1?trim((string)($course['overall_Grade']??'')):'';
       $grade=$officialGrade!==''?$officialGrade:trim((string)($course['Grade']??''));
       $midterm=trim((string)($course['midterm_Grade']??''));
       $futureTerm=($course['semester_Start']??null)!==null&&(string)$course['semester_Start']>date('Y-m-d');
       $hasGrade=$grade!==''||$midterm!=='';
       $courseStatus=$mismatch?'Semester mismatch':($cancelled?'Canceled section':($futureTerm&&$hasGrade?'Grade status under review':($hasGrade?'Grade recorded':'Enrolled')));
       $legacyGradeProtected=trim((string)($course['Grade']??''))!==''||trim((string)($course['midterm_Grade']??''))!==''||(int)($course['has_student_history']??0)===1;
       $gradeComponents=[
        'midterm'=>['label'=>'Midterm','grade'=>$course['stage_midterm_grade']??null,'published'=>(int)($course['midterm_is_Published']??0),'exists'=>!empty($course['midterm_row_student_ID'])],
        'final'=>['label'=>'Final','grade'=>$course['stage_final_grade']??null,'published'=>(int)($course['final_is_Published']??0),'exists'=>!empty($course['final_row_student_ID'])],
       ];
       $correctionWindow=grade_correction_deadline_status($pdo,(int)$course['CRN']);
      ?>
       <div class="lookup-course">
        <strong><?= e($course['course_ID']??'Course unavailable') ?> — <?= e($course['course_Name']??'') ?></strong>
        <span class="lookup-muted">CRN <?= e((string)$course['CRN']) ?> · Section <?= e(str_pad((string)($course['section_No']??''),2,'0',STR_PAD_LEFT)) ?> · <?= e((string)($course['course_Credits']??0)) ?> credits · <?= e($course['course_Type']??'') ?></span>
        <span class="lookup-muted"><?= e($course['meeting_Days']?:'Days not listed') ?> <?= e(format_time_range($course['meeting_Start']??null,$course['meeting_End']??null)) ?> · <?= e(trim(($course['lecture_Room']??'').' '.(($course['lab_Room']??'')!==''?'Lab '.$course['lab_Room']:''))?:'Room not listed') ?></span>
        <span class="lookup-chip <?= ($mismatch||$cancelled)?'bad':'' ?>"><?= e($courseStatus) ?></span>
        <?php if ($adminLevel===1 && ($gradeComponents['midterm']['exists']||$gradeComponents['final']['exists'])): ?>
         <details class="lookup-grade-correction">
          <summary>Correct Midterm or Final grade</summary>
          <div class="lookup-grade-correction-content">
           <p>Official Overall: <?= $officialGrade!==''?e($officialGrade):'Not published' ?>. Corrections require a reason and are recorded in the audit log.</p>
           <?php if (!$correctionWindow[0]): ?><p class="lookup-grade-correction-blocked"><?= e($correctionWindow[1]) ?></p><?php else: ?>
            <?php foreach ($gradeComponents as $stage=>$component): if (!$component['exists'] || ($component['grade']===null && $component['published']!==1)) continue; $formID='grade-fix-'.$id.'-'.$course['CRN'].'-'.$stage; ?>
             <form id="<?= e($formID) ?>" class="lookup-grade-correction-form" method="post" action="actions/grade_correction.php" onsubmit="return confirm('Apply this <?= e(strtolower($component['label'])) ?> grade correction? The change will be audit logged.');">
              <?= csrf_field() ?>
              <input type="hidden" name="student_id" value="<?= $id ?>"><input type="hidden" name="crn" value="<?= (int)$course['CRN'] ?>"><input type="hidden" name="semester_id" value="<?= (int)$course['semester_ID'] ?>"><input type="hidden" name="grade_stage" value="<?= e($stage) ?>">
              <input type="hidden" name="student_search" value="<?= e($studentSearch) ?>"><input type="hidden" name="faculty_search" value="<?= e($facultySearch) ?>">
              <div><label for="<?= e($formID) ?>-grade"><?= e($component['label']) ?> · <?= e($component['grade']??'—') ?> (<?= $component['published']===1?'Published':'Draft' ?>)</label><select id="<?= e($formID) ?>-grade" name="grade_value" required>
               <?php if ($component['grade']!==null && !array_key_exists(strtoupper((string)$component['grade']),grade_point_scale())): ?><option value="<?= e((string)$component['grade']) ?>" selected>Current <?= e($component['grade']) ?> (unsupported)</option><?php endif; ?>
               <?php foreach (grade_point_scale() as $letter=>$_points): ?><option value="<?= e($letter) ?>" <?= strtoupper((string)$component['grade'])===$letter?'selected':'' ?>><?= e($letter) ?></option><?php endforeach; ?>
               <option value="__REMOVE__" <?= trim((string)$component['grade'])===''?'selected':'' ?>>Remove grade</option>
              </select></div>
              <div><label for="<?= e($formID) ?>-reason">Reason for correction</label><input id="<?= e($formID) ?>-reason" type="text" name="reason" maxlength="500" required placeholder="Required reason"></div>
              <button type="submit">Apply</button>
             </form>
            <?php endforeach; ?>
           <?php endif; ?>
           <?php if ($legacyGradeProtected): ?><p class="lookup-grade-correction-blocked">Correction is blocked because a legacy Enrollment or Student History grade is linked to this record; clearing the new component could expose that older grade again.</p><?php endif; ?>
          </div>
         </details>
        <?php endif; ?>
       </div>
      <?php endforeach; ?></div><?php endif; ?>
     <?php if ($adminLevel === 1): ?>
      <form class="lookup-admin-actions" method="post" action="actions/enrollments_manage.php"><?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="student_id" value="<?= $id ?>"><input type="hidden" name="semester_id" value="<?= $semesterID ?>"><input type="hidden" name="return_semester" value="<?= $semesterID ?>"><input type="hidden" name="return_department" value="<?= e((string)($departmentID ?? '')) ?>"><input type="hidden" name="return_student_search" value="<?= e($studentSearch) ?>"><input type="hidden" name="return_faculty_search" value="<?= e($facultySearch) ?>"><input type="hidden" name="return_page" value="<?= $page ?>"><label class="sr-only" for="add-crn-<?= $id ?>">Section CRN to enroll student <?= $id ?></label><input id="add-crn-<?= $id ?>" type="number" name="crn" min="1" step="1" required placeholder="Section CRN"><button class="lookup-button" type="submit">Add enrollment</button></form>
      <form class="lookup-admin-actions" method="post" action="actions/enrollments_manage.php" onsubmit="return confirm('Remove this enrollment? Protected academic records cannot be removed.');"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="student_id" value="<?= $id ?>"><input type="hidden" name="semester_id" value="<?= $semesterID ?>"><input type="hidden" name="return_semester" value="<?= $semesterID ?>"><input type="hidden" name="return_department" value="<?= e((string)($departmentID ?? '')) ?>"><input type="hidden" name="return_student_search" value="<?= e($studentSearch) ?>"><input type="hidden" name="return_faculty_search" value="<?= e($facultySearch) ?>"><input type="hidden" name="return_page" value="<?= $page ?>"><label class="sr-only" for="remove-crn-<?= $id ?>">Enrolled section CRN to remove for student <?= $id ?></label><input id="remove-crn-<?= $id ?>" type="number" name="crn" min="1" step="1" required placeholder="Enrolled CRN"><button class="lookup-remove-button" type="submit">Remove</button></form>
     <?php endif; ?>
    </td>
   </tr>
  <?php endforeach; endif; ?>
  </tbody></table></div>
  <nav class="lookup-paging" aria-label="Student lookup pages"><span>Page <?= $page ?> of <?= $totalPages ?></span><div class="lookup-pages"><?php $prev=$queryBase;$prev['page']=max(1,$page-1);$next=$queryBase;$next['page']=min($totalPages,$page+1); ?><a class="<?= $page<=1?'disabled':'' ?>" href="enrollments.php?<?= e(http_build_query($prev)) ?>" aria-label="Previous page">‹</a><?php for($n=1;$n<=$totalPages;$n++):if($totalPages>7&&$n>2&&$n<$totalPages-1&&abs($n-$page)>1){if($n===3||$n===$totalPages-2)echo '<span aria-hidden="true">…</span>';continue;}$link=$queryBase;$link['page']=$n; ?><a class="<?= $n===$page?'current':'' ?>" href="enrollments.php?<?= e(http_build_query($link)) ?>" <?= $n===$page?'aria-current="page"':'' ?>><?= $n ?></a><?php endfor; ?><a class="<?= $page>=$totalPages?'disabled':'' ?>" href="enrollments.php?<?= e(http_build_query($next)) ?>" aria-label="Next page">›</a></div></nav>
 </section>
</div>
<?php page_end(); ?>
