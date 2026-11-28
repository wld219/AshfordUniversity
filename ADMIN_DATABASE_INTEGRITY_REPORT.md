# Admin Database Integrity Report

**Audit date:** 2026-11-28  
**Source database:** `ashford_university_demo`  
**Audit target:** isolated `ashford_university_admin_stress_qa_20261128` copy  
**Method:** read-only SQL checks, no repair statements; fixture mutations were confined to temporary QA accounts and were removed.

## Environment and preservation

- Source had 76 base tables. A compressed SQL backup was created outside the repository and gzip-verified before testing.
- The isolated QA database was imported from that backup. Before tests, exact row counts matched the source across 76/76 tables.
- After QA fixture cleanup, exact row counts again matched the original across 76/76 tables. The original database was independently recounted at the end and still matches its baseline at 76/76 tables.
- Two temporary administrator fixtures were used to exercise failed-login lockout and lock-manager unlock. They and their QA-only audit records were removed. No fixture rows remain.
- No schema, records, or configuration in the original database were changed.

Evidence: `qa-artifacts/evidence/original_table_counts.tsv`, `qa-artifacts/evidence/qa_exact_table_counts_after_cleanup.tsv`, and `qa-artifacts/evidence/original_exact_table_counts_after_audit.tsv`.

## Check summary

The reusable checker executed **199 assertions** across declared foreign keys, unique keys, prerequisite graph checks, and selected academic integrity rules. **189 returned zero findings; 10 returned nonzero counts.** A nonzero count is not automatically a confirmed product defect; the interpretation follows.

| Check | Count | Assessment |
| --- | ---: | --- |
| `Course_Section → Course` unresolved references | 1,723 | Confirmed referential-data anomaly; all observed in historical terms through Spring 2026. |
| Course credits outside 1–4 | 4 | Confirmed against the prior product requirement; no changes made. |
| Duplicate course/semester/section-number combinations | 3 | Confirmed business-key collisions, all Fall 2022. |
| Saturday section records | 136 | Historical records; none in Fall 2026 or Spring 2027. Preserve them. |
| Sections with faculty missing course-department membership | 3 | Confirmed historical data mismatch, all Fall 2022. |
| Enrolled students greater than physical room capacity | 2 | Confirmed current-focus-term concern, both Spring 2027. |
| `available_Seats` differs from capacity minus enrollment | 1,725 | Unconfirmed: field semantics and cancellation/seat policies need product-owner clarification. |
| Overlapping active assignments for same faculty | 70 | Confirmed conflicts found only in older terms: Fall 2024, Fall 2025, Spring 2024–2026. None found in Fall 2026/Spring 2027. |
| User records without Login rows | 72 | Unresolved: may be intentionally retained non-login profiles; no policy was established. |
| Admin employment flag mismatch | 3 | Three records have `employment_Status='Full-Time'` but `is_full_time=0`; authority of the two fields is unclear. |

### Course sections and capacity details

- Orphaned section course IDs span Fall 2020 through Spring 2026, with the largest per-ID counts including `1101` (42), `3101` (30), `1107` (29), `2101` (28), and `2102` (27). These records were not altered.
- Duplicate section numbers in Fall 2022: `BU1001`, `ED2009`, and `HS3010` each have two records for section number 1.
- Faculty department membership misses: CRNs `30005` (`BU1001`), `30015` (`ED2009`), and `30020` (`HS3010`).
- Capacity overruns: CRN `20012` (`CS2007`) has 11 enrollments in a 10-seat room; CRN `20069` (`BU1002`) has 11 in a 10-seat room.

### Prerequisite integrity

- **202** prerequisite relationships remain in the QA copy.
- The existing composite primary key is `(course_ID, prerequisite_course_ID)`.
- Duplicate pairs: **0**. Self-references: **0**. Cycles detected: **0**. Orphaned prerequisite endpoints: **0**.
- No prerequisite rows were modified.

### Other checks

- No negative available-seat values were found.
- No missing or inactive faculty assignments were found by the tested predicate.
- No physical-room overlap pairs were found by the tested time/day join.
- Declared unique indexes did not contain duplicate keys.

These checks do not prove every database invariant. The script is a targeted integrity audit and does not inspect every field-level enum, transcript calculation, temporal rule, or application-specific relationship.

## Reproduction

Run the QA-guarded read-only check:

```sh
php qa-artifacts/scripts/admin_database_integrity.php "/path/to/isolated-qa-app/.env"
```

The script refuses a database name that does not match `ashford_university_admin_stress_qa_YYYYMMDD` and verifies the connected database before querying. Raw check output is in `qa-artifacts/evidence/database_integrity.tsv`.


## Phase 2 supplemental findings and provenance notes

The Phase 2 audit repeated the integrity scan against the isolated QA copy, exercised real write paths, cleaned all temporary fixtures, then compared exact base-table row counts against the source baseline. All 76/76 table counts match after QA cleanup and the original DB independently matches its baseline. Detailed comparison files: `qa-artifacts/evidence/phase2_qa_exact_table_counts_after_cleanup.tsv` and `phase2_original_exact_table_counts_after_audit.tsv`. No source records or schema were changed.

### Section/course orphan references

The **1,723** `Course_Section.course_ID` references to absent `Course.course_ID` values occur only in historical terms from Fall 2020 through Spring 2026. The orphan set contains no Fall 2026 or Spring 2027 records. These values are not a reason to delete historical section/enrollment data. The database export SQL disables `FOREIGN_KEY_CHECKS` around inserts, which is one plausible ingress path; the audit cannot identify when or by whom the references were introduced, so this is not asserted as definitive provenance. See `qa-artifacts/evidence/phase2_orphan_sections.csv` and `phase2_orphan_summary.csv`.

### Instructor overlap recount

The earlier “70 overlapping active section pairs” label was imprecise. There are **35 distinct CRN pairs** with same-instructor time conflicts, represented by **70 day-period overlap rows**. All are in Fall 2024, Fall 2025, Spring 2024, Spring 2025, and Spring 2026. There are no such pairs in Fall 2026 or Spring 2027. See `qa-artifacts/evidence/phase2_faculty_overlap_pairs.csv`.

### Course and section records

The previously reported two Spring 2027 physical capacity overruns were confirmed by read-only counts: CRNs 20012 (`CS2007`) and 20069 (`BU1002`) each have 11 enrollment rows for a room capacity of 10. The audit did not change enrollment, seats, sections, or room data. Four credit values (CP3400=5, CP4800=5, CS2510=8, ML1000=8) remain outside the 1–4 requirement specified in prior product work. Three Fall 2022 duplicate course/semester/section-number keys and three historical faculty department eligibility mismatches remain unchanged.

Other unresolved states are preserved: 72 User records without Login rows, three Admin employment flag mismatches, 136 historical Saturday sections, and 1,725 available-seat arithmetic differences whose field semantics are not established. These are not automatically classified as data corruption.

### Data scope and evidence

The source database contains 76 base tables. The QA clone started with matching counts, temporary write fixtures were removed, and final exact counts match across all tables. The original source was recounted read-only after testing and still matches the initial baseline. Prerequisite relationships remained 202; their composite key and graph were unchanged. Relevant supplemental files are under `qa-artifacts/evidence/phase2_*.csv` and the two exact table-count comparison TSVs.
