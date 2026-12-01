<?php
declare(strict_types=1);

require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/helpers.php';

require_role(['Faculty']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	http_response_code(405);
	header('Allow: POST');
	exit('Method not allowed.');
}

csrf_verify();

$facultyID = (int) ($_SESSION['user_id'] ?? 0);
$crn = filter_var($_POST['crn'] ?? null, FILTER_VALIDATE_INT);
$semesterID = filter_var($_POST['semester_id'] ?? null, FILTER_VALIDATE_INT);
$action = trim((string) ($_POST['action'] ?? ''));
$returnURL = url('faculty/rosters.php?term=' . max(0, (int) $semesterID) . '&crn=' . max(0, (int) $crn));

if (!$crn || !$semesterID || !in_array($action, ['save_grade_drafts', 'publish_midterm', 'publish_final'], true)) {
	redirect_with_flash($returnURL, 'error', 'The grade request is invalid. Refresh the roster and try again.');
}

try {
	$pdo->beginTransaction();
	$section = one(
		$pdo,
		"SELECT cs.CRN, cs.semester_ID, cs.faculty_ID, cs.is_Cancelled, s.semester_Name
		 FROM Course_Section cs
		 JOIN Semester s ON s.semester_ID = cs.semester_ID
		 WHERE cs.CRN = ? AND cs.semester_ID = ? AND cs.faculty_ID = ?
		 FOR UPDATE",
		[(int) $crn, (int) $semesterID, $facultyID]
	);
	if (!$section || (int) $section['is_Cancelled'] !== 0
		|| !in_array((string) $section['semester_Name'], ['Fall 2026', 'Spring 2027'], true)) {
		throw new DomainException('Course section not found or not assigned to you.');
	}

	$rosterRows = all_rows(
		$pdo,
		"SELECT e.student_ID, e.Grade AS legacy_Grade,
		        e.midterm_Grade AS legacy_midterm_Grade,
		        sh.Grade AS protected_history_Grade,
	        mg.midterm_Grade, mg.is_Published AS midterm_is_Published,
	        fg.final_Grade, fg.is_Published AS final_is_Published,
	        og.is_Published AS overall_is_Published
		 FROM Enrollment e
		 LEFT JOIN Student_History sh
		   ON sh.student_ID = e.student_ID AND sh.CRN = e.CRN AND sh.semester_ID = e.semester_ID
		 LEFT JOIN Midterm_Grade mg ON mg.student_ID = e.student_ID AND mg.CRN = e.CRN
		 LEFT JOIN Final_Grade fg ON fg.student_ID = e.student_ID AND fg.CRN = e.CRN
		 LEFT JOIN Overall_Grade og ON og.student_ID = e.student_ID AND og.CRN = e.CRN
		 WHERE e.CRN = ? AND e.semester_ID = ?
		 FOR UPDATE",
		[(int) $crn, (int) $semesterID]
	);
	$rosterByStudent = [];
	foreach ($rosterRows as $row) {
		$rosterByStudent[(int) $row['student_ID']] = $row;
	}
	if ($rosterByStudent === []) {
		throw new DomainException('There are no enrolled students in this section.');
	}

	$updated = 0;
	$midtermPublished = 0;
	$finalPublished = 0;
	$withheld = 0;
	$affectedStudents = [];

	if ($action === 'save_grade_drafts') {
		$gradeInputs = [
			'midterm' => is_array($_POST['midterm_grades'] ?? null) ? $_POST['midterm_grades'] : [],
			'final' => is_array($_POST['final_grades'] ?? null) ? $_POST['final_grades'] : [],
		];
		$stageConfig = [
			'midterm' => ['table' => 'Midterm_Grade', 'column' => 'midterm_Grade', 'legacy' => 'legacy_midterm_Grade', 'published' => 'midterm_is_Published'],
			'final' => ['table' => 'Final_Grade', 'column' => 'final_Grade', 'legacy' => 'legacy_Grade', 'published' => 'final_is_Published'],
		];
		foreach ($gradeInputs as $stage => $studentGrades) {
			$config = $stageConfig[$stage];
			foreach ($studentGrades as $studentKey => $rawGrade) {
				$studentID = filter_var((string) $studentKey, FILTER_VALIDATE_INT);
				if (!$studentID || !isset($rosterByStudent[$studentID])) {
					throw new DomainException('A grade was submitted for a student outside this section roster.');
				}
				$grade = strtoupper(trim((string) $rawGrade));
				if ($grade !== '' && !array_key_exists($grade, grade_point_scale())) {
					throw new DomainException('Choose a valid letter grade from the existing grading scale.');
				}
				$row = $rosterByStudent[$studentID];
				[$gradeOpen, $gradeMessage] = grade_submission_status($pdo, (int) $studentID, (int) $crn);
				if (!$gradeOpen) {
					throw new DomainException($gradeMessage);
				}
				$hasProtectedLegacy = trim((string) ($row['legacy_Grade'] ?? '')) !== ''
					|| trim((string) ($row['legacy_midterm_Grade'] ?? '')) !== ''
					|| trim((string) ($row['protected_history_Grade'] ?? '')) !== '';
				$hasStageRecord = $row[$config['column']] !== null;
				if ((int) ($row[$config['published']] ?? 0) === 1) {
					if ($grade !== strtoupper(trim((string) $row[$config['column']]))) {
					throw new DomainException('Published grades cannot be changed from Faculty Course Rosters.');
					}
					continue;
				}
				if ($hasProtectedLegacy && !$hasStageRecord) {
					throw new DomainException('An existing enrollment or academic-history grade protects this student record from replacement.');
				}
				if ($grade === '' && !$hasStageRecord) {
					continue;
				}
				if ($grade === '' && (int) ($row[$config['published']] ?? 0) === 1) {
					throw new DomainException('A published grade cannot be cleared through draft entry.');
				}
				$sql = "INSERT INTO {$config['table']} (student_ID, CRN, {$config['column']}, is_Published, graded_By)
				        VALUES (?, ?, ?, 0, ?)
				        ON DUPLICATE KEY UPDATE {$config['column']} = VALUES({$config['column']}), graded_By = VALUES(graded_By)";
				$pdo->prepare($sql)->execute([(int) $studentID, (int) $crn, $grade !== '' ? $grade : null, $facultyID]);
				$updated++;
				$affectedStudents[(int) $studentID] = true;
			}
		}
		if ($updated === 0) {
			throw new DomainException('No grade drafts were changed. Select grades before saving.');
		}
		audit_log($pdo, 'Update', 'Course_Grade_Draft', (string) $crn, "Faculty {$facultyID} saved {$updated} grade field(s) for semester {$semesterID}.");
	} else {
		$isMidterm = $action === 'publish_midterm';
		$table = $isMidterm ? 'Midterm_Grade' : 'Final_Grade';
		$column = $isMidterm ? 'midterm_Grade' : 'final_Grade';
		$publishCountKey = $isMidterm ? 'midtermPublished' : 'finalPublished';
		foreach ($rosterByStudent as $studentID => $row) {
			$grade = trim((string) ($row[$column] ?? ''));
			if ($grade === '') {
				continue;
			}
			$hasProtectedLegacy = trim((string) ($row['legacy_Grade'] ?? '')) !== ''
				|| trim((string) ($row['legacy_midterm_Grade'] ?? '')) !== ''
				|| trim((string) ($row['protected_history_Grade'] ?? '')) !== '';
			if ($hasProtectedLegacy && (int) ($row[$isMidterm ? 'midterm_is_Published' : 'final_is_Published'] ?? 0) !== 1) {
				$withheld++;
				continue;
			}
			[$gradeOpen] = grade_submission_status($pdo, (int) $studentID, (int) $crn);
			if (!$gradeOpen) {
				$withheld++;
				continue;
			}
			$pdo->prepare("UPDATE {$table} SET is_Published = 1, graded_By = ? WHERE student_ID = ? AND CRN = ? AND {$column} IS NOT NULL AND {$column} <> ''")
				->execute([$facultyID, (int) $studentID, (int) $crn]);
			// Count eligible saved records, including an idempotent re-publish.
			${$publishCountKey}++;
			$affectedStudents[(int) $studentID] = true;
		}
		if (${$publishCountKey} === 0) {
			throw new DomainException($withheld > 0
				? 'No saved grades could be published because grading windows are closed or existing records are protected.'
				: 'There are no saved grades to publish for this section.');
		}
	}

	// Overall_Grade is the sole official current grade. It is written only
	// after both component grades have been published and both values map to
	// the existing letter-grade point scale. Existing Enrollment and history
	// rows are preserved as read-only legacy records.
	$overallUpdated = 0;
	foreach (array_keys($affectedStudents) as $studentID) {
		$components = one(
			$pdo,
			"SELECT mg.midterm_Grade, mg.is_Published AS midterm_published,
			        fg.final_Grade, fg.is_Published AS final_published
			 FROM Midterm_Grade mg
			 JOIN Final_Grade fg ON fg.student_ID = mg.student_ID AND fg.CRN = mg.CRN
			 WHERE mg.student_ID = ? AND mg.CRN = ?
			 FOR UPDATE",
			[(int) $studentID, (int) $crn]
		);
		if (!$components || (int) $components['midterm_published'] !== 1 || (int) $components['final_published'] !== 1) {
			continue;
		}
		$overall = weighted_overall_letter_grade(
			(string) $components['midterm_Grade'],
			(string) $components['final_Grade']
		);
		if ($overall === null) {
			continue;
		}
		$pdo->prepare(
			'INSERT INTO Overall_Grade (student_ID, CRN, overall_Grade, is_Published, graded_By)
			 VALUES (?, ?, ?, 1, ?)
			 ON DUPLICATE KEY UPDATE overall_Grade = VALUES(overall_Grade), is_Published = 1, graded_By = VALUES(graded_By)'
		)->execute([(int) $studentID, (int) $crn, $overall, $facultyID]);
		$overallUpdated++;
	}

	if ($overallUpdated > 0) {
		audit_log($pdo, 'Publish', 'Overall_Grade', (string) $crn, "Faculty {$facultyID} published {$overallUpdated} official overall grade(s) for semester {$semesterID}.");
	}
	if ($action !== 'save_grade_drafts') {
		$stageName = $action === 'publish_midterm' ? 'Midterm_Grade' : 'Final_Grade';
		$stagePublishedCount = $action === 'publish_midterm' ? $midtermPublished : $finalPublished;
		audit_log($pdo, 'Publish', $stageName, (string) $crn, "Faculty {$facultyID} published {$stagePublishedCount} saved grade(s) for semester {$semesterID}; {$withheld} withheld.");
	}

	$pdo->commit();
	if ($action === 'save_grade_drafts') {
		$message = "Saved {$updated} grade draft field(s).";
	} else {
		$publishedCount = $action === 'publish_midterm' ? $midtermPublished : $finalPublished;
		$stageName = $action === 'publish_midterm' ? 'midterm' : 'final';
		$message = "Published {$publishedCount} {$stageName} grade(s).";
		if ($overallUpdated > 0) $message .= " {$overallUpdated} official Overall grade(s) are now available to students.";
		if ($withheld > 0) $message .= " {$withheld} record(s) were withheld by grading-window or protected-record rules.";
	}
	redirect_with_flash($returnURL, 'success', $message);
} catch (Throwable $error) {
	if ($pdo->inTransaction()) $pdo->rollBack();
	if (!$error instanceof DomainException) {
		error_log('Faculty grade workflow failed: ' . $error->getMessage());
	}
	redirect_with_flash(
		$returnURL,
		'error',
		$error instanceof DomainException ? $error->getMessage() : 'The grade request could not be completed. No grade changes were saved.'
	);
}
