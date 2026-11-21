# One More Rep: Release 1.0 status report (2026-11-05)

**Labels:** COMPLETE = implemented and verified · PARTIAL = implemented, not fully verified · BLOCKED = needs the owner or an external dependency · NOT STARTED.

**Overall:** the code is complete for Release 1.0 scope and verified by automated tests. It is **not FINAL RELEASE READY**. The remaining items are genuine external owner requirements: signing key, two manifest edits, AI provider key, artwork, legal URLs, catalog import and device QA. There is **zero messaging (WhatsApp) integration or configuration** (owner decision L, 2026-11-05). Nothing is committed or pushed (owner rule).

## Verified test results

| Suite | Command | Result |
|---|---|---|
| Backend (SQLite) | `php artisan test --compact` | **1223 / 1223 passed** |
| Backend (PostgreSQL integration) | `vendor/bin/phpunit -c phpunit.integration.xml` (isolated `one_more_rep_test`) | **157 / 157 passed** |
| Backend formatting | `vendor/bin/pint --test` | pass |
| Flutter tests | `flutter test` | **573 / 573 passed** |
| Flutter static analysis | `flutter analyze` | no issues |
| Android debug build | `flutter build apk --debug` | builds |
| Android release build | `flutter build apk --release` | **BLOCKED**: fails fast with "android/key.properties is missing" (by design; no keystore exists) |
| Real device | — | **not performed**: no device was used |

## Status by area

| Area | Status | Notes |
|---|---|---|
| Backend audit and stabilization | COMPLETE | 3 independent audits (schema, security, code quality), with every finding fixed or documented in `docs/architecture/BACKEND_AUDIT_2026-11-04.md`. Every phase also had its own security review, with Critical and High findings fixed. |
| Database | COMPLETE | Dev DB 75/75 migrations plus the deferred snapshot enforcement, each batch applied after a verified `dev:backup-database`. FK history protection (RESTRICT), NULL-safe CHECKs, indexes and integrity constraints are in place. |
| Obsidian Gold design system | COMPLETE (visual review on a device pending) | Exact palette with the 80/15/5 rule, Barlow Condensed (OFL) for display text, Phosphor icon fonts (MIT), and a five-tab shell. |
| Splash and onboarding | COMPLETE | Code-drawn Spartan mark; 7 original illustrated screens; shown on first launch and replayable. Launcher icon artwork is **BLOCKED** on the owner (specs in `mobile/docs/design/BRAND_ASSETS.md`). |
| Registration and activation gate | COMPLETE | In-app flow: request → Super Admin review in the dashboard (any communication or payment confirmation is handled manually outside the app) → user-bound code → redeem → entitlements activated. No messaging link, package or config. Public trainee registration with a public signed email-verify link. The strict gate (403 `activation_required`) covers every protected API, plus the Flutter AuthGate. Existing trainees were grandfathered and no access was revoked. |
| Super Admin activation management | COMPLETE | Multi-item, user-bound, single-use, hashed codes with expiry, revoke, request queue, and activation history. Available in the API and on the web. |
| Coach-specific pricing | COMPLETE | Append-only overrides; the price is resolved server-side and snapshotted. |
| Independent workouts and manual exercises | COMPLETE | Private custom exercises, a builder with "+", reorder, edit/delete with undo, start workout; strictly separated from coach plans. |
| Real progress tracking | COMPLETE | Name snapshots, an immutable revision journal (the hard-delete defect is fixed), and progress comparisons at the same weight ("+1 rep at 40 kg"). |
| Strict sequential rest timer | COMPLETE | One app-wide timer; never auto-starts; persisted across restarts and protected against clock changes. Background notifications are not implemented (would need a new package); documented. |
| Nutrition (coach and independent) | COMPLETE | Entitlement-gated; AI plans can be saved. |
| Spartan AI | COMPLETE (code), **BLOCKED** (live) | Provider abstraction (Groq, Gemini paid tier only, Ollama), a two-layer server-side domain guard, normalization, quotas, timeouts, validated plan parsers, idempotent adoption, and the full chat UI. With no key configured it honestly shows "not connected". |
| AI provider evaluation | COMPLETE | `docs/architecture/AI_PROVIDER_EVALUATION.md`: Groq is recommended (no retention by default, ZDR available, strict JSON schema). Gemini's free tier is rejected for privacy. |
| Android release readiness | **BLOCKED** | Missing: keystore (`android/key.properties`), manifest label and `allowBackup=false`, icon assets, privacy policy and terms URLs. **No extra `<queries>` entry is needed** (`url_launcher` was removed). |

