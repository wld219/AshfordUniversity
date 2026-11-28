# Faculty Teaching Assignment Redistribution — QA Results

**Status:** QA redistribution committed to the isolated QA database only. The original demo database was not modified.

**Project branch:** `ashfordlatestupdate` in `/Users/mohammad/Downloads/Ashford-TestV2-demo` (`3b4e607`). No source files, schema, or UI were changed; no commit or push was made.

## Workload policy verified

The existing workload helper calculates each faculty member's teaching credits separately by semester from distinct, active course sections. It displays Full-Time at 12 or more credits and Part-Time at 1–11 credits. Zero credits are reported here as Unassigned, as requested. The helper does not change the stored `Faculty.faculty_Type` value.

The current implementation and scheduling policy do not define a numerical maximum teaching-credit cap. The redistribution therefore did not create a new cap or change FT/PT logic. The highest calculated workload after redistribution is 16 credits in both semesters; Spring's previous maximum was 20 credits.

## Before and after

| Semester | Teaching credits | Assigned faculty | Full-Time | Part-Time | Unassigned | Active sections | Instructor changes |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Fall 2026 — before | 2,668 | 384 | 55 | 329 | 38 | 667 | — |
| Fall 2026 — QA after | 2,668 | 332 | 166 | 166 | 90 | 667 | 266 |
| Spring 2027 — before | 2,660 | 361 | 81 | 280 | 61 | 667 | — |
| Spring 2027 — QA after | 2,660 | 332 | 166 | 166 | 90 | 667 | 202 |

Credits and section totals are unchanged. After the QA redistribution, Fall has 2,004 Full-Time and 664 Part-Time teaching credits. Spring has 1,996 Full-Time and 664 Part-Time teaching credits.

The assignments now give an equal number of Full-Time and Part-Time teaching faculty in each term. 468 instructor assignments changed: 266 Fall and 202 Spring. Other eligible, record-free assignments were retained when they fit the balanced plan.

## Academic-record protection and eligibility

- 200 Fall and 198 Spring sections had academic or dependent records and remained assigned to their original instructors.
- Changed CRNs were checked against all 16 database tables containing a CRN. None had enrollments, grades, attendance, history, waitlist, or other dependent records at execution time.
- All final instructors are active and have `Faculty_Department` membership for the section's course department. No cross-department assignment was made without that membership.
- Instructor overlap conflicts: **0** in each term.
- Classroom overlap conflicts: **0** in each term.
- Department eligibility failures: **0**.
- Stored faculty employment classifications changed: **0**.
- Cancelled sections, course data, room assignments, time slots, section numbers, CRNs, enrollments, and all academic records were left untouched.

## Integrity checks

- All 76 base-table row counts are unchanged between the QA snapshot and post-transaction QA database.
- Database schema signature is unchanged.
- All 667 non-canceled sections remain in each semester (Fall still has 1 cancelled section; Spring still has 3).
- Assignments outside Fall 2026 and Spring 2027 were not updated.
- `Master_Schedule` still contains 0 rows in both source and QA databases. This pre-existing missing-version-record condition was not changed as part of faculty redistribution.
- Fall 2026's view-only lock checks in the application code were not modified. The QA-only batch transaction changed instructor IDs while leaving that lock configuration and code untouched.
- A canonical data-only dump of the original database after the QA transaction matches the pre-transaction source snapshot (SHA-256 `df9e5ddd35b4c07d036a07abb480bba69cb1f1e8874e1c7fb45950b7fe62de0d`). This confirms the original database was not changed.

## Artifacts

- `faculty_assignment_transfers.csv` — moved CRNs with old/new faculty IDs, department, credits, and time-slot IDs.
- `faculty_workloads_before_after.csv` — per-faculty workload and calculated status for both semesters before and after planning.
- `faculty_workloads_after.csv` — post-transaction workload for every active faculty member in each semester.
- `faculty_redistribution_qa_execution.json` — execution totals and validation results.
- Fresh QA pre-redistribution backup: `/Users/mohammad/Library/Application Support/Ashford University/faculty_redistribution_20261128/faculty_qa_pre_assignment_redistribution_20261128_132057.sql.gz` (gzip validated; SHA-256 `741ec0ae00bb4181a55e752983c6407c28457dd5e937b853df9601f50b6b4331`).

The 468-transfer mapping has not been applied to the original demo database. Approval is required before that separate operation.
