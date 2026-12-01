<?php

declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);


// Course form + prerequisite form (Full-Access administrators only).

?>

<section class="card">

	<?php if ($editCourse === null): ?>
	<div class="ac-create-title"><h2 id="ac-create-heading">Add Course</h2><button type="button" class="ac-create-close" id="ac-create-close" aria-label="Close Add Course form">×</button></div>
	<form method="post" class="ac-create-form" id="ac-create-form" novalidate>
		<?= csrf_field() ?>
		<input type="hidden" name="action" value="save_course">
		<input type="hidden" name="course_id" id="ac-course-id-complete" value="">
		<div class="ac-create-grid">
		<div class="ac-field"><label for="dept_id">Department <span>*</span></label><select name="dept_id" id="dept_id" required><option value="">Select department</option><?php foreach($departments as $department): $prefix=$departmentPrefixes[(int)$department['dept_ID']]??''; ?><option value="<?= e($department['dept_ID']) ?>" data-prefix="<?= e($prefix) ?>" <?= $prefix===''?'disabled':'' ?> <?= (int)($createDraft['dept_id']??0)===(int)$department['dept_ID']?'selected':'' ?>><?= e($department['dept_Name']) ?><?= $prefix!==''?' ('.e($prefix).')':' — prefix unavailable' ?></option><?php endforeach; ?></select></div>
			<div class="ac-field"><label for="course_type">Academic Level <span>*</span></label><select name="course_type" id="course_type" required disabled><option value="">Select academic level</option><option value="Undergraduate" <?= ($createDraft['course_type']??'')==='Undergraduate'?'selected':'' ?>>Undergraduate</option><option value="Graduate" <?= ($createDraft['course_type']??'')==='Graduate'?'selected':'' ?>>Graduate</option></select></div>
			<div class="ac-field"><label for="course_number">Course ID <span>*</span></label><div class="ac-id-control"><span id="ac-course-prefix" aria-hidden="true">—</span><input type="text" id="course_number" name="course_number" inputmode="numeric" autocomplete="off" maxlength="4" pattern="[0-9]{3,4}" placeholder="Course number" value="<?= e($createDraft['course_number']??'') ?>" required disabled aria-describedby="ac-course-id-status"></div><div class="ac-course-id-status" id="ac-course-id-status" role="status" aria-live="polite"></div></div>
		<div class="ac-field"><label for="course_name">Course Name <span>*</span></label><input type="text" id="course_name" name="course_name" maxlength="255" value="<?= e($createDraft['course_name']??'') ?>" required><div class="ac-name-feedback" id="ac-course-name-feedback" role="status" aria-live="polite"></div><div class="ac-name-review" id="ac-course-name-review" hidden><ul id="ac-course-name-warnings"></ul><label><input type="checkbox" name="confirm_course_review" value="1" id="ac-course-name-confirm" <?= post_str('confirm_course_review',1)==='1'?'checked':'' ?>> I reviewed these warnings and confirm the course name and description.</label></div></div>
			<div class="ac-field ac-credits-field"><label for="credits">Credits <span>*</span></label><select name="credits" id="credits" required><?php foreach(range(1,4) as $credit): ?><option value="<?= $credit ?>" <?= (int)($createDraft['credits']??3)===$credit?'selected':'' ?>><?= $credit ?></option><?php endforeach; ?></select></div>
			<div class="ac-field ac-description-field"><label for="course_dsc">Course Description</label><textarea id="course_dsc" name="course_dsc" rows="3" maxlength="500" placeholder="Enter course description..."><?= e($createDraft['course_dsc']??'') ?></textarea><div class="ac-description-count"><span id="ac-description-count"><?= strlen($createDraft['course_dsc']??'') ?></span> / 500</div></div>
		</div>
		<div class="ac-create-actions"><button type="button" class="ac-cancel-button" id="ac-create-cancel">Cancel</button><button type="submit" class="ac-primary" id="ac-create-submit" disabled><span aria-hidden="true">＋</span> Create Course</button></div>
	</form>
		<?php else: ?>
		<?php
		$editValues = array_merge($editCourse, $editDraft ?? []);
		$academicFieldsLocked = (bool) ($editRelationshipCounts['locks_academic_fields'] ?? false);
		$editCourseID = trim((string) (($editValues['course_ID'] ?? '') !== '' ? $editValues['course_ID'] : $editCourse['course_ID']));
		$editCoursePrefix = $departmentPrefixes[(int) $editValues['dept_ID']] ?? '';
		$editCourseNumber = $editCourseID;
		$editCourseIDStandard = $editCoursePrefix !== ''
			&& preg_match('/^' . preg_quote($editCoursePrefix, '/') . '([0-9]{3,4})$/i', $editCourseID, $editCourseIDMatch) === 1;
		if ($editCourseIDStandard) $editCourseNumber = $editCourseIDMatch[1];
		else $editCoursePrefix = '';
		$editCourseIDLocked = $academicFieldsLocked || !$editCourseIDStandard;
		$editCourseIdentityLocked = $academicFieldsLocked || !$editCourseIDStandard;
		?>
		<div class="ac-create-title"><h2 id="ac-edit-heading">Edit Course · <?= e((string) $editCourse['course_ID']) ?></h2><button type="button" class="ac-create-close" id="ac-edit-close" aria-label="Close Edit Course form">×</button></div>
		<form method="post" class="ac-create-form" id="ac-edit-form" novalidate>
			<?= csrf_field() ?>
			<input type="hidden" name="action" value="save_course">
			<input type="hidden" name="existing_course_id" value="<?= e((string) $editCourse['course_ID']) ?>">
			<input type="hidden" name="course_id" id="edit-course-id-complete" value="<?= e($editCourseID) ?>">
			<div class="ac-create-grid">
				<div class="ac-field"><label for="edit-course-department">Department <span>*</span></label><select id="edit-course-department" <?= $editCourseIdentityLocked?'disabled':'name="dept_id"' ?> required><?php foreach($departments as $department): ?><option value="<?= e($department['dept_ID']) ?>" data-prefix="<?= e($departmentPrefixes[(int)$department['dept_ID']]??'') ?>" <?= (int)$editValues['dept_ID']===(int)$department['dept_ID']?'selected':'' ?>><?= e($department['dept_Name']) ?></option><?php endforeach; ?></select><?php if($editCourseIdentityLocked): ?><input type="hidden" name="dept_id" value="<?= e($editCourse['dept_ID']) ?>"><?php endif; ?></div>
				<div class="ac-field"><label for="edit-course-level">Academic Level <span>*</span></label><select id="edit-course-level" <?= $editCourseIdentityLocked?'disabled':'name="course_type"' ?> required><option value="Undergraduate" <?= $editValues['course_Type']==='Undergraduate'?'selected':'' ?>>Undergraduate</option><option value="Graduate" <?= $editValues['course_Type']==='Graduate'?'selected':'' ?>>Graduate</option></select><?php if($editCourseIdentityLocked): ?><input type="hidden" name="course_type" value="<?= e($editCourse['course_Type']) ?>"><?php endif; ?></div>
				<div class="ac-field"><label for="edit-course-number">Course ID <span>*</span></label><div class="ac-id-control <?= $editCourseIDLocked?'is-locked':'' ?>" id="edit-course-id-control"><span id="edit-course-prefix" aria-hidden="true"><?= e($editCoursePrefix !== '' ? $editCoursePrefix : '—') ?></span><input type="text" id="edit-course-number" name="course_number" inputmode="numeric" autocomplete="off" maxlength="4" pattern="[0-9]{3,4}" value="<?= e($editCourseNumber) ?>" <?= $editCourseIDLocked?'readonly aria-readonly="true"':'required aria-describedby="ac-edit-course-id-status"' ?>></div><div class="ac-course-id-status" id="ac-edit-course-id-status" role="status" aria-live="polite"><?= $editCourseIDLocked ? e($academicFieldsLocked ? 'Course ID is protected because academic records reference this course.' : 'This legacy Course ID is retained because it does not match the verified department prefix.') : '' ?></div></div>
				<div class="ac-field"><label for="edit-course-name">Course Name <span>*</span></label><input type="text" id="edit-course-name" name="course_name" maxlength="255" value="<?= e((string)$editValues['course_Name']) ?>" required><div class="ac-name-feedback" id="ac-course-name-feedback" role="status" aria-live="polite"></div><div class="ac-name-review" id="ac-course-name-review" hidden><ul id="ac-course-name-warnings"></ul><label><input type="checkbox" name="confirm_course_review" value="1" id="ac-course-name-confirm" <?= post_str('confirm_course_review',1)==='1'?'checked':'' ?>> I reviewed these warnings and confirm the course name and description.</label></div></div>
				<div class="ac-field ac-credits-field"><label for="edit-course-credits">Credits <span>*</span></label><select id="edit-course-credits" <?= $academicFieldsLocked?'disabled':'name="credits"' ?> required><?php if((int)$editValues['course_Credits']<1||(int)$editValues['course_Credits']>4): ?><option value="<?= e((string)$editValues['course_Credits']) ?>" selected disabled><?= e((string)$editValues['course_Credits']) ?> — existing value outside 1–4</option><?php endif; ?><?php foreach(range(1,4) as $credit): ?><option value="<?= $credit ?>" <?= (int)$editValues['course_Credits']===$credit?'selected':'' ?>><?= $credit ?></option><?php endforeach; ?></select><?php if($academicFieldsLocked): ?><input type="hidden" name="credits" value="<?= e($editCourse['course_Credits']) ?>"><?php endif; ?></div>
				<div class="ac-field ac-description-field"><label for="edit-course-description">Course Description</label><textarea id="edit-course-description" name="course_dsc" rows="3" maxlength="500"><?= e((string)$editValues['course_DSC']) ?></textarea><div class="ac-name-feedback" id="ac-edit-description-feedback" role="status" aria-live="polite"></div><div class="ac-description-count"><span id="ac-edit-description-count"><?= mb_strlen((string)$editValues['course_DSC'],'UTF-8') ?></span> / 500</div></div>
			</div>
			<?php if($academicFieldsLocked): ?><p class="ac-lock-note">Department, academic level, credits and Course ID are protected because this course has linked academic records.</p><?php elseif(!$editCourseIDStandard): ?><p class="ac-lock-note">Department, academic level and Course ID are locked because this legacy ID does not match a verified department prefix.</p><?php endif; ?>
		</form>
		<div class="ac-create-actions ac-edit-actions">
			<form method="post" action="academic.php?edit_course=<?= rawurlencode((string) $editCourse['course_ID']) ?>" id="ac-delete-course-form">
				<?= csrf_field() ?><input type="hidden" name="action" value="delete_course"><input type="hidden" name="existing_course_id" value="<?= e((string) $editCourse['course_ID']) ?>">
				<button type="submit" class="ac-delete-button" id="ac-delete-course">Delete Course</button>
			</form>
			<div class="ac-edit-actions-right"><a class="ac-cancel-button" href="academic.php?tab=courses">Cancel</a><button type="submit" form="ac-edit-form" class="ac-primary" id="ac-edit-submit" disabled>Save Changes</button></div>
		</div>
	<?php endif; ?>

