<?php

declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);


require_write_access();

$programType = post_str('program_type', 10);
$programDefinitions = [
	'major' => ['Major', 'major_ID', 'major_Name', 'Major_Requirement', 'Student_Major'],
	'minor' => ['Minor', 'minor_ID', 'minor_Name', 'Minor_Requirement', 'Student_Minor'],
];
$programDefinition = $programDefinitions[$programType] ?? null;
$programReturnTab = post_str('program_tab', 20);
$safeTab = in_array($programReturnTab, ['majors', 'minors', 'create', 'requirements'], true) ? $programReturnTab : 'majors';
$redirectProgramTab = static function (string $innerTab, string $messageType, string $message, string $type = 'major', int $programID = 0): never {
	$query = ['tab' => 'programs', 'program_tab' => $innerTab];
	if (in_array($type, ['major', 'minor'], true)) $query['requirement_type'] = $type;
	if ($programID > 0) $query['selected_program_id'] = $programID;
	redirect_with_flash(url('admin/academic.php?' . http_build_query($query)), $messageType, $message);
};

if ($action === 'save_program') {
	if ($programDefinition === null) {
		$error = 'Choose Major or Minor.';
	} else {
		[$table, $idColumn, $nameColumn] = $programDefinition;
		$programID = post_int('program_id') ?? 0;
		$editID = post_int('edit_program_id') ?? 0;
		$name = trim(post_str('program_name', 100));
		$deptID = post_int('dept_id') ?? 0;
		if ($programID < 1 || $name === '' || $deptID < 1) {
			$error = 'Program ID, name, and department are required.';
		} elseif ($editID > 0 && $programID !== $editID) {
			$error = 'Program IDs cannot be changed.';
		} elseif (one($pdo, 'SELECT dept_ID FROM Department WHERE dept_ID = ?', [$deptID]) === null) {
			$error = 'Choose a valid department.';
		} else {
			$lockName = 'program_name_' . substr(hash('sha256', $programType . '|' . $deptID . '|' . mb_strtolower($name, 'UTF-8')), 0, 48);
			$lock = one($pdo, 'SELECT GET_LOCK(?, 5) AS acquired', [$lockName]);
			if ((int) ($lock['acquired'] ?? 0) !== 1) {
				$error = 'Another program with these details is being saved. Please try again.';
			} else {
				try {
					$pdo->beginTransaction();
					if ($editID > 0) {
						$current = one($pdo, "SELECT {$idColumn}, {$nameColumn}, dept_ID FROM {$table} WHERE {$idColumn} = ? FOR UPDATE", [$editID]);
						if ($current === null) {
							$error = 'The program no longer exists.';
						} else {
							$duplicate = one($pdo, "SELECT {$idColumn} FROM {$table} WHERE dept_ID = ? AND LOWER(TRIM({$nameColumn})) = LOWER(?) AND {$idColumn} <> ? LIMIT 1", [$deptID, $name, $editID]);
							if ($duplicate !== null) {
								$error = 'A program with this name already exists in the selected department.';
							} else {
								$pdo->prepare("UPDATE {$table} SET {$nameColumn} = ?, dept_ID = ? WHERE {$idColumn} = ?")->execute([$name, $deptID, $editID]);
								if ((string) $current[$nameColumn] !== $name || (int) $current['dept_ID'] !== $deptID) audit_log($pdo, 'Update', $table, (string) $editID, 'Program details updated');
								$pdo->commit();
								$redirectProgramTab($programType === 'major' ? 'majors' : 'minors', 'success', ucfirst($programType) . ' updated.');
							}
						}
					} else {
						$existingID = one($pdo, "SELECT {$idColumn} FROM {$table} WHERE {$idColumn} = ? FOR UPDATE", [$programID]);
						$duplicateName = one($pdo, "SELECT {$idColumn} FROM {$table} WHERE dept_ID = ? AND LOWER(TRIM({$nameColumn})) = LOWER(?) LIMIT 1", [$deptID, $name]);
						if ($existingID !== null) {
							$error = 'That program ID is already taken.';
						} elseif ($duplicateName !== null) {
							$error = 'A program with this name already exists in the selected department.';
						} else {
							$pdo->prepare("INSERT INTO {$table} ({$idColumn}, {$nameColumn}, dept_ID) VALUES (?, ?, ?)")->execute([$programID, $name, $deptID]);
							audit_log($pdo, 'Create', $table, (string) $programID, 'Program created');
							$pdo->commit();
							$redirectProgramTab($programType === 'major' ? 'majors' : 'minors', 'success', ucfirst($programType) . ' created.');
						}
					}
					if ($pdo->inTransaction()) $pdo->rollBack();
				} catch (PDOException $e) {
					if ($pdo->inTransaction()) $pdo->rollBack();
					if ($e->getCode() === '23000') $error = 'That program ID or name is already in use.';
					else throw $e;
				} finally {
					one($pdo, 'SELECT RELEASE_LOCK(?) AS released', [$lockName]);
				}
			}
		}
	}
}

