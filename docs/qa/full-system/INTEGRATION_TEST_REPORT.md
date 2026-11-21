# Integration test report (Flutter ↔ Laravel ↔ PostgreSQL ↔ Ollama)

Every journey started from the real Flutter screen on the emulator. Each one was checked through the HTTP request (dev-server log), the API response, the database state (read back through the API) and the resulting UI, including after a reload where possible.

| # | Journey | Request(s) | Persisted / verified | UI after reload | Result |
|---|---|---|---|---|---|
| 1 | Registration | `POST /auth/register` (26 s) | user 8, trainee profile 5 (D3 found) | timed out first (D2), then fixed | PASS after fix |
| 2 | Email verification | signed `GET /auth/email/verify/8/…` | `email_verified_at` set | activation gate | PASS |
| 3 | Sign-in, session restore | `POST /auth/login`, `GET /auth/me` | token stored in secure storage | survives app and Windows restart (D7 fixed) | PASS after fix |
| 4 | Activation request with plan | `POST /activation/requests` | AR-SSYBCC, `requested_plan_id 2` (D4 fixed) | "Request pending" | PASS after fix |
| 5 | Code issue (Super Admin) and redemption (app) | `POST /admin/activation-codes`, `POST /activation-codes/redeem` | code 6 redeemed; subscription 3; audits 313–323; reuse refused with 422 | "Your account is active" | PASS |
| 6 | Profile update | `PATCH /profile` | timezone Africa/Cairo on user **and** trainee profile; height 178, start weight 84 | "84 kg • 178 cm" | PASS |
| 7 | Program create, then start session | `POST /trainee/programs`, `POST /trainee/sessions` | program 4, session 6 (3×40×10) | volume 1,200 kg; PRs; achievements 2/7 | PASS (timestamps 8 h off, D9 found) |
| 8 | Cardio | `POST /trainee/cardio` | `performed_at 20:00:41Z` for 12:00 local | list and dashboard 25 min | PASS after D9 fix |
| 9 | Measurement | `POST /trainee/progress` | 82.50 kg, 18.00 % | Progress and dashboard 82.5 kg | PASS |
| 10 | Food search EN / AR | `GET /foods?q=` | n/a | plain foods first; Arabic aliases match (D15 noted) | PASS |
| 11 | Manual food log | `POST /trainee/food-log` | entry 1, 332 kcal, `source manual` | totals 332, fiber "Unknown" | PASS |
| 12 | AI meal parse and confirm | `POST /trainee/food-log/parse` (real Ollama), `POST …/confirm` | entry 2, 148 kcal from DB food 76, `source ai_parsed` | totals 480 | PASS (first attempt AI timeout, handled cleanly) |
| 13 | AI chat EN / AR | `POST /ai/conversations/{id}/messages` | conversations 1–4 | real answers; "no approved sources" notice | PASS (after D10, D11, D12 fixes) |
| 14 | Schedule generate | `POST /trainee/schedule/generate` | 28 entries (4 scheduled, 24 rest) | month agenda (D17 found) | PASS after fix |
| 15 | Subscription read | `GET /subscription` | ACTIVE to 2027-11-11, workout and nutrition | subscription screen matches | PASS |
| 16 | Entitlement enforcement | gated routes | `activated` and `subscription.active` middleware (tests) | n/a | PASS (tests) |
| 17 | Offline and recovery | airplane mode on/off | `GET /health` retry | "Connection lost", auto-recovered in 7 s, still signed in | PASS |
| 18 | Provider unavailable / timeout | AI routes | nothing saved (504 `ai_provider_error`) | localized retry message | PASS |
| 19 | AI workout / nutrition plan generation | `POST /ai/…/messages` with `intent=workout_plan` | n/a | timed out even at the maximum budget | **BLOCKED (hardware)** |

## Network-failure matrix

| Case | How tested | Result |
|---|---|---|
| No internet | airplane mode | PASS |
| Backend down | server stopped during the earlier restart cycle; the app shows the connection screen | PASS (connection gate tests) |
| API timeout | AI timeouts; registration timeout (D2) | PASS after fixes |
| Server error | D10 fatal → D11 | PASS after fixes |
| Session expiry | widget tests (401 handling) | tests only |
| Invalid or malformed AI output | backend tests (`ai_invalid_output`) | tests only |
| Ollama process stopped | NOT RUN: Ollama is the owner's process and was not stopped |  |
