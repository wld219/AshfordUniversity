# Admin QA artifacts

These files are audit artifacts only. They do not repair application data.

- `scripts/admin_database_integrity.php` is read-only and refuses databases whose name does not match `ashford_university_admin_stress_qa_YYYYMMDD`.
- `scripts/admin_route_smoke.sh` runs only GET requests and refuses hosts other than localhost/127.0.0.1 on port 8006. It accepts optional session cookie jar paths through `ASHFORD_*_COOKIE` environment variables; do not commit or share cookie files.
- `evidence/` contains sanitized status/count/timing output. It intentionally omits credential values and raw user-directory response bodies.

The temporary Read-Only and lock-manager fixture accounts used by the audit were removed after testing. Recreate disposable fixtures in a fresh QA DB before repeating those specific role tests.
