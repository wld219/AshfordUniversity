<?php

require_once __DIR__ . '/auth.php';


// Navigation links for each type of user
function nav_items(string $role): array
{
    switch ($role) {

        case 'Student':
            return [
                ['Overview', 'dashboard.php'],
                ['Master Schedule', 'master-schedule.php'],
                ['Course Registration', 'registration.php'],
                ['My Schedule', 'schedule.php'],
                ['Degree Audit', 'degree-audit.php'],
                ['Unofficial Transcript', 'transcript.php'],
                ['Holds', 'holds.php'],
                ['My Advisor', 'advisor.php'],
                ['Majors & Minors', 'programs.php'],
                ['Catalog', 'catalog.php'],
                ['Buildings', 'buildings.php'],
                ['My Information', 'information.php']
            ];

        case 'Faculty':
            return [
                ['__section', 'DASHBOARD'],
                ['Overview', 'dashboard.php'],
                ['My Schedule', 'schedule.php'],
                ['Course Rosters', 'rosters.php'],
                ['Attendance', 'attendance-weekly.php'],
                ['__section', 'ACADEMIC ADVISING'],
                ['My Advisees', 'advisees.php'],
                ['Advising & Appointments', 'advising_appointments.php'],
                ['__section', 'RESOURCES & ACCOUNT'],
                ['Master Schedule', 'master-schedule.php'],
                ['Catalog', 'catalog.php'],
                ['My Profile', 'profile.php'],
                ['Log Out', '../logout.php']
            ];

        case 'Admin':
            // Grouped Admin destinations. Existing route targets are retained.
            return [
                ['__section', 'Overview'],
                ['Dashboard', 'dashboard.php'],
                ['__section', 'Academic Administration'],
                ['User Management', 'users.php'],
                ['Enrollment Management', 'sections.php'],
                ['Degree Audit', 'degree-audit.php'],
                ['Course Management', 'academic.php'],
                ['Course Sections', 'sections.php'],
                ['Master Schedule', 'master-schedule.php'],
                ['__section', 'System Administration'],
                ['Security & Logs', 'audit.php']
            ];

        case 'StatStaff':
            return [
                ['Overview', 'dashboard.php'],
                ['Anonymous Reports', 'reports.php'],
            ];

        default:
            return [];
    }
}


