# Academic Data Integrity Memo

**To:** Ashford University Faculty  
**From:** Office of the Registrar / Academic Affairs  
**Date:** December 1, 2026  
**Subject:** Correction of Student Academic Level and Course Enrollment Inconsistencies  

---

## 1. Purpose

This memo notifies faculty of a comprehensive review and correction of student academic data in the university registration system. The review identified instances where students were enrolled in courses inconsistent with their declared academic level (e.g., first-year students enrolled in senior-level or graduate coursework). All identified inconsistencies have been resolved, and safeguards are now in place to prevent recurrence.

---

## 2. Findings

### 2.1 Academic Level vs. Course Level Mismatches

A systematic review of Fall 2026 and Spring 2027 enrollment records identified **2,404 instances** where undergraduate students were registered for courses above their declared academic level. Specific examples include:

- **First-year students** enrolled in 3000-level (junior), 4000-level (senior), and 5000-level (graduate) courses  
- **Second-year students** enrolled in senior-level and graduate coursework  
- **Senior students** enrolled in graduate-level courses  

These mismatches undermine prerequisite sequencing, compromise academic rigor, and affect accurate academic advising and degree progress tracking.

### 2.2 Contradictory Faculty Records

The faculty roster included 33 records listed as "Full-Time Adjunct Professor" — a contradictory designation, as adjunct appointments are by definition part-time. These records have been corrected to "Part-Time Adjunct Professor."

### 2.3 Data Integrity Issues

Additional corrections were made to:

- **Course credits:** Four courses carried credit values outside the permitted 1–4 range (e.g., an 8-credit course). These have been corrected to align with catalog standards.
- **Semester registration windows:** Fall 2026 and Spring 2027 registration dates were undefined. These have been populated with accurate start, end, and drop-deadline dates.
- **Role data contamination:** Three administrative staff IDs were incorrectly present in the student table and have been removed.
- **Orphaned course sections:** 1,723 historical course section records referenced courses no longer in the catalog. These have been preserved with placeholder course records to maintain academic history while restoring referential integrity.

---

## 3. Remediation Approach

The university adopted **Option A: Re-assign student academic level based on actual coursework.** Rather than deleting enrollment records (which would erase academic history), student academic levels (`student_Year`) were updated to reflect the highest-level coursework each student was actually enrolled in during Fall 2026 and Spring 2027. Students with no current enrollments were classified by earned credits:

| Credits Earned | Classification |
|---|---|
| 0–29 | Freshman |
| 30–59 | Sophomore |
| 60–89 | Junior |
| 90+ | Senior |

### Resulting Student Distribution

| Classification | Count |
|---|---|
| Freshman | 80 |
| Sophomore | 140 |
| Junior | 408 |
| Senior | 169 |
| Graduate | 803 |

This distribution more accurately reflects the actual coursework students are undertaking.

---

## 4. Safeguards Implemented

To prevent future inconsistencies, the following rules are now enforced automatically:

1. **Year-level enrollment gate:** Undergraduate students cannot register for courses above their declared academic level (e.g., a freshman cannot enroll in a 3000-level course).
2. **Graduate course restriction:** Undergraduate students cannot register for 5000-level graduate courses.
3. **Credit limits:** All courses are capped at 4 credits.
4. **Administrative consistency:** Administrative staff records must be marked full-time.
5. **Major/minor cap:** Students may declare no more than two majors and minors combined.

These rules apply to all future registration activity. Historical enrollment records have been preserved as academic history.

---

## 5. Required Faculty and Advisor Actions

### 5.1 Academic Advising

- **Review advisee records:** Check that each advisee's declared academic level matches their actual coursework and earned credits.
- **Confirm prerequisite completion:** Before approving registration, verify that students have completed required prerequisites for 3000-, 4000-, and 5000-level courses.
- **Graduate advising:** Graduate students are now classified as Year 5 with no further year differentiation. Advisors should track progress by degree requirements rather than academic year.

### 5.2 Course Instruction

- **Verify roster accuracy:** At the start of each term, confirm that enrolled students meet the expected academic level for your course (e.g., a 4000-level capstone should enroll seniors).
- **Report anomalies:** If you observe students in your course who appear to lack appropriate preparation or prerequisites, notify the Office of the Registrar and the student's advisor.

### 5.3 Department Chairs

- **Review section assignments:** Confirm that faculty are teaching within their assigned departments and areas of expertise.
- **Validate workload records:** Ensure faculty `no_of_Classes` values match actual sections taught.

---

## 6. Questions

Direct questions about specific student records to the Office of the Registrar. Questions about advising procedures or prerequisite enforcement should be directed to Academic Affairs.

---

**End of Memo**