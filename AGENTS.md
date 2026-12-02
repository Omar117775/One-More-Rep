# One More Rep — AI Development Rules

## Project Overview
One More Rep is a premium fitness platform for international users. It includes a Flutter trainee app, a Laravel REST API, a coach dashboard, and a super admin dashboard.

## Technology Stack
- Mobile: Flutter and Dart.
- Backend: Laravel REST API with PHP.
- Database: PostgreSQL.
- AI: xAI Grok (primary) with an automatic Groq fallback, called only from the backend, behind a replaceable AI service abstraction (`docs/architecture/AI_PROVIDER_EVALUATION.md`). Local Ollama was removed in 2026-12.
- Git: All project work must be committed in small, meaningful changes.

## Architecture Rules
- Keep the mobile app, backend, and future coach/admin dashboards separated by clear boundaries.
- Use a modular, maintainable architecture. Avoid oversized files and duplicated business logic.
- Keep business rules in the backend; never rely on Flutter to enforce prices, permissions, subscriptions, or voucher validity.
- Use database migrations for schema changes. Never change production schema manually.
- Design API contracts explicitly and validate inputs on the server.
- Use environment variables for secrets and environment-specific configuration.
- Never commit `.env` files, credentials, API keys, access tokens, private keys, or real user data.

## Roles and Tenant Isolation
- Supported roles: `super_admin`, `coach`, and `trainee`.
- A coach can access only trainees explicitly assigned to that coach.
- A trainee can access only their own private records.
- Super admin permissions must be explicitly authorized and audited.
- Never trust a role, coach ID, trainee ID, price, or subscription status supplied by the client without server-side verification.
- Add authorization tests for every sensitive endpoint.

## Fitness Domain
- Support exercise libraries, workout programs, workout sessions, sets, repetitions, weights, and session dates.
- Track cardio separately with appropriate duration and distance fields.
- Store body measurements and progress as dated records rather than overwriting history.
- Calculate BMR and estimated daily energy expenditure using documented formulas and units.
- AI recommendations must be clearly distinguished from verified measurements and calculations.

## Subscriptions, Payments and Vouchers
- Payments are provider-agnostic: every gateway implements the backend `PaymentGateway` contract and is selected by `PAYMENTS_GATEWAY` (`none` = online payment unavailable, `mock` = test-mode gateway for development and the Render test environment only). The mock gateway must be clearly labelled as a test in every UI, never asks for card data, and is refused by `app:production-check` in production. Adding a real provider requires separate owner approval. Covers trainee platform plans, trainee coach-service purchases and coach subscriptions. Architecture and API contract: `docs/architecture/PAYMENTS.md` (Paymob was removed in 2026-12; history only).
- Subscription plans, prices, durations and discounts are controlled by the backend. The backend computes the price (plan or per-coach price), the voucher discount and the final amount in integer minor units; never trust an amount, percentage or payment status supplied by the client.
- Discount vouchers are managed only by the super admin: unique codes (8-32 characters), percentage discount from 15% to 100% inclusive, optional assignment to one trainee, active/inactive, redemption limit, validity window, audited changes. Redemption is validated server-side and protected against repeated and concurrent use. Vouchers are trainee-only (coaches pay full price) and appear on receipts as a separate negative line.
- A purchase whose final amount is exactly zero (a 100% voucher or a free plan) is activated by the backend without contacting any payment gateway and is recorded as `fully_discounted`; a voucher below 100% can never produce a zero amount.
- A paid purchase is activated only by a verified gateway confirmation: for a real provider, a signature-verified server-to-server callback (signature checked before anything else, payment matched by a signed provider id, amount, currency and integration validated); for the mock gateway, its own server-side completion path, which exists only while `PAYMENTS_GATEWAY=mock`. Processing is idempotent (`pending` to `paid` only, never double activation). The browser redirect and client-side success screens are never proof of payment.
- Refunds and voids are super-admin actions, tracked separately from the original payment, and recorded as succeeded only after provider confirmation; a confirmed full refund cancels the purchased access, a partial refund keeps it. Receipts and payment history are immutable.
- Legacy records (manual Vodafone Cash / bank transfer payments, admin approval, activation codes and id-based discounts) are kept as history only; issuing codes and submitting manual payments are retired (`410`), existing unexpired codes and already-submitted payments are honoured until resolved. Legacy feature flags must stay off in production.
- Payment provider credentials live only in server environment variables; never in Flutter, Android resources, Git, logs, reports or screenshots. Use sandbox credentials only for development; live credentials require separate owner approval.
- Never treat a WhatsApp message as proof of payment, and never store card numbers or CVV values.

## Security and Privacy
- Validate and authorize every request.
- Use Laravel's established authentication, password hashing, validation, and authorization mechanisms.
- Do not log passwords, tokens, payment secrets, or sensitive personal information.
- Use rate limiting for authentication and voucher endpoints.
- Collect only necessary personal and fitness data.
- Keep AI context restricted to data the current user is authorized to access.

## UI and Design System
- Brand: One More Rep.
- Visual direction: premium, professional, dark-first, internationally usable.
- Centralize colors, typography, spacing, radii, and component styles in reusable theme/design tokens.
- Avoid hardcoded styles repeated across screens.
- Support responsive layouts and Arabic RTL alongside English LTR.
- New features must reuse existing components and design tokens.
- Do not perform broad visual redesigns without an explicit requirement.

## Development Workflow
1. Inspect existing code and project conventions before editing.
2. Explain the intended change briefly before substantial implementation.
3. Make small, focused changes.
4. Run relevant tests, static analysis, and formatting after changes.
5. Report exactly what changed and which checks passed or failed.
6. Never claim a test passed unless it was actually run.
7. Do not delete existing work or overwrite user changes without permission.
8. Do not install new dependencies unless they are needed and their purpose is clear.
9. Update documentation when architecture, setup, or API behavior changes.

## Git Rules
- Keep commits focused and descriptive.
- Never commit secrets, generated build output, dependencies, or local machine configuration.
- Review `git status` and staged changes before committing.
- Do not force-push or rewrite shared history without explicit approval.

## Current Scope
The initial Laravel and Flutter projects exist. First verify their configuration, document the architecture, and design the database model before implementing domain features. Do not generate the entire application in one pass.
