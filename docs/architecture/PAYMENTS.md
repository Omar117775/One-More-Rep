# One More Rep - Payments, Vouchers, Receipts and Activation (provider-agnostic checkout)

> **Status 2026-12 (owner decision): the payment provider is not chosen and no real provider is integrated.** The backend
> has a provider-agnostic gateway contract with two implementations: `none` (default, no online payment) and `mock`
> (test environments only, no real money). The Paymob gateway was removed (see "History"). A real provider needs separate
> owner approval. A public release with paid digital subscriptions needs Apple In-App Purchase / Google Play Billing
> (`docs/release/STORE_COMPLIANCE_REPORT.md`). Everything from "Legacy manual payments" down describes the retired manual flow
> (M5): those endpoints answer 410 for new submissions and issuance, but existing payments, receipts, codes and discounts stay.

## Gateway contract and configuration

`App\Services\Payments\Contracts\PaymentGateway`: `name()`, `isConfigured()`, `availableMethods()`,
`createCheckout(PaymentAttempt): GatewayCheckout{intentionId, orderId, checkoutUrl}`, `refund(Payment, amountMinor)` and
`void(Payment)` returning `GatewayRefundResult{refundTransactionId, summary, confirmed}`. Failures throw `GatewayException`.
`PAYMENTS_GATEWAY` (`config/payments.php`) selects the binding in `AppServiceProvider`:

| Value | Class | Behaviour |
|---|---|---|
| `none` (default) | `UnavailablePaymentGateway` | Not configured, no methods. A payable checkout answers 503 `payments_unavailable`; quotes list no methods; refunds answer 503. A 100 % voucher (zero amount) still activates. |
| `mock` | `Mock\MockPaymentGateway` | Test environments only. Methods `['card']` (stored as `card`; no new method value exists). Checkout URL is a temporary signed page of this app (`payments.mock.show`, 30 min); intention id `mock_int_<payment id>`, order id `mock_<payment id>`. Refund/void are accepted and confirmed immediately. |

`php artisan app:production-check` FAILS when `PAYMENTS_GATEWAY=mock` and `APP_ENV=production` (a warning elsewhere), when the
legacy flags are on, and when `DB_SSLMODE` is not `require`/`verify-ca`/`verify-full` for a non-local PostgreSQL host.

## Online checkout

```
client -- POST /api/v1/checkout/quote --> price, voucher %, discount, final, test_mode   (nothing is stored)
client -- POST /api/v1/checkout --------> final = 0  one transaction: voucher redeemed, payment fully_discounted,
                                                     receipt (price line + negative voucher line), subscription or
                                                     entitlement (source zero_value_voucher), account activated.
                                                     The gateway is NEVER called and no method is needed.
                                          final > 0  payment pending (reference PAY-..., expires in 30 min), voucher
                                                     reserved, gateway checkout created, {checkout_url, test_mode} returned.
client -- opens checkout_url, polls GET /api/v1/payments/{id}
mock   -- user (or test) completes the checkout, see "Mock completion"
real   -- (future) a VERIFIED provider confirmation marks the payment paid exactly once, see "Plugging in a real provider"
```

* **The server owns the price.** `CheckoutService` resolves the plan (active, account type must match the caller), the coach
  override price for coaching services (`PlanPriceResolver`), the voucher and the final amount with
  `PriceCalculator::quoteVoucher` (integer minor units, basis points, half-up). The client sends no price. 500.00 EGP at
  20 % is 400.00 EGP; at 100 % it is 0. A voucher below 100 % can never produce a zero amount (floored at 1 minor unit).
* **Nothing is delivered by the client or a browser redirect.** Only a verified confirmation (mock: `MockPaymentService`;
  real provider: its verified callback) or a zero-value checkout delivers access.
* **Roles.** Trainees buy platform plans and coaching services (own live coach relationship); coaches buy coach plans at full
  price (a voucher is refused with the same generic 422). Checkout is NOT behind the activation gate nor `subscription.active`.
  Unverified email, super admins and role-less accounts are refused (403).
* **Idempotency.** `idempotency_key` (UUID, unique per user) replays return the same payment and checkout URL without a second
  gateway call. The same key for another purchase is 409 `idempotency_key_reused`. A second checkout for the same purchase
  while one is pending returns the pending one (partial unique index).
* **Expiry.** `payments:expire-checkouts` (every 5 minutes) moves pending checkouts past `checkout_expires_at` to `expired`,
  releases the voucher slot and drops `checkout_url`; a stale checkout is also closed inline.
