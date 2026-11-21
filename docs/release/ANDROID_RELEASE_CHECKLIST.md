# Android Release Checklist (M13)

Legend: **[OWNER]** needs owner action/assets/decision, **[LEGAL]** needs legal review, **[DONE]** in repo.

## 1. Application ID
- `com.onemorerep.mobile` (namespace and applicationId in `mobile/android/app/build.gradle.kts`). **[OWNER]** confirm final: it cannot change after the first Play upload.

## 2. App name **[DONE]**
- Manifest label is `@string/app_name` = "One More Rep" (`res/values/strings.xml`, brand name not translated).

## 3. Backup and data extraction **[DONE]**
- Manifest: `allowBackup=false`, `fullBackupContent=false`, `dataExtractionRules=@xml/data_extraction_rules` (excludes all domains for cloud backup and device transfer), `supportsRtl=true`. Reason: tokens live in Keystore-backed secure storage that cannot be restored on another device.

## 4. Signing (key never in the repo): the ONLY remaining blocking owner step
- **[DONE]** `build.gradle.kts` reads `mobile/android/key.properties`. A release build fails with a clear message if that file is missing, incomplete or still has placeholders, if `storeFile` does not exist, or if the keystore sits **inside the repository**. There is no debug-key fallback, and no value is ever printed.
- **[DONE]** `key.properties`, `*.jks`, `*.keystore`, `*.p12` and `*.pfx` are gitignored anywhere in the repo (root `.gitignore` and `mobile/android/.gitignore`).
- **[DONE]** Scripts in `mobile/scripts/release/` (PowerShell 5.1+), tested end to end on 2026-11-10 with a throwaway key that was then deleted, and security-reviewed:

| Script | What it does |
|---|---|
| `new-upload-keystore.ps1 -KeystoreDir <absolute folder OUTSIDE the repo>` | Creates a PKCS12 RSA-4096 upload key, valid 10000 days. **Folder:** it refuses relative paths, 8.3 short names, junctions or symlinks, and any folder inside the repo. **Passwords:** typed at a secure prompt, printable ASCII only, and handed to keytool through a process environment variable, so they never appear on a command line or in history. **Files:** writes `android\key.properties`, created empty and locked to your user before the secret goes in, and the public `android\upload-cert.sha256` pin. It never overwrites anything. |
| `build-release.ps1 -ApiBaseUrl https://<host>/api/v1 -TermsUrl https://... -PrivacyUrl https://...` | Builds the release APK and AAB (https URLs only), then runs the verification. |
| `verify-release.ps1 [-ExpectedCertSha256 <sha256>]` | Runs the release verification listed after this table and writes `build\release-verification.txt`. |

`verify-release.ps1` checks:
- **APK signature:** apksigner, exit code 0, v2 scheme, exactly one signer, no warnings.
- **AAB signature:** `jarsigner -verify -strict`, exit code 0, no unsigned entries, exactly one certificate.
- **Signer:** the same certificate in the APK and AAB, and it must equal the **pinned** upload certificate. The pin is read from `android\upload-cert.sha256` unless `-ExpectedCertSha256` is passed, and a missing pin fails the check.
- **App identity:** package `com.onemorerep.mobile`, version against pubspec, minSdk 24, targetSdk 36, not debuggable, the label.
- **Integrity:** the SHA-256 of each artifact.

**[OWNER] Exact commands** (PowerShell). Choose a secure folder first, for example an encrypted drive. It must not be inside `D:\FitnessApp`.
```powershell
cd D:\FitnessApp\mobile
powershell -ExecutionPolicy Bypass -File scripts\release\new-upload-keystore.ps1 -KeystoreDir "<SECURE_ABSOLUTE_FOLDER_OUTSIDE_REPO>"
#   -> prints the upload certificate SHA-256 (public) and saves it to android\upload-cert.sha256. Back up the .jks and password NOW.
powershell -ExecutionPolicy Bypass -File scripts\release\build-release.ps1 -ApiBaseUrl "https://<api-host>/api/v1" -TermsUrl "https://<site>/terms" -PrivacyUrl "https://<site>/privacy"
#   -> must end with "ALL CHECKS PASSED" (re-run verification alone any time: scripts\release\verify-release.ps1)
```
- **Artifacts:**
  - `D:\FitnessApp\mobile\build\app\outputs\flutter-apk\app-release.apk` (device testing: `adb install -r <apk>`)
  - `D:\FitnessApp\mobile\build\app\outputs\bundle\release\app-release.aab` (Play upload, only after publication approval)
  - `D:\FitnessApp\mobile\build\release-verification.txt` (the verification report with the SHA-256 of each artifact)
