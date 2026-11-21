# One More Rep — internal testing: owner real-device checklist

**Use this once a signed internal APK exists** (see prerequisites).
It complements `docs/qa/REAL_PHONE_TEST_CHECKLIST.md` (R1–R19, P1–P8), which remains the detailed script.
Record PASS / FAIL / NOTE with the date and phone model for each line.

## A. Prerequisites (owner; all currently missing)
1. **Upload keystore.** Run:
   ```
   cd D:\FitnessApp\mobile
   powershell -ExecutionPolicy Bypass -File scripts\release\new-upload-keystore.ps1 -KeystoreDir "D:\SecureKeys\OneMoreRep"
   ```
   It creates `android/key.properties` and the public pin `android/upload-cert.sha256`. Back up the `.jks` and the password (`docs/release/KEYSTORE_PROCEDURE.md`).
2. **An https backend reachable from the testers' phones.** Release builds refuse http. Options:
   - a VPS or PaaS with TLS (`docs/operations/DEPLOYMENT.md`);
   - for a short internal test only, a TLS tunnel to the dev machine (an external service account the owner chooses).

   The AI host (Ollama) stays private, behind Laravel.
3. **Build and verify:**
   ```
   cd D:\FitnessApp\mobile
   powershell -ExecutionPolicy Bypass -File scripts\release\build-release.ps1 -ApiBaseUrl "https://<api>/api/v1" -TermsUrl "https://<site>/terms" -PrivacyUrl "https://<site>/privacy"
   ```
   It must end with "ALL CHECKS PASSED". Then install the APK with `adb install -r` or by side-loading the APK file.
4. **Test accounts:** testers register in the app, then activate with codes the Super Admin issues from the dashboard. For coach testing, the Super Admin creates coaches:
   1. Sign in at `/login`.
   2. Open Users Directory, then Create Account.
   3. Choose role Coach and enter the email twice.
   4. The coach sets a password from the emailed link.
   5. Grant a coach subscription on the coach's user page (Grant subscription).
5. **Phones:** at least one Android 13+ phone and one Android 10–12 phone.

## B. Install and launch
- [ ] The APK installs. The launcher icon and the app name "One More Rep" are correct.
- [ ] Cold start shows the splash, then onboarding or sign-in, with no crash. Note the cold-start time.
- [ ] `docs\qa\real-device\device-preflight.ps1 -Apk <apk>` passes (APK SHA-256, not debuggable, allowBackup=false, launch, crash scan).

## C. Account and session
- [ ] Register, then verify the email (real mail transport needed), then sign in.
- [ ] Kill the app and reopen: still signed in. Reboot the phone: still signed in.
- [ ] Forgot password → email → web reset page → sign in with the new password.
- [ ] Settings → Legal: Privacy and Terms open in the browser (builds with URLs configured).
- [ ] Delete account (Profile → Delete account): confirmation, password, deleted notice; signing in again fails.

## D. Trainee core
- [ ] Activation code redemption; the subscription screen shows the plan and remaining days.
- [ ] Workout: create a program, start a session, log sets; the rest timer counts (also with the screen off, see P3); finish; history and records update.
- [ ] Cardio entry; body-weight entry; progress charts.
- [ ] Nutrition: food search (EN and AR), manual log, daily totals.
- [ ] AI meal description: preview values say "Calculated from the food database"; choose foods for unresolved lines; **the "Meal total" appears only when every line is resolved (D31)**; nothing is saved until "Confirm and save".
- [ ] Expired subscription (coordinate with the Super Admin): login works and history is visible, but subscription features are disabled.

## E. Spartan AI (expected performance on the current CPU host)
- [ ] Chat (EN, then AR): an answer within about 15–30 s (first message after idle may be slower).
- [ ] Workout plan request: "drafting" state with Cancel; preview in about 3 minutes; "Choose This Workout" saves only when tapped.
- [ ] Nutrition plan request: preview in about 1.5–2 minutes, labelled "Nutrition values are calculated from the food database"; any "Not in the food database" items are listed; "Add to My Nutrition Plan" only when tapped.
- [ ] Airplane mode during a plan request: the app recovers and resumes polling; no fake answer.

## F. Coach (needs a Super Admin-created coach)
- [ ] The coach sets a password via the emailed link and signs in to the **web** Coach Dashboard.
- [ ] With a coach subscription: create a program, assign it to a linked trainee; the trainee sees it in the app, and it takes priority over AI suggestions.
- [ ] The coach cannot open `/admin/...` (403).

## G. Report back
For each failure, note: screen, steps, expected, actual, a screenshot, phone model and Android version. Send the list. Claude will reproduce, fix and add a regression test.