* **Cancel.** `POST /api/v1/payments/{id}/cancel` (own pending gateway checkout only): `canceled`, voucher released, audited.
* **Amounts** are integer minor units, computed on the backend only; the client never sends an amount, percentage or status.

### Payment states

`pending` -> `paid` | `failed` (gateway error at creation) | `expired` | `canceled`; `fully_discounted` (zero-value, terminal). The
legacy `submitted`, `approved`, `rejected` stay for history. Only a `pending` payment changes state.

### Mock completion (test mode only)

One service method, `MockPaymentService::complete(Payment, 'success'|'decline')`, used by both entry points. Under a transaction
with the payment row locked: only `gateway = mock` (else 404) and `pending` (else 409 `payment_not_pending`) and not past
`checkout_expires_at` (else it is expired like `expireStale` and answers 409 `checkout_expired`).

* `success`: `paid`, `paid_at`, `gateway_transaction_id = mock_txn_<id>`, voucher reservation redeemed, `PaymentFulfilmentService::fulfil`
  (receipt, subscription/entitlement, activation), `checkout_url` nulled, audited `payment.gateway_paid`. A repeated success on
  a paid payment returns it unchanged (never a second delivery). The amount is always the stored `final_minor`.
* `decline`: stays `pending` with `failure_reason = last_attempt_declined` (the user may retry until expiry).

Entry points:

* `POST /api/v1/payments/{id}/mock/complete` body `{"outcome": "success"|"decline"}`: verified trainee or coach, OWN payment only
  (404 otherwise), only while the bound gateway is `mock` (404 otherwise), throttle `mock-payments`; returns `{"data": PaymentResource}`.
* Web: `GET /payments/mock/{payment}` (temporary signed URL, no login) shows only plan, amount, voucher line and
  "TEST MODE - no real money, no card needed", with two POST buttons (signed URLs + CSRF) "Simulate success" / "Simulate decline".
  404 unless the payment is a pending, unexpired mock payment and the bound gateway is `mock`. The coach dashboard checkout redirects
  here. EN/AR, RTL.

`test_mode` (true when the bound gateway is `mock`) is returned by the quote, the pending checkout response and the payment
resource. The coach subscription page and the admin payment pages show a "Test payment" badge for `mock` payments.

#### Hardening after the security review (2026-12-02)

- The mock gateway is **never bound in production**: with `APP_ENV=production` the container binds
  `UnavailablePaymentGateway` even if `PAYMENTS_GATEWAY=mock` (or a cached config) says otherwise. `app:production-check`
  also fails on it.
- Signed mock links expire at the earlier of `payments.mock_signed_url_minutes` and the checkout's `checkout_expires_at`;
  a signature cannot be moved to another payment id. The page sends `Referrer-Policy: no-referrer` and shows only the
  plan, the amounts and a generic "Discount" line (never the voucher code).
- Audit: success is `payment.gateway_paid`, decline is `payment.gateway_failed`, both with `via: api|signed_page`.
  Signed-page actions record **no actor** (the signed URL does not prove who clicked). A voucher reservation that is
  missing at completion is audited as `payment.voucher_reservation_lost`.
- Refunds: only the mock gateway may settle a refund synchronously. For any other gateway, a synchronous
  "confirmed" answer leaves the refund `pending` until that provider's verified confirmation calls `confirm()`.

### Vouchers

Code-based percentage vouchers (`discount_vouchers`), managed only by super admins (API `admin/discount-vouchers`, web
`/admin/vouchers`; coaches and trainees get 403). 15 % to 100 % (basis points 1500..10000, request validation and DB CHECK).
Code optional on create (generated `OMR-XXXXXXXX`), 8-32 characters, normalized to upper case `[A-Z0-9-]`, unique, immutable.
Optional assigned trainee, optional plan, `max_redemptions`, validity window, active flag. Eligibility: active, in window, assigned
trainee matches (or unassigned), plan matches, free slot, and no reserved/redeemed redemption of it by the user. Every failure
is the same 422 `voucher_invalid` (no oracle for other users' vouchers); failed attempts are rate limited (20/hour/user and
60/hour/IP, the IP limit only once failures came from at least 3 distinct accounts; the per-IP key depends on a correct
`TRUSTED_PROXIES`). Vouchers are trainee-only (coaches pay full price) and appear on receipts as a separate negative line.
`redeemed_count` counts reserved + redeemed: a checkout reserves a slot (voucher row locked, conditional
`UPDATE ... WHERE redeemed_count < max_redemptions`, so two checkouts racing for the last slot cannot both win), payment success
redeems it, failure/expiry/cancel releases it. Value, assignee and plan freeze once the voucher was used.
Create/update/activate/deactivate/redeem/release are audited (`voucher.*`). The legacy id-based `discounts` are history only.

