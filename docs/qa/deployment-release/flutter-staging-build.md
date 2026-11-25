# Flutter staging build

No source change is needed: the API URL is a **build-time** input (`--dart-define=API_BASE_URL`, `lib/core/app_config.dart`).
Release builds refuse a non-https URL, so a release APK can never point at localhost. Nothing secret is compiled in: the APK holds
only the public API URL and the Terms/Privacy links (the signing key stays in `C:\Users\<owner>\OneMoreRep-keys`, outside the repo).

| Configuration | How it is selected |
|---|---|
| Local development | `flutter run` (debug); defaults to the emulator/loopback dev API, or `--dart-define=API_HOST=...` |
| Staging | `--dart-define=API_BASE_URL=https://<tunnel host>/api/v1` on a release build |
| Production | Not configured (no production API exists yet) |

## Build (after the tunnel prints its URL)
```
cd D:\FitnessApp\mobile
$api = 'https://<tunnel host>.trycloudflare.com/api/v1'
# keep the previous outputs
$prev = "build\release-previous\$(Get-Date -Format yyyyMMdd-HHmmss)"; New-Item -ItemType Directory -Force $prev | Out-Null
Copy-Item build\app\outputs\flutter-apk\*.apk, build\app\outputs\bundle\release\*.aab $prev -ErrorAction SilentlyContinue
# signed release (official script: checks $api/health answers as One More Rep, builds APK + split APKs + AAB,
# verifies signature and pinned certificate). -ApiTimeoutSeconds 90: the local php -S + Neon server is slow.
powershell -ExecutionPolicy Bypass -File scripts\release\build-release.ps1 -ApiBaseUrl $api `
  -TermsUrl https://onemorerep.invalid/terms -PrivacyUrl https://onemorerep.invalid/privacy -ApiTimeoutSeconds 90
# archive this staging build separately
$out = "build\release-staging\$(Get-Date -Format yyyyMMdd-HHmmss)"; New-Item -ItemType Directory -Force $out | Out-Null
Copy-Item build\app\outputs\flutter-apk\app-release.apk, build\app\outputs\flutter-apk\app-arm64-v8a-release.apk $out
Get-FileHash $out\*.apk -Algorithm SHA256
```
The Terms/Privacy links are still placeholders (known P3: no hosted legal pages yet). They have to be https only because the script requires it.

## Install on the phone (USB only)
`adb install -r <apk>` keeps the app data. No uninstall is needed: the same upload key signs every build.
Wireless debugging is not used.

## When the tunnel URL changes
The URL is compiled in, so every new tunnel URL needs a rebuild and reinstall (about 5 min). Keep the tunnel running for a whole test session.

Stopping staging, a PC restart, sleep or a network drop that ends the cloudflared process kills the URL for good
(the host stops resolving: NXDOMAIN). An installed APK then shows the Connection Lost screen with
"Unable to reach One More Rep servers" (incident 2026-11-23). The fix is always: start staging, rebuild with the new
printed URL, `adb install -r`. `build-release.ps1` refuses to build when `<url>/health` does not answer as One More Rep,
so an expired URL copied from an old log can't be baked in. A stable host (Render, or a named Cloudflare tunnel on an owned
domain) removes the rebuilds; both need the owner's accounts.

## Runbook: staging after a laptop shutdown or restart (verified 2026-11-23)
Each step was run on this PC; times are typical.
1. **Emulator (optional)**: `D:\Android\Sdk\emulator\emulator -avd Pixel_7_API_35 -gpu host -no-snapshot-load -no-snapshot-save -no-boot-anim` (boots in under a minute; never `-wipe-data`).
2. **Start staging**: `powershell -ExecutionPolicy Bypass -File D:\FitnessApp\deploy\local-staging\start-local-staging.ps1` (about 1 min).
   It runs the preflight (Neon connection, migrations, no debug, no Paymob, AI off), starts the server, tunnel, queue and scheduler,
   and prints `STAGING API BASE URL: https://<new words>.trycloudflare.com/api/v1`. If it says staging "already appears to be running",
   a previous run was not stopped cleanly: run `stop-local-staging.ps1` once, then start again.
3. **Rebuild the APK for the new URL** (about 5 min; the script checks `<url>/health` first):
   `cd D:\FitnessApp\mobile; powershell -ExecutionPolicy Bypass -File scripts\release\build-release.ps1 -ApiBaseUrl <printed URL> -TermsUrl https://onemorerep.invalid/terms -PrivacyUrl https://onemorerep.invalid/privacy -ApiTimeoutSeconds 90 -ExpectedCertSha256 61158cd51f243ba720b680e4cb0790464cd804804c7cb197a92c981b0fd5d3cf`
4. **Archive and install**: copy `build\app\outputs\flutter-apk\app-release.apk` (and the AAB and split APKs) to the release folder, keep the
   previous build in a `superseded-buildN-*` folder, then `adb install -r <apk>` (data and the signed-in session are kept).
5. **Check**: open the app; Home must show the account name (not "Connection Lost"). The first cold start takes 30-60 s on this
   single-threaded server.
6. **Keep it up**: the PC must stay on, awake and online. Stop with `deploy\local-staging\stop-local-staging.ps1` only when nobody is testing:
   stopping it (or a restart, sleep or network drop) makes every installed staging APK unusable until steps 2-4 are repeated.
