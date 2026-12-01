<?php
declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);

?>
<section class="sections-list-tools" aria-label="Section list filters">
  <form method="get" action="sections.php" id="sections-filter-form" class="sections-filter-row">
    <div class="section-filter-field">
      <label for="semester">Semester</label>
      <select name="semester" id="semester">
        <?php foreach ($semesters as $semester): ?>
          <option value="<?= (int) $semester['semester_ID'] ?>" <?= $filterSemester === (int) $semester['semester_ID'] ? 'selected' : '' ?>><?= e((string) $semester['semester_Name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="section-filter-field">
      <label for="dept">Department</label>
      <select name="dept" id="dept">
        <option value="">All departments</option>
        <?php foreach ($departments as $department): ?>
          <option value="<?= (int) $department['dept_ID'] ?>" <?= $filterDept === (int) $department['dept_ID'] ? 'selected' : '' ?>><?= e((string) $department['dept_Name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="section-filter-field section-filter-search">
      <label for="search">Search by course ID, course name, instructor, or CRN</label>
      <input type="search" id="search" name="search" value="<?= e($search) ?>" placeholder="Course, instructor name, or CRN">
    </div>
    <div class="section-filter-actions">
      <button type="submit" class="btn">Filter</button>
      <a href="sections.php" class="btn light">Reset</a>
    </div>
  </form>
  <?php if ($selectedSemesterName === 'Fall 2026'): ?>
    <p class="sections-lock-note" role="status"><span aria-hidden="true">▣</span> Fall 2026 is locked. Section scheduling is view-only.</p>
  <?php endif; ?>
</section>