### Receipts

One receipt per payment (existing unique). Price line, separate NEGATIVE voucher line ("Voucher CODE (20%)"), total = final.
Snapshot columns `payment_method` (card | wallet | fully_discounted), `gateway_reference` (the gateway transaction id) and
`paid_at`; the legacy `method` stays for manual receipts. Receipts and payment history are immutable (a refund never edits them).

### Refunds and voids

Super admin only (API `admin/payments/{id}/refunds`, web payment page), reason required, audited. `RefundService::request`:
under the payment row lock the amount cap is checked (SUM of requested + pending + succeeded refunds never exceeds `final_minor`)
and a `requested` row is written; the gateway is called OUTSIDE the lock. Only a `paid` payment whose `gateway` is the bound
gateway and that has a gateway transaction id is refundable (zero-value, pending and legacy manual payments answer 422
`payment_not_refundable`; with `none` bound answers 503).

* Gateway refused -> `failed`. Accepted and `confirmed` (mock) -> `succeeded` at once. Accepted but not confirmed (a real provider)
  -> `pending` until that provider's VERIFIED confirmation calls `RefundService::confirm()` (idempotent).
* A confirmed FULL refund cancels the subscription / service entitlement the payment bought (reason `refunded`); a partial refund
  keeps access. `payments.refunded_minor` / `refund_status` (`none|partial|full`) are recomputed from succeeded refunds.
* A refund stuck `requested`/`pending` can be closed as `failed` by a super admin after a grace period (`resolveStuck`; much longer
  when the provider accepted it). It never marks anything succeeded.
* Mock refunds: full -> access canceled, receipt untouched; partial -> access kept; void -> whole payment.

### Flutter API contract

All bodies are JSON; errors use `{message, code, errors?}`. Auth: Bearer token, verified email, role trainee or coach. No activation needed.

`POST /api/v1/checkout/quote`

```
request : {"plan_id": 3, "relationship_id": 12, "service": "workout", "voucher_code": "SAVE20"}
200     : {"data": {"plan_id": 3, "price_minor": 50000, "voucher": {"code": "SAVE20", "percent_bp": 2000},
          "discount_minor": 10000, "final_minor": 40000, "currency": "EGP", "payment_required": true,
          "methods": ["card"], "test_mode": true}}
          methods is [] when final_minor = 0 or the gateway is `none`
```

`POST /api/v1/checkout`

```
request : {"plan_id": 3, "relationship_id": 12?, "service": "workout"?, "voucher_code": "SAVE20"?,
           "method": "card" (required when final_minor > 0), "idempotency_key": "<uuid v4>"}
201/200 : {"data": {"status": "pending", "payment_id": 41, "checkout_url": "https://.../payments/mock/41?signature=...", "test_mode": true}}
201/200 : {"data": {"status": "activated", "payment_id": 42, "receipt_number": "OMR-2026-000007"}}   (final = 0)
200     : replay with the same key; a closed checkout answers {"status": "failed"|"expired"|"canceled", "failure_reason": "..."}
```

`GET /api/v1/payments/{id}` (own only, 404 otherwise): `status`, `gateway`, `test_mode`, `method`, `final_minor`,
`voucher {code, percent_bp}`, `paid_at`, `checkout_expires_at`, `failure_reason`, `receipt_number`, `refund_status`,
`refunded_minor`, `refunds[]`, and `checkout_url` (only while pending, only to the owner).
`POST /api/v1/payments/{id}/mock/complete`: see "Mock completion".

Error codes: 401 `unauthenticated`; 403 `forbidden`, `account_disabled`; 404 `not_found`; 409 `idempotency_key_reused`,
`checkout_conflict`, `payment_not_cancelable`, `payment_not_pending`, `checkout_expired`; 422 `validation_failed`, `voucher_invalid`;
429 `too_many_requests`; 502 `gateway_error` (payment marked failed, voucher released); 503 `payments_unavailable`.
Admin-only: `payment_not_refundable`, `refund_amount_exceeds_remaining`, `refund_amount_invalid`, `refund_in_progress`.

### Plugging in a real provider (requires owner approval)

1. Implement `PaymentGateway` (a hosted checkout; create the checkout from the server-built `PaymentAttempt` only; never log
   credentials; credentials only in server environment variables, never in Flutter, Git or logs). Add the value to
   `PAYMENTS_GATEWAY` and the binding in `AppServiceProvider`.
