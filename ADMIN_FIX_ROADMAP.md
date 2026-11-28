# Admin Fix Roadmap

No application fixes were made during this audit. Priorities below reflect demonstrated impact and uncertainty; data repair should follow a record-by-record review and preserve history.

## 1. Critical fixes required immediately

- **None confirmed.** No authentication bypass or unauthorized write was demonstrated in the limited checks performed.

## 2. High-priority functional and security fixes

1. **Statistics staff PII exposure (ADMIN-BUG-001).** Remove StatStaff access to the User Management directory and ensure the Stats portal only returns anonymous aggregate records. Verify all routes and partials for names, email, IDs, and student/faculty record access.
2. **Spring 2027 capacity overruns (ADMIN-BUG-007).** Investigate the two 11/10 sections and registration seat calculation/transaction handling. Do not reduce enrollments automatically.
3. **Access-safe error handling for include-only actions (ADMIN-BUG-002).** Prevent direct web invocation, use a non-success status, and ensure runtime errors/absolute paths are not returned to clients.

## 3. Database integrity fixes

1. Reconcile 1,723 historical section-to-course references. Preserve section, enrollment, grade, and transcript history; determine whether archived course rows or a documented legacy mapping are appropriate.
2. Review the four out-of-range course credit values against catalog source material and dependent academic calculations.
3. Resolve Fall 2022 duplicate section business keys and inspect affected CRNs/history before any change.
4. Review the three faculty department mismatches and 70 legacy instructor overlap pairs. Avoid rewriting historical assignments without a data-owner decision.
5. Clarify the 72 User rows without Login and the three inconsistent Admin employment flags.
6. Establish the intended semantics of `available_Seats` before treating its 1,725 derived differences as a defect.
7. Retain the 136 historical Saturday records unless a separate archival policy authorizes a change.

## 4. SRS compliance gaps

- Gate personally identifying records across all Statistics staff routes, not only User Management.
- Run a complete SRS traceability pass for authentication, data visibility, scheduling, registration, and explicitly forbidden actions. This audit did not establish full compliance.
- Review the Admin full-time requirement against `employment_Status` and `is_full_time` data and application checks.

## 5. UI and usability improvements

- Browser-level screenshots, console/network inspection, responsive layout, keyboard focus and form accessibility could not be completed because no browser surface was available in this session. Re-run these checks in a browser-enabled QA session before accepting the portal UI.
- Keep the already-present sidebar and page redesign changes separate from this audit; they predated this audit in the worktree.

## 6. Optional enhancements

- Add regression tests for role matrices, CSRF, section capacity, department eligibility, and time-overlap checks.
- Add a read-only integrity monitor for the current focus semesters and alert on new anomalies without changing existing records.
- Record query plans and DB timing separately from PHP-server request latency in a representative multi-worker staging deployment.


## Phase 2 reprioritization (actual QA POST evidence)

1. **Privacy and broken admin screen:** address ADMIN-BUG-001 (StatStaff User directory PII) and ADMIN-BUG-015 (Holds GET fatal) first.
2. **Data/relationship correctness:** investigate Spring 2027 room overruns (ADMIN-BUG-007) and the alphanumeric Course ID degree requirement failures/false remove success (ADMIN-BUG-014).
3. **Write-path validation/feedback:** fix bulk affected-count reporting (011), Add Course placeholder-description bypass (012), department contact validation (013), Faculty department assignment workflow (016), and inverted semester date acceptance (017).
4. **Legacy data review:** preserve histories while having data owners review the historical Course_Section orphans, duplicate section business keys, credits, faculty membership mismatches, 35 distinct overlap pairs, and unresolved account/flag states. Do not auto-delete or normalize.
5. **Regression/browser acceptance:** after fixes, rerun the 147-case register’s failed cases and required NOT TESTED cases, then complete `qa-artifacts/manual_browser_checklist.md` with screenshots and console/network evidence.

The 12+ projected faculty credit classification observed in the code is not a defined hard teaching cap. Obtain an explicit workload policy before implementing or testing a hard maximum. The final-seat registration check succeeded on a single-worker PHP server, but a true multi-worker race test remains outstanding. No application changes were made in this audit.
