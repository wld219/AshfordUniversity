# Course Section Redistribution — QA and Approved Original Execution

**Final status:** The approved 469-section transfer was committed to the original demo database on 2026-11-28. The QA simulation preceded it; the exact affected CRNs are listed in the linked CSV.

**Run date:** 2026-11-28  
**Branch:** `ashfordlatestupdate`  
**Source database:** `ashford_university_demo` (read-only during this task)  
**QA database:** `ashford_university_redistribution_qa_20261128`  
**QA app source:** `/Users/mohammad/Downloads/Ashford-TestV2-demo`  
**Redistribution applied to original:** No — approval is still required.

## Verified starting counts

The user-provided counts were not the current database values at execution time. The actual source counts were:

| Semester | Total records | Active | Canceled |
|---|---:|---:|---:|
| Fall 2026 | 1,137 | 1,136 | 1 |
| Spring 2027 | 201 | 198 | 3 |
| **Combined** | **1,338** | **1,334** | **4** |

All-semester source count was **3,882 total / 3,877 active / 5 canceled**. The prior dashboard query counted all semesters, explaining why it was much larger than the two-term sum (2,543 active sections are in other terms). The displayed 3,878 differs by one from the current database’s all-semester query result of 3,877; the source snapshot does not establish why that earlier display differed.

The exact source backup was created before QA restore: [backup manifest](/Users/mohammad/Library/Application Support/Ashford University/course_section_redistribution_20261128/backup_manifest.txt). Compressed backup SHA-256: `099807734f3631bd3c9bbb36965852e34dcad77731432795dbf76fb3920fdd56`. The QA database began with exact row counts matching all **76/76** source base tables.

## QA redistribution result

A one-field `Course_Section.semester_ID` update moved **469 active sections** from Fall 2026 to Spring 2027 in a transaction in the isolated QA database. CRNs, course IDs, section numbers, faculty assignments, meeting times, rooms, credits, prerequisites, enrollments, grades, attendance and other academic relationships were not changed. The Fall 2026 lock configuration and application code were not changed.

| Semester | Before active | QA after active | Before canceled | QA after canceled |
|---|---:|---:|---:|---:|
| Fall 2026 | 1,136 | **667** | 1 | **1** |
| Spring 2027 | 198 | **667** | 3 | **3** |
| **Combined** | **1,334** | **1,334** | **4** | **4** |

The active count target is achieved exactly in QA. All-semester active/canceled totals remain 3,877/5. Other semester counts are unchanged.

## Candidate selection and proportionality

The candidate screen started with Fall 2026 active sections and excluded any section with enrollment, grade, attendance, history, waitlist, exception, cancellation, demo/archive enrollment or attendance references. It then excluded candidates with a duplicate course/section number in Spring 2027, an instructor time overlap, or a room time overlap. All remaining candidates had active instructors, valid course-department membership and room capacity at least as large as the section’s available seats.

| Screening step | Count |
|---|---:|
| Fall 2026 active source sections | 1,136 |
| Sections with any academic/attendance/history reference (not moved) | 200 |
| No-reference candidates | 936 |
| Additional candidates blocked by duplicate target section key | 70 |
| Additional candidates blocked by instructor schedule conflict | 16 |
| Additional candidates blocked by room schedule conflict | 26 |
| **Conflict-free, duplicate-free candidates** | **824** |
| **Selected for transfer** | **469** |

Selection was allocated proportionally across feasible department/course-level strata (largest-remainder apportionment), with section choices round-robin across courses within each stratum. All 469 transferred rows are Undergraduate; no Graduate section remained eligible after duplicate/scheduling checks. This means the count target is safe to reach, but the moved set cannot mirror the full source’s undergraduate/graduate mix without changing assignments/times/rooms or moving sections with academic records. Those alternatives were outside the approved constraints, so no such records were touched. Before, moved, and after counts by semester, department, and course type are in [the distribution CSV](department_level_distribution_qa.csv); check-by-check outcomes are in [the validation CSV](redistribution_validation.csv). Dashboard before/after counts are in [the selected-semester count CSV](dashboard_selected_semester_counts.csv).