2. Add a public, rate-limited callback route authenticated by the provider's signature, checked before anything else. Match the
   payment by the signed order id, validate amount, currency and integration, claim the event idempotently, move `pending` to
   `paid` only (never double activation) and reuse `PaymentFulfilmentService::fulfil` and `DiscountVoucherService::redeemReserved`
   under the payment row lock, like `MockPaymentService`. A browser redirect is never proof of payment.
3. Return `confirmed = false` from refund/void and call `RefundService::confirm()` from the verified reversal confirmation.
4. Never store card numbers or CVV values; a WhatsApp message is never proof of payment. Live credentials need separate approval.
5. Extend the production check (credentials present, https URLs) and the tests; refresh this document.

### Operations notes

`CACHE_STORE` must be shared (`database` or `redis`) and `TRUSTED_PROXIES` an explicit list, or per-IP limits and the voucher
distinct-account counter are wrong (`/api/v1/health` itself runs no database query when the cache store is not `database`).
`LEGACY_MANUAL_PAYMENTS_ENABLED` and `LEGACY_CODE_ISSUANCE_ENABLED` must stay false; `PAYMENTS_GATEWAY` must not be `mock` in
production. `app:production-check` checks all of these. Migration convention for new constraints on existing tables:
`docs/database/MIGRATION_CONVENTIONS.md` (NOT VALID, then VALIDATE).

### History: Paymob (removed 2026-12)

2026-11-19 to 2026-11-27 the checkout used Paymob (Unified Checkout intention API, HMAC-SHA512 verified webhook, redirect page,
retry queue `payment_gateway_events` and `payments:process-gateway-events`, refund confirmation by signed child-transaction
callbacks). It was never configured with real credentials and was removed in 2026-12 in favour of the provider-agnostic contract
above. Kept as history: the payments, `payment_refunds` and `payment_gateway_events` tables and rows with `gateway = paymob`,
`PAYMOB_PAYMENT_MIGRATION_PLAN.md`, and the QA evidence under `docs/qa`. The webhook route, return page, gateway class, event
service and `config/paymob.php` no longer exist.

## Legacy manual payments (retired for new purchases)

* `POST /api/v1/payments` and the coach web form answer **410** `manual_payments_retired` (web: redirect back with a
  message). New issuance answers **410** `issuance_retired`: `POST admin/activation-codes`, `POST admin/activation-batches`,
  `POST activation/requests` (web: the admin forms).
* Still working: admin approve/reject of payments that were already submitted, redemption of existing unexpired
  activation codes (`POST activation-codes/redeem`), every GET history endpoint, receipts, voids, the legacy discount
  list. The flags `LEGACY_MANUAL_PAYMENTS_ENABLED` / `LEGACY_CODE_ISSUANCE_ENABLED` (default false) exist only for a
  deliberate rollback and for the legacy test coverage.

The rest of this document describes the legacy flow.

# Legacy manual payments, discounts and activation codes (M5)

Source decisions: `docs/PRODUCT_DECISIONS_R1.md` #9-#14 and interpretations I-1...I-7. There is no payment gateway. Payment is manual (Vodafone Cash or bank transfer) and is only real once a super admin approves it. A message, a screenshot or a client-side success screen is never proof of payment.

## Money

Integer minor units (piastres) and basis points through `App\Support\Money`; percentages round half-up. `App\Support\Payments\PriceCalculator::quote()` is the only discount math: `final = price - discount`, never below zero. Plan price, discount snapshot, `discount_minor` and `final_minor` are stored on the payment and computed by the server; the only client amount is `amount`, the amount the payer says they sent. Admin approval must confirm an amount equal to `final_minor` (unless the final amount is 0).

## Purchase flow

```
trainee/coach  POST /api/v1/payments (multipart)  -> payments.status = submitted
super admin    approve (confirm amount == final)  -> approved + receipt (+ code | subscription)
               reject (reason)                    -> rejected (releases discount, reference, pending slot)
```

