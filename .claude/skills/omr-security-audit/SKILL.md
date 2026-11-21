---
name: omr-security-audit
description: One More Rep security audit checklist for Laravel API and dashboards — authorization, tenant isolation, vouchers, payments, subscriptions, secrets, rate limiting. Use when reviewing or changing security-sensitive code.
---

# One More Rep Security Audit

Scope the audit to the changed or requested area. Report location only for any secret found — never its value.

## Authentication
- Sanctum tokens: expiry, revocation (current/all), no tokens in logs or responses beyond issuance.
- Login, register, password reset, verification: rate limited; generic error messages.
- Web dashboards: session auth, CSRF, email verification middleware where required.

## Authorization and tenant isolation
- Every sensitive route has a Policy/Gate check or explicit authorization; no blanket super-admin bypass.
- Coach queries are scoped to assigned trainees; trainee queries scoped to `auth()->id()`.
- Cross-tenant access returns 404 where appropriate.
- Route-model binding cannot expose another tenant's record.
- Role, coach_id, trainee_id, price, discount, subscription status never accepted from client input without verification.
- Form Requests use explicit `validated()` data; models guard against mass assignment of role/status fields.

## Subscriptions, vouchers, payments
- Prices, durations, discounts computed server-side.
- Voucher redemption: unique code, DB-level unique constraint, transaction + row lock (`lockForUpdate`) or atomic update, expiry and usage-count checks.
- Vodafone Cash: payment reference recorded, explicit admin approval, audit record; WhatsApp/client screens never treated as proof.
- No card numbers or CVV stored.
- Admin changes audited (who, what, when).

## Data and logging
- No passwords, tokens, payment secrets, or sensitive personal data in logs, exceptions, or API responses.
- AI context limited to data the current user is authorized to access.

## Tests
- Each sensitive endpoint has authorization tests: unauthenticated, wrong role, wrong tenant, correct tenant.

Report using the security-reviewer output format.
