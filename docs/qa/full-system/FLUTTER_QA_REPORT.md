# Flutter QA report

## Automated

| Check | Result |
|---|---|
| `flutter analyze` | **No issues** |
| `dart format` | clean (formatted on every change) |
| `flutter test` (full suite, final run after the last change) | **743 / 743 passed** (722 last cycle) |
| `flutter build apk --debug` | built and installed on the emulator (in-place upgrade, data kept) |
| `flutter build apk --release` | stops only at the missing `android/key.properties` (owner keystore, by design, unchanged) |

**New Flutter regression tests this cycle:**

| Area | Defects | Test file |
|---|---|---|
| Activation | D4 ×2 | `plan_codes_test` |
| Registration | D2 ×3, D5 | `activation_gate_test` |
| Onboarding | D1 (real fonts) | `onboarding_test` |
| Session restore | D7 | `release_foundation_test` |
| Formatting | D8 | `formatters_duration_test` |
| Timestamps | D9 | `api_instant_test` |
| Spartan AI | D11 | `spartan_ai_test` |
| Home | D6 | `home_no_program_copy_test` |
| RTL units | D13, D18 | `home_volume_caption_test` |
| Notifications | D16 | `feature_screens_test` |
| Schedule | D17 | `schedule_rest_day_label_test` |

Two existing tests that had locked in defective behaviour were updated: `training_test` (rest-day label) and `home_screen_test` (bidi-isolated unit).

## Real-device testing (emulator)

| Item | Value |
|---|---|
| AVD | `OneMoreRep` |
| Profile | Pixel 7, Android 15 / API 35, x86_64, 1080×2400 at 420 dpi, 2 GB RAM (raised to 2.5 GB by the emulator), 4 vCPU |
| Serial | `emulator-5554` |
| Renderer | `-gpu host`; the default software renderer crashed QEMU on Flutter Impeller. Launch flags only; AVD data preserved |
| Screens | See `SCREEN_COVERAGE_MATRIX.md`: 32 PASS, 3 PARTIAL, 8 NOT TESTED, 3 BLOCKED of 46 |
| Journeys | registration, email verification, sign-in, activation request, code redemption, dashboard, program build, session log, cardio, measurement, profile edit, schedule generate, food search and log, AI meal parse and confirm, AI chat EN/AR, subscription view, offline and recovery, session restore across app restart **and** Windows restart, language switch EN ↔ AR, onboarding replay |

**Interactions verified:** forms and validation, keyboard actions (D5), dropdowns (timezone), dialogs, bottom sheets (add food, schedule generate), tabs, back navigation, pull and scroll, retry buttons, empty states, loading states, error states (provider timeout, connection lost).

**Duplicate-tap safety:**
- Activation reuse is refused by the server.
- Food confirm uses `client_entry_id`.
- A repeated activation request returns the existing one.

## Localization
- **English LTR and Arabic RTL** were checked on the main screens, including mirrored layout, mirrored navigation, Arabic dates and the Arabic AI answer.
- **Defects:** D13 and D18 (bidi) fixed; D14 (mixed digits, plural) open.
- **Data gap:** food names have no Arabic (`name_ar` null), so they appear in English in the Arabic UI.
- **Tooling limitation:** `adb input` cannot type Arabic, so Arabic food search was verified through the API, and Arabic AI prompts were sent via the app's own Arabic suggestion chips.

## Not covered on device
See the screen matrix. Mainly:
- coach workspace (no coach account);
- payments and receipts (no fixtures, no real payments);
- nutrition plan builder and detail;
- custom exercises;
- exercise performance;
- forgot password;
- expired-subscription UI (needs an admin to expire the plan);
- landscape and small screens (only the Pixel 7 profile was used);
- text-scale variants (covered by widget tests at 320 dp × 1.3).

## QA run 2026-11-17 (Android emulator OneMoreRep, Pixel 7 profile, Android 15 / API 35, x86_64)

Build under test: debug APK (`flutter build apk --debug --target-platform android-x64`) against `http://10.0.2.2:8000/api/v1`. Emulator launched with `-gpu host -feature -Vulkan` after four emulator crashes on the default software renderer (QA-1117-11, environment only).

