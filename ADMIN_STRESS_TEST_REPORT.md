# Ashford University Admin Portal — Stress Test and QA Audit

**Audit date:** November 28, 2026  
**Branch:** `ashfordlatestupdate`  
**Source worktree:** `/Users/mohammad/Downloads/Ashford-TestV2-demo`  
**Source localhost:** `http://localhost:8005` (not used for stress or mutation tests)  
**Isolated QA app:** `/Users/mohammad/Library/Application Support/Ashford University/phase2_critical_20261123_233500/qa-app/Ashford-TestV2-demo-admin-stress-qa`  
**Isolated QA URL:** `http://127.0.0.1:8006`  
**QA database:** `ashford_university_admin_stress_qa_20261128`  
**SRS reviewed:** `Ashford_updated_srs.md` and the available DOCX/PDF copies.

## Executive summary

The two-phase audit found **17 registered findings** (10 initial findings plus 7 reproduced during Phase 2), including an SRS privacy violation, a broken Holds page, write-path validation defects, and two Spring 2027 sections whose enrollments exceed physical room capacity. Phase 2 exercised real authenticated POST workflows on an isolated QA clone. The source database was preserved; application code was not fixed.

| Test case status | Count |
| --- | ---: |
| Passed | 88 |
| Failed / findings | 18 |
| Blocked | 1 |
| Not tested | 40 |
| **Total registered cases** | **147** |

The 147 cases combine the initial 51 with 96 Phase 2 cases. Some cases cover a matrix of requests. See the Phase 2 addendum for actual write-path coverage, limits, cleanup, and updated findings.

### Issues by severity

- **Critical:** 0 confirmed.
- **High:** includes Statistics staff PII exposure, two current-term physical capacity overruns, degree requirement Course ID handling, and the Holds page fatal error.
- **Medium:** includes historical integrity anomalies and reproduced validation/feedback defects; see the 17-entry bug register.
- **Low / review:** include-only action errors, 72 User rows without Login, and three Admin employment flags need policy/handling review.
- **Additional non-confirmed observations:** 136 Saturday section records are historical and absent from Fall 2026/Spring 2027; 1,725 `available_Seats` formula differences need business semantics review.

## Safety, scope, and preservation

- Created and gzip-verified a SQL backup in Application Support outside the repository before testing.
- Imported an isolated QA database and cloned the application. The clone’s database config allows exactly the QA database name; its connection was checked at runtime.
- The original application at port 8005 was not used for test requests. No background job was started against the source database.
- Mail delivery is hard-locked to a null transport in the inspected application code.
- Temporary QA-only lock-manager and Read-Only Admin accounts were used to test authentication lockout and unlock. Those accounts and QA-only audit rows were removed after testing.
- Exact row counts matched the source across all 76 tables before testing, after fixture cleanup in QA, and in a final read-only recount of the original database. No original DB records or schemas changed.
- The isolated QA PHP server was stopped after testing. No application repairs, deployments, commits, or pushes were made.
- The original worktree already had extensive staged/unstaged/untracked changes before this audit. The audit added report files and QA evidence/scripts only; those pre-existing app changes are not attributed to this work.

## Phase 1 baseline results by module

| Module / area | Functionality exercised | Result | Actual behavior and remaining concern |
| --- | --- | --- | --- |
| Environment / database | Backup, QA DB/app isolation, source/QA exact count checks | Pass | 76/76 tables matched before tests and after QA fixture cleanup. Original recount remained unchanged. |
| Authentication | Valid QA fixture login; invalid password threshold; lockout; lock-manager unlock; session ID renewal | Pass | Three bad attempts set `no_Of_Tries=3` and `lock_var=1`; permitted lock-manager action reset both; successful login regenerated session ID. |
| Authentication remainder | Empty credentials, malformed emails, reset tokens, expired sessions, deactivation, logout/back behavior | Not tested | These workflows require dedicated isolated fixtures and follow-up testing. |
| Access control | Unauthenticated, Student, Faculty, Full-Access, Read-Only, Lock Manager, StatStaff page matrix | Partial / findings | Unauthenticated requests redirected; Student/Faculty denied; Read-Only routes render and a valid-CSRF modification is rejected; StatStaff can reach User Management and see PII. |
| CSRF | Missing token and valid-token Read-Only POST | Pass | Missing token returned 419; Read-Only request showed a refusal message and did not create the probe course. |
| User Management | StatStaff visibility check | Fail | Response exposed 25 email-like values and names/IDs. User create/edit/delete/bulk workflows were not tested. |
| Course Management | Page route/render and prerequisite lookup endpoint | Partial | Page access matrix passed. Course create/edit/delete and duplicate/race cases were not submitted. |
| Prerequisite integrity | Count, composite primary key, duplicate/self/cycle/orphan checks | Pass | 202 relationships; zero duplicate pairs, self-links, cycles, and unresolved endpoints. Add/remove/bulk UI workflows not tested. |
| Course Sections | Existing database relationships and integrity scan | Fail / partial | Historical duplicate sections, department mismatch, faculty-overlap and course references found; no creation/edit/cancel forms submitted. |
| Enrollment | Existing capacity integrity scan | Fail / partial | Two Spring 2027 sections have 11 enrolled in 10-seat rooms. Registration, drop, holds, and race behavior not tested. |
| Master Schedule | Authenticated page route smoke only | Partial | Route rendered for permitted roles; filters, sorting, publication, validation report, and version history not tested. |
| Dashboard | Authenticated route smoke only | Partial | Page returned HTTP 200 for allowed roles; independent UI/statistic comparison and semester interaction not tested. |
| Semesters, advisors, holds, exceptions, approvals, degree audit, grades, audit logs | Route smoke only or static scope inventory | Not tested | No write workflows, state transitions, or record persistence were exercised. |
| UI / browser | Browser render, console/network, responsive, keyboard and focus checks | Blocked | No browser surface was available (`Chrome` and in-app browser unavailable). No screenshots captured; visual claims are not made. |
| PHP syntax | `php -l` over repository PHP files | Pass | 218 PHP files scanned; zero syntax errors. |
| Performance | 40 GET requests at concurrency 1, 5, 10, 25 against QA Dashboard/Master Schedule | Pass, bounded | Zero HTTP errors; local timings below. These are not production-capacity results. |
| SRS compliance | Targeted review of current Admin/StatStaff rules | Partial / fail | Confirmed Statistics staff PII violation. Full requirement-by-requirement SRS verification remains outstanding. |

