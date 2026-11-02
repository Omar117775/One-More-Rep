# Android Release Checklist (M13)

Legend: **[OWNER]** needs owner action/assets/decision, **[LEGAL]** needs legal review, **[DONE]** in repo.

## 1. Application ID
- `com.onemorerep.mobile` (namespace and applicationId in `mobile/android/app/build.gradle.kts`). **[OWNER]** confirm final: it cannot change after the first Play upload.

## 2. App name
- Current manifest label is `mobile`. **[OWNER]** `AndroidManifest.xml` has an uncommitted owner change, so it was NOT edited. Proposed diff:
```diff
-        android:label="mobile"
+        android:label="One More Rep"
```

## 3. Backup and data extraction (proposed diff, not applied)
```diff
     <application
         android:label="One More Rep"
+        android:allowBackup="false"
+        android:fullBackupContent="false"
+        android:dataExtractionRules="@xml/data_extraction_rules"
```
New file `mobile/android/app/src/main/res/xml/data_extraction_rules.xml`:
```xml
<?xml version="1.0" encoding="utf-8"?>
<data-extraction-rules>
    <cloud-backup>
        <exclude domain="root"/><exclude domain="file"/>
        <exclude domain="database"/><exclude domain="sharedpref"/>
        <exclude domain="external"/>
    </cloud-backup>
    <device-transfer>
        <exclude domain="root"/><exclude domain="file"/>
        <exclude domain="database"/><exclude domain="sharedpref"/>
        <exclude domain="external"/>
    </device-transfer>
</data-extraction-rules>
```
Reason: tokens live in Keystore-backed secure storage that cannot be restored on another device; backing up the encrypted blob breaks login after restore.

## 4. Signing (key never in the repo)
- **[DONE]** `build.gradle.kts` reads `mobile/android/key.properties`; release builds fail with a clear message if it is missing (no debug-key fallback). Debug, `flutter run`, tests and analyze are unaffected.
- **[DONE]** `key.properties`, `*.jks`, `*.keystore` are gitignored via `mobile/android/.gitignore`.
- **[OWNER]** Generate the upload key (choose your own passwords, enter them at the prompt):
```
keytool -genkey -v -keystore <PATH_OUTSIDE_REPO>/onemorerep-upload.jks -storetype JKS -keyalg RSA -keysize 2048 -validity 10000 -alias <KEY_ALIAS>
```
- Store the `.jks` outside the repo (for example a user-profile folder) AND keep an encrypted backup (password manager plus offline copy). Losing it requires a Play upload-key reset. Enable Play App Signing.
- Create `mobile/android/key.properties` (never commit):
```
storeFile=<ABSOLUTE_PATH_TO_JKS>
storePassword=<STORE_PASSWORD>
keyAlias=<KEY_ALIAS>
keyPassword=<KEY_PASSWORD>
```
- Build: `flutter build appbundle --release --dart-define=API_BASE_URL=https://<host>/api/v1`

## 5. Build hygiene
- **[DONE]** R8 minify and shrinkResources enabled for release, with `mobile/android/app/proguard-rules.pro` (keeps flutter_secure_storage classes, silences optional-annotation warnings). The Flutter plugin adds engine rules itself.
- **[OWNER]** R8 release behavior is UNVERIFIED until a signed release is built; smoke-test login (secure storage) on the release APK.
- **[DONE]** versionCode/versionName come from `pubspec.yaml` `version: 1.0.0+1` (name+code). Bump `+N` for every upload.
- **[DONE]** Release requires an `https://` `API_BASE_URL` (`lib/core/app_config.dart` throws `ApiConfigException` otherwise; covered by tests).
- Local note: on this Windows machine (project on D:, caches on C:) Kotlin incremental compile fails; workaround used: `GRADLE_OPTS="-Dorg.gradle.project.kotlin.incremental=false -Dorg.gradle.project.kotlin.compiler.execution.strategy=in-process"`.

## 6. Launcher icon, adaptive icon, splash (assets from owner)
**[OWNER]** supply:
- 1024x1024 PNG master, full-bleed, no transparency, no rounded corners (also the Play 512x512 icon source).
- Adaptive icon: foreground 432x432 px PNG (transparent, artwork inside the centered 288 px safe zone), background solid color or 432x432 PNG, monochrome 432x432 PNG (single color, transparent) for themed icons (Android 13+).
- Splash: brand mark PNG (transparent, about 288x288) and background color for dark theme.

Apply without new deps: place PNGs in `res/mipmap-*` (mdpi 48, hdpi 72, xhdpi 96, xxhdpi 144, xxxhdpi 192 px) as `ic_launcher.png`; add `res/mipmap-anydpi-v26/ic_launcher.xml` with an `<adaptive-icon>` referencing `@drawable/ic_launcher_background`, `@drawable/ic_launcher_foreground` and `<monochrome android:drawable="@drawable/ic_launcher_monochrome"/>`. Splash: set the logo bitmap in `res/drawable/launch_background.xml` (and `drawable-v21`) and colors in `res/values/styles.xml` / `values-night`; on Android 12+ set `android:windowSplashScreenBackground` and `android:windowSplashScreenAnimatedIcon` in `values-v31/styles.xml`. Manifest-touching edits wait for the owner's merge.

## 7. Permissions inventory
- `android.permission.INTERNET` only (owner's uncommitted manifest change adds it to the main manifest; debug/profile manifests already declare it). No location, camera, storage, contacts, notifications or ad ID. **[OWNER]** re-verify the merged manifest from the release build (`build/app/intermediates/merged_manifests`) before upload.

## 8. Play Data Safety draft **[OWNER] [LEGAL]** review before submitting
Data is encrypted in transit (https). **[OWNER]** confirm an account-deletion flow/URL exists (Play requires it). No data sold. No ads/analytics SDKs (verify against pubspec before submit).

| Category | Data | Collected | Shared | Purpose | Optional |
|---|---|---|---|---|---|
| Personal info | Name, email | Yes | No | Account, app functionality | Required |
| Health and fitness | Workout logs, sets/reps/weights, cardio, body measurements, progress | Yes | Visible to the user's assigned coach only (in-app feature; declare per Play guidance) **[LEGAL]** | App functionality | Required for core use |
| Financial info | Payment reference (manual Vodafone Cash), subscription status | Yes | No | Payment verification, account management | Only when subscribing |
| Financial info | Card numbers / CVV | **No** (never collected) | - | - | - |
| App activity / identifiers | Auth token (secure storage) | Yes | No | Authentication | Required |
| Location, contacts, photos, audio | - | No | - | - | - |

## 9. Privacy policy outline **[LEGAL]** (public URL required by Play)
1. Who we are, contact, jurisdiction.
2. Data collected (table above) and sources.
3. Purposes and legal bases (health-related data is sensitive).
4. Coach access: only assigned coaches see a trainee's data.
5. AI features: what data is sent; AI output is not medical advice or a verified measurement **[OWNER: confirm provider]**.
6. Payments: manual reference only, no card data; WhatsApp is not proof of payment.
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
