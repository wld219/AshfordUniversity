#!/bin/sh
# Safe GET-only smoke matrix. Uses an isolated local QA server and caller-supplied
# session cookie jars. No credentials are stored in this script.
set -eu
base=${1:-http://127.0.0.1:8006}
case "$base" in http://127.0.0.1:8006|http://localhost:8006) ;; *) echo 'Refusing non-QA target; expected local port 8006.' >&2; exit 2;; esac
pages='admin/dashboard.php admin/users.php admin/academic.php admin/sections.php admin/master-schedule.php admin/semesters.php admin/advisors.php admin/holds.php admin/exceptions.php admin/audit.php admin/degree-audit.php admin/faculty-activation.php admin/course-prerequisites.php?course_ID=acl601'
run_role() {
  role=$1
  jar=$2
  for page in $pages; do
    if [ -n "$jar" ] && [ -f "$jar" ]; then code=$(curl -sS -b "$jar" -o /dev/null -w '%{http_code}' "$base/$page"); else code=$(curl -sS -o /dev/null -w '%{http_code}' "$base/$page"); fi
    printf '%s\t%s\t%s\n' "$role" "$page" "$code"
  done
}
printf 'role\tpage\tstatus\n'
run_role Full-Access "${ASHFORD_FULL_ACCESS_COOKIE:-/tmp/ashford-admin-level-Full-Access.cookies}"
run_role Student "${ASHFORD_STUDENT_COOKIE:-/tmp/ashford-student.cookies}"
run_role Faculty "${ASHFORD_FACULTY_COOKIE:-/tmp/ashford-faculty.cookies}"
run_role StatStaff "${ASHFORD_STATSTAFF_COOKIE:-/tmp/ashford-statstaff.cookies}"
# Supply fresh QA-only Read-Only / lock-manager cookie jars after preparing fixtures.
[ -z "${ASHFORD_READONLY_COOKIE:-}" ] || run_role Read-Only "$ASHFORD_READONLY_COOKIE"
[ -z "${ASHFORD_LOCK_MANAGER_COOKIE:-}" ] || run_role Lock-Manager "$ASHFORD_LOCK_MANAGER_COOKIE"
run_role Unauthenticated ''