- Routes `GET|POST /api/v1/payments`, `GET /payments/{id}`, `GET /payments/{id}/evidence`, `GET /receipts`, `GET /receipts/{id}`, `POST /activation-codes/redeem`, `GET /discounts` (trainee) are NOT behind `subscription.active`: an expired user must be able to renew. They require the coach or trainee role; other users' rows are 404.
- Submit accepts `plan_id` (active, same account type as the caller), `method` (`vodafone_cash|bank_transfer`), `payer_identifier`, `transaction_reference`, `amount` (major units, at most 2 decimals), `transaction_date` (not in the future, at most 90 days old, business timezone), optional `evidence` (jpg/png/webp/pdf, at most 5 MB, validated by content sniffing with `mimes` + `mimetypes`), optional `discount_id` (trainee only). Client-supplied `status`, `user_id`, `price_minor`, `discount_minor`, `final_minor` are rejected (422).
- I-2: when the server quote is 0 (free plan or a discount covering the price) `method`, payer, reference, amount, date and evidence are not required and are ignored. Approval then needs no amount.
- Purchase routes carry `verified` (email-verified) like the other coach/trainee routes. Limits: `throttle:payments` 10 per hour per user. One `submitted` payment per user and plan.
- Duplicate protection: the reference is normalised (upper case, alphanumerics only) and is unique while a payment is `submitted` or `approved` (partial unique index plus an application check). After rejection the reference can be reused.

### States

`submitted -> approved` or `submitted -> rejected`; final. Approval also locks the payer's user row and returns 409 (payment stays submitted) if the payer is inactive or no longer holds the purchased role. Database errors during submission are logged with IDs only and rethrown as a generic exception (no SQL bindings). Approval and rejection lock the payment row and re-check the status; a second action returns 409 (`ConflictHttpException`). Approval runs in one transaction: lock payment, validate amount, mark approved, consume the discount (conditional update), allocate the receipt number, create the receipt and lines, then issue a code (trainee) or create the subscription (coach). Any failure rolls back everything, including the sequence number.

## Discounts (#12, I-3)

Admin creates a discount for one specific trainee: `fixed` (`amount` major units + currency) or `percent` (`percent_bp` 1..10000), optional trainee-plan restriction, optional validity window. Single use: a submitted or approved payment holds it (partial unique on `payments.discount_id`), approval sets `consumed_at`, rejection frees it. A discount can be revoked with a reason only while unused and unreserved. One discount per purchase. A discount cannot be combined with an activation code: codes are never used to pay; the code only delivers a purchase that was already paid and priced, discount included. Coaches cannot use discounts (I-1).

## Evidence (#10)

Stored on the private `local` disk (`storage/app/private/payment-evidence/<random>.<ext>`, `serve` disabled so no `/storage/...` route exists). The path is never in API responses or audit logs. Download goes through `GET /api/v1/payments/{id}/evidence` (owner) or `GET /api/v1/admin/payments/{id}/evidence` / `/admin/payments/{id}/evidence` (super admin, audited as `payment.evidence_viewed`) as an authorized streamed attachment with `nosniff` and `Cache-Control: private, no-store`.

## Receipts (#11, #14, I-6)

- Number `OMR-YYYY-NNNNNN`. The year is the approval instant in `config('app.business_timezone')` (`BUSINESS_TIMEZONE`, default `Africa/Cairo`), not UTC. `receipt_counters` holds one row per year; its row lock inside the approval transaction serialises allocation, so numbers are gapless and sequential per year. `(year, sequence)` and `number` are unique.
- Receipts and lines are immutable: model guards (LogicException) plus PostgreSQL `BEFORE UPDATE OR DELETE` triggers (`omr_forbid_modification()`) on `receipts`, `receipt_lines` and `receipt_voids`. Lines: a positive price line and, when discounted, a separate negative discount line; the total equals the final amount. Customer name/email and plan are snapshots (personal data in a financial record: a user with financial rows is anonymised, never deleted; FKs are RESTRICT).
- Void: `POST /api/v1/admin/receipts/{id}/void` (reason required) inserts one `receipt_voids` row (unique per receipt, second void 409). The receipt is unchanged, the number is never reused, and the subscription and activation code are NOT touched (I-4); corrections are separate admin actions. No refunds in Release 1.0.
- Views: JSON for owners (`/api/v1/receipts`), admin list/show, and a printable Blade page at `/admin/receipts/{id}`. Void reasons are admin-only.

## Activation codes (#13, I-1)