## Confirmed bug register highlights

Full reproduction details, expected/actual behavior, affected files/tables, evidence, severity, and recommended remediation are in [ADMIN_BUG_REGISTER.csv](ADMIN_BUG_REGISTER.csv).

1. **ADMIN-BUG-001 — High:** Statistics staff can access the User Management directory and see other users’ email addresses, names, IDs and directory records. This violates SRS requirements at lines 78 and 404–407.
2. **ADMIN-BUG-007 — High:** Spring 2027 CRN 20012 (`CS2007`) and CRN 20069 (`BU1002`) each have 11 enrollments with a physical room capacity of 10.
3. **ADMIN-BUG-002 — Low:** Direct unauthenticated GETs to include-only action PHP files return HTTP 200 with an undefined-function fatal error and an absolute filesystem path. No action was performed.
4. **ADMIN-BUG-003 through 006, 008 — Medium:** Integrity findings in course references, credit values, duplicate section business keys, department eligibility and historical time overlaps.
5. **ADMIN-BUG-009 and 010 — Review:** User/Login and Admin employment-flag discrepancies with unclear intended data policy. These are not automatically repaired or assumed to be functional failures.

## Performance probe

Each concurrency level issued 40 authenticated GETs split between Dashboard and Master Schedule on the local, built-in PHP server. All responses were HTTP 200.

| Concurrent clients | Average | Median | P95 | Maximum | HTTP errors |
| ---: | ---: | ---: | ---: | ---: | ---: |
| 1 | 3.3 ms | 2.6 ms | 6.8 ms | 8.6 ms | 0 |
| 5 | 10.6 ms | 10.5 ms | 18.2 ms | 18.6 ms | 0 |
| 10 | 26.1 ms | 14.9 ms | 64.8 ms | 64.8 ms | 0 |
| 25 | 36.9 ms | 38.9 ms | 43.1 ms | 43.4 ms | 0 |

The PHP development server is a local, constrained runtime and can serialize requests. No memory profiling, DB query-plan profiling, 50-client run, multi-worker deployment, or production capacity conclusion is supported by these numbers.

## Screenshots and browser evidence

No screenshots were captured. Browser automation was attempted, but neither the Chrome surface nor the in-app browser was available. Route status and HTTP response checks are not substitutes for visual, responsive, console, keyboard, or network inspection.

## Deliverables and evidence

- [ADMIN_TEST_CASES.csv](ADMIN_TEST_CASES.csv) — 147 registered Phase 1 and Phase 2 cases with status and evidence.
- [ADMIN_BUG_REGISTER.csv](ADMIN_BUG_REGISTER.csv) — 17 registered findings, including seven from Phase 2.
- [ADMIN_DATABASE_INTEGRITY_REPORT.md](ADMIN_DATABASE_INTEGRITY_REPORT.md) — detailed read-only findings.
- [ADMIN_FIX_ROADMAP.md](ADMIN_FIX_ROADMAP.md) — prioritized repair recommendations.
- `qa-artifacts/scripts/admin_database_integrity.php` — reusable QA-name-guarded database scan.
- `qa-artifacts/scripts/admin_route_smoke.sh` — reusable GET-only local QA route matrix.
- `qa-artifacts/evidence/` — sanitized route matrix, integrity output, exact table counts, PHP lint summary, and load probe metrics. Authentication cookies and raw PII responses were not included.

## Limitations and next steps

The audit exercised many actual writes in Phase 2 on disposable QA fixtures, while preserving original data. It is not a production-scale stress test. Forty registered cases remain NOT TESTED, including browser/UI coverage, selected edge workflows, and true multi-worker races. Follow the updated roadmap and manual browser checklist for closure.


