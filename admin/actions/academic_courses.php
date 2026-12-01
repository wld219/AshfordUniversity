<?php

declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);


// Academic actions: courses and prerequisites.
//
// Read-Only Admin and Statistics Staff accounts are blocked from all writes.
require_write_access();
require_once __DIR__ . '/../academic_course_helpers.php';
require_once __DIR__ . '/../academic_prerequisite_helpers.php';

// Save a course (create or update)
if ($action === 'save_course') {
	$existingIDRaw = trim((string) ($_POST['existing_course_id'] ?? ''));
	$existingID = $existingIDRaw === '' ? null : $existingIDRaw;
	$original = $existingID !== null ? one($pdo, 'SELECT * FROM Course WHERE course_ID = ?', [$existingID]) : null;
	$submittedCourseID = trim((string) ($_POST['course_id'] ?? ''));
	$originalCourseID = $existingID !== null ? (string) ($original['course_ID'] ?? '') : '';
	$courseIDChanged = $existingID !== null && $submittedCourseID !== ''
		&& strtoupper($submittedCourseID) !== strtoupper($originalCourseID);
	$courseID = $existingID !== null
		? ($courseIDChanged ? strtoupper($submittedCourseID) : $originalCourseID)
		: strtoupper($submittedCourseID);
	$deptID = post_int('dept_id') ?? 0;
	$nameInput = trim((string) ($_POST['course_name'] ?? ''));
	$name = academic_normalize_course_name($nameInput);
	$creditsRaw = trim((string) ($_POST['credits'] ?? ''));
	$credits = preg_match('/^[0-9]+$/', $creditsRaw) === 1 ? (int) $creditsRaw : 0;
	$type = trim((string) ($_POST['course_type'] ?? ''));
	$descriptionInput = trim((string) ($_POST['course_dsc'] ?? ''));
	$description = $descriptionInput;
	$courseNumber = trim((string) ($_POST['course_number'] ?? ''));
	$deptExists = one($pdo, 'SELECT dept_ID FROM Department WHERE dept_ID = ?', [$deptID]);
	$prefix = academic_department_prefixes($pdo)[$deptID] ?? '';
	$relationshipCounts = $existingID !== null && $original !== null
		? academic_course_relationship_counts($pdo, $originalCourseID)
		: [];
	$academicFieldsLocked = (bool) ($relationshipCounts['locks_academic_fields'] ?? false);
	$nameIsUnchanged = $original !== null
		&& mb_strtolower(academic_normalize_course_name((string) $original['course_Name']), 'UTF-8') === mb_strtolower($name, 'UTF-8')
		&& (int) $original['dept_ID'] === $deptID
		&& (string) $original['course_Type'] === $type
		&& (string) $original['course_DSC'] === $description;

	if ($existingID !== null && $original === null) {
		$error = 'The course could not be found. Refresh the catalog and try again.';
	} elseif (preg_match('/^[0-9]+$/', $creditsRaw) !== 1 || $credits < 1 || $credits > 4) {
		$error = 'Course credits must be between 1 and 4.';
	} elseif ($existingID === null && ($prefix === '' || $courseID !== $prefix . $courseNumber || !academic_course_number_valid($courseNumber, $type))) {
		$error = 'Choose a valid department and level, then enter a course number in its allowed range.';
	} elseif (!$deptExists || !preg_match('/^[A-Za-z0-9]{1,10}$/', $courseID) || mb_strlen($descriptionInput, 'UTF-8') > 500 || mb_strlen($nameInput, 'UTF-8') > 255 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $descriptionInput) === 1) {
		$error = 'Complete all required fields with valid values.';
	} elseif ($existingID !== null && academic_course_description_is_placeholder($descriptionInput)) {
		$error = 'Course description cannot be a placeholder such as “test”. Enter a meaningful description or leave it blank.';
	} elseif (!in_array($type, ['Undergraduate', 'Graduate'], true)) {
		$error = 'Course level must be Undergraduate or Graduate.';
	} elseif ($existingID !== null && $courseIDChanged && $academicFieldsLocked) {
		$error = 'Course ID cannot be changed because this course has linked academic records.';
	} elseif ($existingID !== null && $courseIDChanged && ($prefix === ''
		|| preg_match('/^' . preg_quote($prefix, '/') . '([0-9]{3,4})$/i', $courseID, $changedNumber) !== 1
		|| !academic_course_number_valid($changedNumber[1], $type))) {
		$error = 'Course ID must use the selected department prefix and a number allowed for the academic level.';
	} elseif ($existingID !== null && $courseIDChanged && !academic_course_id_available($pdo, $courseID, $originalCourseID)) {
		$error = 'Course ID ' . $courseID . ' already exists.';
	} elseif ($existingID !== null && $original !== null && $academicFieldsLocked
		&& ((int) $original['dept_ID'] !== $deptID || (string) $original['course_Type'] !== $type || (int) $original['course_Credits'] !== $credits)) {
		$error = 'Department, academic level, and credits cannot be changed because this course has linked academic records.';
	} elseif ($existingID !== null && $original !== null && (int) $original['dept_ID'] !== $deptID && !$courseIDChanged) {
		$error = 'Changing the department requires a Course ID with that department’s verified prefix.';
	} elseif ($existingID !== null && $original !== null && (string) $original['course_Type'] !== $type
		&& preg_match('/([0-9]{3,4})$/', $courseID, $courseNumberMatch) === 1
		&& !academic_course_number_valid($courseNumberMatch[1], $type)) {
		$error = 'The academic level does not match this course number.';
	} elseif ($existingID === null && !academic_course_id_available($pdo, $courseID)) {
		$error = 'That course ID already exists.';
	} else {
		$review = academic_course_name_review(
			$pdo, $name, $deptID, $type, $description,
			$existingID, $nameIsUnchanged
		);
		if ($review['errors'] !== []) {
			$error = implode(' ', $review['errors']);
		} elseif ($review['duplicate'] !== null) {
			$error = 'A course with this name already exists in the selected department and academic level: '
				. $review['duplicate']['course_ID'] . ' — ' . $review['duplicate']['course_Name'] . '.';
		} elseif ($review['warnings'] !== [] && post_str('confirm_course_review', 1) !== '1') {
			$error = 'Review the course title and description warnings, then confirm to continue.';
		} else {
			if ($nameIsUnchanged && $original !== null) $name = (string) $original['course_Name'];
			try {
				if ($existingID !== null) {
					$changed = [];
					foreach (['course_ID' => $courseID, 'dept_ID' => $deptID, 'course_Name' => $name, 'course_Credits' => $credits, 'course_Type' => $type, 'course_DSC' => $description] as $field => $newValue) {
						if ((string) $original[$field] !== (string) $newValue) $changed[] = $field;
					}
					$pdo->prepare(
						'UPDATE Course
						SET course_ID = ?, dept_ID = ?, course_Name = ?, course_Credits = ?, course_Type = ?, course_DSC = ?
						WHERE course_ID = ?'
					)->execute([$courseID, $deptID, $name, $credits, $type, $description, $existingID]);
					if ($changed !== []) audit_log($pdo, 'Update', 'Course', $originalCourseID, 'Updated fields: ' . implode(', ', $changed) . ($courseIDChanged ? '; new Course ID: ' . $courseID : ''));
					redirect_with_flash(url('admin/academic.php?tab=courses'), 'success', 'Course changes saved.');
				}

				$pdo->prepare(
					'INSERT INTO Course
						(course_ID, dept_ID, course_Name, course_Credits, course_DSC, course_Type)
					VALUES (?, ?, ?, ?, ?, ?)'
				)->execute([$courseID, $deptID, $name, $credits, $description, $type]);
				audit_log($pdo, 'Create', 'Course', $courseID);
				redirect_with_flash(url('admin/academic.php?tab=courses'), 'success', 'Course created.');
			} catch (PDOException $e) {
				if ($e->getCode() === '23000') $error = 'A course with this ID or name already exists.';
				else throw $e;
			}
		}
	}
}

