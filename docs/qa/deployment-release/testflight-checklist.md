# TestFlight readiness checklist (iOS staging) — 2026-11-22

Nothing has been uploaded or submitted. TestFlight needs the **paid Apple Developer Program** (Apple's annual fee) and a Mac or cloud Mac
with Xcode. Neither is available yet (owner decision: no paid services, no card), so every item below is either done in the repository
or listed as an owner action.

| Item | Status | Evidence / note |
|---|---|---|
| Bundle ID | `com.onemorerep.mobile` (unchanged) | Register it in Apple Developer → Identifiers when the membership exists |
| App name (home screen) | DONE: "One More Rep" | `ios/Runner/Info.plist` `CFBundleDisplayName` / `CFBundleName` (were "Mobile" / "mobile") |
| Version / build | 1.0.0 (1) from `pubspec.yaml`; TestFlight needs a unique build number per upload (`--build-number`) | |
| Deployment target | iOS 15.0 | |
| App icon | DONE: full AppIcon set, opaque RGB (no alpha), rendered from the Android launcher vector so both stores match | `ios/Runner/Assets.xcassets/AppIcon.appiconset/*` (were Flutter defaults) |
| Launch screen | DONE: obsidian `#090A0C` background with the emblem (was white) | `LaunchScreen.storyboard`, `LaunchImage*.png` |
| Export compliance | DONE: `ITSAppUsesNonExemptEncryption=false` (HTTPS/Keychain only, exempt) | Info.plist; skips the per-upload encryption question |
| Localizations | DONE: `CFBundleLocalizations` en, ar | Info.plist |
| Permissions | None requested (no camera, photos, location, contacts, notifications), so no usage strings are needed | dependency and source scan |
| App Transport Security | Default (https only); release builds also refuse non-https API URLs | `lib/core/app_config.dart` |
| Privacy manifests | Every native plugin ships `PrivacyInfo.xcprivacy` (secure storage darwin, shared_preferences, connectivity_plus, url_launcher_ios, flutter_timezone) | pub cache scan |
| Token storage | Keychain, `first_unlock_this_device` | `lib/core/token_store.dart` |
| Account deletion in app (Guideline 5.1.1(v)) | Present: Profile → Delete account (password confirmed) | `lib/features/profile/delete_account_screen.dart` |
| Sign-in for reviewers | Needs a dedicated **staging** test account (trainee) created through the real flow; credentials go only into App Store Connect "App Review Information", never into the repo | owner action |
| Supported devices | iPhone + iPad (`TARGETED_DEVICE_FAMILY = 1,2`), all orientations. App Store requires **iPad screenshots** while iPad stays enabled | Owner decision: keep iPad, or restrict to iPhone (a one-line build setting) |
| Screenshots | Required for App Store, not for internal TestFlight: 6.9"/6.7" iPhone (and 13" iPad if iPad stays) | owner/designer |
| Privacy "nutrition label" (App Store Connect) | Draft below, based on actual behaviour | owner confirms in App Store Connect |
| Payments description | Staging: Paymob disabled; access comes through admin grant or 100% voucher. Digital subscriptions sold in an iOS app normally fall under App Store **in-app purchase** rules (Guideline 3.1.1); this needs an owner/legal decision before public App Store review. Internal TestFlight testing is unaffected | business decision |
| AI features | Disabled on staging (503 `ai_unavailable`, the app shows its unavailable state). Do not describe AI as available in TestFlight notes | |
| WhatsApp | None in the app (code scan clean) | |

## Privacy label draft (data actually collected by the app and backend)
| Category | Data | Linked to user | Tracking | Purpose |
|---|---|---|---|---|
| Contact info | Name, email address | Yes | No | Account, authentication, transactional email |
| Health & fitness | Workouts, sets, cardio, body measurements, nutrition logs | Yes | No | App functionality |
| User content | AI coach messages (only when AI is enabled; off on staging) | Yes | No | App functionality |
| Purchases | Subscription and payment history (staging: no payments) | Yes | No | App functionality |
| Identifiers | Internal user ID | Yes | No | App functionality |
| Usage / diagnostics | Not collected (no analytics or crash SDK) | — | — | — |
| Location, contacts, photos | Not collected (device timezone name only, for scheduling) | — | — | — |

## TestFlight internal testing notes (draft)
"One More Rep staging build. Sign in with the provided trainee test account. Workouts, exercise library, progress, nutrition logging and
subscription status are testable. Online payments and the AI coach are intentionally disabled in this build. The staging API runs on a
temporary server and may be briefly unavailable; use Retry on the connection screen."

## Owner actions to reach internal TestFlight
1. Enroll in the Apple Developer Program (paid; needs a payment method). This is the hard blocker.
2. Get a Mac with Xcode, or a cloud Mac (Codemagic's free tier works once Apple signing exists; it needs GitHub authorization).
3. Register the bundle ID, create the App Store Connect app record, enable automatic signing for the team.
4. Build: `flutter build ipa --release --dart-define=API_BASE_URL=https://<stable staging host>/api/v1 --build-number=<n>`.
   This needs a **stable** staging URL; a quick tunnel URL changes on every restart.
5. Upload with Xcode Organizer or Transporter, add internal testers, and fill in the test account under App Review Information.