// Display the beginning of each portal page
function page_start(
    string $title,
    string $role,
    string $active = ''
): void {

    $name = $_SESSION['name'] ?? 'User';
    $email = $_SESSION['email'] ?? '';


	if ($role === 'StatStaff') {
		$portalName = 'Statistics Staff Portal';
	} else {
	$portalName = $role . ' Portal';
	}

	$adminSecurityLevel = '';
	if ($role === 'Admin' && isset($_SESSION['user_id'], $GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
		try {
			$securityStmt = $GLOBALS['pdo']->prepare('SELECT security_Level FROM Admin WHERE user_ID = ?');
			$securityStmt->execute([(int) $_SESSION['user_id']]);
			$adminSecurityLevel = (string) ($securityStmt->fetchColumn() ?: 'Read-Only');
		} catch (Throwable $exception) {
			$adminSecurityLevel = 'Read-Only';
		}
	}

    ?>

    <!DOCTYPE html>
    <html lang="en">

    <head>

        <meta charset="UTF-8">

        <meta
            name="viewport"
            content="width=device-width, initial-scale=1.0"
        >

		<title>
			<?= e($title) ?> | Ashford University
		</title>

		<link
			rel="stylesheet"
			href="<?= e(app_base_path() . '/assets/css/style.css') ?>"
		>

        <?php if (in_array($role, ['Admin', 'Student', 'Faculty'], true)): ?>
        <link rel="stylesheet" href="<?= e(app_base_path() . '/assets/css/admin-overhaul.css') ?>">
        <link rel="stylesheet" href="<?= e(app_base_path() . '/assets/css/admin-sidebar.css') ?>">
        <?php endif; ?>

        <?php if ($role === 'Student'): ?>
        <link rel="stylesheet" href="<?= e(app_base_path() . '/assets/css/student-portal-theme.css') ?>">
        <?php endif; ?>

	
        <!-- ASHFORD_UNIVERSAL_UI_V2: shared enhancements for all authenticated portals -->
        <link rel="stylesheet" href="<?= e(app_base_path() . '/assets/ashford-universal-ui/tables.css') ?>">
        <script defer src="<?= e(app_base_path() . '/assets/ashford-universal-ui/tables.js') ?>"></script>

    </head>

    <body class="<?= $role === 'Student' ? 'student-portal-theme ashford-admin-collapsible' : ($role === 'Faculty' ? 'ashford-admin-collapsible faculty-portal-shell' : ($role === 'Admin' ? 'ashford-admin-collapsible admin-portal-shell' : '')) ?>">

    <header class="topbar">



        <div class="brand">

            <div class="seal">
                N
            </div>

            <div>

                <b>Ashford University</b>

                <small>
                    <?= e($portalName) ?>
                </small>

            </div>

        </div>


        <div class="account">

            <div>

                <strong>
                    <?= e($name) ?>
                </strong>

                <small>
                    <?= e($email) ?>
                </small>

            </div>

			<a
				class="btn light"
				href="<?= e(app_base_path() . '/logout.php') ?>"
			>
				Logout
			</a>

        </div>

    </header>


    <div class="shell">
<?php if ($role === 'Faculty'): ?>
<button type="button" id="admin-sidebar-toggle" class="admin-sidebar-toggle faculty-sidebar-toggle" aria-controls="admin-sidebar" aria-expanded="true" aria-label="Collapse navigation" title="Collapse navigation">
    <svg class="faculty-sidebar-icon faculty-sidebar-icon-close" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18"/><path d="m16 15-3-3 3-3"/>
    </svg>
    <svg class="faculty-sidebar-icon faculty-sidebar-icon-open" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18"/><path d="m13 9 3 3-3 3"/>
    </svg>
</button>
<?php endif; ?>


        
        <aside class="sidebar" <?= in_array($role, ['Admin', 'Student', 'Faculty'], true) ? 'id="admin-sidebar"' : '' ?>>
<?php if ($role === 'Admin'): ?>
            <div class="admin-sidebar-brand">
                <a class="admin-sidebar-identity" href="dashboard.php" aria-label="Ashford University Administration Portal">
                    <span class="admin-sidebar-cap" aria-hidden="true"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m4 17 20-10 20 10-20 10L4 17Z"/><path d="M12 22v10c7 6 17 6 24 0V22M42 18v13"/><circle cx="42" cy="34" r="2" fill="currentColor" stroke="none"/></svg></span>
                    <span class="admin-sidebar-brand-copy"><strong>Ashford University</strong><small>Administration Portal</small></span>
                </a>
                <button type="button" id="admin-sidebar-toggle" class="admin-sidebar-toggle" aria-controls="admin-sidebar" aria-expanded="true" aria-label="Collapse navigation" title="Collapse navigation"><svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18m6-12 3 3-3 3"/></svg></button>
            </div>
            <nav class="admin-sidebar-nav" aria-label="Admin navigation">
<?php endif; ?>
<?php if ($role === 'Student'): ?>
<button type="button"
        id="admin-sidebar-toggle"
        class="admin-sidebar-toggle student-header-toggle"
        aria-controls="admin-sidebar"
        aria-expanded="true"
        aria-label="Collapse navigation"
        title="Toggle navigation">☰</button>
<?php endif; ?>


            <?php foreach (nav_items($role) as $item): ?>

                <?php

                if (in_array($role, ['Faculty', 'Admin'], true) && ($item[0] ?? '') === '__section'):
                    ?>
                    <h2 class="<?= $role === 'Admin' ? 'admin-nav-section' : 'faculty-nav-section' ?>"><?= e($item[1]) ?></h2>
                    <?php
                    continue;
                endif;

                $label = $item[0];
                $url = $item[1];

                $isActive = $active === $url && !($role === 'Admin' && $label === 'Enrollment Management');
                if ($role === 'Faculty' && $label === 'Attendance') {
                    $isActive = in_array($active, [
                        'attendance-weekly.php',
                        'attendance-calendar.php',
                        'attendance-history.php',
                    ], true);
                }

                if ($isActive) {
                    $class = 'active';
                } else {
                    $class = '';
                }

                ?>

                <a
                    class="<?= $class ?>"
                    href="<?= e($url) ?>"
                    title="<?= e($label) ?>"
                    <?= in_array($role, ['Faculty', 'Admin'], true) && $isActive ? 'aria-current="page"' : '' ?>
                >
                    <?php if ($role === 'Admin'): ?>
                    <span class="admin-nav-icon" aria-hidden="true">
                    <?php $paths = [
                        'Dashboard'=>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
                        'User Management'=>'<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
                        'Enrollment Management'=>'<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2h6v2M9 9h6M9 13h6M9 17h3"/>',
                        'Degree Audit'=>'<path d="m2 9 10-5 10 5-10 5L2 9Z"/><path d="M6 11v5c3.7 2.8 8.3 2.8 12 0v-5M22 9v7"/>',
                        'Course Management'=>'<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/>',
                        'Course Sections'=>'<path d="M4 5h16l4 5H0l4-5ZM3 14h18M4 19h16"/>',
                        'Master Schedule'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
                        'Overview'=>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
                            'Course Registration'=>'<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/>',
                            'My Schedule'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
                            'Holds'=>'<path d="M12 3 2 21h20L12 3Z"/><path d="M12 9v4M12 17h.01"/>',
                            'Security & Logs'=>'<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/>',
                    ]; ?>
                    <svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><?= $paths[$label] ?? '' ?></svg>
                    </span>
                    <span class="admin-nav-label"><?= e($label) ?></span>
                    
<?php elseif ($role === 'Student'): ?>
<?php
// ASHFORD_STUDENT_NAV_ICONS_V2
$studentIcons = [
                        'Overview' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
                        'Master Schedule' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
                        'Course Registration' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/>',
                        'My Schedule' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/><path d="m9 16 2 2 4-4"/>',
                        'Degree Audit' => '<path d="m3 10 9-6 9 6-9 6-9-6Z"/><path d="M7 13v5c3 2 7 2 10 0v-5"/>',
                        'Unofficial Transcript' => '<path d="M6 2h9l5 5v15H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2Z"/><path d="M14 2v6h6M8 13h8M8 17h8"/>',
                        'Holds' => '<path d="M12 3 2 21h20L12 3Z"/><path d="M12 9v4M12 17h.01"/>',
                        'My Advisor' => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
                        'Majors & Minors' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/><path d="m10 8 2 2 4-4"/>',
                        'Catalog' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/>',
                        'Buildings' => '<rect x="4" y="3" width="16" height="18" rx="1"/><path d="M9 21v-5h6v5M8 7h1M15 7h1M8 11h1M15 11h1"/>',
                        'My Information' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M5 17c0-3 8-3 8 0M15 9h4M15 13h4"/>',
];
?>
<span class="admin-nav-icon" aria-hidden="true">
    <svg viewBox="0 0 24 24" width="21" height="21"
         fill="none" stroke="currentColor" stroke-width="1.9"
         stroke-linecap="round" stroke-linejoin="round">
        <?= $studentIcons[$label] ?? '' ?>
    </svg>
</span>
<span class="admin-nav-label"><?= e($label) ?></span>
<?php elseif ($role === 'Faculty'): ?>
<?php
// ASHFORD_FACULTY_NAV_ICONS_V2
$facultyIcons = [
                        'Overview' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
                        'My Schedule' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/>',
                        'Course Rosters' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M9 10v10"/>',
                        'Attendance' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M8 2v4M16 2v4M3 9h18M8 14l2 2 5-5"/>',
                        'My Advisees' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
                        'Advising & Appointments' => '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 9h18M8 13h3M8 17h7"/>',
                        'Master Schedule' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
                        'Catalog' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/>',
                        'My Profile' => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
                        'Log Out' => '<path d="M10 17l5-5-5-5M15 12H3"/><path d="M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"/>',
                    ];
?>
<span class="admin-nav-icon" aria-hidden="true">
    <svg viewBox="0 0 24 24" width="21" height="21"
         fill="none" stroke="currentColor" stroke-width="1.9"
         stroke-linecap="round" stroke-linejoin="round">
        <?= $facultyIcons[$label] ?? '' ?>
    </svg>
</span>
<span class="admin-nav-label"><?= e($label) ?></span>
<?php elseif ($role === 'StatStaff'): ?>
<?php
// ASHFORD_STATSTAFF_NAV_ICONS_V2
$statstaffIcons = [
                        'Overview' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
                        'Anonymous Reports' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
];
?>
<span class="admin-nav-icon" aria-hidden="true">
    <svg viewBox="0 0 24 24" width="21" height="21"
         fill="none" stroke="currentColor" stroke-width="1.9"
         stroke-linecap="round" stroke-linejoin="round">
        <?= $statstaffIcons[$label] ?? '' ?>
    </svg>
</span>
<span class="admin-nav-label"><?= e($label) ?></span>
<?php endif; ?>

                </a>

            <?php endforeach; ?>

<?php if ($role === 'Admin'): ?>
            </nav>
            <div class="admin-sidebar-account">
                <span class="admin-sidebar-avatar" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/></svg></span>
                <span class="admin-sidebar-account-copy"><strong><?= e($name) ?></strong><small><?= e($adminSecurityLevel !== '' ? $adminSecurityLevel : 'Read-Only') ?></small></span>
            </div>
<?php endif; ?>

        </aside>


        <main class="content">

            <h1>
                <?= e($title) ?>
            </h1>

    <?php
}


// Finish each portal page
function page_end(): void
{
    ?>

        </main>

    </div>

    <script>
      (function(){
        const body=document.body;
        const toggle=document.getElementById('admin-sidebar-toggle');
        const sidebar=document.getElementById('admin-sidebar');
        if(!toggle||!sidebar)return;
        const adminShell=body.classList.contains('admin-portal-shell');
        const storageKey='ashford-admin-sidebar-collapsed';
        let collapsed=adminShell ? (localStorage.getItem(storageKey)===null ? matchMedia('(max-width: 760px)').matches : localStorage.getItem(storageKey)==='true') : false;
        function render(){
          body.classList.toggle('admin-sidebar-collapsed',collapsed);
          toggle.setAttribute('aria-expanded',String(!collapsed));
          toggle.setAttribute('aria-label',collapsed?'Expand navigation':'Collapse navigation');
          toggle.title=collapsed?'Expand navigation':'Collapse navigation';
          sidebar.querySelectorAll('a').forEach(a=>{if(a.classList.contains('admin-sidebar-identity'))return;a.title=collapsed?a.textContent.trim():'';});
        }
        toggle.addEventListener('click',function(){collapsed=!collapsed;if(adminShell)localStorage.setItem(storageKey,String(collapsed));render();});
        render();
      })();
    </script>
	<script src="<?= e(app_base_path() . '/assets/js/app.js') ?>"></script>

    </body>
    </html>

    <?php
}


// Display a message after an action is completed
function flash(): void
{
    if (!empty($_SESSION['flash'])) {

        $flashMessage = $_SESSION['flash'];

        unset($_SESSION['flash']);

        ?>

        <div class="alert <?= e($flashMessage['type']) ?>">
            <?= e($flashMessage['message']) ?>
        </div>

        <?php
    }
}

?>
