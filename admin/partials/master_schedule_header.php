<?php

declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);


$accessLabel = $isFullAccess ? 'Full-Access' : 'Read-Only';
$scheduleStatus = $schedule !== null ? (string) $schedule['status'] : 'No schedule';
$updatedLabel = $schedule['updated_At'] ?? $schedule['created_At'] ?? null;
?>
<section class="ms-page-heading" aria-labelledby="ms-page-title">
    <div>
        <h1 id="ms-page-title">Master Schedule</h1>
        <p>View and manage the university's course schedule by semester.</p>
    </div>
    <span class="ms-access <?= $isFullAccess ? 'is-full' : 'is-readonly' ?>"><?= e($accessLabel) ?></span>
</section>

<section class="ms-status-bar" aria-label="Selected semester schedule status">
    <div class="ms-status-semester">
        <svg class="ms-calendar-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>
        <strong><?= e((string) ($semester['semester_Name'] ?? 'No semester available')) ?></strong>
        <?php if ($fall2026Locked): ?><span class="ms-lock-chip" title="Fall 2026 scheduling is locked"><svg viewBox="0 0 16 16" aria-hidden="true"><rect x="3" y="7" width="10" height="7" rx="1.5"/><path d="M5 7V5a3 3 0 0 1 6 0v2"/></svg>View only</span><?php endif; ?>
    </div>
    <span class="ms-status-chip status-<?= e(strtolower(str_replace(' ', '-', $scheduleStatus))) ?>"><?= e($scheduleStatus) ?></span>
    <?php if ($schedule !== null): ?>
        <span class="ms-status-meta">Version <?= e((string) $schedule['version']) ?></span>
        <span class="ms-status-meta">Last updated: <?= e($updatedLabel ? date('M j, Y g:i A', strtotime((string) $updatedLabel)) : 'Not yet updated') ?></span>
    <?php else: ?>
        <span class="ms-status-meta">No schedule record exists for this semester.</span>
    <?php endif; ?>

    <?php if ($isFullAccess && $semesterStartKnown && $schedule !== null): ?>
        <div class="ms-status-actions">
            <form method="post" onsubmit="return confirm('Publish this schedule? Only a validated, conflict-free schedule can be published.');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="publish">
                <input type="hidden" name="semester_id" value="<?= e((string) $semesterID) ?>">
                <input type="hidden" name="version" value="<?= e((string) $schedule['version']) ?>">
                <button type="submit" class="btn" <?= $validation['valid'] ? '' : 'disabled' ?>>Publish Schedule</button>
            </form>
            <form method="post" onsubmit="return confirm('Reopen this schedule for editing?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reopen">
                <input type="hidden" name="semester_id" value="<?= e((string) $semesterID) ?>">
                <input type="hidden" name="version" value="<?= e((string) $schedule['version']) ?>">
                <button type="submit" class="btn light" <?= $fall2026Locked ? 'disabled title="Fall 2026 is locked for schedule edits."' : '' ?>>Reopen for Editing</button>
            </form>
        </div>
    <?php elseif ($isFullAccess && $semesterStartKnown && $schedule === null): ?>
        <form method="post" class="ms-status-actions">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="semester_id" value="<?= e((string) $semesterID) ?>">
            <button type="submit" class="btn">Create Schedule</button>
        </form>
    <?php endif; ?>
</section>

<?php if ($fall2026Locked): ?>
    <p class="ms-lock-note"><svg viewBox="0 0 16 16" aria-hidden="true"><rect x="3" y="7" width="10" height="7" rx="1.5"/><path d="M5 7V5a3 3 0 0 1 6 0v2"/></svg> Fall 2026 is view-only for schedule assignments. Use Course Sections to manage other semesters.</p>
<?php elseif ($scheduleLocked): ?>
    <p class="ms-lock-note"><svg viewBox="0 0 16 16" aria-hidden="true"><rect x="3" y="7" width="10" height="7" rx="1.5"/><path d="M5 7V5a3 3 0 0 1 6 0v2"/></svg> Schedule assignments are locked because this semester has started or has no verified start date.</p>
<?php endif; ?>

<?php if ($error !== ''): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>