The full affected section list (CRN, course, section number, department, and course type) is in [redistributed_sections_qa.csv](redistributed_sections_qa.csv).

## Validation results

- **469/469** selected sections were active Fall 2026 records before the QA transaction and had no enrollment, grade, attendance, history, waitlist, exception, cancellation, or archive/demonstration references.
- **469/469** retained course ID, section number, instructor, time slot, room, available seats and canceled state; only semester ID changed.
- No duplicate CRNs (primary key), target course/section numbers, faculty overlaps, or room overlaps after transfer. The checked Fall and Spring focus schedules had zero pre-existing schedule-overlap pairs; Spring still had zero after transfer.
- No enrollment, grade, attendance, prerequisite, course, section, or room records were added or removed. Exact 76-table row counts remain unchanged in QA; the transaction changed values in the existing Course_Section rows only.
- Course IDs remain valid FK values. Course credits, prerequisite links and department/level values were unchanged.
- The app’s Fall 2026 create, update and cancel handlers still explicitly refuse scheduling writes for Fall 2026; no unlock or lock-setting change was made. The one-off QA transfer bypassed those handlers by design; no normal write route was used. The `Master_Schedule` table currently has no records for either focus semester, so no published schedule/version row was available to synchronize.
- The fixed Dashboard summary query now filters Active/Canceled section cards by the selected valid semester. Query verification after the QA simulation yields Fall 2026 **667 active / 1 canceled**, Spring 2027 **667 active / 3 canceled**. The semester dropdown’s default and allowlist remain unchanged.
- Dashboard PHP syntax check: passed. Database schema unchanged.

## Approved original execution and remaining issues

- A fresh source backup was made immediately before execution: `/Users/mohammad/Library/Application Support/Ashford University/course_section_redistribution_20261128/ashford_university_demo_pre_apply_20261128_124603.sql.gz` (SHA-256 `c580e2d0adea63364537014ab42f50e347ad379b489ada54e6fa42ce4c7f61c6`; gzip validated). The earlier QA pre-state backup remains at `/Users/mohammad/Library/Application Support/Ashford University/course_section_redistribution_20261128/qa_pre_redistribution.sql.gz`.
- The approved transaction revalidated all 469 CRNs, all dependent-record tables, section keys, instructor/room overlap checks, faculty department membership, and room capacity before updating. All 501 transaction checks passed; the transaction committed.
- The original database now has **Fall 2026: 667 active / 1 canceled** and **Spring 2027: 667 active / 3 canceled**. All-semester totals remain **3,882 total / 3,877 active / 5 canceled**. All 76 base-table row counts are unchanged.
- The Master Schedule page’s actual `validate_semester_schedule()` data path returns 667 section rows for each semester. Fall has 667 scheduled, 0 unscheduled, and 0 issues. Spring has 667 rows, 665 scheduled, 2 unscheduled, and 4 pre-existing validation issues: CRNs 20012 and 20069 each exceed physical room capacity and the 10-student section limit. Neither CRN was moved. Instructor and room conflict counts remain zero in both terms.
- **Missing Master_Schedule version records:** the `Master_Schedule` table has zero rows total and there are zero `Audit_Log` entries for that entity type. The database cannot establish whether the version records were never created or were removed outside the application's logged workflow. The Master Schedule section table reads `Course_Section` directly and therefore returns 667 rows per term; the header reports “No schedule” and version/publish/reopen state is unavailable until a separate version row is created. No such row was created here. See the separate [Master Schedule version record investigation](master_schedule_version_records.md).
- The regular Fall 2026 lock guards remain in the create, update, and cancel handlers; the dashboard selection query, lock setting, and UI were not changed except for filtering the section summary cards by selected semester. The explicit one-time redistribution updated only `semester_ID` on the 469 validated rows.
- Faculty assignments, enrollments, grades, attendance, credits, prerequisites, and FT/PT logic were not changed. The safe proportional pool contained only Undergraduate sections after target duplicate/conflict screening; the same limitation remains.
- No commit or push was made. Faculty FT/PT workload redistribution remains separate and untouched.