- Issued only on approval of a trainee payment, tied to that trainee, plan and payment. Format `OMR-` + 26 Crockford base32 characters (128 random bits) in groups of four. Expires 30 days after issue.
- Storage: only `HMAC-SHA256(canonical_code, pepper)` (`config('activation_codes.pepper')` = `ACTIVATION_CODE_PEPPER`; REQUIRED when `app.env=production`, where a missing pepper throws at use time; the `APP_KEY` fallback exists only for local/testing and an empty resolved key always throws) and a 4-character `prefix` for admin identification. Rotating the pepper or `APP_KEY` invalidates unredeemed codes (reissue them). The plaintext appears once, in the API approval/reissue response (`Cache-Control: no-store`) or in the admin web page rendered directly from the POST response (headers `Cache-Control: no-store, max-age=0`, `Pragma: no-cache`; no redirect and no session flash, so it never reaches the session store). It is never stored, logged or audited. Refreshing the page re-posts and returns 409/422; a later GET never shows it.
- Redeem `POST /api/v1/activation-codes/redeem {code}`: `throttle:activation-redeem` (5/minute and 20/hour per user, plus 60/hour per IP). In one transaction: lock the user row, conditional `UPDATE ... WHERE code_hash=? AND user_id=me AND redeemed_at IS NULL AND revoked_at IS NULL AND expires_at > now`; exactly one row updated means success, then `SubscriptionService::createFromPayment()` stacks the subscription (I-5) from the payment's plan snapshot and `redeemed_subscription_id` is set. Every failure (unknown, malformed, someone else's, used, expired, revoked, caller is a coach) returns the same 422 `The activation code is invalid or expired.` and an audit row `activation_code.redeem_failed` with only the user id.
- Admin: list by prefix and status, revoke an unredeemed code (reason), reissue a replacement (reason; revokes the old one, sets `replaced_by_id`, shows the new plaintext once). At most one non-revoked code per payment (partial unique).
- Coach purchases (I-1): approval creates the subscription directly (`source = payment_approval`, `payment_id`), no code.

## Admin surface

API (`role:super_admin`): `/api/v1/admin/payments[...]`, `/discounts`, `/receipts`, `/activation-codes`. Web (reusing the admin layout): Payments, Discounts, Receipts, Activation Codes in the sidebar; the old fake-data placeholder pages are gone.

## Audit (IDs, enums, reasons only)

`payment.submitted|approved|rejected|evidence_viewed`, `discount.created|revoked|consumed`, `receipt.issued|voided`, `activation_code.issued|redeemed|redeem_failed|revoked|reissued`, plus `subscription.granted` (with `payment_id` and `source`). Never payer identifiers, transaction references, codes or evidence paths.

## Database

New tables (additive; every `down()` refuses when rows exist): `discounts`, `payments`, `receipt_counters`, `receipts`, `receipt_lines`, `receipt_voids`, `activation_codes`; plus (PostgreSQL only) the FK `subscriptions.payment_id -> payments` RESTRICT, a source/payment CHECK (grants have no payment, purchases have one) and a unique index (one subscription per payment). CHECKs, triggers and the FK are PostgreSQL-only and guarded by driver; partial unique indexes are created on both drivers. See `docs/database/ERD.md`.

## Operations and risks

- Tests: SQLite feature tests cover flows; `tests/Integration/PaymentsConstraintsTest.php` (PostgreSQL) covers triggers, partial uniques, CHECKs and the counter. The integration suite has not been run (see gate 1b/3).
- Evidence files live on local disk; back them up with the database and keep `storage/app/private` out of the web root. Deleting evidence is manual and not implemented.
- Receipt customer snapshot holds name and email (needed for an invoice-like record); GDPR-style erasure must anonymise `users`, and a policy for the snapshot is a product decision.

## Service payments (D-5, phase 2)

A trainee can pay for Workout or Nutrition coaching with ONE specific coach: `POST /api/v1/payments` takes `plan_id` (a plan with `service` set) plus `relationship_id`.

- The relationship must be the payer own, active and not ended, with an active coach. Every other case (someone else, missing, ended, coach not linked) is the same 422 on `relationship_id`, so there is no oracle. A platform plan with `relationship_id`, or a service plan without one, is a 422. Coaches cannot buy service plans.
- Price, duration and discount snapshots and all money rules are unchanged; discounts apply (trainee-only, single use). The payment stores `relationship_id` and `service`.
- One submitted payment per (user, plan) for platform plans and per (user, plan, relationship) for service plans (two partial uniques; the old `payments_one_open_per_user_plan` is replaced).
- Approval (same amount confirmation and receipt rules) additionally refuses with 409 when the relationship ended after submission or an open-ended entitlement for that service exists; the payment stays submitted. It issues the activation code. **Redeeming it creates the entitlement** (never a subscription) and sets `activation_codes.redeemed_relationship_service_id`. A failure at redeem (relationship ended, open-ended grant added) is the generic 422 with the code left unredeemed.
- Receipt price line: `Workout coaching — <coach display name> — <n> <unit>` (or Nutrition), a snapshot taken at approval. No receipt schema change.
- Voiding a receipt never revokes the entitlement (I-4); an admin revokes it separately with a reason.
- Resources (payment, receipt, activation code; API and web admin) show `service` and the coach `{id, display_name}` for the payment relationship only. The trainee relationship resource shows the entitlement `source` and, for their own purchases, `payment_id`.
- Audit: `payment.submitted|approved` and `activation_code.redeemed` metadata carry `relationship_id`, `service`; `relationship_service.granted` carries `payment_id`. IDs and enums only.

