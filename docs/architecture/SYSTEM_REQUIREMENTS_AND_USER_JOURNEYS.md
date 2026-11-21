# One More Rep — System Requirements and User Journeys

## System Requirements
- Premium fitness platform for international users (Flutter trainee app, Laravel REST API, coach dashboard, super admin dashboard)
- PostgreSQL database, Laravel backend, Flutter mobile
- Roles: super_admin, coach, trainee with strict tenant isolation
- Public registration for trainees only (owner decision G); coach accounts and admin-created trainees come from a super_admin; super admins via CLI only
- Strict activation gate (owner decision H): register, verify email, request activation in the app, admin reviews it (communication handled manually outside the app), admin issues a user-bound code, redeem, use the app. Existing trainees are grandfathered. See ACTIVATION_AND_PROGRESS.md
- A trainee may have several coaches (multi-coach, owner decision; see MULTI_COACH_ENTITLEMENTS.md); only super_admin assigns or ends coach-trainee relationships
- Business rules enforced server-side (prices, permissions, subscriptions, activation codes, discounts)
- Online payments through Paymob (cards, mobile wallets when enabled); paid purchases activate only on a verified webhook, 100% vouchers activate without Paymob (legacy manual payments are history only)
- AI Coach behind replaceable interface (Ollama locally), context restricted to authorized data
- RTL/LTR support, dark-first premium design

## User Journeys
### Trainee
1. Registers publicly in the app (owner decision G) or is created by a super admin (then sets the first password through the emailed link, web page `/reset-password/{token}`); verifies the email, completes the profile and goes through the activation gate (decision H/M)
2. View the assigned coach (assigned by a super admin) and workouts, track sessions/sets/reps/weights, cardio, body measurements
3. View progress/history, use BMR/calorie tools
4. Activates and renews by buying a plan through Paymob checkout, optionally with a super-admin discount voucher (15%-100%; 100% activates without payment); existing legacy codes stay redeemable until they expire; the expired trainee can log in and read but subscription features are disabled

### Coach
1. Receives an account from a super admin; manage assigned trainees only. To get a trainee assigned, tell the super admin the trainee's account identifier (in-app request workflow is planned, not built)
2. Create/assign workout programs, track progress
3. View own subscription, plans and payments, and renew, on the web page `/coach/subscription` (open to an expired coach). Coaches renew by manual payment approved by a super admin; activation codes are trainee-only
4. Create private exercises (open product decision); cannot publish to the global library

### Super Admin
1. Create coach and trainee accounts; assign, end, and reject (legacy pending) coach-trainee relationships; publish to the global exercise library
2. Manage subscription plans/pricing and coach prices
3. Generate activation codes and batches and grant individual special discounts (codes and discounts stay separate)
4. Manage discount vouchers, review online payments and receipts, issue refunds/voids (provider-confirmed), close any remaining legacy manual payments
5. View audit logs (platform settings page and audit-log export are not implemented)

## Implemented vs Planned

Implemented (see the architecture documents for details):
- Accounts and access: public trainee registration, admin-created accounts, set-password/reset pages, email verification, strict trainee activation gate, admin-only relationship assignment/ending (multi-coach allowed), coach web dashboard (trainees, programs, nutrition plans, schedule, exercise requests) and super admin web dashboard.
- **Subscriptions** (SUBSCRIPTIONS.md): independent coach and trainee subscriptions with stacking; an expired trainee can log in and read but subscription features are disabled; an expired coach cannot manage programs or trainees; enforced in the backend.
- **Plan codes and activation codes** (PLAN_CODES.md, ACTIVATION_AND_PROGRESS.md): plan-based batch codes, admin-issued user-bound codes, single use, hashed storage, rate limited and audited. Trainee-only: coaches renew by payment.
- **Special discounts** (PAYMENTS.md): granted per trainee by a super admin, single use, shown as a separate negative receipt line, never combined with an activation code.
- **Payments and receipts** (PAYMENTS.md): Paymob online checkout with server-side prices and vouchers, HMAC-verified idempotent webhooks, refunds/voids; receipts show the original charge, a separate negative discount line and the final amount. Coach web renewal page `/coach/subscription`.
- **Schedule statuses, nutrition plans, food log and food database, exercise requests/approval and admin exercise management, nutrition knowledge base, Spartan AI chat and AI food parsing, achievements.**

Not implemented (honest list):
- Platform settings page.
- Admin user edit and role change.
- Audit-log export.
- Receipt PDF/download (receipts are printable pages only).
- Online payment gateway.
- Coach-initiated relationship requests (owner rule: only the super admin manages relationships).
- Activation codes for coaches (coaches renew by approved payment).

## Journey: new trainee (2026-11-05)

1. Registers in the app (name, email, password, terms) and receives a token; the activation status is `none`.
2. Opens the verification email link (works from a mail client, no login).
3. Taps "Request activation": the server records a reference (`AR-XXXXXX`) and shows it with the pending status. The Super Admin sees the request in the dashboard and handles any communication or payment confirmation manually, outside the app.
4. A Super Admin verifies the person, then issues one code with a platform subscription and/or coach services (prices are the coach-specific prices at that moment).
5. The trainee redeems the code (verified email required). The account is activated permanently; the items are delivered atomically.
6. Progress screens read `/trainee/performance/*`: reps compared at the same weight, volume, frequency, personal records; set corrections are journaled.
