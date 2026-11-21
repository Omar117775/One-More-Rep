# One More Rep: APK size optimization report

**Date:** 2026-11-16. **Scope:** `mobile/` Android build only. No app code, backend or schema changes.

Legend:
- **[M]** measured on this machine.
- **[E]** estimate from tooling (apkanalyzer download size).
- **[NV]** not verified.

## 1. Executive summary
- **Why 232.9 MB:** that APK is a **debug** build. Most of its size is debug-only machinery: the JIT engine for three CPU architectures, an 83 MB Dart kernel blob and a 15 MB Vulkan validation layer. It was never representative of a release.
- **The release configuration was already sound.** R8 code shrinking, resource shrinking, AOT compilation and icon-font tree-shaking were all on before this task.
- **One optimization added:** Dart debug symbols are split out of the APK (`--split-debug-info`) and kept separately for crash diagnosis.
- **Delivery added:** per-ABI APK builds in the release script.

| Artifact | Size [M] | vs debug 232.9 MB |
|---|---|---|
| Universal release APK | **60.1 MB** (57.3 MiB) | −74.2 % |
| arm64-v8a APK | **21.6 MB** (20.6 MiB) | −90.7 % |
| armeabi-v7a APK | **19.1 MB** (18.2 MiB) | −91.8 % |
| x86_64 APK | **23.1 MB** (22.1 MiB) | −90.1 % |
| AAB (includes native debug symbols as metadata) | 57.5 MB (54.8 MiB) | n/a |

- **Targets:**
  - universal below 100 MB: **met**;
  - per-ABI below 70 MB: **met**.
- **Signing:** all release artifacts are **UNSIGNED and not installable**. `android/key.properties` does not exist, and no key was generated (§8).
- **Not verified:** the release build has not been run on any device or emulator [NV].

## 2. Original APK and breakdown [M]
**File:** `mobile/build/app/outputs/flutter-apk/app-debug.apk`, 232,870,643 bytes. SHA-256 `e9bb54f5…a634a`, unchanged.

**Preserved copy:** `mobile/build/preserved/app-debug-baseline-2026-11-16.apk`.

| Entry (uncompressed) | Size | Nature |
|---|---|---|
| `assets/flutter_assets/kernel_blob.bin` | 83.5 MB | Debug-only Dart kernel (JIT / hot reload) |
| `lib/x86_64/libflutter.so` | 40.1 MB | Debug engine, unstripped |
| `lib/arm64-v8a/libflutter.so` | 38.8 MB | Debug engine |
| `lib/armeabi-v7a/libflutter.so` | 33.2 MB | Debug engine |
| `lib/arm64-v8a/libVkLayer_khronos_validation.so` | 15.2 MB | Debug-only Vulkan validation layer |
| `isolate_snapshot_data` | 11.6 MB | Debug VM snapshot |
| `classes*.dex` | about 16.7 MB | Un-shrunk Java/Kotlin (no R8 in debug) |
| MaterialIcons and 6 Phosphor fonts | about 4.7 MB | Not tree-shaken in debug |
| App fonts (Manrope ×5, Barlow Condensed ×3) | 0.81 MB | Required |

**Other properties:**
- ABIs: arm64-v8a, armeabi-v7a, x86_64.
- 572 entries.
- apkanalyzer estimated download size: 85.5 MB [E].
- Only fonts are declared as assets in `pubspec.yaml`. `assets/images/logo.jpg` (474 KB) is **not bundled**, and no Arabic font is bundled (Arabic uses the system font, unchanged).

## 3. Root causes
1. **Debug build mode** accounted for about 75 % of the size: the kernel blob, unstripped JIT engines, the Vulkan validation layer and un-shrunk dex. Release mode removes all of these.
2. **Three ABIs in one APK.** Each ABI carries its own `libflutter.so` plus `libapp.so`, about 20 MB per ABI in release.
3. **Dart symbol tables inside `libapp.so`** in release, removed by `--split-debug-info`.
4. **Three Phosphor icon fonts that the tree-shaker skips** (Duotone, Light, Thin; 1.64 MB uncompressed, about 0.65 MB compressed). The app never uses them, but the `phosphor_flutter` package declares them.