### Unredeemable service codes (remediation)

An approved service payment can end up with a live code that can never be redeemed: the relationship ended, the coach was deactivated or lost the coach role after approval. Redeem then returns the generic 422 and leaves the code unredeemed.

- Detect: web `/admin/payments?unredeemable=1` or the read-only `php artisan payments:unredeemable-service-codes`. Neither changes data or moves money.
- Remediate manually: revoke the code with a reason (admin activation-codes screen), then record the refund outside the platform per #14 (no refunds in Release 1.0, no automatic money movement). The receipt can be voided separately if needed (I-4); voiding does not touch the entitlement.
- Guards added in phase 2 review: approval and redeem both require the coach to be an active account holding the coach role (409 at approval, generic 422 at redeem); submit rejects a purchase when an open-ended entitlement for that service already exists; submit locks the plan row after the user row; the receipt coach name is stripped of control characters, whitespace-collapsed and capped at 80 characters; any unexpected redeem error (inconsistent payment, database error) maps to the generic 422 plus the failure audit.

## Reference collisions (S-M1, 2026-11-04)
A second submission with the same normalized transaction reference is **accepted** with the same 201 response and no distinct message (a distinct message would reveal which references exist, and the first submitter could "claim" a stolen reference). No schema change: `transaction_reference` keeps the payer's text; the stored `transaction_reference_normalized` of the later payment gets a unique suffix `#<8 hex>` so `payments_reference_unique` still holds. A payment is *in conflict* while it and at least one other `submitted`/`approved` payment share the same base (normalized value without suffix). The flag is computed (`PaymentService::markReferenceConflicts`, one query per page), never stored, so it clears when the other payment is rejected. A concurrent race on the unique index is retried once as a conflict.

- Admin API (`GET /admin/payments`, `/admin/payments/{id}`, approve responses) and the admin web queue and detail page show `reference_conflict: true` / "Reference conflict - verify payer" on **both** payments.
- Approving a conflicting payment needs `confirm_conflict=true` **and** `conflict_reason` (3-1000 characters), otherwise 422 on `confirm_conflict`. The audit row `payment.approved` records `reference_conflict` and `conflict_reason`. The admin must match `payer_identifier` to verified contact data first.
- Rejection is unchanged and releases the reference.

## Evidence metadata, voided receipts, redemption (S-L5, S-L6)
- JPEG, PNG and WebP evidence is rewritten without EXIF/XMP/IPTC (`ImageMetadataStripper`) before it is stored under a random name; PDFs are stored unchanged. A malformed image is a 422 on `evidence`.
- `ActivationCodeService::reissue` refuses when the payment's receipt is voided unless `override_reason` is supplied (3-1000 characters, admin API only); the audit row `activation_code.reissued` records `receipt_voided` and `override_reason`. The admin web reissue form has no override field, so it stays refused there.
- Redemption locks the code row first, then writes `redeemed_at` together with the redemption target in ONE update (PostgreSQL CHECK `activation_codes_redeemed_target_check`); `whereNull('redeemed_at')` plus an affected-row assertion makes a concurrent second redemption fail with the generic 422.
- Payment approve/reject, redemption, revoke and reissue transactions retry up to 3 times on deadlock.

### Reference conflicts, review round (2026-11-04)
- Approval serialises on the reference (PostgreSQL `pg_advisory_xact_lock(hashtext('payment-reference:<base>'))`, no-op on SQLite) before any row lock; live siblings are then locked `ORDER BY id`.
- If any OTHER payment with the same base is already **approved**, approval is refused with 409 `reference_already_approved`, and `confirm_conflict` cannot override it. Reject, void or refund the approved payment first. A late duplicate of an approved payment shows `reference_conflict_approved_payment_id` in the admin API and "conflicts with approved payment #id" in the admin web page.
- A confirmed approval auto-rejects every other **submitted** payment with the same base through `reject()` (reason "Reference conflict resolved in favour of payment #<id>"): discount reservations are released and each rejection is audited. The approval audit records `confirmed_payer_contact` (the optional `confirmed_payer_contact` input, else the payer identifier on the payment), `conflict_reason` and `auto_rejected_payment_ids`.
- Base matching is exact: `= base OR LIKE 'base#%'` (so `ABC` and `ABCD` are different references).
- A code whose payment's receipt is voided cannot be redeemed (generic 422), for platform and service codes.
- Image evidence is cut at the primary image's EOI (appended EXIF/GPS and trailers are dropped) and MPF APP2 segments are removed.