## Owner manual actions (exact)

1. **AI:** create a Groq account, enable Zero Data Retention, then in `backend/.env` set `AI_PROVIDER=groq` and `GROQ_API_KEY=…`. Run `php artisan config:clear`, then check that `GET /api/v1/ai/suggestions` returns `meta.available: true`.
2. **Exercise catalog:** this was blocked for Claude by the auto-mode classifier.
   - `php artisan exercises:import-catalog --apply`
   - `php artisan exercises:import-content --apply --operator=<name>`
   - `php artisan storage:link`
3. **Data backfills** (dry-run first):
   - `php artisan coaching:grandfather-services --before=<date> --admin=<id>`
   - `php artisan achievements:backfill --apply`
   - Before go-live: `php artisan activation:grandfather --before=<date> --apply`
4. **Android:**
   - Create an upload keystore and `android/key.properties` (outside git).
   - Apply the manifest edits from `docs/release/ANDROID_RELEASE_CHECKLIST.md`: label and `allowBackup=false`. No `<queries>` change.
   - Provide launcher and splash artwork.
   - Provide privacy policy and terms URLs (`TERMS_URL`, `PRIVACY_URL` dart-defines).
5. **Production:**
   - Set `TRUSTED_PROXIES` (an explicit list), `ACTIVATION_CODE_PEPPER`, and mail transport.
   - Run `php artisan app:production-check`.
   - Configure the server headers for `/storage` (see `docs/operations/PRODUCTION_READINESS.md`).
6. **Content review:** a qualified coach should review the 163 AI-drafted exercise guides before marking them reviewed.
7. **Device QA:** run the app on a real Android device against the local backend, using the checklist in `docs/qa/RELEASE_QA_PLAN.md`.
8. **Git:** review the diff, then commit and push manually (22 earlier local commits plus all uncommitted work).

## Known limitations

- Strict AI scope refuses terse follow-ups that contain no fitness words (e.g. "make it 4 days") unless the plan intent is selected.
- Rest-timer completion while the app is backgrounded fires on resume only.
- Previous-session hints in the workout log are not implemented.
- Registration reveals whether an email is already taken (accepted trade-off, rate-limited).
- The token budget does not count failed AI turns.

## Update 2026-11-05: messaging integration removed (owner decision L)

**Completed (implementation):**
- **Backend:**
  - Removed the `whatsapp_url` field, the URL builder, `config('activation.whatsapp_number')` and `WHATSAPP_ACTIVATION_NUMBER` from `.env.example`.
  - The gate error and `/auth/me` activation block are now `{status, pending_request}`.
  - Admin and payment copy is neutral.
  - Tests are updated and assert that the exact structure contains no contact link.
- **Flutter:**
  - Removed `url_launcher` (all 8 packages) and the URL opener.
  - Removed the WhatsApp UI; the activation screen is a fully in-app flow with neutral copy.
  - Video and terms links are copy-only.
  - Tests are updated.
- **Android:** the manifest needs no extra `<queries>`. The existing block is Flutter's standard `PROCESS_TEXT` entry.
- **Docs:** updated the decisions (H amended, L added), activation design, API conventions, payments, journeys, release checklist and execution state.
- **Preserved:** request → admin review → user-bound, single-use, expiring, revocable codes → rate-limited redemption with audit history → entitlement activation.

**Verification (re-run after the change):**

| Check | Result |
|---|---|
| SQLite | 1223/1223 |
| PostgreSQL | 157/157 |
| Pint | clean |
| Flutter | 573/573 |
| `flutter analyze` | clean |
| Debug APK | builds |
| Release APK | fails only on the missing `key.properties` (expected) |
| Grep for whatsapp/wa.me/url_launcher/UrlOpener across backend app, config, routes, database, resources, bootstrap, .env.example, mobile lib, pubspec, all platform folders and the release/operations docs | **no matches** |

