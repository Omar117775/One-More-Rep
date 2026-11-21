# Security audit report (QA cycle 2026-11-11)

**Method:**
- defect-driven code review of every changed path;
- live checks with the app and API;
- the backend authorization and isolation suites (part of 1709/1709).

**Safety:** no destructive or penetration testing was done, and no `.env` was read.

## Findings

| ID | Severity | Finding | Status |
|---|---|---|---|
| D16 | High (integrity / trust) | App showed fabricated subscription and achievement notifications that contradicted the user's real account | Fixed |
| D10 | Medium (availability / info) | AI chat could hit a PHP fatal (unhandled 500 carrying the PHP error text) | Fixed |
| D11 | Low (information exposure) | Raw server error text rendered in the chat UI. With `APP_DEBUG=false` production would show a generic message, but still unlocalized | Fixed (5xx always localized) |
| D12 | Low (prompt plumbing leak) | Model echoed internal history-quote tags to the user. No secrets exposed | Fixed |
| D7 | Low (session) | Session restore gave up after 2 s; token kept but user forced to sign in again | Fixed (10 s budget; token never logged) |
| Obs. | Info | Admin-code redemption records `source: admin_grant` and a null `redeemed_subscription_id` (provenance clarity) | For owner |

## Controls verified
- **Authentication:**
  - Sanctum tokens; revoked tokens are refused with 401 (admin token tested live).
  - Registration needs a verified email before activation and paid features.
- **Authorization:**
  - Trainee tokens are forbidden on coach and admin routes (tests, plus the new coach schedule-cancel test).
  - Coach access needs a live relationship.
  - Admin actions are audited (actor id 3 on audit entries 316 and 318).
- **Activation codes:**
  - The server returns the plaintext code exactly once.
  - Redemption is single-use (reuse refused with 422) and bound to user and plan.
  - Failed redemptions are audited (`activation_code.redeem_failed`).
- **Mass assignment and validation:** privileged fields in registration and activation requests are rejected (`RegistrationTest`, `ActivationGateTest`).
- **AI:**
  - Ollama is reached only from Laravel on loopback; the production guard refuses non-private Ollama hosts (log line seen in the test run).
  - Output safety guard; fitness-only scope.
  - Nutrition never comes from the model.
- **Logging:**
  - The new debug diagnostics log only token presence and timing, never the token, and are debug-only (`kDebugMode`).
  - Food-parse logs carry ids, latency and status only.
- **Secrets handling this cycle:**
  - The Super Admin password was entered by the owner at a hidden prompt; only a token reached Claude, and it was revoked (logout 200, then 401).
  - The activation code and token files were deleted.
  - The QA trainee's synthetic credentials stay in the session scratchpad only, never in the repo.
  - No credentials appear in the recordings: password fields are masked, and the code was typed with recording stopped.

## Recommendations
1. Revoke the QA trainee's API token when the QA cycle ends (`POST /auth/logout` as the trainee).
2. Make sure production runs with `APP_DEBUG=false`. That is already part of `app:production-check`.
