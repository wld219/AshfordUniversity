# Admin Portal Phase 2 — Manual Browser Checklist

**Status: NOT RUN.** Browser access was unavailable in this QA session (Chrome and in-app browser both returned pending Computer Use permissions). HTTP response checks and server-side POST tests do not verify rendering. Use the isolated QA app after starting it with its QA-only DB configuration; do not use the source app at port 8005. Capture screenshots and console/network evidence for each item.

## Routes and role visibility

- [ ] Sign in as Full-Access Admin and inspect Dashboard, Users, Academic Management, Course Sections, Master Schedule, Advisors, Holds, Exceptions/Approvals, Semesters, Audit Logs, and Degree Audit.
- [ ] Repeat relevant routes as Read-Only Admin and confirm controls are hidden/disabled as expected.
- [ ] Confirm Student and Faculty sessions cannot open Admin routes.
- [ ] Confirm StatStaff sees only permitted aggregate/statistics content; specifically verify the User Management privacy defect is fixed before sign-off.

## Responsive layout and interaction

- [ ] At 360px, 768px, and 1280px viewport widths, inspect overflow, sidebar collapse, navigation labels, form layout, tables, and pagination.
- [ ] Click all Academic Management tabs; check course/department/program/prerequisite searches, sorting, filters, pagination, and Add/Edit forms.
- [ ] In Prerequisites, test search, sort, page-local Select All, individual checkboxes, clear selection, cancellation, and confirmed bulk removal using QA-only records.
- [ ] In Course Sections, switch Section List/Create Section tabs; preserve filters; exercise meeting-day/time/instructor/room dependencies and validation messages.
- [ ] In Master Schedule, inspect filter controls, validation report expand/collapse, publish/reopen dialogs, section table, and pagination.
- [ ] In Holds, verify page render after the schema/query defect is resolved; current GET is a fatal error.
- [ ] In Users, verify bulk-action affected counts (current UI incorrectly reports zero despite state changes).
- [ ] Check keyboard-only focus order, visible focus, dialog keyboard behavior, label associations, contrast, and screen-reader names.
- [ ] Inspect browser console and network panel for JavaScript errors, failed assets/requests, PHP error output, or unexpected redirects.

## Evidence to save

- [ ] Screenshots at desktop, tablet, and mobile widths for Dashboard, Academic Management, Course Sections, Master Schedule, Users, Holds.
- [ ] Redacted console/network notes and route/status outcomes. Never save passwords, session cookies, CSRF tokens, or user PII in evidence.
