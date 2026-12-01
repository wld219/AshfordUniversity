<?php

declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);


// Master schedule view orchestrator. Variables come from the entry point
// and the data file; partials render each section of the dashboard.

require_once __DIR__ . '/master_schedule_header.php';
demo_schedule_notice((int) ($semester['semester_ID'] ?? 0));
require_once __DIR__ . '/master_schedule_stats.php';
require_once __DIR__ . '/master_schedule_filters.php';

if ($editSection !== null && $isFullAccess) {
	require_once __DIR__ . '/master_schedule_edit.php';
}

require_once __DIR__ . '/master_schedule_table.php';
require_once __DIR__ . '/master_schedule_events.php';