if ($action === 'delete_program') {
	if ($programDefinition === null) {
		$error = 'Choose a valid program type.';
	} else {
		[$table, $idColumn, $nameColumn, $requirementTable, $studentProgramTable] = $programDefinition;
		$programID = post_int('program_id') ?? 0;
		if ($programID < 1) {
			$error = 'Choose a valid program.';
		} else {
			try {
				$pdo->beginTransaction();
				$program = one($pdo, "SELECT {$idColumn} AS program_ID, {$nameColumn} AS program_Name FROM {$table} WHERE {$idColumn} = ? FOR UPDATE", [$programID]);
				if ($program === null) {
					$error = 'The program no longer exists.';
				} else {
					$studentCount = (int) (one($pdo, "SELECT COUNT(*) AS total FROM {$studentProgramTable} WHERE {$idColumn} = ?", [$programID])['total'] ?? 0);
					$requirementCount = (int) (one($pdo, "SELECT COUNT(*) AS total FROM {$requirementTable} WHERE {$idColumn} = ?", [$programID])['total'] ?? 0);
					$directStudentCount = $programType === 'major'
						? (int) (one($pdo, 'SELECT COUNT(*) AS total FROM Student WHERE major_ID = ?', [$programID])['total'] ?? 0)
						: 0;
					if ($studentCount > 0 || $directStudentCount > 0 || $requirementCount > 0) {
						$error = 'This program cannot be deleted because it has protected academic dependencies (' . ($studentCount + $directStudentCount) . ' student links and ' . $requirementCount . ' course requirements). Remove permitted requirements or resolve student references first.';
					} else {
						$pdo->prepare("DELETE FROM {$table} WHERE {$idColumn} = ?")->execute([$programID]);
						audit_log($pdo, 'Delete', $table, (string) $programID, 'Program deleted without academic dependencies');
						$pdo->commit();
						$redirectProgramTab($programType === 'major' ? 'majors' : 'minors', 'success', ucfirst($programType) . ' deleted.');
					}
				}
				if ($pdo->inTransaction()) $pdo->rollBack();
			} catch (PDOException $e) {
				if ($pdo->inTransaction()) $pdo->rollBack();
				if ($e->getCode() === '23000') $error = 'This program is still referenced by academic records and cannot be deleted.';
				else throw $e;
			}
		}
	}
}

if ($action === 'add_requirements') {
	if ($programDefinition === null) {
		$error = 'Choose a valid program type.';
	} else {
		[$table, $idColumn, $nameColumn, $requirementTable] = $programDefinition;
		$programID = post_int('selected_program_id') ?? 0;
		$courseIDs = $_POST['course_ids'] ?? [];
		$grade = strtoupper(trim(post_str('min_grade', 5)));
		if (!is_array($courseIDs)) $courseIDs = [];
		$courseIDs = array_map(static fn($id): string => trim((string) $id), $courseIDs);
		if ($programID < 1 || $courseIDs === [] || grade_points($grade) === null) {
			$error = 'Choose a program, at least one course, and a valid minimum grade.';
		} elseif (count(array_unique($courseIDs)) !== count($courseIDs)) {
			$error = 'The selection contains duplicate courses.';
		} else {
			try {
				$pdo->beginTransaction();
				$program = one($pdo, "SELECT {$idColumn} FROM {$table} WHERE {$idColumn} = ? FOR UPDATE", [$programID]);
				if ($program === null) {
					$error = 'Choose an existing program.';
				} else {
					$placeholders = implode(',', array_fill(0, count($courseIDs), '?'));
					$validCourses = all_rows($pdo, "SELECT course_ID FROM Course WHERE course_ID IN ({$placeholders})", $courseIDs);
					$validIDs = array_column($validCourses, 'course_ID');
					if (count($validIDs) !== count($courseIDs)) {
						$error = 'One or more selected courses no longer exist.';
					} else {
						$existing = all_rows($pdo, "SELECT course_ID FROM {$requirementTable} WHERE {$idColumn} = ? AND course_ID IN ({$placeholders}) FOR UPDATE", array_merge([$programID], $courseIDs));
						if ($existing !== []) {
							$error = 'One or more selected courses are already requirements for this program.';
						} else {
						$insert = $pdo->prepare("INSERT INTO {$requirementTable} ({$idColumn}, course_ID, min_Grade_Req) VALUES (?, ?, ?)");
						foreach ($courseIDs as $courseID) $insert->execute([$programID, $courseID, $grade]);
						audit_log($pdo, 'Create', $requirementTable, (string) $programID, count($courseIDs) . ' course requirement(s) added');
						$pdo->commit();
						$redirectProgramTab('requirements', 'success', count($courseIDs) . ' requirement(s) added.', $programType, $programID);
					}
				}
				}
				if ($pdo->inTransaction()) $pdo->rollBack();
			} catch (PDOException $e) {
				if ($pdo->inTransaction()) $pdo->rollBack();
				if ($e->getCode() === '23000') $error = 'A selected requirement already exists or is invalid.';
				else throw $e;
			}
		}
	}
}

