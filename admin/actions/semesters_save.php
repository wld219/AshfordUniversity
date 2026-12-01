<?php

declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);


// Semester calendar updates. Uses $pdo and $error from admin/semesters.php.
require_write_access();

$action = post_str('action', 20);
$dateErrors = [];
$readDate = static function (string $key, string $label) use (&$dateErrors): ?string {
	$value = trim((string) ($_POST[$key] ?? ''));
	if ($value === '') return null;
	$parsed = calendar_parse_date($value);
	if (!$parsed) {
		$dateErrors[] = $label . ' is invalid. Enter a real date in YYYY-MM-DD format.';
		return null;
	}
	return $parsed->format('Y-m-d');
};
$readGradeDeadline = static function () use (&$dateErrors): ?string {
	$value = trim((string) ($_POST['grade_deadline'] ?? ''));
	if ($value === '') return null;
	if (mb_strlen($value) > 19) {
		$dateErrors[] = 'Grade submission deadline is invalid.';
		return null;
	}
	$parsed = calendar_parse_datetime($value);
	if (!$parsed) {
		$dateErrors[] = 'Grade submission deadline is invalid. Use the date and time shown in the form.';
		return null;
	}
	return $parsed->format('Y-m-d H:i:s');
};
$readCalendarDates = static function () use ($readDate, $readGradeDeadline): array {
	return [
		'semester_start' => $readDate('semester_start', 'Semester start date'),
		'registration_start' => $readDate('registration_start', 'Registration opening date'),
		'registration_end' => $readDate('registration_end', 'Registration closing date'),
		'drop_deadline' => $readDate('drop_deadline', 'Drop deadline'),
		'grade_deadline' => $readGradeDeadline(),
	];
};
$saveError = static function (array $dates, bool $requireAll) use (&$dateErrors, &$error): bool {
	$dateErrors = array_merge($dateErrors, calendar_date_validation_errors($dates, $requireAll));
	if (!$dateErrors) return false;
	$error = implode(' ', array_values(array_unique($dateErrors)));
	return true;
};

if ($action === 'update') {
	$semesterID = post_int('semester_id') ?? 0;
	if ($semesterID <= 0) {
		$error = 'Select a valid semester.';
		return;
	}
	$semester = one($pdo, 'SELECT semester_Name FROM Semester WHERE semester_ID=?', [$semesterID]);
	if (!$semester) {
		$error = 'The selected semester does not exist.';
		return;
	}
	$dates = $readCalendarDates();
	$requireAll = calendar_semester_requires_deadlines(
		$pdo,
		(string) $semester['semester_Name'],
		$dates['semester_start']
	);
	if ($saveError($dates, $requireAll)) return;

	try {
		$pdo->beginTransaction();
		$pdo->prepare(
			'UPDATE Semester
			 SET semester_Start=?, registration_Start=?, registration_End=?,
			     drop_Deadline=?, grade_Deadline=?
			 WHERE semester_ID=?'
		)->execute([
			$dates['semester_start'],
			$dates['registration_start'],
			$dates['registration_end'],
			$dates['drop_deadline'],
			$dates['grade_deadline'],
			$semesterID,
		]);
		audit_log($pdo, 'Update', 'Semester', (string) $semesterID, 'Semester calendar dates updated');
		$pdo->commit();
		redirect_with_flash(url('admin/semesters.php'), 'success', 'Semester settings saved.');
	} catch (Throwable $exception) {
		if ($pdo->inTransaction()) $pdo->rollBack();
		error_log('Semester calendar save failed: ' . $exception->getMessage());
		$error = 'Semester settings were not saved.';
	}
	return;
}

if ($action === 'create') {
	$semesterName = post_str('semester_name', 50);
	$semesterID = post_int('semester_id') ?? 0;
	if ($semesterName === '' || $semesterID <= 0) {
		$error = 'A semester name and numeric ID are required.';
		return;
	}
	$duplicate = one(
		$pdo,
		'SELECT semester_ID FROM Semester WHERE semester_ID=? OR semester_Name=?',
		[$semesterID, $semesterName]
	);
	if ($duplicate) {
		$error = 'That semester ID or name already exists.';
		return;
	}
	$dates = $readCalendarDates();
	$requireAll = calendar_semester_requires_deadlines($pdo, $semesterName, $dates['semester_start']);
	if ($saveError($dates, $requireAll)) return;

	try {
		$pdo->beginTransaction();
		$pdo->prepare(
			'INSERT INTO Semester
			 (semester_ID,semester_Name,semester_Start,registration_Start,registration_End,drop_Deadline,grade_Deadline)
			 VALUES (?,?,?,?,?,?,?)'
		)->execute([
			$semesterID,
			$semesterName,
			$dates['semester_start'],
			$dates['registration_start'],
			$dates['registration_end'],
			$dates['drop_deadline'],
			$dates['grade_deadline'],
		]);
		audit_log($pdo, 'Create', 'Semester', (string) $semesterID, 'Semester created with calendar dates');
		$pdo->commit();
		redirect_with_flash(url('admin/semesters.php'), 'success', 'Semester created.');
	} catch (Throwable $exception) {
		if ($pdo->inTransaction()) $pdo->rollBack();
		error_log('Semester creation failed: ' . $exception->getMessage());
		$error = 'The semester was not created.';
	}
}
