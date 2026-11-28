<?php
declare(strict_types=1);
require_once '../config/database.php';
require_once '../includes/layout.php';
require_once '../includes/functions.php';
require_once '../includes/helpers.php';
require_once __DIR__ . '/dashboard_semester_stats_helper.php';
require_role(['Admin']);
require_once __DIR__ . '/../includes/admin_security.php';
$ashfordAdminLevel = ashford_admin_level($pdo, (int) $_SESSION['user_id']);

$students = one($pdo, 'SELECT COUNT(*) AS total FROM Student');
$faculty = one($pdo, 'SELECT COUNT(*) AS total FROM Faculty');
$dashboardTerms = all_rows($pdo,
	"SELECT semester_ID, semester_Name
	 FROM Semester
	 WHERE semester_Name IN ('Fall 2026', 'Spring 2027')
	 ORDER BY CASE semester_Name
		WHEN 'Fall 2026' THEN 1 WHEN 'Spring 2027' THEN 2 END"
);
$dashboardSemesterID = filter_input(INPUT_GET, 'semester', FILTER_VALIDATE_INT);
$validDashboardSemesterIDs = array_map(static fn(array $row): int => (int)$row['semester_ID'], $dashboardTerms);
if ($dashboardSemesterID === null || $dashboardSemesterID === false || !in_array($dashboardSemesterID, $validDashboardSemesterIDs, true)) {
	$dashboardSemesterID = 0;
	foreach ($dashboardTerms as $dashboardTerm) {
		if ($dashboardTerm['semester_Name'] === 'Fall 2026') {
			$dashboardSemesterID = (int)$dashboardTerm['semester_ID'];
			break;
		}
	}
	if ($dashboardSemesterID === 0) $dashboardSemesterID = $validDashboardSemesterIDs[0] ?? 0;
}
$term = $dashboardSemesterID > 0
	? one($pdo, 'SELECT semester_ID, semester_Name FROM Semester WHERE semester_ID = ?', [$dashboardSemesterID])
	: null;
$semesterOverviewStats = $term
	? dashboard_semester_overview_stats($pdo, (int) $term['semester_ID'])
	: [
		'sections' => ['active' => 0, 'cancelled' => 0],
		'students' => ['full_time' => 0, 'part_time' => 0],
		'faculty' => ['full_time' => 0, 'part_time' => 0],
	];