if ($action === 'update_requirement') {
	if ($programDefinition === null) {
		$error = 'Choose a valid program type.';
	} else {
		[, $idColumn, , $requirementTable] = $programDefinition;
		$programID = post_int('selected_program_id') ?? 0;
		$courseID = post_str('course_id', 10);
		$grade = strtoupper(trim(post_str('min_grade', 5)));
		if ($programID < 1 || $courseID === '' || grade_points($grade) === null) {
			$error = 'Choose a valid requirement and minimum grade.';
		} else {
			try {
				$pdo->beginTransaction();
				$requirement = one($pdo, "SELECT min_Grade_Req FROM {$requirementTable} WHERE {$idColumn} = ? AND course_ID = ? FOR UPDATE", [$programID, $courseID]);
				if ($requirement === null) {
					$error = 'The requirement no longer exists.';
				} elseif ((string) $requirement['min_Grade_Req'] !== $grade) {
					$pdo->prepare("UPDATE {$requirementTable} SET min_Grade_Req = ? WHERE {$idColumn} = ? AND course_ID = ?")->execute([$grade, $programID, $courseID]);
					audit_log($pdo, 'Update', $requirementTable, (string) $programID, 'Minimum grade updated for ' . $courseID);
					$pdo->commit();
					$redirectProgramTab('requirements', 'success', 'Requirement updated.', $programType, $programID);
				} else {
					$pdo->commit();
					$redirectProgramTab('requirements', 'success', 'No requirement changes were needed.', $programType, $programID);
				}
				if ($pdo->inTransaction()) $pdo->rollBack();
			} catch (PDOException $e) {
				if ($pdo->inTransaction()) $pdo->rollBack();
				throw $e;
			}
		}
	}
}

if (in_array($action, ['remove_requirement', 'remove_requirements_bulk'], true)) {
	if ($programDefinition === null) {
		$error = 'Choose a valid program type.';
	} else {
		[, $idColumn, , $requirementTable] = $programDefinition;
		$programID = post_int('selected_program_id') ?? 0;
		$courseIDs = $action === 'remove_requirement' ? [post_str('course_id', 10)] : ($_POST['course_ids'] ?? []);
		if (!is_array($courseIDs)) $courseIDs = [];
		$courseIDs = array_values(array_unique(array_filter(array_map(static fn($id): string => trim((string) $id), $courseIDs), static fn($id): bool => $id !== '')));
		if ($programID < 1 || $courseIDs === []) {
			$error = 'Select at least one requirement to remove.';
		} else {
			try {
				$pdo->beginTransaction();
				$existingProgram = one($pdo, "SELECT {$idColumn} FROM " . ($programType === 'major' ? 'Major' : 'Minor') . " WHERE {$idColumn} = ? FOR UPDATE", [$programID]);
				if ($existingProgram === null) {
					$error = 'The selected program no longer exists.';
				} else {
					$delete = $pdo->prepare("DELETE FROM {$requirementTable} WHERE {$idColumn} = ? AND course_ID = ?");
					$deleted = 0;
					foreach ($courseIDs as $courseID) {
						$delete->execute([$programID, $courseID]);
						$deleted += $delete->rowCount();
					}
					if ($deleted !== count($courseIDs)) {
						$error = 'One or more selected requirements no longer exist; no records were removed.';
					} else {
						audit_log($pdo, 'Delete', $requirementTable, (string) $programID, $deleted . ' requirement(s) removed');
						$pdo->commit();
						$redirectProgramTab('requirements', 'success', $deleted . ' requirement(s) removed.', $programType, $programID);
					}
				}
				if ($pdo->inTransaction()) $pdo->rollBack();
			} catch (PDOException $e) {
				if ($pdo->inTransaction()) $pdo->rollBack();
				throw $e;
			}
		}
	}
}
