<?php

declare(strict_types=1);

// Registration action: check every rule, then register with a row lock so
// two students cannot claim the same last seat.
// Uses $pdo, $studentID from the entry point.

// ASHFORD_ADD_DROP_V1: existing forms default to Add for compatibility.
$registrationAction = (string) ($_POST['registration_action'] ?? 'add');
if (!in_array($registrationAction, ['add', 'drop', 'waitlist'], true)) {
    $_SESSION['flash'] = ['type' => 'error', 'message' => 'Invalid registration action.'];
    header('Location: registration.php?semester=' . rawurlencode((string) ($_POST['return_semester'] ?? '')));
    exit;
}
if ($registrationAction === 'drop') {
    try {
        if ($crn <= 0) {
            throw new RuntimeException('Please select a valid course section.');
        }
        $pdo->beginTransaction();
        // Lock section first, matching the Add transaction's lock ordering.
        $section = one($pdo,
            'SELECT cs.semester_ID, cs.is_Cancelled, cs.course_ID,
                    COALESCE(l.avail_Seats,b.no_Of_Workstations,0) AS room_capacity
             FROM Course_Section cs
             LEFT JOIN Lecture l ON l.lecture_ID=cs.lecture_ID
             LEFT JOIN Lab b ON b.lab_ID=cs.lab_ID
             WHERE cs.CRN = ? FOR UPDATE',
            [$crn]);
        if (!$section) {
            throw new RuntimeException('Course section not found.');
        }
        $semesterID = (int) $section['semester_ID'];
        if ((int) $section['is_Cancelled'] === 1) {
            throw new RuntimeException('Canceled sections cannot be changed through registration.');
        }
        [$dropOpen, $dropMessage] = drop_window_status($pdo, $semesterID);
        if (!$dropOpen) {
            throw new RuntimeException($dropMessage);
        }
        one($pdo, 'SELECT student_ID FROM Student WHERE student_ID=? FOR UPDATE', [$studentID]);
        $enrollment = one($pdo,
            'SELECT Grade,midterm_Grade,midterm_Submitted_At FROM Enrollment
             WHERE student_ID = ? AND CRN = ? AND semester_ID = ? FOR UPDATE',
            [$studentID, $crn, $semesterID]);
        if (!$enrollment) {
            throw new RuntimeException('You are not enrolled in this course section.');
        }
        if (trim((string) ($enrollment['Grade'] ?? '')) !== ''
            || trim((string) ($enrollment['midterm_Grade'] ?? '')) !== ''
            || $enrollment['midterm_Submitted_At'] !== null) {
            throw new RuntimeException('A course with a recorded grade cannot be dropped here.');
        }
        $history = one($pdo,
            'SELECT 1 FROM Student_History WHERE student_ID = ? AND CRN = ? LIMIT 1',
            [$studentID, $crn]);
        if ($history) {
            throw new RuntimeException('This section is linked to completed academic history and cannot be dropped here.');
        }
        $protectedRecord = one($pdo,
            'SELECT 1 FROM Attendance WHERE student_ID=? AND CRN=? LIMIT 1', [$studentID, $crn])
            ?? one($pdo, 'SELECT 1 FROM Midterm_Grade WHERE student_ID=? AND CRN=? LIMIT 1', [$studentID, $crn])
            ?? one($pdo, 'SELECT 1 FROM Final_Grade WHERE student_ID=? AND CRN=? LIMIT 1', [$studentID, $crn])
            ?? one($pdo, 'SELECT 1 FROM Overall_Grade WHERE student_ID=? AND CRN=? LIMIT 1', [$studentID, $crn])
            ?? one($pdo, 'SELECT 1 FROM Grade_Exception WHERE student_ID=? AND CRN=? LIMIT 1', [$studentID, $crn])
            ?? one($pdo, 'SELECT 1 FROM Final_Grade_Correction_Request WHERE student_ID=? AND CRN=? LIMIT 1', [$studentID, $crn]);
        if ($protectedRecord) {
            throw new RuntimeException('Attendance or grade records protect this enrollment from removal.');
        }
        $delete = $pdo->prepare(
            'DELETE FROM Enrollment WHERE student_ID = ? AND CRN = ? AND semester_ID = ?'
        );
        $delete->execute([$studentID, $crn, $semesterID]);
        if ($delete->rowCount() !== 1) {
            throw new RuntimeException('The enrollment could not be removed.');
        }
        $capacityRow = one($pdo,
            'SELECT COALESCE(l.avail_Seats, b.no_Of_Workstations) AS capacity
             FROM Course_Section cs
             LEFT JOIN Lecture l ON l.lecture_ID = cs.lecture_ID
             LEFT JOIN Lab b ON b.lab_ID = cs.lab_ID
             WHERE cs.CRN = ? AND cs.semester_ID = ?',
            [$crn, $semesterID]);
        $remainingRow = one($pdo,
            'SELECT COUNT(*) AS enrolled FROM Enrollment WHERE CRN = ? AND semester_ID = ?',
            [$crn, $semesterID]);
        $availableSeats = $capacityRow && $capacityRow['capacity'] !== null
            ? max(0, min(10, (int)$capacityRow['capacity']) - (int)($remainingRow['enrolled'] ?? 0))
            : 0;
        $pdo->prepare(
            'UPDATE Course_Section SET available_Seats = ? WHERE CRN = ? AND semester_ID = ?'
        )->execute([$availableSeats, $crn, $semesterID]);
        $pdo->commit();
        try {
            audit_log($pdo, 'Delete', 'Enrollment', (string) $crn, 'Student course drop');
        } catch (Throwable $auditError) {
            error_log('Drop audit failed: ' . $auditError->getMessage());
        }
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Course dropped successfully.'];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Drop request: ' . $error->getMessage());
        $_SESSION['flash'] = ['type' => 'error', 'message' => $error instanceof RuntimeException
            ? $error->getMessage() : 'Course drop could not be completed.'];
    }
    header('Location: registration.php?semester=' . rawurlencode((string) ($_POST['return_semester'] ?? '')));
    exit;
}