The only remaining mentions are the owner decision L text, a dated history note, the owner's own policy files (`AGENTS.md` and the `.claude` skill, untouched), and three Flutter test assertions that verify the absence of any such link.

## Update 2026-11-06: plan-based activation codes and the activation input fix

**Completed and verified:**
- **Activation code input bug (owner-reported):**
  - Root cause: `activation_screen.dart` disabled the field (`enabled: !unverified`) for every trainee with an unverified email. That is every newly registered trainee.
  - Fix: the field is always editable. Verification is enforced when the user presses Redeem (403 `email_unverified` → verify prompt with resend).
  - The shared `OmrCodeField` uppercases input and filters it to valid characters. It supports paste, deleting characters, a clear button and a validation error.
  - Covered by regression tests.
- **Plan-based codes (owner decision M; `docs/architecture/PLAN_CODES.md`):**
  - Plans are managed by the admin: days 1–730, price and currency, payment instructions, Workout and/or Nutrition.
  - Batch generation (1–5000 per batch, CSPRNG, HMAC plus pepper) with an encrypted copy for viewing and CSV export of unused codes; the copy is wiped on redeem, revoke or expiry.
  - Codes are **not pre-bound** to an account and are **single-use globally**. The first redemption wins through a conditional UPDATE, proven by a two-connection PostgreSQL test of the claim.
  - `code_plan_mismatch` is checked without consuming the code.
  - Each batch stores the plan terms at generation, so editing the plan later changes nothing for existing codes.
  - The subscription starts at redemption, or stacks after an active one, and grants only the plan's features.
  - Feature enforcement (403 `subscription_feature_required`) covers own programs, custom exercises, schedule, own nutrition plans, AI adoption, sessions on own programs and standalone cardio. Coach-assigned work is exempt.
  - Existing subscribers keep both features.
- **Flutter:**
  - The plans list, from the API with nothing hardcoded, is the primary activation flow, with verbatim payment instructions and a code redeemed against the selected plan.
  - Success shows the end date and features. Renew/extend is available from Profile.
  - The feature-required panel appears on every gated write.
  - The in-app payment form is removed for app subscriptions; coach-service purchases keep theirs.
- **Exercise catalog scope (decision N):** the 163 names are enough for Release 1.0. Content is optional.
- **Security review:** no Critical or High findings. The Medium (sessions on own programs not feature-gated) and every Low are fixed.

**Verification:**

| Check | Result |
|---|---|
| SQLite | 1282/1282 |
| PostgreSQL | 166/166 |
| Pint | clean |
| Flutter | 614/614 |
| `flutter analyze` | clean |
| Debug APK | builds |
| Release APK | fails only on the missing `key.properties` (expected) |
| Dev DB | 80/80 migrations plus the deferred one; latest backup `one_more_rep_20261105_181801_pre_batch_snapshot.dump` |
| WhatsApp / url_launcher grep (code, config, Android) | no matches |

## Update 2026-11-09: connectivity, food database, Ollama decision, dev migrations

**Status: READY AFTER OWNER ACTIONS for the existing Release 1.0 scope. The AI food-parsing backend is NOT built** (the owner stopped that agent before it changed any file).

**Owner decisions applied:**
- **Model (decision O):** `qwen2.5:3b` is the provisional default, configured once (`OLLAMA_MODEL`). The 4B benchmark was not restarted, and no more models were downloaded.
- **Dev migrations:** authorized for the verified development database only.

**Completed and verified:**
- **Real-device connectivity:** fixed in code, **real-device verification required.**
  - Covers the `/health` probe, the global Connection Lost gate, precise failure kinds, and cleartext only in debug/profile.
  - The owner must start the server with `php artisan serve --host=0.0.0.0 --port=8000`, open TCP 8000 in the firewall, and run the app with `--dart-define=API_BASE_URL=http://<PC-IP>:8000/api/v1`. See `mobile/docs/DEV_DEVICE_SETUP.md`.
