<?php

declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);

?>
<section class="card ms-filter-card" aria-labelledby="ms-filter-heading">
    <h2 id="ms-filter-heading"><svg class="ms-filter-mark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 4h18l-7 8v6l-4 2v-8L3 4Z"/></svg> Search &amp; Filter</h2>
    <form method="get" class="ms-filter-form">
        <div class="ms-filter-field">
            <label for="semester">Semester</label>
            <select name="semester" id="semester">
                <?php foreach ($semesters as $row): ?>
                    <option value="<?= e((string) $row['semester_ID']) ?>" <?= $semesterID === (int) $row['semester_ID'] ? 'selected' : '' ?>><?= e((string) $row['semester_Name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="ms-filter-field">
            <label for="dept">Department</label>
            <select name="dept" id="dept">
                <option value="">All Departments</option>
                <?php foreach ($departments as $department): ?>
                    <option value="<?= e((string) $department['dept_ID']) ?>" <?= $filterDepartment === (int) $department['dept_ID'] ? 'selected' : '' ?>><?= e((string) $department['dept_Name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="ms-filter-field">
            <label for="faculty">Faculty</label>
            <select name="faculty" id="faculty">
                <option value="">All Faculty</option>
                <?php foreach ($facultyList as $member): ?>
                    <option value="<?= e((string) $member['faculty_ID']) ?>" <?= $filterFaculty === (int) $member['faculty_ID'] ? 'selected' : '' ?>><?= e((string) $member['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="ms-filter-field">
            <label for="mode">Instruction Mode</label>
            <select name="mode" id="mode">
                <option value="">All Modes</option>
                <?php foreach (['In-Person', 'Hybrid', 'Online'] as $mode): ?>
                    <option value="<?= e($mode) ?>" <?= $filterMode === $mode ? 'selected' : '' ?>><?= e($mode) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="ms-filter-field ms-filter-search">
            <label for="q">Course ID, CRN, or Course Name</label>
            <input type="search" id="q" name="q" placeholder="Search courses or CRN…" value="<?= e((string) $filterCourse) ?>">
        </div>
        <fieldset class="ms-filter-days">
            <legend>Meeting Days</legend>
            <?php foreach ($meetingDayOptions as $day): $value = (string) $day['day_Of_Week']; ?>
                <label><input type="checkbox" name="days[]" value="<?= e($value) ?>" <?= in_array($value, $filterDays, true) ? 'checked' : '' ?>><span><?= e(substr($value, 0, 3)) ?></span></label>
            <?php endforeach; ?>
        </fieldset>
        <div class="ms-filter-field">
            <label for="room">Building / Room</label>
            <input type="search" id="room" name="room" placeholder="Building or room" value="<?= e((string) $filterRoom) ?>">
        </div>
        <div class="ms-filter-field">
            <label for="period">Time / Period</label>
            <input type="search" id="period" name="period" placeholder="e.g., 09:00" value="<?= e((string) $filterPeriod) ?>">
        </div>
        <div class="ms-filter-field">
            <label for="status">Section Status</label>
            <select name="status" id="status">
                <option value="">All Statuses</option>
                <?php foreach (['Scheduled', 'Attention', 'Canceled'] as $statusOption): ?>
                    <option value="<?= e($statusOption) ?>" <?= $filterStatus === $statusOption ? 'selected' : '' ?>><?= e($statusOption) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="ms-filter-field">
            <label for="enrollment_status">Enrollment Status</label>
            <select name="enrollment_status" id="enrollment_status">
                <option value="">All Enrollment Statuses</option>
                <?php foreach (['Empty', 'Below Minimum', 'Open', 'Full', 'Canceled'] as $enrollmentStatusOption): ?>
                    <option value="<?= e($enrollmentStatusOption) ?>" <?= $filterEnrollmentStatus === $enrollmentStatusOption ? 'selected' : '' ?>><?= e($enrollmentStatusOption) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <input type="hidden" name="sort" value="<?= e($sort) ?>">
        <input type="hidden" name="direction" value="<?= e($direction) ?>">
        <input type="hidden" name="per_page" value="<?= e((string) $perPage) ?>">
        <div class="ms-filter-actions">
            <button type="submit" class="btn">Search</button>
            <a class="btn light" href="master-schedule.php?semester=<?= e((string) $semesterID) ?>">Reset</a>
            <a class="btn light" href="master-schedule.php?<?= e(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>">Export CSV</a>
        </div>
    </form>
</section>
