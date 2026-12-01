<?php
declare(strict_types=1);

require_once '../../config/database.php';
require_once '../../includes/functions.php';
require_once '../../includes/helpers.php';
require_once '../../includes/admin_security.php';

require_role(['Admin']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	http_response_code(405);
	header('Allow: POST');
	exit('Method not allowed.');
}
csrf_verify();
ashford_admin_require_level($pdo, 1);

$adminID = (int)($_SESSION['user_id'] ?? 0);
$requestID = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT);
$decision = trim((string)($_POST['decision'] ?? ''));
$reviewNotes = trim((string)($_POST['review_notes'] ?? ''));
$semesterID = filter_var($_POST['semester_id'] ?? null, FILTER_VALIDATE_INT);
$semesterID = $semesterID !== false && $semesterID > 0 ? (int)$semesterID : 0;
$returnURL = url('admin/enrollments.php') . ($semesterID > 0 ? '?semester=' . $semesterID : '');
$finish = static function (string $type, string $message) use ($returnURL): never {
	redirect_with_flash($returnURL, $type, $message);
};
if ($requestID === false || $requestID <= 0 || !in_array($decision, ['approve','reject'], true)) {
	$finish('error', 'Select a valid grade request decision.');
}
if (mb_strlen($reviewNotes) > 500 || ($decision === 'reject' && $reviewNotes === '')) {
	$finish('error', 'Enter a rejection explanation of 1 to 500 characters.');
}

