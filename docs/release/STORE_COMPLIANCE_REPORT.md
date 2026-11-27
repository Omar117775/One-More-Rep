# One More Rep — App Store and Google Play compliance report

**Reviewed:** 2026-11-27, against official documentation (sources at the end). This is an engineering compliance review, not legal advice.

**Status: not ready for public submission.**
- Store billing (Apple In-App Purchase / Google Play Billing) is not implemented, and the in-app payment screens are a preview only.
- There is no hosted backend, so there are no public privacy, terms or deletion URLs, and no reviewer accounts.
- Several console declarations can only be made in App Store Connect and Play Console.

Statuses:
- **PASS:** verified in code or tests.
- **FAIL:** a policy conflict exists.
- **NEEDS FIX:** remaining work.
- **NOT VERIFIED:** could not be checked here.

## 1. Payments and subscriptions
| Item | Apple | Google | Evidence / action |
|---|---|---|---|
| Digital subscriptions unlocking in-app features use store billing | **FAIL** (3.1.1: features must be unlocked through In-App Purchase, "not … license keys") | **FAIL** (Payments policy: Play Billing is required for in-app subscriptions, "such as fitness") | The app's payment screens are a visual preview: Pay shows "Payment functionality is not available yet" and sends nothing. The Paymob server code is dormant, with no credentials. A store billing adapter behind `PaymentGateway` is required before any public paid release. The subscription, entitlement, voucher and admin systems stay as they are. |
| Preview payment screens never shown as a real payment | PASS | PASS | Labelled "Preview". Pay shows the not-available message, sends no request, creates no record and changes no subscription (Flutter tests). There is no mock or simulated payment backend. |
| Coach-to-trainee personal training service | NEEDS FIX | NEEDS FIX | Apple 3.1.3(d) may exempt real-time one-to-one services, but one-to-few/many must use In-App Purchase. Google exempts only "physical services". Get the owner's decision and legal review of how coaching is delivered. |
| Activation codes and discount vouchers | NEEDS FIX | NEEDS FIX | Apple 3.1.1 forbids unlocking with license keys outside In-App Purchase. Codes and vouchers must map to store offer codes / promo codes, or stay internal-only (testing, reviewers). |
| Subscription terms visible (price, duration, renewal), Terms and Privacy links | NEEDS FIX | NEEDS FIX | The plans screen shows price and duration. The Terms and Privacy links point to placeholder URLs until hosting exists: the `/terms` and `/privacy` pages exist in the backend, and the app takes `TERMS_URL`/`PRIVACY_URL` at build time. |

## 2. Accounts and authentication
| Item | Apple | Google | Evidence / action |
|---|---|---|---|
| In-app account deletion | PASS | PASS | Profile → Delete account → password confirmation → `POST /api/v1/auth/account/delete` (`AccountDeletionTest`, `AccountDeletionHardeningTest`). |
| Web deletion request link | n/a | **NEEDS FIX** (URL) | Public `/account/delete` page (email + password, no app needed) exists. It needs a public HTTPS URL after hosting. |
| Deletion scope stated honestly | PASS | PASS | Pages and policy say that payment, receipt, subscription and activation records are kept for accounting, and that issued receipts keep the name and email printed on them (corrected 2026-11-27). |
| Subscription notice before deletion | NEEDS FIX | NEEDS FIX | Once store billing exists, warn that the store subscription must be cancelled in the store. Today there are no store subscriptions. |
| Sign in with Apple | PASS (not required) | n/a | Email/password only. 4.8 applies to third-party or social login, and the app has none. |
| Login, logout, reset, disabled accounts, token expiry, rate limits | PASS | PASS | Existing backend suites (auth, login timing, throttles, Sanctum expiry) all pass. |

## 3. Privacy
| Item | Apple | Google | Evidence / action |
|---|---|---|---|
| Accurate privacy policy | NEEDS FIX (URL) | NEEDS FIX (URL) | `/privacy` (Arabic and English) describes the actual data: account, profile (date of birth, sex, height, initial weight, timezone), measurements, workouts, food logs, AI conversations, coach relationships, payments and receipts, security logs. It states that AI prompts go to a server-configured third-party provider, and that there are no analytics, ads or crash SDKs. The owner must review it and add a support email (`SUPPORT_EMAIL`). |
| Third-party AI disclosure (Apple 5.1.2(i)) | NEEDS FIX | NEEDS FIX | The policy discloses it. The App Privacy and Data safety forms must declare that health and fitness text typed into the assistant is sent to the AI provider (see the matrix). |
| iOS privacy manifest (`PrivacyInfo.xcprivacy`) | **NEEDS FIX** | n/a | The app target has no manifest. Flutter and its plugins ship their own. Add an app manifest (UserDefaults reason CA92.1 via `shared_preferences`, plus collected data types) in Xcode. This needs a Mac or Codemagic and is NOT VERIFIED here. |
| Permissions minimal | PASS | PASS | Android: `INTERNET` only. iOS: no usage-description keys (no camera, photos, location or health). |