- **Food database, NutritionEngine, USDA importer (Foundation and SR Legacy, CC0), food log with immutable snapshots and idempotency, daily summary with coach-first targets, admin food management:**
  - See `docs/architecture/FOOD_DATABASE.md`.
  - Security review: no Critical or High findings. Three Low fixes were applied: PATCH `portion_id` without `count` returned 500 and now returns 422; non-admins no longer see deactivated recipe ingredients; search requires at least 2 characters. The fourth Low was assessed as not exploitable.
- **Pre-existing analytics bug:**
  - The default window ended on the UTC date, so between 00:00 and 02:00 Cairo time, today's workouts were missing and `to=<local today>` returned 422.
  - It now uses the trainee's local day. Regression test added.
- **Ollama:**
  - Production is allowed only on loopback, private IPs or owner-listed hosts (`OLLAMA_ALLOWED_HOSTS`). Public addresses disable AI.
  - Benchmark and limitations are in `docs/architecture/OLLAMA_RUNTIME.md`; the script and raw results are in `docs/qa/ollama-benchmark/`.
- **Flutter food log** (Nutrition → Food log):
  - Day totals with unknown-nutrient handling, targets only when the backend provides them, and manual search, add, edit and delete with `client_entry_id`.
  - "Describe with Spartan AI": preview, mandatory clarification and confirmation; never auto-saves.
  - AI error states fall back to manual entry. EN and AR.
  - Formatter bug fixed: values of 1000 or more lost the thousands separator ("2,000" was shown as "2").

**Measured model results:**

| Model | JSON | Food | Quantity | Unit | Latency avg |
|---|---|---|---|---|---|
| qwen2.5-coder:3b | 10/10 | 0.69 | 0.54 | 0.69 | 12.8 s |
| **qwen2.5:3b** | 10/10 | **0.85** | **0.62** | **0.85** | 13.1 s |
| gemma3:4b, qwen3:4b | not measured (run stopped for low memory, not restarted) | | | | |

**Dev database:**
- Target verified: environment `local`, database `one_more_rep` on 127.0.0.1.
- The 5 food migrations are additive only. `down()` refuses to run while a table has rows.
- Backup `D:\FitnessApp-backups\one_more_rep_20261109_234943_manual.dump`: 288,344 bytes, 620 TOC entries, SHA-256 `d5b48132…e7e2fb`, checked against the file.
- `php artisan migrate`: 5 applied (batch 14), 0 pending.

**Verification:**

| Check | Result |
|---|---|
| Backend SQLite (after migrations and fixes) | 1374/1374, plus the food (47) and AI provider (14) files re-run after later edits: pass |
| Backend PostgreSQL integration | 188/188 |
| Pint | clean |
| `flutter analyze` | no issues (run by the Flutter agent) |
| `flutter test` | 702/702 (run by the Flutter agent) |
| Debug APK | builds (2026-11-09) |
| Release APK | not re-run; fails only on missing `key.properties` (unchanged) |

**Remaining blockers and owner actions:**
1. **AI food parsing backend** (`POST /trainee/food-log/parse` and `/confirm`) is not implemented. Until it exists, the Flutter "Describe with Spartan AI" flow shows its error state and falls back to manual entry. The contract is specified in this session; the RAG knowledge base is also not started.
2. **Enable AI locally:** set `AI_PROVIDER=ollama` in `backend/.env` (currently empty, so AI is off), then run `php artisan config:clear`.
3. **Ollama production host:** a private-network server, ideally with a GPU (about 13 s per request on the laptop CPU). Re-benchmark the 4B models there.
4. **USDA data:** download the Foundation and SR Legacy CSVs, dry-run, then run `php artisan foods:import-usda <dir> --apply`. Egyptian dishes need owner-curated values with sources; none are invented.
5. **Real device:** server binding, firewall rule, and the checklist in `mobile/docs/DEV_DEVICE_SETUP.md`.
6. **Still open from before:**
   - Catalog import and backfills.
   - Production env values: `APP_DEBUG=false`, https `APP_URL`, `ACTIVATION_CODE_PEPPER`, mail, `TRUSTED_PROXIES`, keys.
   - Signing key, manifest label and `allowBackup`, artwork, legal URLs.
   - Git review, then commit.