## 4. Files changed
| File | Change | Why |
|---|---|---|
| `mobile/android/app/build.gradle.kts` (already modified by the owner before this task; that work was preserved) | Added an opt-in `-Pomr.unsignedRelease=true` that lets the fail-fast guard pass and produce an **unsigned** release | Measure release size before a keystore exists |
| `mobile/scripts/release/build-release.ps1` (untracked owner file; edited in place) | Added `--split-debug-info=<SymbolsDir>` (default `build\symbols\android\<version>`), a `--split-per-abi` APK build and a `-SymbolsDir` parameter; prints where symbols are | Smaller artifacts, symbols kept for `flutter symbolize`, per-ABI APKs for sideloading |
| `docs/release/ONE_MORE_REP_APK_SIZE_OPTIMIZATION_REPORT.md` | New | This report |

**Details of the `build.gradle.kts` change:**
- The default behaviour is unchanged. Without the flag, the release build still fails fast; this was re-run and confirmed.
- The option is ignored whenever `key.properties` exists.
- It never applies the debug key.

**Not changed:**
- Dart code, `pubspec.yaml`, assets, fonts and dependencies;
- `proguard-rules.pro` and `gradle.properties`;
- the backend.

## 5. Optimizations
| Optimization | Status |
|---|---|
| AOT release compilation | Already in place (Flutter release) |
| R8 code shrinking and optimization (`isMinifyEnabled`, `proguard-android-optimize.txt`) | **Already enabled.** dex went from 16.7 MB (debug) to 0.96 MB [M] |
| Resource shrinking (`isShrinkResources`) | Already enabled |
| Icon-font tree-shaking | Already on by default:<br>• MaterialIcons 1.65 MB → 2.3 KB;<br>• Phosphor Regular 489 KB → 24 KB;<br>• Phosphor Fill 449 KB → 3.2 KB;<br>• Phosphor Bold 495 KB → 0.8 KB |
| Debug-only components excluded | Verified [M]: no `kernel_blob`, no Vulkan layer, not debuggable (aapt2 badging) |
| **Dart symbols split out** (`--split-debug-info`) | **Added.** `libapp.so` shrinks by 1.1–1.6 MB per ABI, universal by 4.24 MB [M]. Symbols written to `build/symbols/android/` (3 files, 13.1 MB) |
| Native engine symbols | AGP stores them in the AAB under `BUNDLE-METADATA/…/debugsymbols` (never delivered to phones) [M] |
| **Per-ABI APKs** (`--split-per-abi`) | **Added** to the release script |
| `--obfuscate` | **Not applied.** It is not needed for size and not validated for this app |
| Asset conversion to WebP or PNG | **Not applicable.** No raster images are bundled |
| Dependency removal | **None.** All 8 runtime dependencies are in use; native contribution is tiny (`libdartjni` 82–131 KB, `libdatastore_shared_counter` 6–8 KB per ABI) |

## 6. Before and after [M]
| Artifact | Before | After |
|---|---|---|
| Debug APK | 232,870,643 B | unchanged, not rebuilt |
| Universal release APK, existing configuration (no symbol split) | 64,358,970 B (61.4 MiB) | n/a |
| **Universal release APK, optimized** | n/a | **60,115,514 B** (57.3 MiB), −6.6 % vs existing release configuration, −74.2 % vs debug |
| arm64-v8a | n/a | 21,644,752 B |
| armeabi-v7a | n/a | 19,129,644 B |
| x86_64 | n/a | 23,136,212 B |
| AAB | n/a | 57,476,881 B, of which about 83 MB uncompressed is debug-symbol metadata not delivered to devices |

Estimated download size (apkanalyzer `download-size`) [E]:

| Artifact | Download |
|---|---|
| Debug | 85.5 MB |
| Universal release | 26.9 MB |
| arm64 | 10.2 MB |
| armeabi-v7a | 9.8 MB |
| x86_64 | 10.4 MB |

The Play per-device size from the AAB was **not measured**: the bundletool CLI is not available (only library jars are in the Gradle cache).

## 7. Artifact paths (all under `D:\FitnessApp\mobile\`)
| Artifact | Path | SHA-256 |
|---|---|---|
| Universal release (unsigned) | `build\app\outputs\flutter-apk\app-release.apk` | `3422d970…3aba` |
| arm64-v8a (unsigned) | `build\app\outputs\flutter-apk\app-arm64-v8a-release.apk` | `5eb955da…d332` |
| armeabi-v7a (unsigned) | `build\app\outputs\flutter-apk\app-armeabi-v7a-release.apk` | `7d282238…1506` |
| x86_64 (unsigned) | `build\app\outputs\flutter-apk\app-x86_64-release.apk` | `f24aed71…f63c` |
| AAB (unsigned) | `build\app\outputs\bundle\release\app-release.aab` | `bbacbab3…6aa9c` |
| Dart symbols | `build\symbols\android\app.android-{arm,arm64,x64}.symbols` | n/a |
| Preserved copies | `build\preserved\` (debug baseline, pre-optimization release, optimized universal) | n/a |

All are under `build/`, which is gitignored. **`flutter clean` deletes them**, so archive the symbols with any real release.

**Build defines:** these measurement builds used placeholder https defines (`https://api.example.invalid/...`). They are size references only, not testable builds.