// Delete a course only when no section, enrollment, prerequisite, requirement,
// transcript/history, or attendance record references it.
if ($action === 'delete_course') {
	$courseID = trim((string) ($_POST['existing_course_id'] ?? ''));
	if ($courseID === '' || !preg_match('/^[A-Za-z0-9]{1,10}$/', $courseID)) {
		$error = 'Choose a valid course before deleting it.';
	} else {
		try {
			$pdo->beginTransaction();
			$course = one($pdo, 'SELECT course_ID, course_Name FROM Course WHERE course_ID = ? FOR UPDATE', [$courseID]);
			if ($course === null) {
				$pdo->rollBack();
				$error = 'The course could not be found. Refresh the catalog and try again.';
			} else {
				$counts = academic_course_relationship_counts($pdo, $courseID);
				$labels = [
					'sections' => 'course sections',
					'enrollments' => 'enrollments',
					'grades' => 'graded enrollments',
					'prerequisites' => 'prerequisite links',
					'major_requirements' => 'major requirements',
					'minor_requirements' => 'minor requirements',
					'histories' => 'transcripts or academic histories',
					'attendance' => 'attendance records',
				];
				$references = [];
				foreach ($labels as $key => $label) {
					if (($counts[$key] ?? 0) > 0) $references[] = $label . ' (' . $counts[$key] . ')';
				}
				if ($references !== []) {
					$pdo->rollBack();
					$error = 'Course ' . $course['course_ID'] . ' — ' . $course['course_Name']
						. ' cannot be deleted because it is referenced by ' . implode(', ', $references) . '. No academic records were removed.';
				} else {
					$pdo->prepare('DELETE FROM Course WHERE course_ID = ?')->execute([$courseID]);
					audit_log($pdo, 'Delete', 'Course', $courseID, 'Course deleted after confirming there were no academic references.');
					$pdo->commit();
					redirect_with_flash(url('admin/academic.php?tab=courses'), 'success', 'Course deleted.');
				}
			}
		} catch (PDOException $e) {
			if ($pdo->inTransaction()) $pdo->rollBack();
			if ($e->getCode() === '23000') {
				$error = 'Course ' . $courseID . ' cannot be deleted because another academic record references it. No records were removed.';
			} else {
				throw $e;
			}
		}
	}
}