if ($registrationAction === 'waitlist') {
    try {
        if ($crn <= 0) {
            throw new RuntimeException('Please select a valid course section.');
        }
        $pdo->beginTransaction();
        $section = one($pdo,
            'SELECT cs.semester_ID, cs.available_Seats, cs.is_Cancelled,
                    COALESCE(l.avail_Seats,b.no_Of_Workstations,0) AS room_capacity,
                    s.semester_Name
             FROM Course_Section cs
             JOIN Semester s ON s.semester_ID=cs.semester_ID
             LEFT JOIN Lecture l ON l.lecture_ID=cs.lecture_ID
             LEFT JOIN Lab b ON b.lab_ID=cs.lab_ID
             WHERE cs.CRN=? FOR UPDATE', [$crn]);
        if (!$section) {
            throw new RuntimeException('Course section not found.');
        }
        $semesterID = (int) $section['semester_ID'];
        if (!in_array((string) $section['semester_Name'], ['Fall 2026', 'Spring 2027'], true) || (int) $section['is_Cancelled'] === 1) {
            throw new RuntimeException('This section is not open for current registration.');
        }
        [$registrationOpen, , $registrationMessage] = registration_window_status($pdo, $semesterID);
        if (!$registrationOpen) throw new RuntimeException($registrationMessage);
        one($pdo, 'SELECT student_ID FROM Student WHERE student_ID=? FOR UPDATE', [$studentID]);
        $actualCount = (int) (one($pdo, 'SELECT COUNT(*) total FROM Enrollment WHERE CRN=? AND semester_ID=?', [$crn,$semesterID])['total'] ?? 0);
        $effectiveCapacity = min(10, max(0, (int) $section['room_capacity']));
        if ($actualCount < $effectiveCapacity) {
            throw new RuntimeException('This section still has open seats. Register instead of waitlisting.');
        }
        [$eligible, $eligibilityMessage] = registration_check($pdo, $studentID, $crn, false);
        if (!$eligible) throw new RuntimeException($eligibilityMessage);
        // Check already registered
        $already = one($pdo,
            'SELECT 1 FROM Enrollment WHERE student_ID = ? AND CRN = ? AND semester_ID = ?',
            [$studentID, $crn, $semesterID]);
        if ($already) {
            throw new RuntimeException('You are already registered for this section.');
        }
        // Check already waitlisted
        $alreadyWaitlisted = one($pdo,
            'SELECT 1 FROM Waitlist WHERE student_ID = ? AND CRN = ? AND semester_ID = ? AND enrolled_At IS NULL',
            [$studentID, $crn, $semesterID]);
        if ($alreadyWaitlisted) {
            throw new RuntimeException('You are already on the waitlist for this section.');
        }
        // Get next position
        $maxPos = one($pdo,
            'SELECT COALESCE(MAX(position), 0) AS maxPos FROM Waitlist WHERE CRN = ? AND semester_ID = ? AND enrolled_At IS NULL',
            [$crn, $semesterID]);
        $nextPos = (int) ($maxPos['maxPos'] ?? 0) + 1;
        $pdo->prepare(
            'INSERT INTO Waitlist (student_ID, CRN, semester_ID, position)
             VALUES (?, ?, ?, ?)'
        )->execute([$studentID, $crn, $semesterID, $nextPos]);
        audit_log($pdo, 'Create', 'Waitlist', (string) $crn, 'Student waitlisted for section');
        $pdo->commit();
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'You have been added to the waitlist. You will be notified if a seat opens.'];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Waitlist request: ' . $error->getMessage());
        $_SESSION['flash'] = ['type' => 'error', 'message' => $error instanceof RuntimeException
            ? $error->getMessage() : 'Could not add to waitlist.'];
    }
    header('Location: registration.php?semester=' . rawurlencode((string) ($_POST['return_semester'] ?? '')));
    exit;
}

