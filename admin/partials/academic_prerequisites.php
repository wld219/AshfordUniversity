<?php
declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);

?>
<div class="ac-section-head ac-prereq-heading">
  <div><h2>Course Prerequisites</h2><p>View and manage prerequisites for a selected course.</p></div>
</div>
<div class="ac-prereq-layout">
  <section class="ac-prereq-card ac-prereq-select-card" aria-labelledby="ac-prereq-course-heading">
    <h3 id="ac-prereq-course-heading">Select course</h3>
    <form method="get" id="ac-prereq-course-form">
      <input type="hidden" name="tab" value="prerequisites">
      <label class="ac-prereq-search-label" for="ac-course-picker-search">Search courses</label>
      <input type="search" id="ac-course-picker-search" placeholder="Search courses…" autocomplete="off">
      <label class="ac-prereq-search-label" for="ac-prereq-course-picker">Course</label>
      <select id="ac-prereq-course-picker" name="course_id" required>
        <?php foreach ($courseOptions as $option): ?>
          <option value="<?= e((string) $option['course_ID']) ?>" <?= (string) $option['course_ID'] === $selectedPrereqCourseID ? 'selected' : '' ?>><?= e((string) $option['course_ID']) ?> — <?= e((string) $option['course_Name']) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
    <?php if ($selectedPrereqCourse): ?>
      <dl class="ac-prereq-facts">
        <div><dt>Course ID</dt><dd><?= e((string) $selectedPrereqCourse['course_ID']) ?></dd></div>
        <div><dt>Course type</dt><dd><?= e((string) $selectedPrereqCourse['course_Type']) ?></dd></div>
        <div><dt>Prerequisites</dt><dd><?= count($selectedPrerequisites) ?></dd></div>
        <div><dt>Requirement</dt><dd><?= $selectedPrerequisites ? 'All required' : 'Not configured' ?><?php if ($selectedPrerequisites): ?> <span class="ac-prereq-logic-hint" title="Current schema requires every listed prerequisite.">ⓘ</span><?php endif; ?></dd></div>
      </dl>
      <?php if (!$selectedPrerequisites): ?><p class="ac-prereq-unconfigured" role="status">No prerequisites configured.</p><?php endif; ?>
    <?php else: ?>
      <p class="ac-prereq-empty">No courses are available.</p>
    <?php endif; ?>
    <div class="ac-prereq-side-actions">
      <?php if ($isFullAccess && $selectedPrereqCourse): ?><button type="button" class="ac-primary" id="ac-prereq-add-toggle" aria-expanded="false" aria-controls="ac-prereq-add-panel">＋ Add Prerequisite</button><?php endif; ?>
      <button type="button" class="ac-prereq-outline" id="ac-prereq-show-all" aria-pressed="false">☷ Show All Prerequisites</button>
    </div>
  </section>

  <section class="ac-prereq-card ac-prereq-list-card" aria-labelledby="ac-prereq-list-heading">
    <div class="ac-prereq-list-head">
      <h3 id="ac-prereq-list-heading">Existing Prerequisites</h3>
      <label class="ac-prereq-table-search"><span class="sr-only">Search prerequisites</span><input type="search" id="ac-prereq-search" placeholder="Search prerequisites…"></label>
    </div>
    <?php if ($isFullAccess): ?>
    <form method="post" id="ac-prereq-bulk-form" class="ac-prereq-bulk-toolbar">
      <?= csrf_field() ?><input type="hidden" name="action" value="remove_prerequisites_bulk"><input type="hidden" name="return_course_id" value="<?= e($selectedPrereqCourseID) ?>">
      <span id="ac-prereq-bulk-count" aria-live="polite">0 records selected</span>
      <div><button type="button" class="ac-cancel-button" id="ac-prereq-clear-selection" disabled>Clear Selection</button><button type="submit" class="ac-prereq-remove" id="ac-prereq-remove-selected" disabled>Remove Selected</button></div>
    </form>
    <?php if ($pendingPrerequisiteReviews): ?>
      <section class="ac-prereq-review-queue" aria-labelledby="ac-prereq-review-heading">
        <h4 id="ac-prereq-review-heading">Pending curriculum exceptions</h4>
        <?php foreach ($pendingPrerequisiteReviews as $review): ?>
          <div class="ac-prereq-review-row">
            <span><strong><?= e((string) $review['course_ID']) ?> — <?= e((string) $review['course_Name']) ?></strong> may require <strong><?= e((string) $review['prerequisite_course_ID']) ?> — <?= e((string) $review['prereq_Name']) ?></strong> (minimum <?= e((string) $review['min_Grade_Req']) ?>).</span>
            <div class="ac-prereq-review-actions">
              <?php foreach (['approve' => 'Approve', 'deny' => 'Deny'] as $decision => $label): ?>
                <form method="post" onsubmit="return confirm('<?= $decision === 'approve' ? 'Approve' : 'Deny' ?> only this exact prerequisite pair?');">
                  <?= csrf_field() ?><input type="hidden" name="action" value="decide_prerequisite_review"><input type="hidden" name="course_id" value="<?= e((string) $review['course_ID']) ?>"><input type="hidden" name="prereq_id" value="<?= e((string) $review['prerequisite_course_ID']) ?>"><input type="hidden" name="decision" value="<?= e($decision) ?>"><input type="hidden" name="return_course_id" value="<?= e($selectedPrereqCourseID) ?>">
                  <label class="sr-only" for="ac-prereq-decision-reason-<?= e($decision) ?>-<?= e(preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $review['prerequisite_course_ID'])) ?>">Reason to <?= strtolower($label) ?> <?= e((string) $review['course_ID']) ?> / <?= e((string) $review['prerequisite_course_ID']) ?></label>
                  <input id="ac-prereq-decision-reason-<?= e($decision) ?>-<?= e(preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $review['prerequisite_course_ID'])) ?>" name="decision_reason" maxlength="500" required placeholder="Required decision reason">
                  <button type="submit" class="<?= $decision === 'approve' ? 'ac-primary' : 'ac-prereq-remove' ?>"><?= e($label) ?></button>
                </form>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </section>
    <?php endif; ?>
    <?php endif; ?>
    <div class="ac-prereq-table-scroll">
      <table class="ac-prereq-table" id="ac-prereq-table" data-academic-sort-default="0,1">
        <thead><tr><?php if ($isFullAccess): ?><th scope="col" class="ac-prereq-select-cell"><input type="checkbox" id="ac-prereq-select-page" aria-label="Select all prerequisite records on this page"></th><?php endif; ?><th scope="col">Course</th><th scope="col">Requires</th><th scope="col">Minimum grade</th><th scope="col">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($prerequisites as $prerequisite): ?>
          <tr data-prereq-row data-course-id="<?= e((string) $prerequisite['course_ID']) ?>" data-course-search="<?= e(strtolower((string) $prerequisite['course_ID'] . ' ' . (string) $prerequisite['course_Name'])) ?>" data-requires-search="<?= e(strtolower((string) $prerequisite['prerequisite_course_ID'] . ' ' . (string) $prerequisite['prereq_Name'])) ?>">
            <?php if ($isFullAccess): ?><td class="ac-prereq-select-cell"><input type="checkbox" class="ac-prereq-row-select" name="prerequisite_pairs[]" value="<?= e((string) $prerequisite['course_ID']) ?>|<?= e((string) $prerequisite['prerequisite_course_ID']) ?>" form="ac-prereq-bulk-form" aria-label="Select <?= e((string) $prerequisite['course_ID']) ?> requiring <?= e((string) $prerequisite['prerequisite_course_ID']) ?>"></td><?php endif; ?>
            <td data-sort-value="<?= e((string) $prerequisite['course_ID']) ?>"><?= e((string) $prerequisite['course_ID']) ?> — <?= e((string) $prerequisite['course_Name']) ?></td>
            <td data-sort-value="<?= e((string) $prerequisite['prerequisite_course_ID']) ?>"><?= e((string) $prerequisite['prerequisite_course_ID']) ?> — <?= e((string) $prerequisite['prereq_Name']) ?></td>
            <td><?= e((string) $prerequisite['min_Grade_Req']) ?></td>
            <td><?php if ($isFullAccess): ?><form method="post" class="ac-prereq-remove-form" data-course-name="<?= e((string) $prerequisite['course_Name']) ?>" data-prereq-name="<?= e((string) $prerequisite['prereq_Name']) ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="remove_prerequisite"><input type="hidden" name="course_id" value="<?= e((string) $prerequisite['course_ID']) ?>"><input type="hidden" name="prereq_id" value="<?= e((string) $prerequisite['prerequisite_course_ID']) ?>"><input type="hidden" name="return_course_id" value="<?= e($selectedPrereqCourseID) ?>">
              <button type="submit" class="ac-prereq-remove">Remove</button>
            </form><?php else: ?><span aria-label="Read only">—</span><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <p class="ac-prereq-empty" id="ac-prereq-no-results" hidden>No prerequisite records match this search.</p>
    </div>
    <div class="ac-prereq-pagination"><span id="ac-prereq-record-count" aria-live="polite"></span><nav class="ac-prereq-pages" id="ac-prereq-pages" aria-label="Prerequisite pages"></nav></div>
  </section>