## Update 2026-11-10: Spartan AI hardening, knowledge-base migrations, citations, queue

**Status:** READY AFTER OWNER ACTIONS. Spartan AI is **not yet verified end-to-end** with Flutter, a running server, the dev database and Ollama all together (see the limitations below).

- **Food-parsing security, 4 findings fixed:**
  - The shared Ollama slot is held per call, and the lock expires after the timeout plus 10 s.
  - Global parse ceilings are added.
  - IPv6 embedded-IPv4 addresses are validated.
  - Redirects are never followed.
  - Hostnames are normalized.
  - Earlier: the model's question text is never shown, and a failed confirm marker is logged.
- **Knowledge-base security review:** 4 Medium and 3 Low findings fixed, then a re-review found 1 Medium and 4 Low new issues.
  - Fixed:
    - Transactional locking, always source then document, including publish.
    - Conditional failure marking.
    - A heartbeat during indexing.
    - PDF decode limits and a page pre-check.
    - Stale uploads and re-upload of failed files.
    - Empty chunks.
    - Retrieved text moved out of the system prompt.
    - Guaranteed progress for each slice, a stall limit, and refusing a mid-run model change.
    - The slice length is clamped.
    - Files of failed extractions are deleted.
  - Documented residual: a late `failed()` callback from an old job can mark a newer re-approved run of the same document as failed. This is safe: the active version stays untouched and an admin can retry.
- **Queue (dev `QUEUE_CONNECTION=database`):**
  - Indexing runs in slices of up to 20 s with job timeout 85 s, below `retry_after` 90.
  - Jobs are unique per document and never overlap. A job the queue gives up on marks only that version failed.
  - `php artisan knowledge:resume-indexing` re-queues stuck documents.
  - The sync queue indexes in the request.
  - Worker: `php artisan queue:work --timeout=85 --tries=5`.
- **Dev database:**
  - Target verified (`local`, `one_more_rep`, 127.0.0.1).
  - The 4 knowledge migrations are additive only.
  - Backup `D:\FitnessApp-backups\one_more_rep_20261110_120021_manual.dump`: 318,658 bytes, 685 TOC entries, SHA-256 verified `68aa5bc8…91a0e4`.
  - `migrate`: 4 applied (batch 15), 0 pending. Constraints and indexes were checked on the database.
- **Flutter chat citations:**
  - Sources list: ref, title, publisher, page only when it is stored, and referenced vs related.
  - Expandable excerpt and license, with the URL copyable.
  - "Based on approved sources" indicator, and a "keyword search only" label when retrieval is degraded.
  - A notice per reason when the knowledge base doesn't cover the question.

| Check (2026-11-10) | Result |
|---|---|
| Backend SQLite | 1590/1590 |
| PostgreSQL integration | 201/201 |
| Pint | clean |
| `flutter analyze` | no issues |
| `flutter test` | 716/716 |
| Debug APK | builds |
| Live Ollama food parse (qwen2.5:3b, in-process API with SQLite) | 2/2, about 44 s for both cases |
| Live embedding retrieval (bge-m3) | 1/1 (Arabic query → English chunk, 0.367) |

**Not verified:**
- Flutter app → running server → dev database → Ollama in one flow, which needs a device or emulator and test accounts.
- Real foods: the food tables are empty until the USDA import.
- Real knowledge content.
- Retrieval thresholds.
- Behaviour with many users at once.

## Update 2026-11-10 (b): autonomous completion mandate

**Status: READY AFTER OWNER ACTIONS.** All in-scope code is implemented and verified by automated and live tests. Remaining items are owner-only: data rights and approvals, alias review, signing, production values, and a real-device test.

**Completed in this mandate:**
- **Food search A+B:**
  - `locale` ranks languages instead of filtering them (Arabic-UI regression fixed).
  - Words match in any order, with plurals, light Arabic prefix stripping, typo tolerance as a fallback, a penalty for processed foods and food parts, and exact and common foods first.
  - Cooking-state safety: no auto-selection across states (raw/cooked/boiled/grilled/fried/canned/dried…); state questions in Arabic and English.
