# Faculty conflict correction — original database validation

- **Database:** `ashford_university_demo`
- **Transaction:** 167 approved faculty assignments committed (107 Fall 2026; 60 Spring 2027)
- **Fresh backup:** `/Users/mohammad/Library/Application Support/Ashford University/faculty_redistribution_20261128/backups/ashford_university_demo_before_faculty_conflict_correction_20261128_142355.sql.gz`
- **Backup SHA-256:** `8822d0e2a942f9689d1fd47638084febcc4c638d96706b6ecab9da0bdc1a6fc4` (gzip integrity verified)
- **Source assignments:** all 167 approved old faculty IDs revalidated before update; zero mismatches

| Semester | Active sections | Credits | FT | PT | Unassigned | SQL faculty conflicts | SQL room conflicts | App faculty conflicts | App room conflicts |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| Fall 2026 | 667 | 2,668 | 166 | 166 | 90 | 0 | 0 | 0 | 0 |
| Spring 2027 | 667 | 2,660 | 166 | 166 | 90 | 0 | 0 | 0 | 0 |

The pre-correction application validator found 17 Fall and 14 Spring faculty conflicts. Both the independent SQL overlap query and the application Master Schedule validator report zero faculty and room conflicts after the update.

All 76 base-table row counts, schema, department eligibility, teaching credits, meetings, rooms, enrollments, protected academic records, stored faculty classifications, and Master Schedule rows were preserved. The Fall 2026 scheduling lock remains active.

The four existing Spring capacity errors remain unchanged: CRNs 20069 (BU1002) and 20012 (CS2007) each exceed the 10-seat room capacity and 10-student section limit. No changes were made to those sections, enrollments, or rooms.

Exact approved mapping: `/Users/mohammad/Downloads/Ashford-TestV2-demo/qa-artifacts/reports/faculty_conflict_correction_qa_20261128/faculty_conflict_correction_plan.csv`.
