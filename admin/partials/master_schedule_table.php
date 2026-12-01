<?php

declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);


$firstRecord = $totalRows === 0 ? 0 : (($page - 1) * $perPage) + 1;
$lastRecord = min($page * $perPage, $totalRows);
$scheduleSortLabels = [
    'crn' => 'CRN', 'course_id' => 'Course ID', 'credits' => 'Credits', 'course_name' => 'Course Name',
    'section' => 'Section ID', 'instructor' => 'Instructor', 'room' => 'Room', 'days' => 'Days',
    'time' => 'Meeting Time', 'department' => 'Department', 'minimum' => 'Minimum Enrollment',
    'available' => 'Available Seats', 'capacity' => 'Seat Capacity', 'enrolled' => 'Actual Enrollment',
    'mode' => 'Mode', 'status' => 'Schedule Status', 'enrollment_status' => 'Enrollment Status',
];
$scheduleColumns = [
    ['crn', 'CRN'], ['course_id', 'Course ID'], ['credits', 'Credits'], ['course_name', 'Course Name'],
    ['section', 'Section ID'], ['instructor', 'Instructor'], ['room', 'Room'], ['days', 'Days'],
    ['time', 'Meeting Time'], ['department', 'Department'], ['minimum', 'Minimum Enrollment'],
    ['available', 'Available Seats'], ['capacity', 'Seat Capacity'], ['enrolled', 'Actual Enrollment'],
    ['mode', 'Mode'], ['status', 'Schedule Status'], ['enrollment_status', 'Enrollment Status'],
];
$buildScheduleUrl = static function (array $changes = []): string {
    $query = array_merge($_GET, $changes);
    return '?' . http_build_query($query);
};
?>
<div id="ashford-schedule-results" class="ms-results" aria-busy="false">
    <section class="card ms-table-card" aria-labelledby="ms-results-heading">
        <div class="ms-table-heading">
            <h2 id="ms-results-heading"><svg class="ms-list-mark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M8 6h13M8 12h13M8 18h13"/><circle cx="3.5" cy="6" r=".8"/><circle cx="3.5" cy="12" r=".8"/><circle cx="3.5" cy="18" r=".8"/></svg> Course Sections <span class="ms-semester-context">(<?= e((string) ($semester['semester_Name'] ?? '')) ?>)</span></h2>
            <span class="ms-record-total"><?= number_format($totalRows) ?> <?= $totalRows === 1 ? 'section' : 'sections' ?></span>
        </div>
        <div class="ms-table-scroll" role="region" aria-label="Course section results" tabindex="0">
            <table class="ms-schedule-table" data-as-ui-ready="1">
                <caption class="visually-hidden">Course sections for <?= e((string) ($semester['semester_Name'] ?? 'the selected semester')) ?></caption>
                <thead><tr>
                    <?php foreach ($scheduleColumns as [$key, $label]):
                        $nextDirection = $sort === $key && $direction === 'asc' ? 'desc' : 'asc';
                        $arrow = $sort === $key ? ($direction === 'asc' ? '↑' : '↓') : '↕';
                    ?>
                        <th scope="col" class="sort-<?= e($key) ?>" <?= $key === 'mode' ? 'title="The schema has no per-section mode field; In-Person is derived from an assigned physical classroom."' : '' ?>><a href="<?= e($buildScheduleUrl(['sort' => $key, 'direction' => $nextDirection, 'page' => 1])) ?>" aria-label="Sort by <?= e($label) ?> <?= $nextDirection === 'asc' ? 'ascending' : 'descending' ?>"><?= e($label) ?><span class="ms-sort-arrow" aria-hidden="true"><?= $arrow ?></span></a></th>
                    <?php endforeach; ?>
                </tr></thead>
                <tbody>
                <?php if ($pageRows === []): ?>
                    <tr><td colspan="17" class="ms-empty-cell"><strong>No sections match these filters.</strong><span>Adjust the search or filter selections and try again.</span></td></tr>
                <?php else: foreach ($pageRows as $row):
                    $scheduleStatus = (string)($row['schedule_Status'] ?? 'Attention');
                    $isScheduled = $scheduleStatus === 'Scheduled';
                    $isCanceled = $scheduleStatus === 'Canceled';
                    $meeting = format_time_range(isset($row['start_Time']) ? (string) $row['start_Time'] : null, isset($row['end_Time']) ? (string) $row['end_Time'] : null);
                    $roomText = (string) ($row['room_Label'] ?? 'Unassigned');
                ?>
                    <tr>
                        <td class="ms-crn-cell"><span><?= e((string) $row['CRN']) ?></span><button type="button" class="ms-copy-crn" data-copy-crn="<?= e((string) $row['CRN']) ?>" aria-label="Copy CRN <?= e((string) $row['CRN']) ?>" title="Copy CRN"><svg viewBox="0 0 20 20" aria-hidden="true"><rect x="7" y="6" width="10" height="12" rx="1.5"/><path d="M13 6V4a1.5 1.5 0 0 0-1.5-1.5H4A1.5 1.5 0 0 0 2.5 4v9A1.5 1.5 0 0 0 4 14.5h3"/></svg></button></td>
                        <td><button type="button" class="ash-course-prereq-link" data-course-prereq="<?= e((string) $row['course_ID']) ?>" aria-label="View prerequisites for <?= e((string) $row['course_ID']) ?>"><?= e((string) $row['course_ID']) ?></button></td>
                        <td class="ms-numeric"><?= e((string) ($row['course_Credits'] ?? '—')) ?></td>
                        <td class="ms-course-name" title="<?= e((string) $row['course_Name']) ?>"><?= e((string) $row['course_Name']) ?></td>
                        <td class="ms-nowrap"><?= e(str_pad((string) $row['section_No'], 2, '0', STR_PAD_LEFT)) ?></td>
                        <td class="ms-instructor" title="<?= e((string) $row['faculty_Name']) ?>"><?= e((string) $row['faculty_Name']) ?></td>
                        <td class="ms-nowrap" title="<?= e($roomText) ?>"><?= e($roomText) ?></td>
                        <td class="ms-nowrap"><?= e(implode(', ', array_map(static fn(string $day): string => substr($day, 0, 3), $row['days'] ?? []))) ?></td>
                        <td class="ms-nowrap"><?= e($meeting) ?></td>
                        <td class="ms-nowrap"><?= e((string) ($row['dept_Name'] ?? '—')) ?></td>
                        <td class="ms-numeric">5</td>
                        <td class="ms-numeric"><?= e((string) ($row['remaining_Seats'] ?? 0)) ?></td>
                        <td class="ms-numeric"><?= e((string) ($row['maximum_enrollment'] ?? 0)) ?></td>
                        <td class="ms-numeric"><?= e((string) ($row['enrolled'] ?? 0)) ?></td>
                        <td class="ms-nowrap" title="In-Person is derived from an assigned physical classroom; no per-section mode field is stored."><?= e((string) ($row['instruction_Mode'] ?? '—')) ?></td>
                        <td><span class="ms-section-status <?= $isCanceled ? 'is-canceled' : ($isScheduled ? 'is-scheduled' : 'needs-attention') ?>"><?= e($scheduleStatus) ?></span></td>
                        <td><span class="ms-enrollment-status is-<?= e(strtolower(str_replace(' ', '-', (string) ($row['enrollment_Status'] ?? 'Empty')))) ?>"><?= e((string) ($row['enrollment_Status'] ?? 'Empty')) ?></span></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <footer class="ms-table-footer">
            <p>Showing <?= number_format($firstRecord) ?>–<?= number_format($lastRecord) ?> of <?= number_format($totalRows) ?> sections</p>
            <div class="ms-pagination-tools">
                <form method="get" class="ms-page-size-form" aria-label="Results per page">
                    <?php foreach ($_GET as $key => $value) {
                        if (in_array((string) $key, ['page', 'per_page'], true)) continue;
                        if (is_array($value)) {
                            foreach ($value as $item) { ?>
                                <input type="hidden" name="<?= e((string) $key) ?>[]" value="<?= e((string) $item) ?>">
                            <?php }
                        } elseif (is_scalar($value)) { ?>
                            <input type="hidden" name="<?= e((string) $key) ?>" value="<?= e((string) $value) ?>">
                        <?php }
                    } ?>
                    <label for="ms-per-page">Rows</label>
                    <select id="ms-per-page" name="per_page" onchange="this.form.submit()">
                        <?php foreach ([25, 50, 100] as $size): ?><option value="<?= $size ?>" <?= $perPage === $size ? 'selected' : '' ?>><?= $size ?></option><?php endforeach; ?>
                    </select>
                    <span>per page</span>
                </form>
                <nav class="ms-pagination" aria-label="Course section pages">
                    <?php
                    $visiblePages = array_unique(array_filter([1, $page - 1, $page, $page + 1, $page + 2, $totalPages], static fn(int $n): bool => $n >= 1 && $n <= $totalPages));
                    sort($visiblePages);
                    ?>
                    <a href="<?= e($buildScheduleUrl(['page' => 1])) ?>" aria-label="First page" <?= $page <= 1 ? 'aria-disabled="true" tabindex="-1"' : '' ?>>«</a>
                    <a href="<?= e($buildScheduleUrl(['page' => max(1, $page - 1)])) ?>" aria-label="Previous page" <?= $page <= 1 ? 'aria-disabled="true" tabindex="-1"' : '' ?>>‹</a>
                    <?php $lastShown = 0; foreach ($visiblePages as $pageNumber): if ($lastShown && $pageNumber > $lastShown + 1): ?><span class="ms-pagination-ellipsis" aria-hidden="true">…</span><?php endif; ?>
                        <a href="<?= e($buildScheduleUrl(['page' => $pageNumber])) ?>" aria-label="Page <?= $pageNumber ?>" <?= $pageNumber === $page ? 'aria-current="page"' : '' ?>><?= $pageNumber ?></a>
                    <?php $lastShown = $pageNumber; endforeach; ?>
                    <a href="<?= e($buildScheduleUrl(['page' => min($totalPages, $page + 1)])) ?>" aria-label="Next page" <?= $page >= $totalPages ? 'aria-disabled="true" tabindex="-1"' : '' ?>>›</a>
                    <a href="<?= e($buildScheduleUrl(['page' => $totalPages])) ?>" aria-label="Last page" <?= $page >= $totalPages ? 'aria-disabled="true" tabindex="-1"' : '' ?>>»</a>
                </nav>
            </div>
        </footer>
    </section>
</div>