## Activation gate, admin-issued codes and coach prices (2026-11-05)

- Payments, receipts and discounts are behind the activation gate: an unactivated trainee cannot pay; activation comes from a code or an admin grant.
- `activation_codes.source` is `payment` (unchanged) or `admin_issue` (no payment/plan; items in `activation_code_items`). An admin code is single-use, user-bound, expires in 1-90 days and cannot be reissued. Redemption of any code activates the account.
- Service-plan prices come from `PlanPriceResolver`: the active coach override (`coach_plan_prices`) or the plan price; `is_available = false` blocks both payment and code issuance. `payments.price_minor` and `activation_code_items.price_minor` snapshot the resolved value; discounts apply to it (fixed discounts floor at zero).
- Subscriptions/entitlements created from admin-code items use source `admin_grant`, `granted_by` = the issuing admin and `grant_reason = "Activation code #id"`; no payment row is created.

## Plan-based activation codes (2026-11-06; PLAN_CODES.md)

- Flow: plans, then payment instructions (admin text), then an activation code, then account activation. The payment itself still happens outside the app and is verified by a person.
- `activation_codes.source = 'batch'`: a code belongs to one plan and one `activation_code_batches` row, has no payment, and has **no owner until redemption** (`user_id` NULL). The shape CHECK keeps `payment` and `admin_issue` codes requiring an owner and an expiry.
- Redemption (`POST /activation-codes/redeem {code, plan_id?}`) is one conditional UPDATE (`user_id IS NULL AND redeemed_at IS NULL AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > now)`), so the first redeemer wins and every later account gets the generic 422. A `plan_id` that differs from the plan of the code returns 422 `code_plan_mismatch` and consumes nothing. The subscription is created from the plan of the code (name, duration, price, features), starts at redemption or stacks after the active one, and the account is activated (`source = code`).
- Plaintext: a Laravel-encrypted copy (`code_encrypted`) exists only while a code is unused. It is wiped on redemption and revocation (a CHECK makes any other state impossible) and by `activation-codes:sweep-expired` (hourly) for expired codes. Admin view (`POST /admin/activation-codes/{id}/reveal`) and CSV export (`GET /admin/activation-codes/export`) are admin-only, rate limited (`code-reveal`, `code-export`) and audited (`activation_code.viewed`, `activation_code.exported`; counts only). Generation is limited by `code-generation`, bulk revoke by `code-bulk-revoke`.
- Audit actions: `activation_batch.generated`, `activation_code.viewed`, `activation_code.exported`, `activation_code.bulk_revoked`, `activation_code.copies_wiped`; redemption stays `activation_code.redeemed`. No audit row or log line contains a code.
- The subscription of a redeemed plan code uses source `admin_grant` (`granted_by` = the generating admin, reason `Plan activation code #id`), like the items of an admin-issued code; no payment row exists.

## Coach web payment submission (2026-11-10)

`POST /coach/subscription/payments` (route `coach.subscription.payments.store`, `throttle:payments`, same 10 per hour per user as the API) uses `StorePaymentRequest` and `PaymentService::submit()` unchanged: the price is resolved by the server, `transaction_reference`, method, payer identifier, amount and date are required when the amount due is above 0, `price_minor`/`final_minor`/`status`/`user_id` are prohibited, and coaches cannot send `discount_id`. The payment stays `submitted` and the subscription is created only when a super admin approves it. The web form accepts optional evidence (same file rules).

## Code and discount separation (tests)

`tests/Feature/CodeDiscountSeparationTest.php`: an activation code string (or an unknown id) sent as `discount_id` is a 422 and nothing is consumed; a discount id sent as an activation code is the generic invalid-code 422 and the discount is untouched. `tests/Feature/AdminReceiptWebTest.php`: the admin receipt page shows the original charge, a separate negative discount line and the final total. `tests/Integration/DiscountConcurrencyTest.php` (PostgreSQL, two real connections): the second connection blocks on the discount row lock (`FOR UPDATE`, as in `DiscountService::lockEligible`), then sees the reservation, and a forced second reservation violates `payments_discount_reserved_unique`.
