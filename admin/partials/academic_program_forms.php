<?php
declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);

?>
<section class="ac-program-pane" id="ac-program-panel-create" role="tabpanel" aria-labelledby="ac-program-tab-create" data-program-panel="create" <?= $programTab !== 'create' ? 'hidden' : '' ?>>
	<div class="ac-program-pane-head">
		<div>
			<h3><?= (int) $programDraft['edit_id'] > 0 ? 'Edit Program' : 'Create Program' ?></h3>
			<p><?= (int) $programDraft['edit_id'] > 0 ? 'Update the program name or department.' : 'Add a major or minor to the academic catalog.' ?></p>
		</div>
	</div>
	<?php if (!$isFullAccess): ?>
		<p class="ac-program-readonly">This workspace is read-only. Full-Access administrators can create or edit programs.</p>
	<?php else: ?>
		<form method="post" action="academic.php?tab=programs" id="ac-program-form" class="ac-program-form">
			<?= csrf_field() ?>
			<input type="hidden" name="action" value="save_program">
			<input type="hidden" name="program_tab" value="create">
			<input type="hidden" name="edit_program_id" value="<?= e((string) $programDraft['edit_id']) ?>">
			<div class="ac-program-form-grid">
				<div class="ac-field">
					<label for="ac-program-type">Program type <span aria-hidden="true">*</span></label>
					<select id="ac-program-type" name="program_type" required <?= (int) $programDraft['edit_id'] > 0 ? 'disabled' : '' ?>>
						<option value="major" <?= $programDraft['program_type'] === 'major' ? 'selected' : '' ?>>Major</option>
						<option value="minor" <?= $programDraft['program_type'] === 'minor' ? 'selected' : '' ?>>Minor</option>
					</select>
					<?php if ((int) $programDraft['edit_id'] > 0): ?><input type="hidden" name="program_type" value="<?= e($programDraft['program_type']) ?>"><?php endif; ?>
				</div>
				<div class="ac-field">
					<label for="ac-program-department">Department <span aria-hidden="true">*</span></label>
					<select id="ac-program-department" name="dept_id" required>
						<option value="">Select department</option>
						<?php foreach ($departments as $department): ?>
							<option value="<?= e((string) $department['dept_ID']) ?>" <?= (string) $programDraft['dept_id'] === (string) $department['dept_ID'] ? 'selected' : '' ?>><?= e($department['dept_Name']) ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="ac-field ac-program-id-field">
					<label for="ac-program-id">Program ID <span aria-hidden="true">*</span></label>
					<div class="ac-program-id-row">
						<input type="number" id="ac-program-id" name="program_id" min="1" max="2147483647" step="1" inputmode="numeric" value="<?= e((string) $programDraft['program_id']) ?>" required <?= (int) $programDraft['edit_id'] > 0 ? 'readonly' : 'readonly' ?> aria-describedby="ac-program-id-status">
						<?php if ((int) $programDraft['edit_id'] === 0): ?>
							<button type="button" class="ac-secondary" id="ac-program-generate-id" disabled>Generate ID</button>
						<?php endif; ?>
					</div>
					<?php if ((int) $programDraft['edit_id'] === 0): ?>
						<label class="ac-program-manual"><input type="checkbox" id="ac-program-manual-id"> Allow manual ID entry</label>
					<?php endif; ?>
					<div id="ac-program-id-status" class="ac-program-feedback" role="status" aria-live="polite"></div>
					<div id="ac-program-id-suggestions" class="ac-program-suggestions" hidden></div>
				</div>
				<div class="ac-field">
					<label for="ac-program-name">Program name <span aria-hidden="true">*</span></label>
					<input type="text" id="ac-program-name" name="program_name" maxlength="100" value="<?= e((string) $programDraft['program_name']) ?>" required aria-describedby="ac-program-name-status">
					<div id="ac-program-name-status" class="ac-program-feedback" role="status" aria-live="polite"></div>
					<div id="ac-program-name-suggestions" class="ac-program-suggestions" hidden></div>
				</div>
			</div>
			<div class="ac-program-form-actions">
				<a class="ac-cancel-button" href="academic.php?tab=programs&program_tab=<?= $programDraft['program_type'] === 'minor' ? 'minors' : 'majors' ?>">Cancel</a>
				<button type="submit" class="ac-primary" id="ac-program-submit" disabled><?= (int) $programDraft['edit_id'] > 0 ? 'Save Changes' : 'Create ' . ucfirst($programDraft['program_type']) ?></button>
			</div>
		</form>
	<?php endif; ?>
</section>
