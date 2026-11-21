# Physical-device test plan (Release 1.0)

**Status: NOT PERFORMED.** No Android device was connected to the build machine (`flutter devices` on 2026-11-10 listed only Windows, Chrome and Edge). Every automated suite passes (see `FINAL_RELEASE_REPORT_2026-11-05.md`). This plan is what remains to be done by hand on a real phone. Record the result of each step (PASS/FAIL, device model, Android version, app build).

## A. Setup (development backend, debug build)

1. **PC:** start the backend reachable on the LAN.
   - Run `php artisan serve --host=0.0.0.0 --port=8000`.
   - Allow inbound TCP 8000 in Windows Firewall, private profile only. This is the owner's step; it was never changed automatically.
2. **Ollama:** must be running on the PC (`ollama list` shows qwen2.5:3b and bge-m3), with `AI_PROVIDER=ollama` in `backend/.env`. Ollama itself stays on 127.0.0.1; only Laravel talks to it.
3. **Phone:** enable Developer options and USB debugging, then connect it. `flutter devices` must list it.
4. **Run the app:**
   ```
   flutter run --dart-define=API_BASE_URL=http://<PC-LAN-IP>:8000/api/v1
   ```
   Details are in `mobile/docs/DEV_DEVICE_SETUP.md`.

## B. Release-candidate run (signed build)

Use this once the owner has created the upload keystore (`docs/release/ANDROID_RELEASE_CHECKLIST.md` section 4). Run from `D:\FitnessApp\mobile`:

```powershell
powershell -ExecutionPolicy Bypass -File scripts\release\build-release.ps1 -ApiBaseUrl "https://<staging-host>/api/v1" -TermsUrl "https://<site>/terms" -PrivacyUrl "https://<site>/privacy"
#   -> must end with "ALL CHECKS PASSED"; the report is in build\release-verification.txt
adb devices                                   # the phone must be listed as "device"
adb uninstall com.onemorerep.mobile           # only if a debug build is installed (different signature)
adb install -r build\app\outputs\flutter-apk\app-release.apk
adb logcat -c; adb logcat *:E flutter:V > device-test.log   # keep running during the test (second terminal)
```

Record in the results table: phone model, Android version, build `1.0.0 (1)`, the APK SHA-256 from `release-verification.txt`, and the date.

Release builds are https-only. A plain `http://` LAN backend is refused by design, so test them against a TLS backend (staging).

## C. Test cases

| # | Area | Steps | Expected |
|---|---|---|---|
| 1 | Identity | Check the app name and icon on the launcher (English and Arabic phone language) | "One More Rep" with the brand icon; the adaptive icon shapes correctly, and the themed icon works on Android 13+ |
| 2 | Connectivity | Turn airplane mode on, then off; stop and restart the server | The "Connection lost" screen appears and recovers automatically to the same screen; no logout |
| 3 | Registration | Register a trainee and verify the email (dev mail log or SMTP) | The account is created and the activation gate is shown |
| 4 | Activation | Choose a plan, read the payment instructions, redeem a code from the admin dashboard | The subscription starts and the features match the plan (Workout and/or Nutrition) |
| 5 | Expired | Expire the subscription (admin) and reopen the app | Login works; data is readable; writes show the subscription-required panel |
| 6 | Arabic / RTL | Switch the phone language to Arabic | The whole UI is right-to-left; numbers, dates and the food log read correctly |
| 7 | Food search (EN) | Food log, Add food, search "chicken breast", "eggs", "white rice" | Plain foods appear first (not lunchmeat or dried egg) |
| 8 | Food search (AR) | In the Arabic UI search "صدور فراخ", "رز", "بيض", "موز" | Matching foods appear (approved and pending aliases are searchable) |
| 9 | AI parse, safe match | "Describe with Spartan AI": `اكلت 200 جرام صدور فراخ مطبوخة` | Preview shows the cooked chicken breast at 200 g with engine-calculated values; nothing is saved yet |
| 10 | AI parse, state question | `اكلت طبق رز أبيض` | No food is auto-selected; the question "نيء ولا مطبوخ؟" is shown with candidates |
| 11 | Confirm | Confirm item 9 | The entry is saved and the day totals update; confirming again doesn't duplicate |
| 12 | AI unavailable | Stop Ollama, then describe a meal | A clear "Spartan AI is not available" message with a manual-entry button; no invented result |
| 13 | Spartan chat | Ask a nutrition question in Arabic | An answer arrives (about 20 s on CPU); with no approved knowledge documents the "not covered by approved sources" notice is shown |
| 14 | Coach priority | Trainee with a coach program plus an adopted AI program | The home dashboard features the coach program |
| 15 | Workout logging | Start a session, log sets, use the rest timer, finish | The session is saved; the rest timer survives backgrounding |
| 16 | Receipts | After an approved payment with a discount | The receipt shows the original charge, a negative discount line and the final total |
| 17 | Backup policy | `adb shell bmgr backupnow com.onemorerep.mobile` (or check Settings, Backup) | The app is excluded from backup (`allowBackup=false`); tokens are never backed up |
| 18 | No messaging links | Browse activation, payments and profile | No WhatsApp or external messaging links anywhere |
| 19 | Quality badges | Search foods in English, then in Arabic | Badges read "Measured" / "مُقاس" (and "Calculated" / "محسوب" if FNDDS is ever imported); never a raw English token in the Arabic UI |
| 20 | Knowledge citations | Only after the owner approves a real document with confirmed rights: ask a question it covers | The answer lists the source (title, publisher, license); after the source is retired, the notice "not covered by approved sources" is shown |
| 21 | Signed-build upgrade | Install build N, log in, then `adb install -r` build N+1 signed with the same key | The upgrade installs without uninstalling; the session and data are kept |
| 22 | First AI call after idle | Leave the server idle for 10 or more minutes, then use Spartan chat | It answers, or shows a clear "not available" message with a retry. A cold model load can exceed the timeout on CPU (see DEPLOYMENT.md) |

**Result status, 2026-11-10: all 22 cases are UNTESTED on a physical device.** No device was connected. The automated equivalents pass: backend feature and integration suites, 722 Flutter widget tests, and the live Ollama tests on the test database. A signed build made with a throwaway key passed every signature and manifest check, but it was never installed on a phone.

## D. Exit criteria
- **Must pass:** all 18 rows on at least one Android 13+ phone and one Android 10–12 phone, in both English and Arabic.
- **Any FAIL:** record logs (`flutter logs` / `adb logcat`) and attach them to the release report before publishing.
