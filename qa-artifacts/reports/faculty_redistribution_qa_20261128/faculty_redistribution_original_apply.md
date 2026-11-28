# Faculty Teaching Assignment Redistribution — Original Database Apply

**Result:** Completed successfully in `ashford_university_demo` after approval. All 468 approved instructor transfers committed in one transaction.

## Before and after

| Semester | FT / PT / Unassigned before | FT / PT / Unassigned after | Active sections | Teaching credits | Instructor transfers |
| --- | ---: | ---: | ---: | ---: | ---: |
| Fall 2026 | 55 / 329 / 38 | **166 / 166 / 90** | 667 → 667 | 2,668 → 2,668 | 266 |
| Spring 2027 | 81 / 280 / 61 | **166 / 166 / 90** | 667 → 667 | 2,660 → 2,660 | 202 |

## Validation

- All 468 transfer rows revalidated against their current CRN, semester, old instructor, course ID, department, credits, time slot, active status, target faculty activity, and `Faculty_Department` eligibility before updates.
- All 468 target CRNs remained free of dependent academic records in all 16 CRN-bearing record tables.
- Every post-update active section has an eligible department instructor. No instructor conflicts, classroom conflicts, or department eligibility errors were found in either term.
- Protected sections retained their instructors: 200 Fall and 198 Spring.
- Section CRNs, courses, section numbers, room assignments, meeting times, seats, cancellation status, and section totals were preserved. Fall has 1 canceled section and Spring has 3, unchanged.
- Stored `Faculty.faculty_Type`, `Full_Time_Faculty`, and `Part_Time_Faculty` rows are unchanged.
- All 76 base-table row counts and the schema are unchanged.
- No assignments outside Fall 2026 and Spring 2027 were changed.
- Fall 2026's lock remains active (semester start: 2026-08-24); the application lock code was not modified. `Master_Schedule` remains at its pre-existing 0 rows; no version records were created or changed.
- A fresh post-commit read confirmed 468/468 approved CRNs now have their approved target instructor IDs, with the requested per-semester workload counts and zero scheduling or department conflicts.

## Backup and scope

Fresh pre-apply backup: `/Users/mohammad/Library/Application Support/Ashford University/faculty_redistribution_20261128/ashford_university_demo_pre_faculty_apply_20261128_135304.sql.gz`

SHA-256: `0ee2699d51dffe8130cd862ef802ff987f4b35578d9ae61e8454115164ecd747` (gzip integrity check passed).

Only `Course_Section.faculty_ID` was updated for the approved 468 CRNs. Student enrollments, faculty roster queries, `Master_Schedule` records, schema, and UI were not modified. No commit or push was made.
