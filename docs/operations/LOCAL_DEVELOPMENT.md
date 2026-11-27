# Local development (the only supported environment)

**Updated:** 2026-11-27.

One More Rep runs as a **local development project**. No hosting provider, server, tunnel, staging environment or public URL is configured, and none is planned until the owner buys hosting.

Removed on 2026-11-27 (still in Git history):
- the Render Blueprint, its Docker image and start script;
- the laptop "local staging" with a Cloudflare quick tunnel, and the Neon staging seed script;
- the generic staging server kit (`deploy/staging`);
- the Codemagic and GitHub Actions iOS staging pipelines;
- the deployment runbooks and the free-hosting reports.

Test CI (`.github/workflows/ci.yml`) is kept.

## Run it
1. **Database:** local PostgreSQL 18 (Windows service `postgresql-x64-18`).
2. **Backend:**
   ```
   cd backend
   php artisan serve --host=127.0.0.1 --port=8000
   ```
   - Settings come from `backend/.env`, created from `.env.example`. Never commit `.env`.
   - Optional background processes: `php artisan queue:work` and `php artisan schedule:work`.
   - `php artisan serve` does not restart after a reboot: start it again.
   - Dashboards: http://127.0.0.1:8000/login, then `/admin/dashboard` or `/coach/...`.
3. **Mobile:**
   ```
   cd mobile
   flutter run
   ```
   - Debug builds use `http://10.0.2.2:8000/api/v1`, the Android emulator's address for this PC.
   - For a phone on the same Wi-Fi: `--dart-define=API_HOST=<PC LAN IP>`.
   - Release builds refuse any API address that isn't https, so they need a real server, which doesn't exist yet.
4. **Tests:**
   - backend: `php artisan test` (in-memory SQLite);
   - PostgreSQL integration tests: `phpunit.integration.xml`, configured from the `.env.testing.example` template;
   - mobile: `flutter analyze` and `flutter test`.

## Payments: preview only
- **What the app shows:** subscription plans, plan details, prices, durations, included features, payment-method presentation and a confirmation step.
- **What Pay does:** shows "Payment functionality is not available yet. This is a preview of the upcoming subscription experience." (Arabic: "خاصية الدفع غير متاحة حاليًا. هذه معاينة لشكل نظام الاشتراكات القادم.").
- **Success and failure designs:** viewable only as labelled previews.
- **Guarantees:** no request is sent, no payment record is created, and no subscription changes.

Still real and unchanged:
- the plans list;
- subscription status and expiry;
- the subscription-required screens;
- activation-code redemption;
- read-only payment and receipt history;
- the admin's subscription and voucher management.

The existing Paymob server code is **dormant**: it has no credentials, payable checkout answers `payments_unavailable`, and the app never calls checkout. It is kept because payment history, receipts, refunds and vouchers depend on the same code and data. A public store release with paid digital subscriptions will need Apple In-App Purchase / Google Play Billing (see `docs/release/STORE_COMPLIANCE_REPORT.md`).

## AI assistant (optional)
The rest of the app works without AI.
- **With no provider configured** (`AI_PROVIDER=` empty), the assistant shows "not available" and nothing else is affected.
- **Ollama is not required.** If `backend/.env` still says `AI_PROVIDER=ollama`, the assistant only works while Ollama runs on this PC. Set it to empty, or to `groq` when you have a key.

Free testing option, no card needed:
```
AI_PROVIDER=groq
GROQ_API_KEY=            # create in the Groq console; server .env only, never in the app
GROQ_MODEL=openai/gpt-oss-20b
```
- **Groq's docs:** by default Groq does not retain inference data. Logs may be kept up to 30 days for abuse and troubleshooting. Use test data only.
- **Grounding:** answers use the app's exercise library and the backend nutrition engine. The engine's numbers are authoritative and are appended by the server.
- **Reporting:** users can report any AI reply.

## Not configured (future, owner decisions)
Hosting, a domain, public privacy/terms/deletion URLs, email delivery, store billing, store listings and reviewer accounts.

The backend already provides `/privacy`, `/terms` and `/account/delete` pages, and `php artisan app:production-check` lists the settings a future server must pass.