## Phase 2 write-path audit addendum (November 28, 2026)

Phase 2 expanded the audit from route/integrity smoke tests to real authenticated HTTP writes against the isolated QA clone. The source app at `http://localhost:8005` was not used for mutations. The QA app at `http://127.0.0.1:8006` was stopped after tests. All QA fixtures, sections, enrollments, temporary dates, generated schedule rows, and test audit entries were cleaned up; the exact 76-table row-count comparison matches the source baseline after cleanup. The original database was recounted read-only and also matched its baseline. No app source fix, schema change, commit, deployment, or push was made.

### Updated suite totals

`ADMIN_TEST_CASES.csv` now contains **147 registered cases**: **88 PASS, 18 FAIL, 1 BLOCKED, and 40 NOT TESTED**. The 96 Phase 2 cases include role coverage, actual POST workflows, integrity/security regressions, and explicitly untested follow-up cases. The 60-row HTTP write ledger in `qa-artifacts/evidence/phase2_write_tests.csv` records 52 successful expected outcomes and 8 failures/findings. Some rows intentionally represent a successfully exercised pathway that exposed an application defect; the test-register status reflects that defect.

### Newly confirmed application defects

Seven findings were added as ADMIN-BUG-011 through ADMIN-BUG-017. These are the actual behaviors exercised through QA requests, not code-review-only suspicions:

- User bulk activate/deactivate changed state but displayed “0 user(s)” (incorrect affected count).
- Add Course accepted placeholder description `test`; Edit Course rejected it.
- Department update accepted malformed email and phone values; originals were restored after the test.
- Degree requirement handlers treated alphanumeric Course IDs as integers. Add failed; remove falsely reported success while the QA relation remained. The fixture was removed during cleanup.
- Holds page read a `Student_Hold` schema that does not exist: the table has `hold_ID`, `student_ID`, and `hold_Date`; the page query references absent fields and fails. Add/remove handlers themselves were exercised.
- New Faculty creation created no `Faculty_Department` memberships, and the existing assignment UI/action is not wired into the form. A created faculty account was therefore rejected from a department section.
- Semester update accepted a registration start later than its end; the original values were restored.

Additional successful server-side protections were confirmed: Read-Only and StatStaff writes refused; prerequisite self/duplicate/cycle/sequence/cross-department/grade checks; section semester lock, Saturday restriction, department eligibility, time/room conflicts, duplicate section number, Friday duration; stale schedule version rejection; registration duplicate/hold/prerequisite/deadline/cancellation/final-seat behavior; and advisor last-removal protection. The last-seat trial ran against PHP’s single-worker development server, so it is not evidence of multi-worker concurrency safety.

### Expanded data findings

- `Course_Section.course_ID` has **1,723** unresolved historical course references (Fall 2020 through Spring 2026); none were found in Fall 2026 or Spring 2027. The database export script disables `FOREIGN_KEY_CHECKS` around inserts, a plausible way these can enter, but provenance is not established.
- There are **35 distinct instructor-overlap CRN pairs**, represented by **70 overlapping day-period rows**, in older terms only. There are none in Fall 2026/Spring 2027. This corrects the Phase 1 label that called the 70 overlap rows distinct pairs.
- Two Spring 2027 sections exceed room capacity (11 enrolled/10 seats); no test data was used to explain the source state.
- The other read-only findings remain: 4 courses outside the 1–4 credit requirement, 3 Fall 2022 section-number duplicates, 3 historical faculty department mismatches, 72 User rows without Login, and 3 Admin employment flag mismatches.

### Browser and remaining coverage

Browser automation could not be completed because the available Chrome and in-app browser surfaces both required Computer Use permission. No screenshots, responsive inspection, browser console, network panel, or keyboard/accessibility checks are claimed. See [manual_browser_checklist.md](qa-artifacts/manual_browser_checklist.md) for an actionable checklist. The remaining 40 cases are explicitly marked NOT TESTED; visual/UI cases are not implied to have passed.

### Updated deliverables

- [ADMIN_TEST_CASES.csv](ADMIN_TEST_CASES.csv) — 147 cases, including 96 Phase 2 cases.
- [ADMIN_BUG_REGISTER.csv](ADMIN_BUG_REGISTER.csv) — 17 findings; seven added from Phase 2 write tests.
- [ADMIN_DATABASE_INTEGRITY_REPORT.md](ADMIN_DATABASE_INTEGRITY_REPORT.md) — detailed data findings and exact QA/source verification.
- [ADMIN_FIX_ROADMAP.md](ADMIN_FIX_ROADMAP.md) — prioritized remediation sequence.
- [phase2_write_tests.csv](qa-artifacts/evidence/phase2_write_tests.csv) and [phase2_role_routes.tsv](qa-artifacts/evidence/phase2_role_routes.tsv) — redacted QA request/state evidence.
- [manual_browser_checklist.md](qa-artifacts/manual_browser_checklist.md) — outstanding visual and browser checks.