- **Arabic aliases (Phase D):**
  - Alias review workflow with pending, approved and rejected states, provenance, importer, admin API, web queue and audit.
  - Pending aliases are searchable but never auto-selected.
  - Curated list `backend/database/data/food_aliases_ar.csv`: 316 rows, 194 names, 197 foods, each justified, exclusions documented. Imported as **pending**.
- **Coach web renewal:** status, plans and payment instructions, with payment submission for Super Admin approval.
- **Coach workout priority:** coach programs come before own and AI programs on the home screen (Flutter).
- **New tests:**
  - activation codes and discounts kept separate;
  - receipt discount shown as a negative line;
  - real two-connection PostgreSQL concurrency test for discounts;
  - deterministic fix of the flaky `ServicePlanPurchaseTest` (an apostrophe in a random name).
- **Defect found by the end-to-end run and fixed:** the USDA import failed with the default 128 MB PHP CLI memory limit.

**Database (dev only; each step preceded by a backup verified with SHA-256 and `pg_restore --list`):**

| Step | Backup |
|---|---|
| Migration 2026_11_19_100001 (alias review fields) | `one_more_rep_20261110_161815_manual.dump` (`8a0ed7ba…8d71`) |
| 316 curated aliases imported as pending | — |
| Migrations 2026_11_19_100002 and 100003 | `one_more_rep_20261110_163234_manual.dump` (`574b8a48…d500`) |

Current counts: foods 374, portions 381, aliases 316 (all pending), food logs 0, users 7, subscriptions 2. 0 pending migrations.

**Verification (2026-11-10):**

| Check | Result |
|---|---|
| Backend (SQLite) | 1689/1689 |
| PostgreSQL integration | 216/216 |
| Pint | clean |
| `flutter analyze` / `flutter test` | clean / 720/720 |
| Debug APK | builds |
| Release APK | stops only on the missing `key.properties` (owner) |
| Live end-to-end (API + PostgreSQL test DB + real Ollama qwen2.5:3b) | PASSED, 23 assertions in 56 s |
| Security reviews | food search, aliases (two rounds), coach payments: no Critical or High findings; all Medium and Low findings fixed |
| WhatsApp / url_launcher in code | none |

What the live end-to-end run showed:
- an Arabic search found chicken breast;
- "200 جرام صدور فراخ مطبوخة" auto-selected the cooked breast, 332 kcal, calculated by the engine;
- "طبق رز أبيض" asked "نيء ولا مطبوخ؟" instead of choosing raw rice;
- confirm saved the engine values;
- chat answered with `knowledge.reason = no_approved_source` and no citations.

**Not done or blocked (owner-only):**
1. **Review the 316 pending aliases** at `/admin/food-aliases`. Until then Arabic search works, but Arabic names never auto-select a food.
2. **Egyptian dishes** (baladi bread, ful medames, koshari, taameya, gibna qareesh, molokhia): there's no licensed, verified source. The Egyptian NNI tables must be obtained and their rights confirmed. These names are deliberately not aliased.
3. **Cooked staples** (cooked rice, boiled egg, grilled chicken): not in Foundation Foods. Approving a second CC0 USDA dataset (for example FNDDS) is the owner's decision. Until then the app asks the user instead of substituting.
4. **Knowledge base content:** upload documents with verified rights, approve them, and run `php artisan queue:work --timeout=85 --tries=5`.
5. **Real device:** run the server with `--host=0.0.0.0`, add the firewall rule, and follow `mobile/docs/DEV_DEVICE_SETUP.md`. Not performed here.
6. **Release:**
   - Android signing key.
   - Manifest label and `allowBackup=false`.
   - Artwork and legal URLs.
   - Production `.env` values: `APP_DEBUG=false`, https `APP_URL`, `ACTIVATION_CODE_PEPPER`, mail, `TRUSTED_PROXIES`, `AI_PROVIDER=ollama` on a private host.
   - A production Ollama host (a GPU is recommended).
