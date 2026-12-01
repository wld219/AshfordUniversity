<?php

declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);


// Academic tables orchestrator.

require_once __DIR__ . '/academic_tables_departments.php';
require_once __DIR__ . '/academic_tables_courses.php';
require_once __DIR__ . '/academic_tables_programs.php';