- **Commit the pin.** `android\upload-cert.sha256` is public, so commit it; it lets anyone verify future builds against the same key.
- **Back up.** Store the `.jks` and its password in a password manager plus an encrypted offline copy. Losing the key requires a Play upload-key reset. Enable Play App Signing.
- **Manual alternative:** `keytool -genkeypair -v -keystore <ABSOLUTE_PATH_OUTSIDE_REPO>\onemorerep-upload.jks -storetype PKCS12 -keyalg RSA -keysize 4096 -validity 10000 -alias upload`, entering the passwords at the prompt. Then copy `android\key.properties.example` to `android\key.properties`, fill it in, and pass `-ExpectedCertSha256` to the verifier.
- Bump `version: 1.0.0+N` in `pubspec.yaml` for every Play upload.

## 5. Build hygiene
- **[DONE]** R8 minify and shrinkResources enabled for release, with `mobile/android/app/proguard-rules.pro` (keeps flutter_secure_storage classes, silences optional-annotation warnings). The Flutter plugin adds engine rules itself.
- **[DONE]** R8 release build verified with a throwaway keystore (outside the repo, deleted). **[OWNER]** still smoke-test login (secure storage) on the real signed release APK.
- **[DONE]** versionCode/versionName come from `pubspec.yaml` `version: 1.0.0+1` (name+code). Bump `+N` for every upload.
- **[DONE]** Release requires an `https://` `API_BASE_URL` (`lib/core/app_config.dart` throws `ApiConfigException` otherwise; covered by tests).
- Local note: on this Windows machine (project on D:, caches on C:) Kotlin incremental compile fails; workaround used: `GRADLE_OPTS="-Dorg.gradle.project.kotlin.incremental=false -Dorg.gradle.project.kotlin.compiler.execution.strategy=in-process"`.

## 6. Launcher icon, adaptive icon, splash **[DONE]**
Original artwork generated from the in-app Spartan emblem geometry: adaptive icon (vector foreground, monochrome layer for Android 13 themed icons, obsidian background), legacy PNGs 48-192 px (square and round), 512 px Play icon at `mobile/docs/design/assets/play_store_icon_512.png`, obsidian native launch background (no white flash). Details and replacement steps: `mobile/docs/design/BRAND_ASSETS.md`. **[OWNER]** optional: swap in designer-final artwork.

## 7. Permissions inventory
- Main manifest declares `INTERNET`; `connectivity_plus` adds `ACCESS_NETWORK_STATE` in the merge (verified in the merged release manifest; release has no cleartext config and is not debuggable). No location, camera, storage, contacts, notifications or ad ID. **[OWNER]** re-verify the merged manifest from the release build (`build/app/intermediates/merged_manifests`) before upload.

## 8. Play Data Safety draft **[OWNER] [LEGAL]** review before submitting
Data is encrypted in transit (https). **[OWNER]** confirm an account-deletion flow/URL exists (Play requires it). No data sold. No ads/analytics SDKs (verify against pubspec before submit).

