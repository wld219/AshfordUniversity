# Master Schedule Version Record Investigation

**Checked:** 2026-11-28, after the approved section redistribution.  
**Database:** `ashford_university_demo` (read-only investigation after the transfer).

## Finding

`Master_Schedule` has **zero rows in total**, including no row for Fall 2026 or Spring 2027. The table schema uses `semester_ID` as its primary key and stores `status` (`Draft`/`Published`), `version`, creator/updater/publisher IDs, and timestamps. The associated `Audit_Log` query for `entity_Type='Master_Schedule'` also returned zero entries. The database evidence cannot establish whether the schedule rows were never created or were removed outside the audited application's logged workflow.

Both semesters have a known start date. The Master Schedule page derives its section table and validation from `Course_Section` through `schedule_section_rows()` / `validate_semester_schedule()` independently of the version row. Consequently, it currently returns **667 section rows for each term** even though the header status is **No schedule**. Version, publish, and reopen state are unavailable until a separate Master Schedule record is created. The normal create action was not invoked as part of redistribution.

## Current dynamic Master Schedule validation

| Semester | Section rows | Scheduled | Unscheduled | Issues | Faculty conflicts | Room conflicts | Version row |
|---|---:|---:|---:|---:|---:|---:|---|
| Fall 2026 | 667 | 667 | 0 | 0 | 0 | 0 | Missing |
| Spring 2027 | 667 | 665 | 2 | 4 | 0 | 0 | Missing |

Spring's four issues are pre-existing: CRNs **20012** (`CS2007`) and **20069** (`BU1002`) each exceed both physical room capacity (10) and the section's 10-student limit. Neither section was moved. These issues are separate from the missing version records and do not represent new instructor/classroom scheduling conflicts.

## Scope

No `Master_Schedule` or `Audit_Log` row was inserted, deleted, or updated during redistribution. Creating or publishing versioned schedules is a separate administrative action and remains outstanding.
