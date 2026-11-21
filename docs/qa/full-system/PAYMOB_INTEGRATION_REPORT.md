# Paymob integration report

Date 2026-11-19/20. Scope: replacement of the manual payment and activation-code purchase flow with Paymob online checkout plus super-admin percentage discount vouchers (owner-approved product change). Plan and decisions: `docs/architecture/PAYMOB_PAYMENT_MIGRATION_PLAN.md`; API contract and flow: `docs/architecture/PAYMENTS.md`. Evidence: `paymob-20261119/evidence/P01..P13`.

## 1. Executive summary

| Area | Status |
|---|---|
| Backend implementation (checkout, Paymob gateway, webhook, vouchers, zero-value path, receipts, legacy retirement) | Done |
| Flutter checkout (voucher, 100 % activation, external Paymob page, status polling, receipts) | Done |
| Database migrations (5, additive) | Reviewed, backed up, **applied to local dev and test databases** |
| Local automated tests | **PASS**: backend 1960/1960, PostgreSQL integration 236/236, Flutter 846/846, analyze clean (all exit 0) |
| Fake-gateway tests (HTTP fake + HMAC-signed webhook fixtures) | **PASS** (part of the backend suite) |
| Live end-to-end on the local dev server (gateway not configured) | **PASS 45/45** |
| Security reviews | PASS after two fix rounds; 3 optional P3 open |
| **Real Paymob sandbox** | **NOT VERIFIED** (owner chose "no sandbox yet": no credentials, no public callback URL) |
| Signed Release APK / device | **BLOCKED** (no upload key) |
| Live payments / production | **NOT READY** (see §10) |

## 2. Old functionality replaced

| Old | Now |
|---|---|
| Manual payment submission (`POST /api/v1/payments`, coach web form) | `410 manual_payments_retired`; history endpoints kept |
| Admin approval as the activation mechanism | Only for already-submitted legacy payments (honour until done) |
| Payment-issued and admin-issued activation codes, batches, activation requests | Issuance `410 issuance_retired`; existing unexpired codes still redeemable (honour until done) |
| Id-based `discounts` | Superseded by code vouchers for new purchases (legacy records kept, "Legacy Discounts" in the dashboard) |
| Trainee activation via code | Activation via verified Paymob payment, 100 % voucher, or admin grant (`activation_source=payment`) |

Nothing was deleted from the database. Two legacy flags (`LEGACY_MANUAL_PAYMENTS_ENABLED`, `LEGACY_CODE_ISSUANCE_ENABLED`, default false) exist; enabling them reopens the retired flows.

## 3. New architecture

`CheckoutService` (authoritative price via plan/coach price resolvers, voucher validation, integer math, idempotency per user, zero-value path, internal payment) → `PaymentGateway` contract → `PaymobGateway` (Intention API, Unified Checkout URL, HMAC-SHA512 verification) → `PaymentWebhookService` (verify signature first, look up by the signed `order.id`, validate amount/currency/integration, idempotent event claim, only `pending → paid`) → `PaymentFulfilmentService` (receipt, subscription or service entitlement, activation) and `DiscountVoucherService` (admin CRUD, eligibility, locked reserve/redeem/release). `payments:expire-checkouts` (every 5 min) closes expired checkouts and releases vouchers. Scope: trainee platform plans, trainee coach-service purchases, coach subscriptions (coaches pay full price, no vouchers).

## 4. Database changes (evidence P01, P02, P03, P05)

| Migration | Change |
|---|---|
| `2026_11_22_100001` | `discount_vouchers` (code 8-32 `[A-Z0-9-]` unique normalized, percent 1500..10000 bp, optional trainee/plan, max/redeemed counts, validity window, active/deactivation audit) and `discount_voucher_redemptions` (reserved/redeemed/released, one live per voucher+user, unique payment) |
| `100002` | 13 nullable gateway/voucher columns on `payments` + partial uniques (reference, gateway+transaction, gateway+order, user+idempotency key, one pending per purchase) |
| `100003` | `payment_gateway_events` (unique gateway+transaction+event type; outcomes incl. `rejected_order`) |
| `100004` | `receipts.payment_method`, `gateway_reference`, `paid_at` (nullable) |
| `100005` | PostgreSQL: 9 existing CHECKs widened (verified strict supersets), 2 new CHECKs, `payments.status` varchar 12→20 |

- `database-specialist`: SAFE TO APPLY (constraint supersets verified, legacy rows satisfy new checks, varchar widening metadata-only, guarded `down()`).
- Backup before applying: `D:\FitnessApp-backups\one_more_rep_20261120_011912_pre-paymob.dump` (415,396 bytes, SHA-256 `e075dc14…a37220`), outside the repository.
- `migrate --pretend`: 88 lines, no `DROP TABLE`/`DROP COLUMN`/`TRUNCATE`/`DELETE`/`UPDATE` of data.
- Applied to `one_more_rep` (local dev, 127.0.0.1:5432): all 5 `DONE`, exit 0, batch 21.
- PostgreSQL constraints proven by `tests/Integration/PaymobConstraintsTest` on `one_more_rep_test` (236/236).