try {
	$pdo->beginTransaction();
	$request = one(
		$pdo,
		"SELECT r.*,e.semester_ID,e.Grade AS legacy_final,e.midterm_Grade AS legacy_midterm,
		       cs.is_Cancelled,cs.course_ID,c.course_Name,s.semester_Name
		 FROM Final_Grade_Correction_Request r
		 JOIN Enrollment e ON e.student_ID=r.student_ID AND e.CRN=r.CRN
		 JOIN Course_Section cs ON cs.CRN=e.CRN AND cs.semester_ID=e.semester_ID
		 JOIN Course c ON c.course_ID=cs.course_ID
		 JOIN Semester s ON s.semester_ID=e.semester_ID
		 WHERE r.request_ID=? FOR UPDATE",
		[(int)$requestID]
	);
	if (!$request || $request['status'] !== 'Pending') throw new DomainException('This correction request is no longer pending.');
	if ((int)$request['is_Cancelled'] !== 0) throw new DomainException('The course section is canceled; this request cannot be applied.');
	if ($decision === 'reject') {
		$pdo->prepare("UPDATE Final_Grade_Correction_Request SET status='Rejected',reviewed_By=?,reviewed_At=NOW(),review_notes=? WHERE request_ID=? AND status='Pending'")
			->execute([$adminID,$reviewNotes,(int)$requestID]);
		$auditDetails = sprintf('Admin %d rejected faculty grade correction request %d for student %d, CRN %d. Note: %s', $adminID,(int)$requestID,(int)$request['student_ID'],(int)$request['CRN'],$reviewNotes);
	} else {
		if (!in_array((string)$request['grade_component'], ['Midterm','Final'], true)
			|| !in_array((string)$request['requested_action'], ['Change','Remove'], true)) {
			throw new DomainException('This is an earlier request without a grade component or requested value and cannot be approved automatically.');
		}
		[$submittedInWindow, $deadlineMessage] = grade_correction_deadline_status(
			$pdo,
			(int) $request['CRN'],
			(string) $request['created_At']
		);
		if (!$submittedInWindow) {
			throw new DomainException('This request was not submitted within the configured grade correction window. ' . $deadlineMessage);
		}
		$stage = (string)$request['grade_component'];
		$table = $stage === 'Midterm' ? 'Midterm_Grade' : 'Final_Grade';
		$column = $stage === 'Midterm' ? 'midterm_Grade' : 'final_Grade';
		$legacy = $stage === 'Midterm' ? 'legacy_midterm' : 'legacy_final';
		$grade = one($pdo,"SELECT {$column} AS current_grade,is_Published,graded_By FROM {$table} WHERE student_ID=? AND CRN=? FOR UPDATE",[(int)$request['student_ID'],(int)$request['CRN']]);
		if (!$grade || strtoupper(trim((string)$grade['current_grade'])) !== strtoupper((string)$request['original_Grade'])) {
			throw new DomainException('The grade changed after this request was submitted. The request remains pending; refresh and review the current grade.');
		}
		$history = one($pdo,'SELECT 1 FROM Student_History WHERE student_ID=? AND CRN=? AND semester_ID=? LIMIT 1 FOR UPDATE',[(int)$request['student_ID'],(int)$request['CRN'],(int)$request['semester_ID']]);
		if (trim((string)($request[$legacy] ?? '')) !== '' || $history) throw new DomainException('A protected legacy grade or academic-history record prevents this correction.');
		$isRemove = $request['requested_action'] === 'Remove';
		$newGrade = $isRemove ? null : strtoupper(trim((string)$request['requested_grade']));
		if (!$isRemove && !array_key_exists((string)$newGrade,grade_point_scale())) throw new DomainException('The requested replacement grade is not in the current grading scale.');
		if (!$isRemove && strtoupper((string)$grade['current_grade']) === $newGrade) throw new DomainException('The requested grade is the same as the current grade.');
		$published = $isRemove ? 0 : (int)$grade['is_Published'];
		$pdo->prepare("UPDATE {$table} SET {$column}=?,is_Published=?,updated_At=CURRENT_TIMESTAMP WHERE student_ID=? AND CRN=?")
			->execute([$newGrade,$published,(int)$request['student_ID'],(int)$request['CRN']]);
		$components = one($pdo,
			"SELECT mg.midterm_Grade,mg.is_Published AS midterm_published,mg.graded_By AS midterm_by,
			        fg.final_Grade,fg.is_Published AS final_published,fg.graded_By AS final_by
			 FROM Midterm_Grade mg JOIN Final_Grade fg ON fg.student_ID=mg.student_ID AND fg.CRN=mg.CRN
			 WHERE mg.student_ID=? AND mg.CRN=? FOR UPDATE",
			[(int)$request['student_ID'],(int)$request['CRN']]
		);
		$overall = null;
		if ($components && (int)$components['midterm_published']===1 && (int)$components['final_published']===1) {
			$overall = weighted_overall_letter_grade((string)$components['midterm_Grade'],(string)$components['final_Grade']);
		}
		if ($overall !== null) {
			$grader = $components['final_by'] ?: ($components['midterm_by'] ?: null);
			$pdo->prepare('INSERT INTO Overall_Grade (student_ID,CRN,overall_Grade,is_Published,graded_By) VALUES (?,?,?,1,?) ON DUPLICATE KEY UPDATE overall_Grade=VALUES(overall_Grade),is_Published=1,updated_At=CURRENT_TIMESTAMP')
				->execute([(int)$request['student_ID'],(int)$request['CRN'],$overall,$grader]);
		} else {
			$pdo->prepare('UPDATE Overall_Grade SET overall_Grade=NULL,is_Published=0,updated_At=CURRENT_TIMESTAMP WHERE student_ID=? AND CRN=?')
				->execute([(int)$request['student_ID'],(int)$request['CRN']]);
		}
		$pdo->prepare("UPDATE Final_Grade_Correction_Request SET status='Approved',reviewed_By=?,reviewed_At=NOW(),review_notes=? WHERE request_ID=? AND status='Pending'")
			->execute([$adminID,$reviewNotes !== '' ? $reviewNotes : null,(int)$requestID]);
		$auditDetails = sprintf('Admin %d approved correction request %d: %s grade for student %d, CRN %d (%s — %s, %s), %s → %s. Official Overall: %s. Faculty reason: %s. Admin note: %s',
			$adminID,(int)$requestID,$stage,(int)$request['student_ID'],(int)$request['CRN'],(string)$request['course_ID'],(string)$request['course_Name'],(string)$request['semester_Name'],(string)$request['original_Grade'],$isRemove?'Removed':$newGrade,$overall??'not published',$request['reason'],$reviewNotes);
	}
	$audit=$pdo->prepare('INSERT INTO Audit_Log (actor_User_ID,action,entity_Type,entity_ID,details,ip_Address) VALUES (?,?,?,?,?,?)');
	$audit->execute([$adminID,$decision==='approve'?'Approve':'Reject','Grade_Correction_Request',(string)$requestID,$auditDetails,(string)($_SERVER['REMOTE_ADDR']??'')]);
	if ($audit->rowCount()!==1) throw new RuntimeException('Audit log insert failed.');
	$pdo->commit();
	$finish('success',$decision==='approve'?'Correction request approved. The grade and official Overall were updated according to publication rules.':'Correction request rejected and returned with your explanation.');
} catch (Throwable $error) {
	if ($pdo->inTransaction()) $pdo->rollBack();
	if (!$error instanceof DomainException) error_log('Grade correction review failed: '.$error->getMessage());
	$finish('error',$error instanceof DomainException?$error->getMessage():'The decision was not saved. No grade changes were made.');
}
