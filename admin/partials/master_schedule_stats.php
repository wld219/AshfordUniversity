<?php

declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);


$issueCount = count($validation['issues']);
?>
<?php if ($semester !== null): ?>
<details class="card ms-validation-card">
    <summary>
        <span class="ms-disclosure" aria-hidden="true">⌄</span>
        <strong>Validation &amp; Conflict Report</strong>
        <span class="ms-issue-count <?= $issueCount === 0 ? 'is-clear' : 'has-issues' ?>">
            <span aria-hidden="true"><?= $issueCount === 0 ? '✓' : '!' ?></span>
            <?= $issueCount === 0 ? '0 issues' : e((string) $issueCount . ' issues') ?>
        </span>
    </summary>
    <div class="ms-validation-content">
        <?php if ($issueCount === 0): ?>
            <div class="alert success">No validation issues: every section has an assigned room and eligible faculty, a valid meeting time, and no schedule conflicts.</div>
        <?php else: ?>
            <div class="alert error"><?= e((string) $issueCount) ?> issue(s) must be resolved before this schedule can be published.</div>
            <div class="table-wrap">
                <table class="ms-issue-table" data-as-ui-ready="1">
                    <thead><tr><th scope="col">CRN</th><th scope="col">Type</th><th scope="col">Issue</th></tr></thead>
                    <tbody><?php foreach ($validation['issues'] as $issue): ?>
                        <tr><td><?= e((string) $issue['CRN']) ?></td><td><?= e((string) $issue['type']) ?></td><td><?= e((string) $issue['message']) ?></td></tr>
                    <?php endforeach; ?></tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</details>
<?php endif; ?>