## 5. API changes

`POST /api/v1/checkout/quote`, `POST /api/v1/checkout` (idempotent, throttled; not behind the activation gate), `GET /api/v1/payments/{id}` (gateway status, own payments only), `POST /api/v1/webhooks/paymob` (HMAC only, throttled), web `GET /payments/paymob/return` (neutral page, never changes state), admin `admin/discount-vouchers` (index, store, show, update, activate, deactivate, redemptions) plus Blade pages, coach web "Pay with Paymob". Error codes: `voucher_invalid` (single generic message), `payments_unavailable` (503), `gateway_error` (502), `idempotency_key_reused`/`checkout_conflict` (409), `manual_payments_retired`/`issuance_retired` (410). Full contract: `docs/architecture/PAYMENTS.md`.

## 6. Flutter changes

New `lib/features/checkout/*` (models, repository, controller, `CheckoutPanel`/`CheckoutScreen`, legacy code entry) and `lib/localization/checkout_strings.dart` (EN/AR). Used by the post-registration activation screen, Subscriptions renew, and coach-service purchase. Quote shows price, voucher %, negative discount, total; methods only as returned by the backend; "Pay" opens `checkout_url` in the external browser (no webview, no new dependency); polling + resume + "check status"; success only from backend `paid`/`fully_discounted`/`activated`; free path decided by `payment_required`/`final_minor == 0`; retries reuse the idempotency key only for network/429. Manual payment form and "request activation code" removed; history and receipts kept (receipt shows price, voucher line, method label, gateway reference, paid date). No Paymob key, secret or integration id exists in the app (P12).

## 7. Paymob sandbox results

**NOT VERIFIED.** No sandbox credentials or public callback URL were provided. Not executed against Paymob: Visa, Mastercard, Vodafone Cash/wallet, success, failure, cancellation, pending, network interruption at checkout, expired session, retry, real duplicate callback, real invalid signature. To be confirmed in the sandbox: Unified Checkout URL shape (`/unifiedcheckout/?publicKey=&clientSecret=`), `hmac` delivered as a query parameter on the POST callback, exact JSON paths of nested HMAC fields, `billing_data.phone_number = "NA"` acceptance, retry behaviour inside one checkout.

