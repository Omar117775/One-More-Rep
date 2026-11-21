# Backend QA report (Laravel 13, PHP, PostgreSQL 18.6)

## Automated results (this cycle, run after the last backend change)

| Suite | Command | Result |
|---|---|---|
| Feature and unit | `php artisan test --compact` | **1709 / 1709 passed** (16,173 assertions, 235 s) |
| PostgreSQL integration (guarded test DB) | `vendor/bin/phpunit -c phpunit.integration.xml` | **217 / 217 passed** (1,430 assertions) |
| Code style | `vendor/bin/pint --test` | **passed** |
| PHP static analysis | none configured in the repo | NOT APPLICABLE |

The previous cycle was 1703 / 217. The 6 new backend tests cover D3 (×2), D4, D10, D12 and the coach API schedule-cancel route.

## Architecture review (targeted, defect-driven)
- **Layering.** Controllers are thin. Domain logic lives in services (`ActivationService`, `ActivationCodeService`, `SpartanAssistant`, `FoodParseModel`, `ScheduleService`, `ProfileService`). Validation uses Form Requests, output uses API Resources, and authorization uses policies and middleware (`activated`, `subscription.active`, role).
- **Problems found and fixed:**

  | Defect | Problem | Fix |
  |---|---|---|
  | D3 | Duplicated profile creation without the account timezone | Fixed in both creation services |
  | D10 | Missing PHP time-limit guard on the chat path (food parse had one) | Guard added |
  | D12 | Model output not sanitized for echoed prompt tags | Echoed tags stripped |

- **Observation (no change).** `defer()` mail sending runs before the response under `php artisan serve` (PHP built-in server), but after the response under PHP-FPM. This explains part of the slow local registration (D2); production is unaffected.
- **No broad refactor was made.** The existing architecture is sound, and every change is a narrow fix with a test.

## Business rules
Verified by backend tests; live checks where noted.

| Rule | Evidence |
|---|---|
| Only Super Admin creates coaches and ends relationships | `AccountProvisioningTest`, relationship tests. Live: trainee "My coaches" says coaches are assigned by the administrator |
| Workout and Nutrition entitlements are independent | Subscription and entitlement suites. Live: subscription 3 has `features.workout` and `features.nutrition` |
| Expired trainees log in read-only | `J09ExpiryJourneyTest`, subscription enforcement tests. Not exercised on the device (needs admin expiry) |
| Activation codes and discount vouchers are separate | Activation and discount suites |
| Discount invoice: original charge, negative discount line, final amount | Receipt tests. Not shown on the device (no payment fixtures) |
| Coach programs take priority over AI suggestions | Coach priority tests |
| AI plans need preview and explicit confirmation; never silently overwrite | Adopt endpoint tests, `spartan_ai_test.dart` plan preview/adoption group. Live AI plan generation BLOCKED by hardware |
| No fake AI when the provider fails | Live: three provider timeouts, each a clean error with nothing saved |
| Nutrition values come from the database, never the AI | Live: AI-parsed eggs = 148 kcal from DB food 76 |

## Live end-to-end checks against the dev database
These used the app plus the API with the synthetic QA trainee. No production data was involved and no destructive operations were run.

- **Registration through to the real admin workflow:**
  1. Registration (user 8) and email verification via the signed link.
  2. Activation request AR-XRMNKB, which was missing its plan (D4), was cancelled by the admin with an audited reason.
  3. The new request AR-SSYBCC carries plan 2.
  4. The admin issued code 6 through the real API with a temporary token, which was revoked afterwards.
  5. The code was redeemed in the app, creating subscription 3.
  6. Reusing the code returned 422.
  7. The audit chain runs from id 313 to 323.
- **Writes, each confirmed by reading back through the API:**
  - program 4, session 6, cardio 3, measurement 2;
  - food log entries 1 (manual) and 2 (`ai_parsed`);
  - schedule (28 entries), profile update, AI conversations 1–4.

## Open backend items
- **D15:** Arabic alias substring matching.
- **Admin-code provenance:** owner to confirm whether `source: admin_grant` and a null `redeemed_subscription_id` are intended.
- **AI timeouts on CPU hosts:** `AI_CLASSIFIER_TIMEOUT`, `AI_TIMEOUT`, `OLLAMA_TIMEOUT` and `AI_TURN_DEADLINE` need raising, which is an `.env` change for the owner (see PERFORMANCE_REPORT).

## QA run 2026-11-17 (release QA plan, local dev environment)

Environment: PHP 8.5.12, Laravel dev server on 127.0.0.1:8000, local PostgreSQL (`one_more_rep` for live checks, disposable `one_more_rep_test` for the integration suite). Dedicated accounts created by the new create-only command `dev:provision-qa-accounts` (qa-admin@, qa-coach@, qa-trainee@onemorerep.fit); no existing account was modified.

