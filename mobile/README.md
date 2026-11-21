# One More Rep — Mobile (Trainee App)

Flutter client for the One More Rep premium fitness platform, built against
the Laravel REST API (`../backend`). Dark-first premium UI, English/Arabic
(EN + RTL). Architecture and conventions: [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md).

## Requirements

- Flutter (stable) — verified with Flutter 3.47.8 / Dart 3.13.7
- A running Laravel backend for real data (`../backend`). Debug builds default
  the API base URL to the Android emulator loopback `http://10.0.2.2:8000/api/v1`
  (web: `http://127.0.0.1:8000/api/v1`).

## Run

```bash
flutter pub get
# device/emulator uses its own loopback: point at your local API host
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1

# PHYSICAL phone: 10.0.2.2 is emulator-only. Use the PC's LAN IP and see
# docs/DEV_DEVICE_SETUP.md (server binding, firewall, reachability check)
flutter run --dart-define=API_BASE_URL=http://192.168.1.2:8000/api/v1

# release: API_BASE_URL is REQUIRED and must be https:// (the app shows a
# configuration error otherwise)
flutter build apk --release --dart-define=API_BASE_URL=https://api.example.com/api/v1
```

- The API base URL is compile-time only (no in-app setting).
- Accounts are created by the administrator; there is no self-registration.
- Release builds hide features without backend support (nutrition, programs
  catalog, subscriptions, achievements, notifications, AI Trainer). They remain
  visible in debug builds only (`AppFeatures` in `lib/core/app_config.dart`).
- Language (EN/العربية) switches live in Settings; RTL layouts are supported.

## Checks

```bash
flutter analyze   # must report "No issues found!"
flutter test      # unit + widget tests must all pass
```

## Notes

- Never commit secrets (`.env*`, keys, tokens) — excluded by `.gitignore`;
  pass configuration via `--dart-define` instead.
- The bearer token is stored in `flutter_secure_storage` (Keychain/Keystore). A
  token left in SharedPreferences by older builds is migrated and deleted.
- An HTTP 401 on an authenticated request clears the session and returns to sign-in.