// Add eligible links immediately and submit reviewable exceptions as Pending.
if ($action === 'add_prerequisite') {
	$courseID = post_str('course_id', 10);
	$prerequisiteIDs = $_POST['prereq_ids'] ?? [];
	$reviewIDs = $_POST['review_prereq_ids'] ?? [];
	if (!is_array($prerequisiteIDs)) $prerequisiteIDs = [];
	if (!is_array($reviewIDs)) $reviewIDs = [];
	$legacyPrerequisiteID = post_str('prereq_id', 10);
	if ($legacyPrerequisiteID !== '') $prerequisiteIDs[] = $legacyPrerequisiteID;
	$normalizeIDs = static fn(array $ids): array => array_values(array_unique(array_filter(array_map(static fn($id): string => is_string($id) ? trim($id) : '', $ids))));
	$prerequisiteIDs = $normalizeIDs($prerequisiteIDs);
	$reviewIDs = $normalizeIDs($reviewIDs);
	$minGrade = strtoupper(post_str('min_grade', 5));
	$returnCourseID = post_str('return_course_id', 10);

	if (!preg_match('/^[A-Za-z0-9_-]{1,10}$/', $courseID) || (!$prerequisiteIDs && !$reviewIDs)) {
		$error = 'Choose a course and at least one eligible prerequisite or reviewable exception.';
	} elseif (grade_points($minGrade) === null) {
		$error = 'Minimum grade must be a letter grade such as C or B+.';
	} else {
		try {
			$pdo->beginTransaction();
			$pdo->query('SELECT course_ID FROM Course FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);
			$context = academic_prerequisite_context($pdo);
			if (!isset($context['course_map'][$courseID])) throw new DomainException('The selected course no longer exists.');
			$insert = $pdo->prepare('INSERT INTO Course_Prerequisite (course_ID, prerequisite_course_ID, min_Grade_Req) VALUES (?, ?, ?)');
			$inserted = 0;
			foreach ($prerequisiteIDs as $prereqID) {
				if (!preg_match('/^[A-Za-z0-9_-]{1,10}$/', $prereqID)) throw new DomainException('One of the selected prerequisite course IDs is invalid.');
				$eligibility = academic_prerequisite_eligibility($context, $courseID, $prereqID);
				if (!$eligibility['eligible']) {
					$prerequisiteName = (string) ($context['course_map'][$prereqID]['course_Name'] ?? $prereqID);
					throw new DomainException($prereqID . ' — ' . $prerequisiteName . ' cannot be assigned: ' . $eligibility['reason']);
				}
				$insert->execute([$courseID, $prereqID, $minGrade]);
				$context['graph'][$courseID][] = $prereqID;
				$context['assigned'][$courseID][$prereqID] = true;
				$inserted++;
			}
			$submitted = 0;
			foreach ($reviewIDs as $prereqID) {
				if (!preg_match('/^[A-Za-z0-9_-]{1,10}$/', $prereqID)) throw new DomainException('One of the selected review course IDs is invalid.');
				$eligibility = academic_prerequisite_eligibility($context, $courseID, $prereqID);
				$reviewable = !$eligibility['eligible']
					&& (($context['curriculum_rules'][$courseID][$prereqID] ?? null) !== 'Pending')
					&& (str_starts_with((string) $eligibility['reason'], 'Cross-department prerequisites require an Approved curriculum rule')
						|| str_starts_with((string) $eligibility['reason'], 'This course is at the same or a later point in the established course sequence.'));
				if (!$reviewable) throw new DomainException($prereqID . ' is not a reviewable exception; self-links, duplicates, circular dependencies, academic-level violations, and pending requests remain prohibited.');
				$reviewTable = one($pdo, "SELECT COUNT(*) AS total FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='Prerequisite_Review'");
				if ((int) ($reviewTable['total'] ?? 0) !== 1) throw new DomainException('Curriculum review is unavailable because the existing review table is not present. No schema change was made.');
				$existingReview = one($pdo, 'SELECT review_Status FROM Prerequisite_Review WHERE course_ID=? AND prerequisite_course_ID=? FOR UPDATE', [$courseID, $prereqID]);
				if (($existingReview['review_Status'] ?? null) === 'Pending') throw new DomainException('This exact course pair already has a pending curriculum review.');
				$pdo->prepare("INSERT INTO Prerequisite_Review (course_ID,prerequisite_course_ID,min_Grade_Req,review_Status) VALUES (?,?,?,'Pending') ON DUPLICATE KEY UPDATE min_Grade_Req=VALUES(min_Grade_Req),review_Status='Pending'")->execute([$courseID, $prereqID, $minGrade]);
				academic_prerequisite_audit($pdo, 'Request', $courseID, $prereqID, 'Exception submitted for curriculum review; minimum grade ' . $minGrade);
				$context['curriculum_rules'][$courseID][$prereqID] = 'Pending';
				$submitted++;
			}
			if ($inserted > 0) audit_log($pdo, 'Create', 'Course_Prerequisite', $courseID, $inserted . ' prerequisite link(s) added; minimum grade ' . $minGrade);
			$pdo->commit();
			$message = [];
			if ($inserted) $message[] = $inserted === 1 ? 'Prerequisite added.' : $inserted . ' prerequisites added.';
			if ($submitted) $message[] = $submitted === 1 ? 'Exception sent for curriculum review.' : $submitted . ' exceptions sent for curriculum review.';
			redirect_with_flash(url('admin/academic.php?tab=prerequisites&course_id=' . rawurlencode($courseID)), 'success', implode(' ', $message));
		} catch (DomainException $e) {
			if ($pdo->inTransaction()) $pdo->rollBack();
			$error = $e->getMessage();
		} catch (PDOException $e) {
			if ($pdo->inTransaction()) $pdo->rollBack();
			if ($e->getCode() === '23000') $error = 'A selected prerequisite already exists or references an unavailable course.';
			else throw $e;
		}
	}
	if ($error !== '') $selectedPrereqCourseID = $courseID !== '' ? $courseID : $returnCourseID;
}

// Curriculum decisions are restricted to one exact pair and require a reason.
if ($action === 'decide_prerequisite_review') {
	$courseID = post_str('course_id', 10);
	$prereqID = post_str('prereq_id', 10);
	$decision = post_str('decision', 10);
	$reason = trim(post_str('decision_reason', 500));
	$returnCourseID = post_str('return_course_id', 10);
	if (!preg_match('/^[A-Za-z0-9_-]{1,10}$/', $courseID) || !preg_match('/^[A-Za-z0-9_-]{1,10}$/', $prereqID)
		|| !in_array($decision, ['approve', 'deny'], true) || mb_strlen($reason) < 5) {
		$error = 'Choose a valid pending course pair and decision, and provide a decision reason of at least five characters.';
	} else {
		try {
			$pdo->beginTransaction();
			$review = one($pdo, 'SELECT review_Status FROM Prerequisite_Review WHERE course_ID=? AND prerequisite_course_ID=? FOR UPDATE', [$courseID, $prereqID]);
			if (!$review || $review['review_Status'] !== 'Pending') throw new DomainException('This exact prerequisite pair is no longer pending review.');
			if ($decision === 'approve') {
				$pdo->prepare("UPDATE Prerequisite_Review SET review_Status='Approved' WHERE course_ID=? AND prerequisite_course_ID=? AND review_Status='Pending'")->execute([$courseID, $prereqID]);
				$context = academic_prerequisite_context($pdo);
				$eligibility = academic_prerequisite_eligibility($context, $courseID, $prereqID);
				if (!$eligibility['eligible']) throw new DomainException('Approval blocked: ' . $eligibility['reason']);
			} else {
				$pdo->prepare("UPDATE Prerequisite_Review SET review_Status='Rejected' WHERE course_ID=? AND prerequisite_course_ID=? AND review_Status='Pending'")->execute([$courseID, $prereqID]);
			}
			academic_prerequisite_audit($pdo, $decision === 'approve' ? 'Approve' : 'Deny', $courseID, $prereqID, 'Decision reason: ' . $reason);
			$pdo->commit();
			redirect_with_flash(url('admin/academic.php?tab=prerequisites&course_id=' . rawurlencode($returnCourseID !== '' ? $returnCourseID : $courseID)), 'success', $decision === 'approve' ? 'Curriculum exception approved for this exact course pair.' : 'Curriculum exception denied.');
		} catch (DomainException $e) {
			if ($pdo->inTransaction()) $pdo->rollBack();
			$error = $e->getMessage();
		} catch (Throwable $e) {
			if ($pdo->inTransaction()) $pdo->rollBack();
			throw $e;
		}
	}
	if ($error !== '') $selectedPrereqCourseID = $courseID !== '' ? $courseID : $returnCourseID;
}

// Remove a prerequisite
if ($action === 'remove_prerequisite') {

	$courseID = post_str('course_id', 10);
	$prereqID = post_str('prereq_id', 10);
	$returnCourseID = post_str('return_course_id', 10);
	if (!preg_match('/^[A-Za-z0-9_-]{1,10}$/', $courseID) || !preg_match('/^[A-Za-z0-9_-]{1,10}$/', $prereqID)) {
		$error = 'Choose a valid course and prerequisite.';
	} else {
		$statement = $pdo->prepare('DELETE FROM Course_Prerequisite WHERE course_ID = ? AND prerequisite_course_ID = ?');
		$statement->execute([$courseID, $prereqID]);
		if ($statement->rowCount() > 0) {
			audit_log($pdo, 'Delete', 'Course_Prerequisite', $courseID, 'Prerequisite ' . $prereqID . ' removed');
			redirect_with_flash(url('admin/academic.php?tab=prerequisites&course_id=' . rawurlencode($returnCourseID !== '' ? $returnCourseID : $courseID)), 'success', 'Prerequisite removed.');
		}
		$error = 'That prerequisite link no longer exists.';
	}
}

// Remove selected prerequisite pairs atomically. Course IDs remain strings.
if ($action === 'remove_prerequisites_bulk') {
	$returnCourseID = post_str('return_course_id', 10);
	$pairs = $_POST['prerequisite_pairs'] ?? [];
	if (!is_array($pairs) || count($pairs) < 1 || count($pairs) > 500) {
		$error = 'Select between 1 and 500 prerequisite records to remove.';
	} else {
		$normalizedPairs = [];
		foreach ($pairs as $pair) {
			if (!is_string($pair) || !preg_match('/^([A-Za-z0-9_-]{1,10})\\|([A-Za-z0-9_-]{1,10})$/', $pair, $matches)) {
				$error = 'One or more selected prerequisite records are invalid.';
				break;
			}
			$key = $matches[1] . "\0" . $matches[2];
			if (isset($normalizedPairs[$key])) {
				$error = 'Duplicate prerequisite records were included in the request.';
				break;
			}
			$normalizedPairs[$key] = [$matches[1], $matches[2]];
		}

		if ($error === '') {
			try {
				$pdo->beginTransaction();
				$delete = $pdo->prepare('DELETE FROM Course_Prerequisite WHERE course_ID = ? AND prerequisite_course_ID = ?');
				foreach ($normalizedPairs as [$courseID, $prerequisiteID]) {
					$delete->execute([$courseID, $prerequisiteID]);
					if ($delete->rowCount() !== 1) {
						throw new DomainException('A selected prerequisite record no longer exists. No selected records were removed.');
					}
				}
				audit_log($pdo, 'Delete', 'Course_Prerequisite', 'bulk', count($normalizedPairs) . ' prerequisite link(s) removed.');
				$pdo->commit();
				redirect_with_flash(url('admin/academic.php?tab=prerequisites&course_id=' . rawurlencode($returnCourseID)), 'success', count($normalizedPairs) . ' prerequisite record(s) removed. Associated courses were not deleted.');
			} catch (DomainException $e) {
				if ($pdo->inTransaction()) $pdo->rollBack();
				$error = $e->getMessage();
			} catch (Throwable $e) {
				if ($pdo->inTransaction()) $pdo->rollBack();
				throw $e;
			}
		}
	}
	if ($error !== '') $selectedPrereqCourseID = $returnCourseID;
}