### Automated

| Suite | Command | Result |
|---|---|---|
| Full backend (SQLite in-memory), after the backend changes below | `php artisan test --compact` | PASS: 1832 tests, 17076 assertions, exit 0 |
| PostgreSQL integration | `vendor/bin/phpunit -c phpunit.integration.xml` | PASS: 224 tests, 1486 assertions, exit 0 |
| PostgreSQL integration, artisan form | `php artisan test --configuration=phpunit.integration.xml` | 224 passed but exit 1: duplicate `--configuration` warning from the artisan wrapper (QA-1117-08); not a test failure. Plan step corrected |
| Provisioning commands | `php artisan test --filter=DevProvision` | PASS: 14 tests (5 existing, 9 new) |

### Live API checks (QA accounts)

| Area | Result | Evidence |
|---|---|---|
| Role matrix | PASS | admin/users 200 only for super_admin; coach/relationships 200 only for coach; trainee/assignments 200 only for trainee; guest 401 |
| Tenant isolation | PASS | coach to unrelated trainee: API 403, web 404; coach reading trainee payment 404; trainee on admin endpoints 403 |
| Login rate limit | PASS | 5 failed logins then 429 |
| Payments | PASS | submit 201; reject with reason (trainee sees reason, no receipt); wrong confirmed amount 422; exact amount 200 with receipt, subscription and code; double approve 409; price_minor/status/user_id tampering 422 |
| Duplicate reference | PASS (by design) | accepted at submission and flagged `reference_conflict=true`; approving it is blocked with 409 "Another payment with this reference was already approved" |
| Activation codes | PASS | payment codes shown once (reveal refused 409 by design); reissue revokes the old code; trainee redeems once (201); reuse, coach, unknown, malformed and SQL-like codes all get the same generic 422; audit records issued, reissued, redeemed, redeem_failed, subscription.granted |
| Token revocation | PASS | `auth/logout-all` then old token 401; app returns to sign-in |
| Headers | PASS with note | nosniff, X-Frame-Options DENY, Referrer-Policy set; `X-Powered-By: PHP/x` exposed (QA-1117-05, deployment) |

### Backend changes in this run

- `app/Support/Dev/LocalProvisioningGuard.php` (new): shared local-only DB guard, extracted verbatim from `dev:provision-test-accounts` (behaviour unchanged, its 5 tests pass).
- `app/Console/Commands/ProvisionQaAccountsCommand.php` (new): create-only QA accounts; refuses if any QA email exists, writes passwords only to an untracked credentials file (refuses to overwrite, never prints them, not under `public/`), single transaction with credentials-file rollback. Reviewed by `security-reviewer`: no critical or high issues; the four low findings were fixed and covered by tests.
- `tests/Feature/DevProvisionQaAccountsCommandTest.php` (new, 9 tests).

### Open backend items from this run

QA-1117-03 (dashboard timestamps rendered in UTC), QA-1117-05 (`expose_php`), QA-1117-07 (guard does not allow-list the port). See the defect log in `docs/qa/RELEASE_QA_PLAN.md`.

### Test data created in this run (local dev database only)

Users qa-admin@, qa-coach@, qa-trainee@onemorerep.fit with profiles, one relationship with both services, "Local QA - Coach/Trainee" plans and grants, training fixtures; plan "QA Run 2026-11-17 - Trainee Monthly" (id 5, now deactivated); payments 1 (rejected), 2 (approved, receipt, code 7 revoked and reissued as 8, redeemed), 3 (duplicate reference, rejected); coach nutrition plan "QA1117 Coach Plan ..."; workout sessions 8, 9, 10. Nothing was deleted. Cleanup is optional and must use normal admin flows; receipts and audit rows are append-only by design.

### Addendum 2026-11-18

QA-1117-07 fixed: `LocalProvisioningGuard` also requires the connection port to be in `dev.provisioning.allowed_ports` (`DEV_PROVISION_PORTS`, default `5432`; documented in `.env.example`); a missing or unlisted port is refused. Tests: `php artisan test --filter=DevProvision` 15 passed, 180 assertions (new port assertions fail when the check is removed). The real local configuration (port 5432) still passes. `dev:backup-database` uses only `allowed_hosts` and is unchanged. QA-1117-05 documented in `docs/operations/PRODUCTION_READINESS.md`; QA-1117-03 documented in `docs/architecture/COACH_DASHBOARD.md`. Observation: `ExerciseCatalogImportTest` failed once during a deliberate mutation run of the guard and passes 8/8 on rerun with the fix restored; it does not use the guard (watch for flakiness).