$canRegister = false;

if ($crn > 0) {

		[$canRegister, $message] = registration_check(
		$pdo,
		$studentID,
		$crn,
		false
	);

	if ($canRegister) {

		try {

			$pdo->beginTransaction();

			// Lock the section row so two students cannot claim the
			// last remaining seat at the same time.
			$section = one(
				$pdo,
				"SELECT cs.semester_ID,cs.available_Seats,cs.is_Cancelled,
					COALESCE(l.avail_Seats,b.no_Of_Workstations,0) AS room_capacity,
					s.semester_Name
				FROM Course_Section cs
				JOIN Semester s ON s.semester_ID=cs.semester_ID
				LEFT JOIN Lecture l ON l.lecture_ID=cs.lecture_ID
				LEFT JOIN Lab b ON b.lab_ID=cs.lab_ID
				WHERE cs.CRN = ?
				FOR UPDATE",
				[$crn]
			);

			if (!$section) {

				$pdo->rollBack();

				$_SESSION['flash'] = [
					'type' => 'error',
					'message' => 'This course section no longer exists.'
				];

			} elseif ((int) $section['is_Cancelled'] === 1 || !in_array((string) $section['semester_Name'], ['Fall 2026','Spring 2027'], true)) {

				$pdo->rollBack();

				$_SESSION['flash'] = [
					'type' => 'error',
					'message' => 'This course section is not open for registration.'
				];

			} else {

				// Serialize registrations for this student and recheck time conflicts
				// inside the transaction to prevent concurrent requests from bypassing
				// the schedule validator.
				one(
					$pdo,
					"SELECT student_ID FROM Student WHERE student_ID = ? FOR UPDATE",
					[$studentID]
				);

				$lockedSection = registration_section($pdo, $crn);
				[$transactionEligible, $transactionMessage] = registration_check($pdo, $studentID, $crn, false);
				$actualCount = (int) (one($pdo, 'SELECT COUNT(*) total FROM Enrollment WHERE CRN=? AND semester_ID=?', [$crn,(int)$section['semester_ID']])['total'] ?? 0);
				$effectiveCapacity = min(10, max(0, (int) $section['room_capacity']));
				if (!$lockedSection || !$transactionEligible || $actualCount >= $effectiveCapacity) {
					$pdo->rollBack();
					$_SESSION['flash'] = [
						'type' => 'error',
						'message' => $actualCount >= $effectiveCapacity
							? 'This course section is full.'
							: ($transactionEligible ? 'Course section not found.' : $transactionMessage)
					];

				} else {

					// Add the student to the course
					$pdo->prepare(
						"INSERT INTO Enrollment
							(student_ID, CRN, semester_ID)
						VALUES (?, ?, ?)"
					)->execute([
						$studentID,
						$crn,
						$section['semester_ID']
					]);

					// Recompute available capacity from authoritative room capacity
					// and enrollment rows while the section lock is held.
					$pdo->prepare(
						"UPDATE Course_Section
						SET available_Seats = ?
						WHERE CRN = ? AND semester_ID = ?"
					)->execute([max(0, $effectiveCapacity - $actualCount - 1), $crn, (int)$section['semester_ID']]);

					$pdo->commit();

					audit_log(
						$pdo,
						'Create',
						'Enrollment',
						(string) $crn,
						'Student registration'
					);

					$_SESSION['flash'] = [
						'type' => 'success',
						'message' => 'Course registration successful.'
					];
				}
			}

		} catch (Throwable $error) {

			if ($pdo->inTransaction()) {
				$pdo->rollBack();
			}

			error_log('Registration failed: ' . $error->getMessage());

			$_SESSION['flash'] = [
				'type' => 'error',
				'message' => 'Registration could not be completed.'
			];
		}

	} else {

		$_SESSION['flash'] = [
			'type' => 'error',
			'message' => $message
		];
	}
}

header('Location: registration.php?semester=' . rawurlencode((string) ($_POST['return_semester'] ?? '')));
exit;
