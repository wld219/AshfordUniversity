<?php
declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);

?>

<style>
.admin-audit-page { display:grid; gap:18px; }
.admin-audit-page .card { margin:0; }
.admin-audit-heading {
    display:flex; justify-content:space-between;
    align-items:center; gap:16px; flex-wrap:wrap;
}
.admin-audit-grid {
    display:grid; grid-template-columns:repeat(3,minmax(0,1fr));
    gap:14px;
}
.admin-audit-stat {
    padding:18px; border:1px solid var(--border,#dce3ed);
    border-radius:12px;
}
.admin-audit-stat small { display:block; opacity:.75; margin-bottom:8px; }
.admin-audit-stat strong { font-size:26px; }
.admin-audit-info {
	 display:grid; grid-template-columns:repeat(4,minmax(0,1fr));
	 gap:12px 18px;
}
.admin-audit-info small { display:block; opacity:.7; margin-bottom:5px; }
.admin-audit-info strong { display:block; }
.admin-audit-info > div { min-width:0; }
.admin-audit-semester-form { display:flex; align-items:end; gap:8px; }
.admin-audit-semester-form label { display:block; font-size:12px; margin-bottom:4px; color:#536780; }
.admin-audit-semester-form select { min-height:36px; }
.admin-audit-semester-form button { min-height:36px; padding:6px 12px; }
.admin-audit-term-heading {
    display:flex; justify-content:space-between;
    align-items:center; flex-wrap:wrap; gap:14px;
    margin-bottom:16px;
}
.admin-audit-term-heading h2 { margin:0 0 5px; }
.admin-audit-gpa {
    text-align:right;
}
.admin-audit-gpa small { display:block; opacity:.7; }
.admin-audit-gpa strong { font-size:23px; }
.admin-audit-page table { width:100%; }
.admin-audit-page th, .admin-audit-page td { padding:12px; }
.admin-audit-page th:nth-child(4),
.admin-audit-page td:nth-child(4) { text-align:right; }
.admin-audit-progress {
    height:9px; background:#e3e9f1;
    border-radius:999px; overflow:hidden; margin:12px 0;
}
.admin-audit-progress > div {
    height:100%; background:#2563eb;
    border-radius:999px;
}
.admin-audit-requirement { margin-top:18px; }
.admin-audit-review { border:1px solid #d9a441; border-left:4px solid #c78b13; border-radius:9px; padding:10px 14px; background:#fffaf0; color:#513d16; }
.admin-audit-review summary { cursor:pointer; font-weight:700; color:#513d16; }
.admin-audit-diagnostic { padding-top:10px; }
.admin-audit-diagnostic h3 { margin:0 0 8px; font-size:16px; }
.admin-audit-diagnostic p { margin:6px 0; }
.admin-audit-diagnostic ul { margin:8px 0 0; padding-left:22px; }
@media(max-width:700px) {
    .admin-audit-grid { grid-template-columns:1fr; }
    .admin-audit-info { grid-template-columns:1fr; }
    .admin-audit-semester-form { align-items:stretch; flex-wrap:wrap; }
    .admin-audit-gpa { text-align:left; }
}
@media(min-width:701px) and (max-width:1050px) {
    .admin-audit-info { grid-template-columns:repeat(2,minmax(0,1fr)); }
}
</style>

<div class="admin-audit-page">

<section class="card">
    <div class="admin-audit-heading">
        <div>
            <p class="dashboard-eyebrow">Administration</p>
            <h2>Degree Audit</h2>
            <p class="muted">Student academic progress and degree requirements</p>
        </div>
        <span class="badge">Admin View</span>
    </div>

    <form method="get" action="degree-audit.php" class="filters">
        <div>
            <label for="student-search">Student ID or Name</label>
            <input id="student-search" name="q"
                   value="<?= e($query) ?>"
                   placeholder="Search students">
        </div>
        <div style="align-self:end">
            <button class="btn" type="submit">Search</button>
        </div>
    </form>

    <?php if ($query !== ''): ?>
    <div class="table-wrap" style="margin-top:18px">
        <table>
            <thead>
                <tr><th>Student ID</th><th>Student Name</th><th>Action</th></tr>
            </thead>
            <tbody>
            <?php foreach ($students as $student): ?>
                <tr>
                    <td><?= e((string)$student['user_ID']) ?></td>
                    <td><?= e($student['first_Name'].' '.$student['last_Name']) ?></td>
                    <td>
                        <a href="degree-audit.php?student_id=<?= (int)$student['user_ID'] ?>">
                            View Degree Audit
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$students): ?>
                <tr><td colspan="3">No students found.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>

<?php if ($selectedStudent): ?>
<section style="margin:16px 0;padding:18px;border:1px solid #d5dfeb;border-radius:10px;background:#fff">
    <?php if ($adminDegreeAuditHolds): ?>
        <h3 style="margin:0 0 8px;color:#a32626">🔒 Account Restricted — Active Holds</h3>
        <p>This student has <?= count($adminDegreeAuditHolds) ?> active hold(s).</p>
        <?php foreach ($adminDegreeAuditHolds as $hold): ?>
            <div style="padding:9px 0;border-top:1px solid #e5e7eb">
                <strong><?= e(match ((int)$hold['hold_ID']) {
                    1 => 'Financial Hold',
                    2 => 'Academic Hold',
                    3 => 'Health Hold',
                    4 => 'Administrative Hold',
                    default => $hold['hold_Type']
                }) ?></strong>
                <?php if (!empty($hold['hold_Reason'])): ?>
                    <p><?= e($hold['hold_Reason']) ?></p>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <p style="margin-top:12px">Registration is restricted while applicable holds remain active. Degree Audit remains viewable by Admins.</p>
<a
    data-degree-audit-manage-holds
    class="btn"
    style="display:inline-block;margin-top:12px"
    href="<?= e(url('admin/users.php')) ?>?tab=holds&amp;student_id=<?= (int)$selectedStudent['user_ID'] ?>"
>
    Manage Holds
</a>

    <?php else: ?>
        <h3 style="margin:0;color:#16703b">✓ Account Clear — No Active Holds</h3>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($selectedStudent): ?>

<section class="card">
    <div class="admin-audit-heading">
        <h2>Student Information</h2>
        <?php if ($studentAuditSemesters): ?>
        <form method="get" action="degree-audit.php" class="admin-audit-semester-form">
            <input type="hidden" name="student_id" value="<?= (int)$selectedStudent['user_ID'] ?>">
            <div>
                <label for="admin-audit-semester">Semester enrollment</label>
                <select id="admin-audit-semester" name="semester">
                    <?php foreach ($studentAuditSemesters as $term): ?>
                        <option value="<?= (int)$term['semester_ID'] ?>" <?= (int)$studentAuditSemesterID === (int)$term['semester_ID'] ? 'selected' : '' ?>><?= e($term['semester_Name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="btn" type="submit">View</button>
        </form>
        <?php endif; ?>
    </div>
    <div class="admin-audit-info">
        <div>
            <small>Full name</small>
            <strong><?= e($studentAuditFullName ?: $selectedStudent['first_Name'].' '.$selectedStudent['last_Name']) ?></strong>
        </div>
        <div>
            <small>Student ID</small>
            <strong><?= e((string)$selectedStudent['user_ID']) ?></strong>
        </div>
        <div>
            <small>Class standing</small>
            <?php
                $classStandingYear = trim((string)($studentAuditProfile['student_Year'] ?? ''));
                $classStandingYear = preg_replace('/^Year\s*/i', '', $classStandingYear);
                $classStanding = [
                    '1' => 'Freshman',
                    '2' => 'Sophomore',
                    '3' => 'Junior',
                    '4' => 'Senior',
                ][$classStandingYear] ?? ($classStandingYear !== '' ? $classStandingYear : 'Not assigned');
            ?>
            <strong><?= e($classStanding) ?></strong>
        </div>
        <div>
            <small>Degree type</small>
            <strong><?= e((string)($studentAuditProfile['student_Type'] ?? 'Unavailable')) ?></strong>
        </div>
        <div>
            <small>Cumulative GPA</small>
            <strong><?= e($studentAuditGpa === null ? 'N/A' : number_format((float)$studentAuditGpa, 2)) ?></strong>
        </div>
        <div>
            <small>Earned credits</small>
            <strong><?= e((string)$studentAuditEarnedCredits) ?></strong>
        </div>
        <div>
            <small>Registered credits · <?= e($studentAuditSemesterName ?: 'Selected semester') ?></small>
            <strong><?= e((string)($studentAuditSemesterStatus['registered_credits'] ?? 0)) ?></strong>
        </div>
        <div>
            <small>Semester enrollment status</small>
            <strong><?= e((string)($studentAuditSemesterStatus['status'] ?? 'Unavailable')) ?></strong>
        </div>
        <div>
            <small>Primary Major</small>
            <strong><?= e(($studentAcademicProgram['academic_level'] ?? '') === 'Graduate' ? 'Not applicable' : $primaryMajorName) ?></strong>
        </div>
        <div>
            <small>Additional / Declared Majors</small>
            <strong><?= e($majorNames ? implode(', ', $majorNames) : 'None recorded') ?></strong>
        </div>
        <div>
            <small>Minor</small>
            <strong><?= e($minorName) ?></strong>
        </div>
        <div>
            <small>Degree Program</small>
            <strong><?= e($degreeProgramName) ?></strong>
        </div>
        <div>
            <small>Academic Advisor</small>
            <strong><?= e($adminAdvisorName) ?></strong>
        </div>
    </div>
</section>

<?php if (!empty($studentAcademicProgram['needs_review']) || ($adminAdvisorDiagnostic && !$adminAdvisorDiagnostic['matches_student_department']) || !empty($adminAcademicProgramSources['missing_undergraduate_subtype'])): ?>
<details class="admin-audit-review">
    <summary>Academic Record Review</summary>
    <div class="admin-audit-diagnostic" aria-labelledby="program-data-review-title">
    <h3 id="program-data-review-title">Academic Data Diagnostic Details</h3>
    <?php if (!empty($studentAcademicProgram['needs_review'])): ?>
    <p><strong>Program review status:</strong> <?= e((string) $studentAcademicProgram['resolution_status']) ?></p>
    <p><?= e((string) ($studentAcademicProgram['review_message'] ?? 'Program data needs review.')) ?></p>
    <p><strong>Stored Student.major_ID:</strong>
        <?= e((string) ($adminAcademicProgramSources['stored_major_ID'] ?? 'Not recorded')) ?>
        — <?= e((string) ($adminAcademicProgramSources['stored_major_Name'] ?? 'No valid Major record')) ?>
    </p>
    <p><strong>Graduate_Student.Program:</strong> <?= e((string) ($adminAcademicProgramSources['graduate_Program'] ?? 'Not applicable')) ?></p>
    <?php if ($studentAcademicProgram['audit_major_rows']): ?>
        <p><strong>Major records considered by the audit:</strong></p>
        <ul><?php foreach ($studentAcademicProgram['audit_major_rows'] as $major): ?>
            <li><?= e((string) $major['major_ID']) ?> — <?= e((string) $major['major_Name']) ?><?= !empty($major['primary']) ? ' (primary field)' : '' ?></li>
        <?php endforeach; ?></ul>
    <?php endif; ?>
    <p><strong>Minor records:</strong> <?= e($minorName) ?></p>
    <?php endif; ?>
    <?php if (!empty($adminAcademicProgramSources['missing_undergraduate_subtype'])): ?>
        <p><strong>Undergraduate subtype:</strong> No Undergraduate row is recorded. Department and Full-Time/Part-Time subtype were not inferred or changed.</p>
    <?php endif; ?>
    <?php if ($adminAdvisorDiagnostic): ?>
        <p><strong>Advisor:</strong> <?= e($adminAdvisorName) ?> (<?= e($adminAdvisorDiagnostic['faculty_Type']) ?>)</p>
        <p><strong>Advisor department affiliations:</strong> <?= e($adminAdvisorDiagnostic['departments'] ? implode(', ', $adminAdvisorDiagnostic['departments']) : 'None recorded') ?></p>
        <?php if (!$adminAdvisorDiagnostic['matches_student_department']): ?><p><strong>Advisor department review:</strong> No affiliation matches the student’s recorded program department.</p><?php endif; ?>
    <?php endif; ?>
    <p>No records are changed by this diagnostic.</p>
    </div>
</details>
<?php endif; ?>

<section class="card">
    <h2>Degree Requirements</h2>
    <p class="muted">
        Requirements are evaluated against the student's best recorded
        grade in academic history.
    </p>

    <?php if (!$audits): ?>
        <p>No declared programs were found for this student.</p>
    <?php endif; ?>

    <?php foreach ($audits as $audit): ?>
        <?php
            $total = (int)$audit['total'];
            $completed = (int)$audit['completed'];
            $percentage = $total > 0
                ? (int)round(100 * $completed / $total)
                : 0;
        ?>
        <div class="admin-audit-requirement">
            <div class="admin-audit-heading">
                <div>
                    <strong><?= e($audit['type'].' — '.$audit['name']) ?></strong>
                    <?php if ($audit['primary']): ?>
                        <span class="badge">Primary</span>
                    <?php endif; ?>
                </div>
                <span><?= $completed ?> / <?= $total ?> requirements met</span>
            </div>

            <?php if ($total > 0): ?>
                <div class="admin-audit-progress">
                    <div style="width:<?= $percentage ?>%"></div>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Course</th>
                                <th>Course Name</th>
                                <th>Minimum Grade</th>
                                <th>Earned Grade</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($audit['rows'] as $requirement): ?>
                            <tr>
                                <td><?= e((string)$requirement['course_ID']) ?></td>
                                <td><?= e($requirement['course_Name']) ?></td>
                                <td><?= e($requirement['min_Grade_Req']) ?></td>
                                <td><?= e($requirement['grade'] ?? '—') ?></td>
                                <td>
                                    <?php if ($requirement['met']): ?>
                                        <span class="badge">Complete</span>
                                    <?php elseif ($requirement['grade'] !== null): ?>
                                        Below required grade
                                    <?php else: ?>
                                        Not taken
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="muted">No published requirements for this program.</p>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</section>

<?php foreach ($semesterRecords as $semester): ?>
    <?php
        $sid = (int)$semester['id'];
        $totals = $semesterTotals[$sid] ?? ['points'=>0,'credits'=>0];
        $semesterGpa = $totals['credits'] > 0
            ? number_format($totals['points'] / $totals['credits'], 2)
            : 'N/A';
    ?>

    <section class="card">
        <div class="admin-audit-term-heading">
            <div>
                <h2><?= e($semester['name']) ?></h2>
                <?php $enrollmentStatus = $semesterEnrollmentStatuses[$sid] ?? null; ?>
                <p class="muted">Semester ID: <?= $sid ?> · Enrollment: <?= e($enrollmentStatus['status'] ?? 'Not Enrolled') ?> · <?= number_format((int) ($enrollmentStatus['registered_credits'] ?? 0)) ?> credits</p>
            </div>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>CRN</th>
                        <th>Course Section</th>
                        <th>Course Name</th>
                        <th>Credits</th>
                        <th>Grade</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($semester['courses'] as $course): ?>
                    <tr>
                        <td><?= e((string)$course['CRN']) ?></td>
                        <td>
                            <?= e(($course['course_Code'] ?: $course['course_Name'])
                                .'-'.str_pad((string)$course['section_No'], 2, '0', STR_PAD_LEFT)) ?>
                        </td>
                        <td><?= e($course['course_Name']) ?></td>
                        <td><?= e((string)$course['course_Credits']) ?></td>
                        <td><?= e($course['Grade'] ?? 'Not Graded') ?></td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$semester['courses']): ?>
                    <tr>
                        <td colspan="5">No course sections recorded for this semester.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="4">Semester GPA</th>
                        <th><?= e($semesterGpa) ?></th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>

<?php endforeach; ?>

<?php elseif ($studentID > 0): ?>
<section class="card"><p>Student not found.</p></section>
<?php endif; ?>

</div>
