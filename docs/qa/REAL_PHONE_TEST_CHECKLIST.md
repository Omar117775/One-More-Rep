# Real-phone acceptance checklist

**Status: ALL ITEMS UNTESTED on a physical phone.** Emulator results are in `docs/qa/EMULATOR_DEVICE_TEST_REPORT.md`; they do **not** count as real-phone acceptance. This complements `DEVICE_TEST_PLAN.md` (cases 1–22); it adds this cycle's fixes and the device gaps.

## Devices (minimum)
- **Android 13+** (themed icons and the new back gesture), for example a Pixel or Samsung on Android 14 or 15.
- **Android 10–12** (older WebView and keystore behaviour), a low-RAM device if possible.
- Run both in **English** and **Arabic** (system language).

## Build under test
- **Preferred:** the signed release APK from `docs/release/KEYSTORE_PROCEDURE.md`, installed with `adb install -r build\app\outputs\flutter-apk\app-release.apk`.
- **Before the keystore exists:** a debug build with `flutter run --dart-define=API_BASE_URL=http://<PC-LAN-IP>:8000/api/v1`. This needs the backend reachable on the LAN; opening the Windows firewall for TCP 8000 on the private profile is the owner's step.
- Record for each run: phone model, Android version, build (`1.0.0 (1)`), APK SHA-256, date, tester.

## Automated pre-flight (run first on each phone)
```powershell
cd D:\FitnessApp
powershell -ExecutionPolicy Bypass -File docs\qa\real-device\device-preflight.ps1 -Apk <path to the APK> -Tester "<name>"
```
The script refuses emulators. It records model, Android version, ABI, screen, language and the APK SHA-256, then installs the APK with `-r` so data is kept. It checks:
- case 17: `allowBackup=false`;
- the debuggable flag;
- launcher resolution and the app reaching the foreground (case 1);
- cold-start time (P7);
- FATAL/ANR in logcat.

It also takes a launch screenshot and writes `docs/qa/real-device/results/preflight-<time>-<model>.md`. Every other case stays manual.

Self-tested on the emulator with `-AllowEmulator` on 2026-11-12: all checks PASS; debug cold start 10.4 s. That run is **not acceptance**.

## A. Regression of this cycle's fixes

| # | Case | Steps | Expected | Result |
|---|---|---|---|---|
| R1 | D1 onboarding | Settings → Replay onboarding → step 2 | "← Previous" fully visible; equal button widths | UNTESTED |
| R2 | D2 slow registration | Register on a slow network (Wi-Fi throttled); the account is created after the client timeout | App signs in automatically; no "email taken" dead end | UNTESTED |
| R3 | D3 timezone | Register, then open Profile; check the schedule day boundaries near midnight | Account and schedule use the same timezone | UNTESTED |
| R4 | D4 activation plan | Choose plan → Back → Request activation | Card says "Request for plan: …"; admin sees the plan on the request | UNTESTED |
| R5 | D5 keyboard | Registration form, using the keyboard's Next key | Name → Email → Password → Confirm | UNTESTED |
| R6 | D7 session restore | Sign in → force-stop → reopen; then reboot the phone | Still signed in, both times | UNTESTED |
| R7 | D8 rest label | Program with 90 s rest | Shows "1m 30s" (Arabic: "١ د ٣٠ ث") | UNTESTED |
| R8 | D9 timestamps | Log cardio at a known local time | API `performed_at` equals that instant in UTC | UNTESTED |
| R9 | D10/D11 AI errors | Stop Ollama, then send a chat message | Localized "could not answer"; no raw server text | UNTESTED |
| R10 | D12 AI tags | Ask two chat questions in a row | No `<assistant_message>` text in answers | UNTESTED |
| R11 | D13/D18 RTL units | Arabic: home, profile, cardio, session history | Number and unit stay together ("٨٢٫٥ كجم") | UNTESTED |
| R12 | **D14 numerals and plurals** | Arabic: home program chip, programs list, subscription duration, durations | Arabic-Indic digits everywhere; "يوم واحد", "يومان", "٣ أيام", "١١ يومًا"; English shows "1 day" (not "1 days") | UNTESTED |
| R13 | **D14 Arabic keyboard input** | Arabic keyboard: weight "٨٢٫٥", cardio minutes "٢٥" | Accepted and saved as 82.5 / 25 | UNTESTED |
| R14 | **D15 Arabic search** | Search "بيض", "بيضة", "فاصوليا" | Eggs only for بيض/بيضة; beans for فاصوليا | UNTESTED |
| R15 | D16 notifications | Open Notifications | Empty state; no fabricated items | UNTESTED |
| R16 | D17 schedule | Generate a schedule | Rest days say "Remove rest day" | UNTESTED |
| R17 | D20 equipment picker | My exercises → Create manual exercise → Equipment | Picker of 8 localized values + None; saves; list shows the label | UNTESTED |
| R18 | D21 password reset | Signed out → Forgot Password? → tap the email field (keyboard opens) → send | Screen stays open; neutral "if the account exists" message | UNTESTED |
| R19 | Async AI plan | Spartan AI → ask for a 3-day workout plan (worker running) | "Drafting" state with Cancel; preview appears when done; nothing saved until "Add to my plans"; leaving and reopening the conversation resumes | UNTESTED (needs the migration and a queue worker on the backend) |

## B. Device-only behaviour (cannot be proven on the emulator)

| # | Case | Expected | Result |
|---|---|---|---|
| P1 | Real Keystore and secure storage after OS updates / backup restore | Token never in backups (`allowBackup=false`); session behaviour correct | UNTESTED |
| P2 | Mobile data ↔ Wi-Fi switch during a request | Connection screen, then recovery without logout | UNTESTED |
| P3 | Battery saver / Doze during the rest timer | Rest timer survives backgrounding | UNTESTED |
| P4 | Font size 130 %+ and display size large | No clipped or overlapping text (EN and AR) | UNTESTED |
| P5 | Gesture vs 3-button navigation; back gesture on every screen | No accidental exits; predictable back | UNTESTED |
| P6 | Themed icon, adaptive icon, splash on Android 13+ | Correct brand assets | UNTESTED |
| P7 | Release build performance | Cold start, scrolling and AI screens responsive (record times) | UNTESTED |
| P8 | Signed-build upgrade (N → N+1 with the same key) | Upgrades in place; data and session kept | UNTESTED |

## C. Needs fixtures or approval first (see `docs/qa/fixtures/README.md`)

| Case | Blocker |
|---|---|
| Coach workspace, coach plans, assignment detail | synthetic coach (owner-approved fixture run) |
| Payments submit, receipts with the discount line | paid service plan, discount and payment fixtures |
| Expired subscription is read-only | cancelling the QA trainee's subscription (owner decision) |
| AI workout/nutrition plan generation | async design (`docs/architecture/AI_PLAN_ASYNC_PROPOSAL.md`) or faster AI hardware |

## Exit criteria
1. Every A and B item passes on at least one Android 13+ phone and one Android 10–12 phone, in English and Arabic.
2. Every FAIL is logged with steps, screenshots and `adb logcat` excerpts, then fixed and re-tested.
