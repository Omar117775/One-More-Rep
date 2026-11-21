# Installed release device QA report

Date 2026-11-19/20, run `PR-20261119-1826`. Evidence: `runs/PR-20261119-1826/evidence/` (E08-E13). Device work was stopped by the owner after repeated ADB connection loss; nothing below is claimed beyond the recorded evidence.

## 1. Release candidate (built and verified on the PC)

| Item | Value | Status |
|---|---|---|
| Official script | `mobile/scripts/release/build-release.ps1` ended with **ALL CHECKS PASSED**, exit 0 (E09, `mobile/build/release-verification.txt`) | PASS |
| APK | `mobile/build/app/outputs/flutter-apk/app-release.apk`, 60,222,010 bytes, SHA-256 `de4a671bfa963386f08e28de563356dbb2877cc6b5f29a2fecae5b80e0367160` | PASS |
| AAB | `mobile/build/app/outputs/bundle/release/app-release.aab`, 57,564,379 bytes, SHA-256 `f4ac903b3282a328948317c7ce3793d2e332c9695dff0c4e5525b53e86801797` | PASS |
| Signature | APK v2, exactly one signer, no warnings, not the debug key; AAB `jarsigner` every entry signed; APK and AAB same certificate; signer = pinned upload certificate SHA-256 `61158cd51f243ba720b680e4cb0790464cd804804c7cb197a92c981b0fd5d3cf` (CN=One More Rep, O=One More Rep, C=EG) | PASS |
| Identity | `com.onemorerep.mobile`, versionName 1.0.0, versionCode 1, minSdk 24, targetSdk 36, label "One More Rep", **not debuggable**, R8 mapping produced, ABIs arm64-v8a/armeabi-v7a/x86_64 | PASS |
| Secret/debug scan (E10) | No `PAYMOB_`, `hmac_secret`, `secret_key`, `egy_sk_`, `egy_pk_`, `sk_test`, `sk_live`, `storePassword`, `keyPassword`, `BEGIN PRIVATE KEY` in native code, dex or resources; no dev URLs | PASS |
| Compiled API URL | `https://api-staging.onemorerep.invalid/api/v1` (placeholder; `.invalid` never resolves) | Signing/installation verification build only, **not distributable** |
| Upload key (E08) | `C:\Users\Soft LapTop\OneMoreRep-keys\onemorerep-upload.jks` (outside the repo); `mobile/android/key.properties` git-ignored, owner-only ACL; public pin `mobile/android/upload-cert.sha256` | PASS |

## 2. Device

Redmi Note 9 Pro, serial `9d39c553`, Android 11 (API 30), arm64-v8a, 8.6 GB free; Windows: `ADB Interface` USB\VID_2717&PID_FF48&MI_01 and MTP `Redmi Note 9 Pro` present; host `adbkey` present.

## 3. Installation

| Step | Evidence | Status |
|---|---|---|
| First `adb install -r` | `INSTALL_FAILED_UPDATE_INCOMPATIBLE` (older debug build signed with the debug key was installed) (E10) | expected |
| Uninstall debug build + install signed release | Owner approved the uninstall and the MIUI "Install via USB" prompt; the scripted output was lost when ADB hung (no E13 from that run) | **NOT VERIFIED from that run** |
| Installed package (read-only, E13) | `com.onemorerep.mobile`, versionName 1.0.0, versionCode 1, minSdk 24, targetSdk 36, flags `[HAS_CODE ALLOW_CLEAR_USER_DATA]`, **no DEBUGGABLE flag**, first installed 18:41 (device clock) | PASS (release flags) |
| Installed APK signature and hash | Pull of the ~60 MB base.apk stopped at 97 %, the partial file had no readable signature and its hash did not match; the retry was cut off when ADB stalled | **NOT VERIFIED** |

Installed identity verdict: **PARTIAL**. The installed app is a non-debuggable 1.0.0 (1) build; that it is byte-identical to the signed APK above and signed with the upload certificate is not yet proven on the device.

## 4. Functional, API, stability and performance testing on the device

| Area | Status | Reason |
|---|---|---|
| Splash, login, registration, session, profile, dashboard, subscription, workouts, exercises, sessions, progress, nutrition, BMR, Spartan AI, coach/admin flows, plans, vouchers, Paymob checkout, payment results, notifications, navigation, background/resume, logout | **NOT TESTED** | ADB unavailable; and even when installed, this build targets a staging host that does not exist, so every server flow would end at the Connection Lost screen (which is not a pass) |
| API requests from the installed APK | **BLOCKED** | No reachable https staging backend; the compiled URL was not replaced (by instruction) |
| Cold starts, warm restart, background/resume, rotation, memory/CPU, ANR, logcat, layout, keyboard, network loss | **NOT TESTED** | ADB connection lost before the scripted launch evidence (E13-E15 of the first run) was written |

## 5. ADB connection findings

Every attempt followed the same pattern: small commands work, the link stalls during a large transfer or after a few minutes, and after any ADB server restart MIUI stops offering the device until debugging is re-authorized on the phone. Windows keeps showing the USB interfaces throughout. Likely causes: USB cable/port quality and MIUI ADB authorization handling.

Next action (owner): reconnect with Android 11 **Wireless debugging** (Developer options → Wireless debugging → Pair device with pairing code) or a different data cable on a rear port with "Always allow"; then run, in order: signature/hash verification of the installed base.apk against `de4a671b…`, three cold starts with `am start -W`, logcat `*:E` capture, screenshots. Full functional QA additionally needs the https staging backend (`docs/release/STAGING_RUNBOOK.md`) and a release build pointing at it.