7. **Security hygiene:** restore the `.env` deny rules (`Read(.env)`, `Read(.env.*)`) in `.claude/settings.local.json`.
8. **Product decisions, not implemented by design:**
   - coach activation codes (codes are trainee-only);
   - platform settings page;
   - admin user edit or role change;
   - audit-log export;
   - receipt PDF;
   - online payment gateway;
   - coach-initiated relationship requests (Super Admin-only rule).
9. **Git:** review and commit.

## Update 2026-11-10 (c): final release preparation

**Status: final release preparation is complete. Only signing credentials and the final signed build remain.**

**Arabic aliases.**
- Rule V1 was applied on the dev database with a Super Admin as reviewer, after a verified backup.
- 275 of the 316 alias rows are approved and audited. The other 41 stay pending, each with a recorded reason (dialect conflicts and product mismatches, for example لبن, خوخ, حمص, طحينة).

**FNDDS.**
- Importer support is ready behind an owner-approval gate.
- A dry run on the official 2024-10-31 file would add 5431 dishes and 16,515 portions. Nothing was imported.

**Android.**
- Release identity, icons, backup exclusion, the Android 12+ splash and the signing template are in place.
- A throwaway-key release build succeeded, and its manifest was verified.
- Real release builds stop only at the missing `key.properties`.

**Documentation.**
- `docs/operations/DEPLOYMENT.md`: the production runbook (not executed).
- `docs/qa/DEVICE_TEST_PLAN.md`: the device test, **not performed** because no device was connected.
- `docs/release/GIT_CHANGE_REPORT.md`: the Git change report. Nothing was committed.

**Checks.**

| Check | Result |
|---|---|
| Pint | clean |
| Backend tests | 1700 / 1700 |
| PostgreSQL integration | 217 / 217 |
| flutter analyze | clean |
| flutter test | 720 / 720 |

The owner-only items are listed in `docs/EXECUTION_STATE.md`, in the "Final release preparation round" section.

## Update 2026-11-10 (d): Android release-ready round

**Status: release-ready except the owner's signing key.** The signing and verification pipeline (`mobile/scripts/release/`) was proven end to end with a throwaway key, then deleted:
- the APK and AAB built with R8;
- signatures, the pinned certificate, package, version, minSdk 24, targetSdk 36, not debuggable and SHA-256 integrity all verified;
- wrong-pin, no-pin and tampered-artifact runs failed, as they should.

The real signed artifacts need the owner's keystore (not generated: the storage location is unconfirmed). They will be:
- `D:\FitnessApp\mobile\build\app\outputs\flutter-apk\app-release.apk`
- `D:\FitnessApp\mobile\build\app\outputs\bundle\release\app-release.aab`
- `D:\FitnessApp\mobile\build\release-verification.txt` (the verification report)

**Other changes this round:**
- **Security:**
  - the `.env` deny rules are restored;
  - signing material is gitignored anywhere in the repo;
  - Gradle refuses an in-repo or incomplete key;
  - the security review found 2 Medium and 4 Low issues, all fixed.
- **FNDDS `calculated` compatibility:** four issues fixed with tests:
  - the admin form silently relabelled calculated foods;
  - the API update rejected `calculated`;
  - confidence is now medium for survey dishes;
  - the Flutter quality badge showed raw tokens.

  The dry run only: database counts are unchanged.
- **Aliases:** 275 approved and 41 pending, verified (audits, reviewer 3, idempotent); not changed.
- **Knowledge base:** the live workflow (upload, review, bge-m3 indexing, retrieval, qwen chat with database sources, retire) passed on the test database. A CPU cold-start timeout is documented in DEPLOYMENT.md.

**Checks.**

| Check | Result |
|---|---|
| Pint | clean |
| Backend tests | 1703 / 1703 |
| PostgreSQL integration | 217 / 217 |
| flutter analyze | clean |
| flutter test | 722 / 722 |
| Debug APK | builds |
| Release build without a key | blocked only at `key.properties` |

**Physical device:** all 22 cases are UNTESTED (no device connected).

**Remaining:** owner signing key, real-device acceptance, and explicit publication approval.
