# Push notifications (FCM) — proposal

Status: **proposal, not implemented.** Owner approval is needed for this document and for the migration before any code is written (brief of 2026-12-06, Part 4). Android first; iOS stays disabled until a paid Apple Developer account exists.

Local reminders (workout, meals, water, weigh-in, subscription ending, inactivity) are scheduled on the device and need no server (Part 3). This proposal covers server-sent pushes only.

## 1. Events that send a push

| Event | Recipient | Trigger point (existing code) | Text (generic, no health data) |
|---|---|---|---|
| New program assigned | trainee | coach assigns a program | "Your coach sent you a new program" / "مدربك أرسل لك برنامجًا جديدًا" |
| Payment confirmed | trainee / coach | payment moves `pending` → `paid` (gateway confirmation path, after commit) | "Payment confirmed — your plan is active" / "تم تأكيد الدفع — خطتك مفعّلة" |
| Subscription expiring | trainee / coach | daily scheduled command, 3 days before `ends_at` (needs a scheduler; on Vercel `RUN_SCHEDULER=false`, so this one waits for DigitalOcean or a Vercel cron hitting a signed endpoint) | "Your plan ends in 3 days" / "خطتك تنتهي خلال 3 أيام" |
| Coach request accepted | trainee | coach accepts the relationship | "Your coach accepted your request" / "المدرب قبل طلبك" |

Pushes are dispatched **after the database transaction commits** (`DB::afterCommit`) and never block or fail the request: a send failure is logged (exception class only) and swallowed. Text is chosen from the recipient's `locale`. Payloads carry only a route key (e.g. `{"route":"programs","id":"123"}`), never weights, measurements or payment amounts.

## 2. Backend

### 2.1 Migration (additive, needs approval)

`create_device_tokens_table`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `user_id` | FK `users`, cascade on delete | |
| `platform` | string(16), CHECK in (`android`, `ios`) | `ios` accepted but not sent to until APNs is configured |
| `token` | text, encrypted cast | FCM needs the raw token to send, so it cannot be hashed; it is encrypted at rest with `APP_KEY` (Laravel `encrypted` cast) |
| `token_hash` | string(64), unique | SHA-256 of the token, for lookups and de-duplication without decrypting |
| `app_version` | string(32), nullable | |
| `last_seen_at` | timestampTz | refreshed on every register call |
| timestamps | | |

Index: (`user_id`). A token that moves to another user (shared device, new login) is re-owned by the new user, so one device never receives another account's pushes.

### 2.2 Endpoints (`auth:sanctum`, `active`, rate limited)

- `POST /api/v1/devices` `{platform, token, app_version?}` → upsert by `token_hash`, owner = current user. Throttle: 10/min per user.
- `DELETE /api/v1/devices` `{token}` → deletes only if the row belongs to the current user (otherwise 204 as well, to avoid an oracle).
- Logout and account deletion delete the user's device rows (logout: only the current device's token, sent by the app; logout-all and deletion: all rows).
- Authorization tests: user A cannot delete or re-read user B's token; tokens are never returned in any response.

### 2.3 Service

```
interface PushNotifier { public function send(User $user, PushMessage $message): void; }
```

- `FcmPushNotifier`: FCM HTTP v1 (`POST https://fcm.googleapis.com/v1/projects/{project}/messages:send`), OAuth2 access token from the service account (signed JWT, cached until expiry), 5 s timeout. Tokens that FCM reports as `UNREGISTERED`/`INVALID_ARGUMENT` are deleted.
- `LogPushNotifier` (default when not configured) and a fake for tests.
- Bound by config: `PUSH_DRIVER=fcm|log|null`.
- No new Composer package is required: the JWT can be signed with `openssl_sign` (RS256) and sent with Laravel's HTTP client. If the owner prefers, `google/auth` is the official alternative (would need separate approval).

### 2.4 Credentials

- `FCM_PROJECT_ID` (not secret) and `FCM_SERVICE_ACCOUNT_JSON` (secret, base64 of the service-account JSON) as Vercel env vars; the owner enters the secret.
- Never in Git, Flutter, Android resources, logs or reports. `app:production-check` fails if `PUSH_DRIVER=fcm` and the secret is missing or malformed.

## 3. Flutter (Android only)

- Packages (need approval when implemented): `firebase_core`, `firebase_messaging`.
- Initialise Firebase only on Android; skip on iOS (no `GoogleService-Info.plist`).
- After login / app start with a session: request the token, `POST /devices`; on `onTokenRefresh` re-register; on logout `DELETE /devices` then delete the local token.
- Foreground messages are shown through the local-notifications channel from Part 3 ("Updates" channel); taps deep-link with the same router as local reminders.
- Android 13+ notification permission is the same one Part 3 already requests.

## 4. Owner setup steps

1. Create a Firebase project (free Spark plan, no card).
2. Add an Android app with package name `com.onemorerep.mobile`; download `google-services.json`.
3. Put it at `mobile/android/app/google-services.json`. **It is not gitignored today** — the implementation adds `mobile/android/app/google-services.json` and `mobile/ios/Runner/GoogleService-Info.plist` to `mobile/.gitignore` first. (The file holds client identifiers, not server secrets, but keeping it out of Git avoids publishing project identifiers.) CI builds would then need it as a GitHub secret.
4. Create a service account key (Project settings → Service accounts → Generate new private key), base64-encode it, and enter it as `FCM_SERVICE_ACCOUNT_JSON` in Vercel.

## 5. Enabling iOS later

1. Paid Apple Developer account → Certificates, IDs & Profiles → Keys → create an **APNs Auth Key (.p8)**; note the Key ID and Team ID.
2. Firebase → Project settings → Cloud Messaging → Apple app configuration → upload the .p8 with Key ID and Team ID.
3. Add the iOS app in Firebase, download `GoogleService-Info.plist` into `mobile/ios/Runner/` (gitignored).
4. Xcode: enable the **Push Notifications** capability and **Background Modes → Remote notifications** (changes `Runner.entitlements` and `Info.plist`); signed builds with a provisioning profile that includes push (the unsigned IPA workflow cannot receive pushes).
5. Flip the Flutter platform check to initialise Firebase on iOS too; the backend already accepts `platform=ios`.

## 6. Open questions for the owner

- Approve the `device_tokens` migration as above?
- Subscription-expiring push: wait for a scheduler (DigitalOcean) or add a Vercel cron that calls a signed internal endpoint?
- Keep the no-package JWT signing, or approve `google/auth`?
