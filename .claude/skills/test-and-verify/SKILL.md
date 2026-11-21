---
name: test-and-verify
description: One More Rep verification and reporting procedure — choose the narrowest relevant tests and static analysis, run them once, and report exact commands and results. Use before declaring any code change done.
---

# Test and Verify

## Choose checks
| Changed area | Checks |
|---|---|
| backend PHP | `php artisan test --filter=<Test>`; `vendor/bin/pint --test <paths>` |
| backend shared code (middleware, policies, models, config) | full `php artisan test` |
| mobile Dart | `flutter analyze`; `flutter test <files>` |
| docs / config only | no test run; state "no tests applicable" |

Backend tests use in-memory SQLite (phpunit.xml). Never point tests at PostgreSQL dev data. Never run migrations, seeders, or DB commands as part of verification without approval.

## Run rules
- Run each check once per code change. Re-run only after a fix or with a stated reason.
- On failure: read the first relevant error, fix, re-run that test only.
- Trim output to the summary and failures.

## Report (exact, never inferred)
```
CHECKS:
- <exact command> — PASS (N tests) | FAIL (N failed: <names>) | NOT RUN (<reason>)
CHANGED: <paths>
UNVERIFIED: <anything not tested>
```
Never claim a check passed unless it ran and passed in this session.