</div>

<?php if ($isFullAccess && $selectedPrereqCourse): ?>
<section class="ac-prereq-add-panel" id="ac-prereq-add-panel" hidden aria-labelledby="ac-prereq-add-heading">
  <div class="ac-prereq-add-title"><h3 id="ac-prereq-add-heading">Add Prerequisite</h3><button type="button" id="ac-prereq-add-close" aria-label="Close Add Prerequisite form">×</button></div>
  <form method="post" id="ac-prereq-add-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="add_prerequisite"><input type="hidden" name="course_id" value="<?= e($selectedPrereqCourseID) ?>"><input type="hidden" name="return_course_id" value="<?= e($selectedPrereqCourseID) ?>">
    <div class="ac-prereq-form-grid">
      <div class="ac-prereq-option-tools">
        <label for="ac-prereq-option-search">Search available courses</label>
        <input type="search" id="ac-prereq-option-search" placeholder="Search courses…">
        <div class="ac-prereq-eligibility-heading"><h4>Eligible Prerequisites</h4><span><?= count(array_filter($prerequisiteCandidates, static fn($candidate) => $candidate['eligible'])) ?> recommended</span></div>
        <div class="ac-prereq-option-list" id="ac-prereq-option-list">
          <?php foreach ($prerequisiteCandidates as $option): if (!$option['eligible']) continue; $optionID=(string)$option['course_ID']; $optionSearch=strtolower($optionID . ' ' . (string)$option['course_Name'] . ' ' . (string)$option['dept_Name']); ?>
            <label class="ac-prereq-option" data-option-search="<?= e($optionSearch) ?>"><input type="checkbox" name="prereq_ids[]" value="<?= e($optionID) ?>"><span><strong><?= e($optionID) ?></strong> — <?= e((string) $option['course_Name']) ?><small><?= e((string) $option['dept_Name']) ?><?= $option['curriculum_approved'] ? ' · Curriculum approved' : '' ?></small></span></label>
          <?php endforeach; ?>
          <?php if (count(array_filter($prerequisiteCandidates, static fn($candidate) => $candidate['eligible'])) === 0): ?><p class="ac-prereq-empty">No eligible courses are available for this course.</p><?php endif; ?>
        </div>
        <?php $ineligibleCandidates=array_values(array_filter($prerequisiteCandidates, static fn($candidate) => !$candidate['eligible'])); ?>
        <label class="ac-prereq-show-ineligible"><input type="checkbox" id="ac-prereq-show-ineligible"><span>Show ineligible courses (<?= count($ineligibleCandidates) ?>)</span></label>
        <div class="ac-prereq-ineligible-group" id="ac-prereq-ineligible-group" hidden>
          <h4>Ineligible Prerequisites</h4>
          <div class="ac-prereq-option-list">
            <?php foreach ($ineligibleCandidates as $option): $optionID=(string)$option['course_ID']; $optionSearch=strtolower($optionID . ' ' . (string)$option['course_Name'] . ' ' . (string)$option['dept_Name']); ?>
              <label class="ac-prereq-option is-ineligible" data-option-search="<?= e($optionSearch) ?>"><input type="checkbox" name="review_prereq_ids[]" value="<?= e($optionID) ?>" <?= empty($option['reviewable']) ? 'disabled' : '' ?> aria-describedby="ac-prereq-reason-<?= e(preg_replace('/[^A-Za-z0-9_-]/', '-', $optionID)) ?>"><span><strong><?= e($optionID) ?></strong> — <?= e((string) $option['course_Name']) ?><small><?= e((string) $option['dept_Name']) ?></small><small class="ac-prereq-ineligible-reason" id="ac-prereq-reason-<?= e(preg_replace('/[^A-Za-z0-9_-]/', '-', $optionID)) ?>"><?= e((string) $option['eligibility_reason']) ?></small><?php if (!empty($option['reviewable'])): ?><small>Selectable for curriculum review; not added until approved.</small><?php endif; ?></span></label>
            <?php endforeach; ?>
          </div>
        </div>
        <p class="ac-prereq-selected-count" id="ac-prereq-selected-count" aria-live="polite">0 courses selected</p>
        <p class="ac-prereq-no-options" id="ac-prereq-no-options" hidden>No courses match this search.</p>
      </div>
      <div class="ac-prereq-grade-field"><label for="ac-prereq-min-grade">Minimum grade</label><select name="min_grade" id="ac-prereq-min-grade"><?php foreach (['A','A-','B+','B','B-','C+','C','C-','D+','D','F'] as $grade): ?><option value="<?= e($grade) ?>" <?= $grade === 'C' ? 'selected' : '' ?>><?= e($grade) ?></option><?php endforeach; ?></select><p>Eligible courses are added immediately. Selected ineligible exceptions are sent for review.</p></div>
    </div>
    <div class="ac-prereq-form-actions"><button type="button" class="ac-cancel-button" id="ac-prereq-add-cancel">Cancel</button><button type="submit" class="ac-primary" id="ac-prereq-add-submit" disabled>Add Selected Courses</button></div>
  </form>
</section>
<?php endif; ?>