## 4. Content, health and AI
| Item | Apple | Google | Evidence / action |
|---|---|---|---|
| Medical disclaimer / "not a medical device" | PASS (in app and policy) | NEEDS FIX (store description) | The assistant refuses medical diagnosis (`DomainGuard`/`OutputGuard`). Put Google's required wording in the Play description. |
| AI output reporting in the app | PASS | PASS | "Report response" on assistant messages → `POST /api/v1/ai/messages/{id}/report` (owner-only, idempotent, audited). |
| Hallucinated exercises or nutrition values | PASS | PASS | Answers are grounded in the exercise library and the nutrition engine. Unknown items say "not found". Raw/cooked or missing amounts trigger a question. The server appends the computed values (`SpartanLibraryGroundingTest`). |
| Health apps declaration | n/a | NEEDS FIX (console) | Declare "Activity and Fitness" and "Nutrition and Weight Management" in Play Console. |
| App completeness, no placeholders | NOT VERIFIED (partial) | NOT VERIFIED (partial) | Flutter analyze is clean and all Flutter tests pass. Emulator smoke testing is recorded in the final report. The full manual pass needs a hosted backend. |

## 5. Release configuration
| Item | Apple | Google | Evidence / action |
|---|---|---|---|
| Target API level | n/a | PASS | `targetSdk = flutter.targetSdkVersion` = 36 (Flutter 3.47.8), which meets the 31 Aug 2026 requirement for API 36. |
| Signed release build | NOT VERIFIED (no Mac) | PASS | `key.properties` and an upload keystore exist outside Git. Build with `mobile/scripts/release/build-release.ps1`. |
| Closed testing (new personal account: 12 testers for 14 days) | n/a | NEEDS FIX | Owner action in Play Console. |
| Reviewer access | NEEDS FIX | NEEDS FIX | Needs a hosted backend plus reviewer trainee and coach accounts (not admin) with an active test subscription. See "Reviewer access" below. |

## Data disclosure matrix (Apple App Privacy / Google Data safety)
All data is collected, linked to the user, used for app functionality only, never used for tracking or ads, encrypted in transit (HTTPS required in production), and deletable in-app and at `/account/delete`. The exceptions are the retained accounting records.

| Data | Apple category | Google type | Required? | Sent to AI provider? |
|---|---|---|---|---|
| Name, email | Contact Info | Personal info → Name, Email | Required | No |
| Date of birth, sex, height, weight, measurements | Health & Fitness → Health | Health and fitness → Health info | Required for calculations | Only if the user types it in a question |
| Workouts, sets, cardio | Health & Fitness → Fitness | Health and fitness → Fitness info | Optional (core feature) | No (exercise library context only) |
| Food logs, nutrition plans | Health & Fitness | Health and fitness → Fitness info | Optional | Food library values for the question asked |
| AI prompts and replies | User Content → Other User Content | Messages → Other in-app messages | Optional | **Yes**: declare as shared, unless the provider contractually acts only as a processor |
| Payments, receipts, subscriptions | Purchases | Financial info → Purchase history | Required to subscribe | No (no card data stored) |
| Auth tokens, account ID | Identifiers → User ID | App activity / Device or other IDs | Required | No |

Not collected: location, contacts, photos/camera, device advertising ID, analytics, crash logs.

## Reviewer access (after hosting)
1. Create reviewer accounts on the hosted backend with the existing provisioning command (`ProvisionQaAccountsCommand`). Never use the owner's admin account.
2. Create a trainee with an active test subscription and a coach linked to it.
3. Seed a workout program and a nutrition plan.
4. Configure the AI provider key on the server.
5. Put the credentials only in App Store Connect / Play Console review notes, never in Git.
6. If store billing exists by then, reviewers use sandbox or test purchases.

## Sources (read 2026-11-27)
- **Apple:**
  - App Review Guidelines (Last updated October 16, 2026): https://developer.apple.com/app-store/review/guidelines/
  - Account deletion: https://developer.apple.com/support/offering-account-deletion-in-your-app/
  - App privacy details: https://developer.apple.com/app-store/app-privacy-details/
  - Subscriptions: https://developer.apple.com/app-store/subscriptions/
  - Privacy manifests: https://developer.apple.com/documentation/bundleresources/privacy-manifest-files (page body not retrievable here; requirement noted from App privacy details)
- **Google Play:**
  - Payments: https://support.google.com/googleplay/android-developer/answer/9858738
  - Account deletion: https://support.google.com/googleplay/android-developer/answer/13327111
  - Data safety: https://support.google.com/googleplay/android-developer/answer/10787469
  - Health apps: https://support.google.com/googleplay/android-developer/answer/16679511 and the declaration at https://support.google.com/googleplay/android-developer/answer/14738291
  - AI-generated content: https://support.google.com/googleplay/android-developer/answer/13985936
  - User choice billing markets: https://support.google.com/googleplay/android-developer/answer/13821247
  - Testing requirements: https://support.google.com/googleplay/android-developer/answer/14151465
  - Target SDK: https://developer.android.com/google/play/requirements/target-sdk
