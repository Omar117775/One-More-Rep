# Emulator device test report (2026-11-11)

**Status: COMPLETE for this cycle.** This is emulator QA. It is **not** real-phone acceptance and **not** production release verification.

Full detail is in `docs/qa/full-system/`:
- `SCREEN_COVERAGE_MATRIX.md`
- `INTEGRATION_TEST_REPORT.md`
- `DEFECT_REGISTER.md`
- `AI_INTEGRATION_REPORT.md`
- `FINAL_QA_SUMMARY.md`

## 1. Device

| Item | Value |
|---|---|
| AVD | `OneMoreRep` (an identical `Pixel_7_API_35` exists, unused) |
| Profile | Google `pixel_7`, 1080×2400 at 420 dpi, 2 GB RAM (raised to 2.5 GB by the emulator), 4 vCPU, 10 GB data |
| System image | `system-images\android-35\google_apis\x86_64`: Android 15, API 35, no Play Store |
| Serial / Flutter id | `emulator-5554` |
| SDK | `D:\Android\Sdk` |
| AVD path | `C:\Users\Soft LapTop\.android\avd\OneMoreRep.avd` |
| Emulator / adb | 37.2.13 / 37.0.1 |
| Launch command | `emulator -avd OneMoreRep -gpu host -no-snapshot-load -no-snapshot-save -no-boot-anim` |

**Why `-gpu host`:** the Intel UHD 620 Vulkan driver (1.3.215) is below the emulator minimum, so the default mode falls back to software rendering, and that crashed QEMU with `0xc0000005` on Flutter Impeller. The stale-snapshot load was also skipped. AVD config and user data were not changed or wiped.

**Emulator settings changed by QA:**

| Setting | Change | How to revert |
|---|---|---|
| `secure stylus_handwriting_enabled` | `null` → `0` | `adb shell settings delete secure stylus_handwriting_enabled` |
| `global sysui_demo_allowed` | Set to `1` for the marketing capture | Already reverted to `0` |

## 2. Build, install and launch
- Debug APK built, installed (in-place upgrade) and launched successfully, six times across the fix iterations.
- Package `com.onemorerep.mobile` 1.0.0 (1), minSdk 24, targetSdk 36.
- Backend reached at `10.0.2.2:8000` (Laravel on loopback, no firewall change).

## 3. Results

| Area | Result |
|---|---|
| Screens (46 files) | 32 PASS · 3 PARTIAL · 8 NOT TESTED · 3 BLOCKED |
| Journeys (19) | 18 PASS (several only after fixes) · 1 BLOCKED (AI plan generation on this hardware) |
| Defects | 18 found: 16 fixed (5 High, 5 Medium, 6 Low), 2 open Low (D14, D15) |
| Regression | Flutter 743/743, backend 1709/1709, PostgreSQL 217/217, analyze and Pint clean |
| Real AI | qwen2.5:3b answers in English and Arabic; meal parse, then confirm; clean errors on timeouts |
| Session persistence | Survives app restart and a full Windows restart (after D7) |
| Offline | Connection-lost screen, auto-recovered in 7 s without logout |
| Arabic RTL | Main screens verified; D13 and D18 fixed; D14 open |

## 4. Account and authorization trail
1. **Registration.** QA trainee user 8 (`qa.trainee.202611111033@example.com`, synthetic) registered in-app and verified via the signed link.
2. **Request.** Activation request AR-XRMNKB was missing its plan (D4). It was cancelled by the Super Admin, and the new request AR-SSYBCC carries plan 2.
3. **Code.** Code 6 was issued through `POST /admin/activation-codes` with an owner-authorized temporary token, redeemed in the app, and refused with 422 on reuse.
4. **Token.** The Super Admin token was revoked (logout 200, then 401); its file and the code file were deleted.

## 5. Evidence
Paths are under `docs/qa/evidence/emulator-2026-11-11/`:
- **Screenshots:** `01`–`108` (`.png`).
- **QA recordings:** `recordings/omr-01` … `omr-21` (21 files).
- **Logcat:** `logcat-full.txt`, `logcat-run2.txt`, `logcat-run3.txt`.
- **API and AI evidence:** `api-arabic-food-search.txt`, `ollama-throughput.txt`.
- **Route inventory and coverage:** `docs/qa/evidence/api-route-inventory.json` and `api-coverage.json`.
- **Marketing capture** (clean demo-mode status bar): `docs/qa/marketing-presentation/assets/recordings/mk-01` … `mk-08`.

## 6. Remaining limitations
- **Not tested on device** (owner action or fixtures needed):
  - coach workspace screens (coach account);
  - payments and receipts, including the discount invoice (approved payment);
  - expired-subscription read-only UI (admin expiry).
- **AI plan generation** needs faster AI hardware.
- **Real phones:** no Android 10–12 or physical-device runs. `docs/qa/DEVICE_TEST_PLAN.md` still applies to real phones.