$sectionStats = ['active' => 0, 'cancelled' => 0];
if ($term) {
	$sectionStats = one($pdo, '
		SELECT COALESCE(SUM(CASE WHEN is_Cancelled = 0 THEN 1 ELSE 0 END), 0) AS active,
		       COALESCE(SUM(CASE WHEN is_Cancelled = 1 THEN 1 ELSE 0 END), 0) AS cancelled
		FROM Course_Section
		WHERE semester_ID = ?
	', [(int) $term['semester_ID']]);
}
$recentSections = $term ? all_rows($pdo, '
    SELECT cs.CRN, c.course_Name, cs.section_No, cs.is_Cancelled, s.semester_Name,
           cs.available_Seats, COALESCE((
               SELECT COUNT(*) FROM Enrollment en WHERE en.CRN = cs.CRN
               AND en.semester_ID = cs.semester_ID
           ), 0) AS display_enrolled
    FROM Course_Section cs
    JOIN Course c ON c.course_ID = cs.course_ID
    JOIN Semester s ON s.semester_ID = cs.semester_ID
    WHERE cs.semester_ID = ?
    ORDER BY cs.CRN DESC LIMIT 5
', [(int) $term['semester_ID']]) ?? [] : [];
page_start('University Overview', 'Admin', 'dashboard.php');
?>
<style>
.ao-wrap{display:grid;gap:16px;max-width:1200px}
.ao-header{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:-14px}
.ao-muted{color:#536783;margin:4px 0}
.ao-summary{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
.ao-stat{display:flex;align-items:center;gap:15px;min-width:0;min-height:108px;padding:17px 18px;border:1px solid #dce5f0;border-radius:13px;background:#fff;box-shadow:0 2px 8px rgba(21,42,71,.04);box-sizing:border-box}
.ao-stat-icon{display:flex;flex:0 0 54px;align-items:center;justify-content:center;width:54px;height:54px;border-radius:12px;background:#e8f1fc;color:#0758a5}
.ao-stat-icon svg{display:block;width:28px;height:28px}
.ao-stat-copy{display:flex;flex-direction:column;min-width:0;gap:3px}
.ao-stat-label{color:#3e5879;font-size:14px;font-weight:600;line-height:1.3}
.ao-stat strong{color:#112f60;font-size:30px;line-height:1.1;font-weight:750;font-variant-numeric:tabular-nums}
.ao-card{background:#fff;border:1px solid #e0e4e9;border-radius:10px;padding:18px}
.ao-card h3{margin:0 0 12px}.ao-card table{width:100%;border-collapse:collapse}
.ao-card th,.ao-card td{padding:10px;border-bottom:1px solid #edf0f3;text-align:left}
.ao-card th{color:#475467;font-size:13px}.ao-card tr:last-child td{border-bottom:0}
.ao-term{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap}
.ao-tag{display:inline-block;padding:4px 9px;border:1px solid #d0d5dd;border-radius:20px;font-size:12px}
.ao-link{font-size:14px;text-decoration:underline}
.ao-overview-metrics{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:0 18px;margin:12px 0 0;padding:0}
.ao-overview-metric{display:flex;align-items:baseline;justify-content:space-between;gap:12px;min-width:0;padding:9px 2px;border-top:1px solid #edf0f3}
.ao-overview-metric dt{color:#536783;font-size:13px;line-height:1.35}
.ao-overview-metric dd{margin:0;color:#112f60;font-size:18px;font-weight:750;line-height:1.2;font-variant-numeric:tabular-nums}
.ao-overview-state{min-height:1em;color:#536783;font-size:12px}
.ao-overview-state[data-state="error"]{color:#a12b2b}
.ao-overview-stats[aria-busy="true"] .ao-overview-metric dd{opacity:.65}
@media(max-width:1050px){.ao-summary{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:760px){.ao-overview-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:560px){.ao-summary{grid-template-columns:1fr}.ao-stat{min-height:88px;padding:14px}.ao-stat-icon{width:48px;height:48px;flex-basis:48px}.ao-card{padding:12px}.ao-overview-metrics{grid-template-columns:1fr}}
</style>
<div class="ao-wrap">
  <header class="ao-header">
    <p class="ao-muted">Academic administration at a glance.</p>
    <span class="ao-tag"><?= e('Security Level ' . $ashfordAdminLevel . ' — ' . ashford_admin_level_name($ashfordAdminLevel)) ?></span>
  </header>
  <section class="ao-summary" aria-label="University statistics">
    <article class="ao-stat"><span class="ao-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m2 8 10-5 10 5-10 5L2 8Z"/><path d="M6 10v5c3.7 2.8 8.3 2.8 12 0v-5M22 8v7"/></svg></span><span class="ao-stat-copy"><span class="ao-stat-label">Total Students</span><strong><?= number_format((int)($students['total'] ?? 0)) ?></strong></span></article>
    <article class="ao-stat"><span class="ao-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg></span><span class="ao-stat-copy"><span class="ao-stat-label">Total Faculty</span><strong><?= number_format((int)($faculty['total'] ?? 0)) ?></strong></span></article>
    <article class="ao-stat"><span class="ao-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/></svg></span><span class="ao-stat-copy"><span class="ao-stat-label">Active Course Sections</span><strong><?= number_format((int)($sectionStats['active'] ?? 0)) ?></strong></span></article>
    <article class="ao-stat"><span class="ao-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18M9 14l6 6m0-6-6 6"/></svg></span><span class="ao-stat-copy"><span class="ao-stat-label">Canceled Course Sections</span><strong><?= number_format((int)($sectionStats['cancelled'] ?? 0)) ?></strong></span></article>
  </section>
  <section class="ao-card" aria-labelledby="dashboard-semester-overview-heading">
    <div class="ao-term">
      <div>
        <h3 id="dashboard-semester-overview-heading">Semester Overview</h3>
        <p class="ao-muted" data-overview-semester><?= e((string) ($term['semester_Name'] ?? 'Selected semester')) ?></p>
        <span class="ao-overview-state" data-overview-state role="status" aria-live="polite"></span>
      </div>
      <form method="get" action="dashboard.php" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        <label for="dashboard-semester">Semester</label>
        <select id="dashboard-semester" name="semester" data-stats-url="<?= e(app_base_path() . '/admin/actions/dashboard_semester_stats.php') ?>" style="padding:8px;border:1px solid #d0d5dd;border-radius:8px">
          <?php foreach ($dashboardTerms as $dashboardTerm): ?>
            <option value="<?= (int)$dashboardTerm['semester_ID'] ?>" <?= $dashboardSemesterID === (int)$dashboardTerm['semester_ID'] ? 'selected' : '' ?>><?= e($dashboardTerm['semester_Name']) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn small">View</button>
      </form>
      <a class="ao-link" href="<?= e(app_base_path() . '/admin/master-schedule.php?semester=' . $dashboardSemesterID) ?>">View Master Schedule</a>
    </div>
    <dl class="ao-overview-metrics" data-overview-stats aria-busy="false">
      <div class="ao-overview-metric"><dt>Active course sections</dt><dd data-stat="active-sections"><?= number_format($semesterOverviewStats['sections']['active']) ?></dd></div>
      <div class="ao-overview-metric"><dt>Canceled course sections</dt><dd data-stat="canceled-sections"><?= number_format($semesterOverviewStats['sections']['cancelled']) ?></dd></div>
      <div class="ao-overview-metric"><dt>Full-Time students</dt><dd data-stat="full-time-students"><?= number_format($semesterOverviewStats['students']['full_time']) ?></dd></div>
      <div class="ao-overview-metric"><dt>Part-Time students</dt><dd data-stat="part-time-students"><?= number_format($semesterOverviewStats['students']['part_time']) ?></dd></div>
      <div class="ao-overview-metric"><dt>Full-Time faculty</dt><dd data-stat="full-time-faculty"><?= number_format($semesterOverviewStats['faculty']['full_time']) ?></dd></div>
      <div class="ao-overview-metric"><dt>Part-Time faculty</dt><dd data-stat="part-time-faculty"><?= number_format($semesterOverviewStats['faculty']['part_time']) ?></dd></div>
    </dl>
  </section>
  <section class="ao-card">
    <div class="ao-term"><h3>Recent Course Sections — <?= e((string) ($term['semester_Name'] ?? 'No semester selected')) ?></h3>
      <a class="ao-link" href="<?= e(app_base_path() . '/admin/sections.php') ?>">View All Sections</a></div>
    <div class="table-wrap" style="overflow-x:auto"><table>
      <thead><tr><th>CRN</th><th>Course</th><th>Section</th><th>Semester</th><th>Actual Enrollment</th><th>Seats Remaining</th><th>Status</th></tr></thead>
      <tbody>
      <?php if (!$recentSections): ?><tr><td colspan="7">No sections available.</td></tr>
      <?php else: foreach ($recentSections as $section): ?>
        <tr><td><?= e((string)$section['CRN']) ?></td>
        <td><?= e((string)$section['course_Name']) ?></td>
        <td><?= e(str_pad((string)$section['section_No'], 2, '0', STR_PAD_LEFT)) ?></td>
        <td><?= e((string)$section['semester_Name']) ?></td>
        <td><?= e((int)$section['display_enrolled']) ?></td>
        <td><?= e((int)$section['available_Seats']) ?></td>
        <td><?= e((int)$section['is_Cancelled'] === 1 ? 'Cancelled' : 'Active') ?></td></tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </section>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const semesterSelect = document.getElementById('dashboard-semester');
  const overview = document.querySelector('[data-overview-stats]');
  const status = document.querySelector('[data-overview-state]');
  const semesterLabel = document.querySelector('[data-overview-semester]');
  const scheduleLink = document.querySelector('.ao-card .ao-link[href*="master-schedule.php"]');
  if (!semesterSelect || !overview || !status) return;

  const fields = {
    activeSections: overview.querySelector('[data-stat="active-sections"]'),
    canceledSections: overview.querySelector('[data-stat="canceled-sections"]'),
    fullTimeStudents: overview.querySelector('[data-stat="full-time-students"]'),
    partTimeStudents: overview.querySelector('[data-stat="part-time-students"]'),
    fullTimeFaculty: overview.querySelector('[data-stat="full-time-faculty"]'),
    partTimeFaculty: overview.querySelector('[data-stat="part-time-faculty"]')
  };
  let requestController = null;
  const format = value => Number(value).toLocaleString();

  semesterSelect.addEventListener('change', async () => {
    if (requestController) requestController.abort();
    const controller = new AbortController();
    requestController = controller;
    const requestedSemester = semesterSelect.value;
    const endpoint = new URL(semesterSelect.dataset.statsUrl, window.location.href);
    endpoint.searchParams.set('semester', requestedSemester);
    overview.setAttribute('aria-busy', 'true');
    status.dataset.state = 'loading';
    status.textContent = 'Updating statistics…';

    try {
      const response = await fetch(endpoint, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
        signal: controller.signal
      });
      if (!response.ok) throw new Error('Statistics request failed.');
      const payload = await response.json();
      if (!payload.success || String(payload.semester.id) !== requestedSemester) {
        throw new Error('Invalid statistics response.');
      }

      fields.activeSections.textContent = format(payload.stats.sections.active);
      fields.canceledSections.textContent = format(payload.stats.sections.cancelled);
      fields.fullTimeStudents.textContent = format(payload.stats.students.full_time);
      fields.partTimeStudents.textContent = format(payload.stats.students.part_time);
      fields.fullTimeFaculty.textContent = format(payload.stats.faculty.full_time);
      fields.partTimeFaculty.textContent = format(payload.stats.faculty.part_time);
      if (semesterLabel) semesterLabel.textContent = payload.semester.name;
      if (scheduleLink) {
        const scheduleURL = new URL(scheduleLink.href, window.location.href);
        scheduleURL.searchParams.set('semester', requestedSemester);
        scheduleLink.href = scheduleURL.toString();
      }
      status.dataset.state = 'success';
      status.textContent = `Statistics updated for ${payload.semester.name}.`;
    } catch (error) {
      if (error.name !== 'AbortError') {
        status.dataset.state = 'error';
        status.textContent = 'Could not load semester statistics.';
      }
    } finally {
      if (requestController === controller) overview.setAttribute('aria-busy', 'false');
    }
  });
});
</script>
<?php page_end(); ?>