</section>


<section class="card">

	<h2>Add a prerequisite</h2>

	<form method="post" class="filters" style="margin-top: 16px;">
		<?= csrf_field() ?>
		<input type="hidden" name="action" value="add_prerequisite">

		<div>
			<label for="prereq_for">Course</label>
			<select name="course_id" id="prereq_for" required>
				<option value="">Select course</option>
				<?php foreach ($courseOptions as $course): ?>
					<option value="<?= e($course['course_ID']) ?>">
						<?= e($course['course_ID']) ?> - <?= e($course['course_Name']) ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>

		<div>
			<label for="prereq_of">Requires</label>
			<select name="prereq_id" id="prereq_of" required>
				<option value="">Select prerequisite</option>
				<?php foreach ($courseOptions as $course): ?>
					<option value="<?= e($course['course_ID']) ?>">
						<?= e($course['course_ID']) ?> - <?= e($course['course_Name']) ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>

		<div>
			<label for="min_grade">Minimum grade</label>
			<select name="min_grade" id="min_grade">
				<?php foreach (['A', 'B+', 'B', 'C+', 'C', 'D'] as $grade): ?>
					<option value="<?= e($grade) ?>"><?= e($grade) ?></option>
				<?php endforeach; ?>
			</select>
		</div>

		<div style="align-self: end;">
			<button type="submit" class="btn">Add</button>
		</div>
	</form>

</section>