Protocol implemented from the official pages: [Create Intention](https://developers.paymob.com/paymob-docs/developers/intention-apis/create-intention), [HMAC Transaction Callback](https://developers.paymob.com/paymob-docs/developers/webhook-callbacks-and-hmac/hmac/hmac-transaction-callback), [Unified Checkout redirection](https://developers.paymob.com/paymob-docs/developers/checkout-experiences/unified-checkout-redirection).

Covered with the faked gateway instead (backend suite): intention request body and amount = final, idempotent retry sends no second request, webhook success activates once, duplicate no-op, invalid signature 403 with no change, wrong amount/currency/integration/order rejected without burning the idempotency key, decline keeps the payment pending, decline-then-success activates once, child/auth-only transactions never activate, late success on a paid payment flagged, expiry releases the voucher.

## 8. Voucher and zero-payment results (live, P09: 45/45 PASS)

| Check | Result |
|---|---|
| 500 EGP plan: 15 % → 75 / 425; 20 % → 100 / 400; 50 % → 250 / 250; 100 % → 500 / 0 (`payment_required=false`) | PASS |
| 0, 14.99 %, 100.01 % rejected; custom code < 8 chars rejected; coach/trainee cannot manage vouchers | PASS |
| Invalid, inactive, other-trainee voucher → generic `voucher_invalid`; client price/percent refused | PASS |
| Partial checkout without Paymob configured → `503 payments_unavailable`, voucher not consumed, trainee stays unactivated (no fake payment) | PASS |
| 100 %: two concurrent checkouts → exactly one activates; payment `fully_discounted`, no gateway, no checkout URL; trainee activated; subscription active | PASS |
| 100 % receipt: `price 50000 | discount -50000`, total 0, method `fully_discounted` | PASS |
| Same voucher again refused (max 1); replay of the original key returns the same result, one receipt; admin sees exactly 1 redemption | PASS |
| 100 % never contacts Paymob | PASS (fake-gateway tests assert no HTTP request; live run had no gateway configured) |

## 9. Security audit

`security-reviewer` (Opus), three rounds; `database-specialist` once.

| Round | Findings | Status |
|---|---|---|
| 1 | P2 payment lookup by unsigned `merchant_order_id`; P2 first decline finalised the payment (retry money loss); P3 auth/child transactions counted as paid; P3 bad-signature payload stored; P3 rounding to 0 below 100 %; P3 short codes / guessing; P3 lost reservation rolled back; P3 expired checkout handed out | All fixed with tests |
| DB | F1 deletion with pending checkout; F2 PII in payloads / checkout URL retained; F4 gateway rows with manual status | Fixed with tests |
| 2 | P3 tampered copy could burn the genuine callback's idempotency key; P3 second charge on paid payment unflagged; P3 IP guess limit vs carrier NAT; P3 post-gateway write unguarded | All fixed with tests |
| 3 (final) | **PASS**; 3 optional P3 open (§11) | Open |

Confirmed: HMAC verified before any lookup or state change; activation only from a verified webhook or the zero-value path; server-side prices; voucher row locks; per-user idempotency (no cross-user leakage); payments/receipts owner-only (404); return page neutral; secrets only from env, never logged; legacy flags default off; checkout routes are the only ones open to unactivated trainees.

## 10. Readiness

| Question | Answer |
|---|---|
| Local tests | PASS |
| Fake-gateway tests | PASS |
| Real Paymob sandbox | NOT VERIFIED |
| Signed Release APK | BLOCKED (no upload key; official script stops at `key.properties is missing`) |
| Device installation | NOT DONE (only unsigned artifacts exist; unsigned and debug installs are out of scope) |
| Live payments | **Not approved.** Requires sandbox verification, staging with a public https callback, and signed release testing. |

**Verdict: READY AFTER OWNER ACTIONS** (not ready for Live payment approval).

## 11. Remaining items

| ID | Sev | Item |
|---|---|---|
| PM-01 | P1 | Paymob sandbox not verified (credentials + public callback URL needed) |
| PM-02 | P1 | Signed release APK blocked (upload key) |
| PM-03 | P1 | No staging https backend |
| PM-04 | P3 | Replayed tampered callbacks each add a NULL-transaction event row (bounded only by 120/min/IP throttle) |
| PM-05 | P3 | Distinct-user cache set for the per-IP voucher limit can undercount under concurrency (per-user limit still applies) |
| PM-06 | P3 | A callback arriving before `gateway_order_id` is stored and without `merchant_order_id` returns 200 `unknown_order`; payment expires and needs reconciliation |
| PM-07 | P3 | 100005 uses plain `ADD CONSTRAINT` (full scan, brief lock); consider NOT VALID + VALIDATE for large production tables |
| PM-08 | P3 | Declined-then-abandoned checkout holds a voucher slot and blocks account deletion until the 30-minute expiry (intentional) |
| PM-09 | P3 | Refunds/voids from Paymob are not processed automatically; reversal stays a manual receipt void |
| PM-10 | P3 | Per-IP and distinct-user limits need a shared cache store and correct `TRUSTED_PROXIES` in production |
| PM-11 | P3 | Activation-gate 403 message still mentions "activation code" (mobile copy); some legacy strings unused |
| PM-12 | P3 | Legacy flags can reopen retired flows if set to true; keep false in production |

## 12. Owner actions

1. Paymob sandbox: set `PAYMOB_SECRET_KEY`, `PAYMOB_PUBLIC_KEY`, `PAYMOB_HMAC_SECRET`, `PAYMOB_CARD_INTEGRATION_ID` (and `PAYMOB_WALLET_INTEGRATION_ID`) in the server environment, configure `PAYMOB_NOTIFICATION_URL`/`PAYMOB_REDIRECTION_URL` to a public https host, then run the sandbox matrix (§7).
2. Create the upload signing key (`docs/release/SIGNING_AND_STAGING_READINESS.md`) and provide staging.
3. Approve Live only after the sandbox matrix and signed release device tests pass.

## Addendum: run PR-20261119-1826 (2026-11-19/20)

- **Implemented and locally tested:** webhook retry and reconciliation (`payments:process-gateway-events`, `payments:reconcile`), refunds and voids (provider-confirmed only, full refund cancels access, partial keeps, idempotent, capped, stuck-refund resolve with guards, late-confirmation reconciliation, over-refund flagging), checkout cancel releasing the voucher, P3 items PM-04, PM-05, PM-06, PM-07 (convention), PM-08, PM-10, PM-11, PM-12 closed with regression tests.
- **Schema:** `payment_refunds`, `payments.refunded_minor/refund_status`, `payment_gateway_events` processing columns; applied to the local dev DB after backup (batch 22).
- **Tests:** backend 2013/2013, PostgreSQL integration 240/240 (incl. refund constraints), Flutter 854/854, analyze clean.
- **Security:** two further review rounds (2 x P2, 9 x P3 fixed); final PASS with one accepted operational risk (see `FINAL_PRODUCTION_READINESS_REPORT.md` §4).
- **Still NOT VERIFIED against real Paymob:** intention, checkout URL, callback HMAC location and paths, refund/void endpoints, auth and callback shape, wallet availability.
- Verdict unchanged: **READY AFTER OWNER ACTIONS**; not ready for Live payment approval.
