# Faculty conflict correction — QA report

- **QA database:** `ashford_university_faculty_redistribution_qa_20261128`
- **Original database:** `ashford_university_demo` (not modified)
- **Changes applied in one transaction:** 107 Fall 2026 and 60 Spring 2027 `Course_Section.faculty_ID` assignments
- **QA backup:** `/Users/mohammad/Library/Application Support/Ashford University/faculty_redistribution_20261128/backups/ashford_university_faculty_redistribution_qa_before_conflict_correction_20261128_141706.sql.gz`
- **Backup SHA-256:** `b09d393744e654f94485f34cfa812c3a1d5c01e99823aff93706474499a04511`

| Semester | Active sections | Teaching credits | FT | PT | Unassigned | SQL faculty conflicts | SQL room conflicts | App faculty conflicts | App room conflicts |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| Fall 2026 | 667 | 2,668 | 166 | 166 | 90 | 0 | 0 | 0 | 0 |
| Spring 2027 | 667 | 2,660 | 166 | 166 | 90 | 0 | 0 | 0 | 0 |

The corrected overlap predicate detects identical, partial, and fully contained intervals on shared meeting days (`start_a < end_b AND start_b < end_a`). The application validator already uses this correct interval rule. Its original QA plan generator had the faulty predicate and is no longer used for this validation.

The 167 reassigned sections had no CRN references in the 16 CRN-bearing base tables checked. All 76 base table row counts, schema, academic records, meeting times, classrooms, enrollments, stored faculty classifications, and the Fall 2026 lock were preserved.

The Master Schedule validator still reports four pre-existing capacity validation errors in Spring 2027: CRN 20069 (BU1002) and CRN 20012 (CS2007) each exceed the 10-seat room capacity and the 10-student section limit. These CRNs were not reassigned, and no enrollment or room data was changed. Spring validator reports 665 of 667 sections scheduled because those two sections fail its capacity checks.

Exact proposed original-database mapping for review: `faculty_conflict_correction_plan.csv`.