### Automated

| Check | Result |
|---|---|
| `flutter analyze` | PASS: No issues found |
| `flutter test` (after all fixes) | PASS: 823 tests (817 at start of run + 6 new) |

### On-device results (qa-trainee@onemorerep.fit)

| Plan item | Result | Evidence |
|---|---|---|
| Login, wrong password | PASS | generic "Incorrect email or password." |
| Session survives restart | PASS | force-stop and relaunch opens Home signed in |
| Token revoked server side | PASS | after `auth/logout-all` the next call shows sign-in with "Your session has expired. Please sign in again."; fields empty |
| Sign out | PASS | confirmation dialog, returns to sign-in |
| Coach program and workout | PASS | assigned "Spartan Strength Foundation" shown; session with sets logged; one server session per finish |
| Locale EN/AR | PASS | runtime switch, layout mirrors, chevrons and nav reversed, mixed strings correct |
| Font scale 200 percent | PASS | sign-in text wraps without clipping |
| Offline, cold start | PASS | clear "Connection Lost" state with Retry |
| Offline, mid-session | FAIL against plan / by design | global ConnectionGate replaces the open workout; nothing can be logged offline; state returns on reconnect (QA-1117-09, product decision) |
| Draft survives app kill | PASS | "Restore unsent workout?" restores 2/10 sets; finished after a network flap: exactly one new session, 2 completed sets, no duplicate |
| Session duration | FAIL then FIXED | started_at equalled completed_at (sessions 8, 9); after fix session 10 has a 77 s duration (QA-1117-04) |
| Accessibility: segmented controls | FAIL then FIXED | language and workspace toggles exposed no tap action (`click=false`); now `click=true` on device (QA-1117-01) |
| Accessibility: password toggle label | FAIL then FIXED | unlabeled IconButton on sign-in, register, delete account; now localized tooltip (QA-1117-02) |
| Copy consistency | Minor | QA-1117-06, QA-1117-10 |

### Release build

| Check | Result |
|---|---|
| Signed release without `android/key.properties` | PASS (fail-fast): "Release signing is not configured: android/key.properties is missing." |
| Unsigned measurement build (`-P omr.unsignedRelease=true`, x86_64) | PASS for build validation only: 23.56 MB APK, R8 ran (`mapping.txt` 6.8 MB, `usage.txt`, `seeds.txt`), single 935 KB `classes.dex`. UNSIGNED: `apksigner` "DOES NOT VERIFY", emulator install refused (`INSTALL_PARSE_FAILED_NO_CERTIFICATES`). Flutter also copies it to `flutter-apk/app-release.apk` (same hash); do not mistake it for a signed build |
| Signed release installation | BLOCKED: no upload keystore / `key.properties` |

### Mobile changes in this run

- `lib/components/segmented_control.dart`: semantics node exposes `onTap` (QA-1117-01). Test: `test/segmented_control_semantics_test.dart`.
- `lib/components/common.dart` (`PasswordVisibilityToggle`), `lib/localization/account_strings.dart` (`showPassword` / `hidePassword` EN/AR), used in `sign_in_screen.dart`, `register_screen.dart`, `delete_account_screen.dart` (QA-1117-02). Test: `test/password_visibility_toggle_test.dart`.
- `lib/features/train/session_log_screen.dart`, `lib/features/train/session_draft_store.dart`: real `started_at`, persisted in the draft (QA-1117-04). Tests in `test/network_resilience_test.dart`.

### Not tested in this run

TalkBack spoken output (semantics verified via uiautomator and widget tests only), reduced motion, low-end physical device performance and 200-session history scroll, iOS, signed release install.

### Addendum 2026-11-18

Decision: online-only for this release (QA-1117-09 accepted). The behaviour verified on 2026-11-17 is the release behaviour: "Connection Lost" with Retry on cold start and mid-workout, the open workout preserved under the gate, unsent sets restored after an app kill, exactly one session after reconnect. Release section 2 of `../RELEASE_QA_PLAN.md` amended accordingly. Signed release installation remains BLOCKED (no upload keystore); see `FULL_SYSTEM_READINESS_REPORT.md` for the exact steps.