| Category | Data | Collected | Shared | Purpose | Optional |
|---|---|---|---|---|---|
| Personal info | Name, email | Yes | No | Account, app functionality | Required |
| Health and fitness | Workout logs, sets/reps/weights, cardio, body measurements, progress | Yes | Visible to the user's assigned coach only (in-app feature; declare per Play guidance) **[LEGAL]** | App functionality | Required for core use |
| Financial info | Purchase history and subscription status (card and wallet details are entered only on Paymob's page, never in the app) | Yes | No | Payment verification, account management | Only when subscribing |
| Financial info | Card numbers / CVV | **No** (never collected) | - | - | - |
| App activity / identifiers | Auth token (secure storage) | Yes | No | Authentication | Required |
| Location, contacts, photos, audio | - | No | - | - | - |

## 9. Privacy policy outline **[LEGAL]** (public URL required by Play)
1. Who we are, contact, jurisdiction.
2. Data collected (table above) and sources.
3. Purposes and legal bases (health-related data is sensitive).
4. Coach access: only assigned coaches see a trainee's data.
5. AI features: what data is sent; AI output is not medical advice or a verified measurement **[OWNER: confirm provider]**.
6. Payments: manual reference only, no card data; a message or screenshot is not proof of payment.
7. Sharing and processors (hosting); nothing sold.
8. Retention and deletion, and how to request it.
9. Security (https, hashed passwords, secure storage).
10. Children (minimum age **[LEGAL]**).
11. International transfers.
12. User rights (access, export, correction, deletion).
13. Changes and effective date. Provide Arabic and English.

## 10. Internal testing track steps
1. **[OWNER]** Play Console developer account, create the app (ID final), enable Play App Signing.
2. Build a signed AAB (section 4) with the production https `API_BASE_URL`.
3. Testing > Internal testing > create release > upload AAB > release notes.
4. Add testers (email list or Google Group), share the opt-in link.
5. Complete App content: privacy policy URL, Data Safety, content rating, target audience, health-apps declaration if prompted **[LEGAL]**.
6. Roll out; review the pre-launch report; fix crashes before closed/open tracks.

## 11. Install/upgrade test plan
- Fresh install on: the minSdk-level device if feasible, a current release, a small-screen phone and a tablet; Arabic (RTL) and English; dark mode.
- Smoke: register, login, log a workout, view progress, subscription/voucher flow against staging, logout, relaunch (token persistence), offline/airplane error states.
- Upgrade: install build N from the internal track, log in, create data, upgrade to N+1 (higher versionCode, same signature); confirm still logged in, data intact, no crash on first launch.
- Release-only: verify the R8 build (secure storage, JSON parsing, https only; an http base URL must be rejected).
- Reinstall: confirm no restore of tokens from backup (after allowBackup=false is applied).

## 12. Store listing assets
- App name (30 chars), short description (80), full description (4000), in Arabic and English **[OWNER]**.
- Icon 512x512 PNG; feature graphic 1024x500.
- Phone screenshots (min 2, up to 8; 16:9 or 9:16, 320-3840 px); optional 7"/10" tablet screenshots; Arabic and English sets.
- Privacy policy URL, support email, website (optional), category (Health & Fitness), content rating questionnaire, target countries **[OWNER]**.

## 13. Activation and legal links (no external launching)
The app contains **no messaging integration and no URL-launching package** (owner decision L). The manifest needs **no extra `<queries>` entry**: the only `<queries>` block is Flutter's standard `PROCESS_TEXT` entry from the template. The activation flow is entirely in-app (request → admin review → code → redeem).
`--dart-define=TERMS_URL=https://...` and `--dart-define=PRIVACY_URL=https://...` supply the registration legal links, shown as copyable text (empty = plain label). **[LEGAL]** provide the real URLs.

## 14. Remaining owner steps (everything else above is done in the repo)
1. Create the upload keystore with `keytool` (section 4), outside the repo, with an encrypted backup.
2. Create `mobile/android/key.properties` from `key.properties.example`.
3. Build: `flutter build appbundle --release --dart-define=API_BASE_URL=https://<host>/api/v1 --dart-define=TERMS_URL=https://<terms> --dart-define=PRIVACY_URL=https://<privacy>` (read in `lib/core/app_config.dart`; empty = plain label). Bump `+N` in `pubspec.yaml` per upload.
4. Smoke-test the signed release APK, then upload to Play Console internal testing (section 10), complete store listing, Data Safety, privacy policy URL (sections 8, 9, 12).
