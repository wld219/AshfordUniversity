<?php
declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);

$availableGrades = ['A', 'A-', 'B+', 'B', 'B-', 'C+', 'C', 'C-', 'D+', 'D', 'F'];
?>
<section class="ac-program-pane" id="ac-program-panel-requirements" role="tabpanel" aria-labelledby="ac-program-tab-requirements" data-program-panel="requirements" <?= $programTab !== 'requirements' ? 'hidden' : '' ?>>
	<div class="ac-program-pane-head">
		<div><h3>Manage Requirements</h3><p>Add and maintain course requirements for a major or minor.</p></div>
	</div>
	<form method="get" action="academic.php" class="ac-program-selection" id="ac-requirement-program-select">
		<input type="hidden" name="tab" value="programs">
		<input type="hidden" name="program_tab" value="requirements">
		<div class="ac-field">
			<label for="ac-requirement-type">Program type</label>
			<select name="requirement_type" id="ac-requirement-type">
				<option value="major" <?= $requirementType === 'major' ? 'selected' : '' ?>>Major</option>
				<option value="minor" <?= $requirementType === 'minor' ? 'selected' : '' ?>>Minor</option>
			</select>
		</div>
		<div class="ac-field ac-program-choice-search">
			<label for="ac-program-choice-filter">Find a program</label>
			<input type="search" id="ac-program-choice-filter" placeholder="Search by program name or ID" aria-label="Search programs by name or ID">
		</div>
		<div class="ac-field ac-program-choice-select">
			<label for="ac-requirement-program">Program</label>
			<select name="selected_program_id" id="ac-requirement-program" <?= $requirementType === 'major' ? 'data-program-source="major"' : 'data-program-source="minor"' ?>>
				<option value="">Select a program</option>
				<?php foreach (($requirementType === 'major' ? $allMajors : $allMinors) as $program): ?>
					<option value="<?= e((string) $program['program_ID']) ?>" data-search="<?= e(strtolower($program['program_ID'] . ' ' . $program['program_Name'] . ' ' . $program['dept_Name'])) ?>" <?= $selectedProgramID === (int) $program['program_ID'] ? 'selected' : '' ?>><?= e($program['program_Name']) ?> (<?= e((string) $program['program_ID']) ?>)</option>
				<?php endforeach; ?>
			</select>
		</div>
	</form>
	<?php if ($selectedProgram !== null): ?>
		<div class="ac-program-detail-strip" aria-label="Selected program details">
			<div><span>Program ID</span><strong><?= e((string) $selectedProgram['program_ID']) ?></strong></div>
			<div><span>Department</span><strong><?= e($selectedProgram['dept_Name']) ?></strong></div>
			<div><span>Requirements</span><strong><?= number_format(count($programRequirements)) ?></strong></div>
		</div>
		<?php if ($isFullAccess): ?>
		<form method="post" action="academic.php?tab=programs" class="ac-requirement-add" id="ac-requirement-add-form">
			<?= csrf_field() ?>
			<input type="hidden" name="action" value="add_requirements">
			<input type="hidden" name="program_tab" value="requirements">
			<input type="hidden" name="program_type" value="<?= e($requirementType) ?>">
			<input type="hidden" name="selected_program_id" value="<?= e((string) $selectedProgramID) ?>">
			<div class="ac-program-pane-head ac-requirement-add-head"><h4>Add Course Requirements</h4><span>Course requirements may come from any department.</span></div>
			<div class="ac-program-add-grid">
				<div class="ac-field ac-program-course-select">
					<label for="ac-course-requirement-search">Search courses</label>
					<input type="search" id="ac-course-requirement-search" placeholder="Search by course ID, name, or department" autocomplete="off">
					<div class="ac-program-course-list" id="ac-program-course-list" aria-label="Available courses">
						<?php foreach ($courseOptions as $course): ?>
							<label class="ac-program-course-option" data-course-option data-search="<?= e(strtolower($course['course_ID'] . ' ' . $course['course_Name'] . ' ' . $course['dept_Name'])) ?>">
								<input type="checkbox" name="course_ids[]" value="<?= e($course['course_ID']) ?>">
								<span><strong><?= e($course['course_ID']) ?></strong><span><?= e($course['course_Name']) ?></span><small><?= e($course['dept_Name']) ?></small></span>
							</label>
						<?php endforeach; ?>
					</div>
					<div class="ac-program-selected-count" id="ac-program-selected-count" role="status" aria-live="polite">0 courses selected</div>
				</div>
				<div class="ac-field ac-program-grade-control">
					<label for="ac-requirement-grade">Minimum grade</label>
					<select name="min_grade" id="ac-requirement-grade">
						<?php foreach ($availableGrades as $grade): ?><option value="<?= e($grade) ?>" <?= $grade === 'C' ? 'selected' : '' ?>><?= e($grade) ?></option><?php endforeach; ?>
					</select>
					<p>Applied to every selected course.</p>
					<button type="submit" class="ac-primary" id="ac-add-requirement-submit" disabled>Add Selected Courses</button>
				</div>
			</div>
		</form>
		<?php endif; ?>

		<div class="ac-program-requirements-head">
			<h4>Existing Requirements</h4>
			<?php if ($isFullAccess && $programRequirements !== []): ?>
				<div class="ac-program-bulk-tools"><span id="ac-requirement-selected-label">0 selected</span><button type="submit" form="ac-remove-requirements-form" class="ac-delete-button" id="ac-remove-selected-requirements" disabled>Remove Selected</button><button type="button" class="ac-cancel-button" id="ac-clear-requirement-selection">Clear Selection</button></div>
			<?php endif; ?>
		</div>
		<?php if ($programRequirements === []): ?>
			<div class="ac-program-empty"><strong>No requirements configured.</strong><span>Select courses above to add requirements to this program.</span></div>
		<?php else: ?>
			<?php if ($isFullAccess): ?>
				<form method="post" action="academic.php?tab=programs" id="ac-remove-requirements-form">
					<?= csrf_field() ?><input type="hidden" name="action" value="remove_requirements_bulk"><input type="hidden" name="program_tab" value="requirements"><input type="hidden" name="program_type" value="<?= e($requirementType) ?>"><input type="hidden" name="selected_program_id" value="<?= e((string) $selectedProgramID) ?>">
				</form>
			<?php endif; ?>
			<div class="ac-table-shell ac-program-table-shell"><div class="ac-table-scroll"><table class="ac-course-table ac-program-table" data-as-ui-ready="1">
				<thead><tr>
					<?php if ($isFullAccess): ?><th scope="col" class="ac-program-checkbox-col"><label class="sr-only" for="ac-select-all-requirements">Select all requirements</label><input type="checkbox" id="ac-select-all-requirements" aria-label="Select all requirements"></th><?php endif; ?>
					<th scope="col">Course ID</th><th scope="col">Course Name</th><th scope="col">Department</th><th scope="col">Minimum grade</th><?php if ($isFullAccess): ?><th scope="col">Actions</th><?php endif; ?>
				</tr></thead>
				<tbody>
				<?php foreach ($programRequirements as $requirement): $formID = 'ac-update-requirement-' . substr(hash('sha256', (string) $requirement['course_ID']), 0, 12); $deleteFormID = $formID . '-remove'; ?>
					<tr>
						<?php if ($isFullAccess): ?><td class="ac-program-checkbox-col"><input type="checkbox" class="ac-requirement-row-check" form="ac-remove-requirements-form" name="course_ids[]" value="<?= e($requirement['course_ID']) ?>" aria-label="Select <?= e($requirement['course_ID']) ?>"></td><?php endif; ?>
						<td><?= e($requirement['course_ID']) ?></td><td class="ac-course-name"><?= e($requirement['course_Name']) ?></td><td><?= e($requirement['dept_Name']) ?></td>
						<td>
							<?php if ($isFullAccess): ?>
								<select form="<?= e($formID) ?>" name="min_grade" aria-label="Minimum grade for <?= e($requirement['course_ID']) ?>">
									<?php foreach ($availableGrades as $grade): ?><option value="<?= e($grade) ?>" <?= strtoupper((string) $requirement['min_Grade_Req']) === $grade ? 'selected' : '' ?>><?= e($grade) ?></option><?php endforeach; ?>
								</select>
							<?php else: ?><?= e($requirement['min_Grade_Req']) ?><?php endif; ?>
						</td>
						<?php if ($isFullAccess): ?>
							<td class="ac-program-row-actions">
								<form method="post" action="academic.php?tab=programs" id="<?= e($formID) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="update_requirement"><input type="hidden" name="program_tab" value="requirements"><input type="hidden" name="program_type" value="<?= e($requirementType) ?>"><input type="hidden" name="selected_program_id" value="<?= e((string) $selectedProgramID) ?>"><input type="hidden" name="course_id" value="<?= e($requirement['course_ID']) ?>"><button type="submit" class="ac-edit">Save</button></form>
								<form method="post" action="academic.php?tab=programs" id="<?= e($deleteFormID) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="remove_requirement"><input type="hidden" name="program_tab" value="requirements"><input type="hidden" name="program_type" value="<?= e($requirementType) ?>"><input type="hidden" name="selected_program_id" value="<?= e((string) $selectedProgramID) ?>"><input type="hidden" name="course_id" value="<?= e($requirement['course_ID']) ?>"><button type="submit" class="ac-delete-button ac-delete-compact">Remove</button></form>
							</td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table></div></div>
		<?php endif; ?>
	<?php elseif ($selectedProgramID > 0): ?>
		<div class="ac-program-empty"><strong>Program not found.</strong><span>Choose an existing program to manage its requirements.</span></div>
	<?php else: ?>
		<div class="ac-program-empty"><strong>Select a program to continue.</strong><span>Choose a major or minor to see and manage its course requirements.</span></div>
	<?php endif; ?>
</section>