## 8. Signing status
- **Not signed.** `apksigner verify` reports "DOES NOT VERIFY: Missing META-INF/MANIFEST.MF". The artifacts cannot be installed or uploaded.
- **Missing:** `android/key.properties` and the upload keystore (`D:\SecureKeys\OneMoreRep` is empty). No key was generated, and the debug key was not used.
- **Owner steps:**
  1. Run `mobile\scripts\release\new-upload-keystore.ps1 -KeystoreDir "D:\SecureKeys\OneMoreRep"`.
  2. Run `scripts\release\build-release.ps1 -ApiBaseUrl https://<real-api>/api/v1 -TermsUrl … -PrivacyUrl …`. It produces the signed universal, per-ABI and AAB builds plus symbols, then runs `verify-release.ps1`.
- Do **not** pass `-P omr.unsignedRelease=true` for a real release. With `key.properties` present, it is ignored anyway.

## 9. Tests executed (2026-11-16)
| Check | Result |
|---|---|
| `flutter analyze` | No issues found [M] |
| `flutter test` | **817 / 817 passed**, 0 failed [M] |
| Release builds: universal ×2, split, appbundle | All exit 0 [M] |
| Guard regression: `flutter build apk --release` without the flag | Fails with "Release signing is not configured…" as intended [M] |
| `build-release.ps1` parse check | 0 errors [M]. **Not executed end to end** (needs a keystore) |
| aapt2 badging (universal) | `com.onemorerep.mobile` 1.0.0 (1); not debuggable; ABIs arm64-v8a, armeabi-v7a, x86_64 [M] |
| `verify-release.ps1` | Not run: there are no signed artifacts |

## 10. Regression scope
- **No functional code changed.** The only build-output difference from the previous release configuration is the symbol split, which affects stack-trace readability, not behaviour.
- Covered by the passing widget and unit suite (817), which runs in debug or JIT mode:
  - login and registration;
  - EN/AR and RTL;
  - workouts;
  - nutrition and food logging;
  - AI chat and plans;
  - subscription and activation;
  - navigation.
- **Release-mode runtime behaviour (AOT plus R8) has not been exercised on a device** [NV], because unsigned APKs cannot be installed. This is the first thing to check once a signed build exists (`INTERNAL_TESTING_DEVICE_CHECKLIST.md`).
- Fonts are present in the release APK [M]:
  - Manrope ×5 and Barlow Condensed ×3;
  - tree-shaken Phosphor Regular and Fill;
  - Arabic uses the system font, as before.

## 11. Remaining size bottlenecks
1. **Flutter engine** `libflutter.so`: 8.6–13.1 MB per ABI. Fixed by Flutter and cannot be reduced by the app.
2. **App AOT code** `libapp.so`: 7.8–8.5 MB per ABI. This is proportional to the Dart code size.
3. **x86_64 in the universal APK:** about 21 MB (`libflutter` plus `libapp`), needed only for emulators and Chromebooks.
4. **Unused Phosphor Duotone, Light and Thin fonts:** about 0.65 MB compressed.
5. **Native libraries stored uncompressed** (modern AGP default, which allows memory-mapping). This makes the APK file larger but downloads and installs efficiently.

## 12. Recommended next actions
1. **Signing (owner):** create the keystore, then run `build-release.ps1` and `verify-release.ps1`.
2. **Testers:** give each tester the per-ABI APK (arm64 for almost all current phones, 21.6 MB), or use the AAB via Play internal testing.
3. **Smoke-test the signed release build on a phone,** because release mode (AOT plus R8) has not been run yet.
4. **Archive `build\symbols\android\<version>`** with each release.
5. **Optional, small gain** (about 0.65 MB): drop `phosphor_flutter` and bundle only its Regular and Fill fonts. `app_icons.dart` already uses raw `IconData`, but this is a dependency change and needs its own review.
6. **Optional:** build the universal APK as `--target-platform android-arm,android-arm64` to save about 21 MB, if emulator and Chromebook support isn't needed.
