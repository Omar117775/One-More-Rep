# One More Rep - Payments, Vouchers, Receipts and Activation (online checkout with Paymob)

> **Status 2026-11-27 (owner decision): payments are disabled and the app's payment screens are a visual preview.** This document describes the dormant Paymob design kept in the code: no credentials are configured, payable checkout answers `payments_unavailable`, and the app never calls checkout. A public release with paid digital subscriptions needs Apple In-App Purchase / Google Play Billing instead (`docs/release/STORE_COMPLIANCE_REPORT.md`). See `docs/operations/LOCAL_DEVELOPMENT.md`.

> **Current flow (2026-11-19): online checkout with Paymob.** Everything from "Legacy manual payments" down describes the
> retired manual flow (M5). Those endpoints answer 410 for new submissions and issuance, but existing submitted payments,
> receipts, codes and discounts are kept and honoured. See `PAYMOB_PAYMENT_MIGRATION_PLAN.md` for the decisions.

## Online checkout (Paymob)

```
client -- POST /api/v1/checkout/quote --> price, voucher %, discount, final   (nothing is stored)
client -- POST /api/v1/checkout --------> final = 0  one transaction: voucher redeemed, payment fully_discounted,
                                                     receipt (price line + negative voucher line), subscription or
                                                     entitlement (source zero_value_voucher), account activated.
                                                     The gateway is NEVER called.
                                          final > 0  payment pending (reference PAY-..., expires in 30 min), voucher
                                                     reserved, Paymob intention created, {checkout_url} returned.
client -- opens checkout_url (Paymob Unified Checkout), polls GET /api/v1/payments/{id}
Paymob -- POST /api/v1/webhooks/paymob?hmac=... --> verify HMAC-SHA512, match reference, check amount/currency/integration,
                                                     idempotent on (gateway, transaction id, state) --> payment paid,
                                                     voucher redeemed, receipt, subscription/entitlement
                                                     (source gateway_payment, no activation code), account activated.
```

* **The server owns the price.** `CheckoutService` resolves the plan (active, account type must match the caller),
  the coach override price for coaching services (`PlanPriceResolver`), the voucher and the final amount with
  `PriceCalculator::quoteVoucher` (integer minor units, basis points, half-up). The client sends no price. Examples:
  500.00 EGP at 20 % is 400.00 EGP; at 100 % it is 0.
* **Nothing is delivered by the client or the redirect.** Only the signed webhook (or a zero-value checkout) delivers.
  `GET /payments/paymob/return` is a read-only page: it ignores the query string, reads no payment and shows only a neutral
  "payment received, return to the app" text (the app shows the real status).
* **Roles.** Trainees buy platform plans and coaching services (their own live coach relationship); coaches buy coach
  plans at full price (a voucher is refused with the same generic 422). Checkout is NOT behind the activation gate (an
  unactivated trainee pays to activate) nor behind `subscription.active` (an expired user pays to renew). Unverified
  email, super admins and role-less accounts are refused (403).
* **Idempotency.** `idempotency_key` (UUID, unique per user) replays return the same payment and checkout URL without
  a second gateway call (200 instead of 201). The same key for another purchase is 409 `idempotency_key_reused`. A second
  checkout for the same user and purchase while one is pending returns the pending one (partial unique index).
* **Expiry.** `payments:expire-checkouts` (every 5 minutes) moves pending checkouts past `checkout_expires_at` to
  `expired`, releases their voucher slot and drops `checkout_url`. A pending checkout past its expiry is also closed
  inline when the user retries the same key or starts the same purchase again, so an expired URL is never handed out.
  A success callback that arrives after expiry is NOT activated; it is recorded as `payment.gateway_late_success` for
  a manual refund.
* **A declined card does not end the checkout.** Paymob lets the user retry inside the same checkout, so a declined
  transaction is only recorded (`failure_reason = last_attempt_declined`): the payment stays `pending` and its voucher
  stays reserved until a success arrives (then it is paid normally) or the checkout expires. `failed` is set only by a
  gateway error when the checkout is created.
* **No secret left behind.** `checkout_url` (it carries the client secret) is set to NULL as soon as a payment leaves
  `pending`.
* **Gateway not configured.** A paid checkout answers 503 `payments_unavailable`; quotes list no methods; a 100 %
  voucher still activates.

### Payment states

`pending` -> `paid` | `failed` (gateway error at creation) | `expired` | `canceled`; `fully_discounted` (zero-value, terminal). The legacy
`submitted`, `approved`, `rejected` stay for history. Only a `pending` payment changes state from a callback.

### Vouchers

Code-based percentage vouchers (`discount_vouchers`), managed only by super admins (API `admin/discount-vouchers`, web
`/admin/vouchers`). 15 % to 100 % (basis points 1500..10000, request validation and DB CHECK). Code optional on create
(generated `OMR-XXXXXXXX`), normalized to upper case `[A-Z0-9-]`, unique, immutable. Optional assigned trainee, optional
plan, `max_redemptions`, validity window, active flag. Eligibility: active, in window, assigned trainee matches (or
unassigned), plan matches, free slot, and the user has no reserved/redeemed redemption of it. Every failure is the
same 422 `voucher_invalid` (no oracle for other users' vouchers); failed attempts are rate limited (20/hour/user and
60/hour/IP, and the IP limit only applies once failures came from at least 3 distinct accounts, so users behind one carrier NAT do not lock each other out; the per-IP key uses the client IP, so it depends on a correct `TRUSTED_PROXIES` behind a load balancer, see `docs/operations/PRODUCTION_READINESS.md`). Custom codes need 8-32 characters. A partial voucher never reaches a zero total: rounding is floored at
1 minor unit, so only exactly 100 % (or a free plan) takes the zero-value path and the gateway is used for the rest.
`redeemed_count` counts reserved + redeemed: a checkout reserves a slot (voucher row locked, conditional
`UPDATE ... WHERE redeemed_count < max_redemptions`), payment success redeems it, failure/expiry releases it. Value,
assignee and plan freeze once the voucher was used. Create/update/activate/deactivate/redeem/release are audited
(`voucher.*`). Vouchers and activation codes are separate entities; the legacy id-based `discounts` are history only.

### Receipts

One receipt per payment (existing unique). Price line, separate NEGATIVE voucher line ("Voucher CODE (20%)"), total =
final. New snapshot columns `payment_method` (card | wallet | fully_discounted), `gateway_reference` (Paymob
transaction id) and `paid_at`; the legacy `method` stays for manual receipts. `issued_by` of an online receipt is the
payer (the column is NOT NULL); the audit log records `receipt.issued`. API fields: `method`, `gateway_reference`,
`paid_at`, `payment_status`, `lines[]`, `total_minor`.

### Webhook security

`POST /api/v1/webhooks/paymob` has no session and no CSRF (api routes) and is throttled per IP (default 120/min).

1. HMAC-SHA512 over the documented field list (`PaymobGateway::HMAC_FIELDS`), booleans `true`/`false`, null or
   missing as empty, `hash_equals`. Invalid or missing: event recorded as `rejected_signature` (no transaction id
   stored, so a forgery cannot occupy the real event's key), response 403.
2. Event claimed with `UNIQUE (gateway, gateway_transaction_id, event_type)` where the type carries the state
   (`TRANSACTION:success`, `:pending`, `:failed`). A replay is a 200 `duplicate` with no side effects.
3. Payment found by the SIGNED `obj.order.id` = `payments.gateway_order_id`. `merchant_order_id` (our reference) is
   not part of the signature: it is only a fallback while `gateway_order_id` is still NULL, and when both are present
   they must agree (else 422 `rejected_order`). Amount, currency and integration id must match (else 422
   `rejected_*`, nothing changes); an unknown order is a 200 `unknown_order`.
4. Paid only if `success && !pending && !is_voided && !is_refunded && !error_occured && !has_parent_transaction` and not
   an uncaptured authorization (`is_auth && !is_capture`). `pending` and declined attempts leave the payment pending
   (see above). Receipt, subscription and activation happen in the same transaction. If delivery fails after money was
   taken (for example the coach relationship ended) the payment stays paid with its receipt,
   `payment.gateway_fulfilment_failed` is audited and the callback is still acknowledged. A voucher reservation that
   vanished never rolls the payment back: it is audited as `payment.voucher_reservation_lost`.
5. Stored data: a bad-signature event keeps only `{keys, size, ip_hash}` (never the body); accepted events keep a
   whitelist (ids, flags, amounts, the masked card number as given) without any billing name, email or phone.

Secrets (`secret_key`, `hmac_secret`) live in `config/paymob.php` / `.env` only; they are never logged, stored,
returned or sent to clients. Stored callback payloads contain no secrets. UNVERIFIED against the real sandbox: the
checkout URL shape, the `hmac` query parameter, `billing_data.phone_number = "NA"`.

### Flutter API contract

All bodies are JSON; errors use `{message, code, errors?}`. Auth: Bearer token, verified email, role trainee or coach.
No activation needed.

`POST /api/v1/checkout/quote`

```
request : {"plan_id": 3, "relationship_id": 12, "service": "workout", "voucher_code": "SAVE20"}
          relationship_id and service only for coaching-service plans; voucher_code optional (trainees only)
200     : {"data": {"plan_id": 3, "price_minor": 50000, "voucher": {"code": "SAVE20", "percent_bp": 2000},
          "discount_minor": 10000, "final_minor": 40000, "currency": "EGP", "payment_required": true,
          "methods": ["card", "wallet"]}}
          voucher is null without a code; methods is [] when final_minor = 0 or the gateway is not configured
```

`POST /api/v1/checkout`

```
request : {"plan_id": 3, "relationship_id": 12?, "service": "workout"?, "voucher_code": "SAVE20"?,
           "method": "card" | "wallet" (required when final_minor > 0), "idempotency_key": "<uuid v4>"}
201/200 : {"data": {"status": "pending", "payment_id": 41, "checkout_url": "https://.../unifiedcheckout/?..."}}
          open checkout_url in the system browser, then poll GET /payments/41
201/200 : {"data": {"status": "activated", "payment_id": 42, "receipt_number": "OMR-2026-000007"}}   (final = 0)
200     : replay with the same key: same body. If that checkout is already closed:
          {"data": {"status": "failed" | "expired" | "canceled", "payment_id": 41, "failure_reason": "..."}}
          -> generate a new idempotency_key to start again
```

`GET /api/v1/payments/{id}` (own payments only, 404 otherwise): `data.status` is one of `pending`, `paid`, `failed`,
`expired`, `canceled`, `fully_discounted` (legacy `submitted`, `approved`, `rejected`), plus `gateway`, `method`,
`final_minor`, `voucher {code, percent_bp}`, `paid_at`, `checkout_expires_at`, `failure_reason`, `receipt_number`
and `checkout_url` (only while pending). A declined attempt keeps `status: pending` with `failure_reason:
last_attempt_declined`: keep polling (the user may retry in the same checkout) until `paid` or `expired`.
`/auth/me` then shows the activation.

Error codes: 401 `unauthenticated`; 403 `forbidden` (role), `account_disabled`, email not verified; 404 `not_found`;
409 `idempotency_key_reused`, `checkout_conflict`; 422 `validation_failed` (plan, relationship, service, method,
idempotency_key), 422 `voucher_invalid` (any voucher problem); 429 `too_many_requests`; 502 `gateway_error` (the payment
is marked failed and its voucher released; retry with a new key); 503 `payments_unavailable`.

### Webhook retry and reconciliation (PM-06, PM-04)

A signature-verified event is never lost:

- Its payment cannot be found yet (`unknown_order`, the callback can beat the stored order id) or processing throws: the event is
  stored in `payment_gateway_events` with `processing_status = retry`, `attempts`, `next_attempt_at` and a bounded `last_error`
  (exception class only) and acknowledged **200** (`outcome: unknown_order` / `queued_for_retry`). An early event is stored without
  its transaction id (it cannot occupy the idempotency key of a genuine callback); the key is taken when it is processed.
- `payments:process-gateway-events` (every minute) replays the stored body through the same code: same unique claim
  `UNIQUE(gateway, gateway_transaction_id, event_type)`, same payment row lock, so a payment is activated once however many
  retries or provider re-sends happen. Back-off 1, 2, 5, 10, 30, 60, 120, 240, 360 min; after `PAYMOB_RETRY_MAX_ATTEMPTS`
  (12, about 26 h) the event is `failed` and `payment.gateway_event_unresolved` is audited.
- `payments:reconcile` reports unresolved events, pending payments past expiry, late successes and stuck refunds (exit 1 when any).
- `processing_status`: `received | processed | retry | failed | ignored`.
- Flood control: a verified-but-rejected callback (`rejected_order/amount/currency/integration`) is stored once per
  (signed transaction id, outcome) and bad-signature callbacks once per (IP hash, minute); repeats and replays only increment
  `occurrences`. Rows are bounded; rejections still never take the transaction key.

### Refunds and voids (PM-09; owner approved)

Super admin only (policy `PaymentPolicy::refund`); every action is audited. Only PAID gateway payments (not zero-value, not
legacy manual, not pending): `422 payment_not_refundable`.

1. `POST /api/v1/admin/payments/{id}/refunds` `{kind: "refund"|"void", amount: "150.00" (required for refund, major units),
   reason (required, 3..1000), idempotency_key?: uuid}`. Under the payment row lock the service checks that
   SUM(requested + pending + succeeded) never exceeds `final_minor` (422 `refund_amount_exceeds_remaining`, with
   `remaining_minor`), blocks a second request while one is being sent (409 `refund_in_progress`) and replays a repeated
   `idempotency_key` (409 `idempotency_key_reused` if it differs). A row is created `requested`, then the provider is called
   outside the lock.
2. Provider accepted -> `pending`. Provider refused -> `failed`, no state change, `502 gateway_error`. Timeout / 5xx (outcome
   unknown) -> stays `pending` (`failure_reason: provider_unreachable`) and keeps its amount reserved, so it cannot be repeated
   blindly; `payments:reconcile` reports it. Gateway not configured -> `503 payments_unavailable`.
3. **Only a signature-verified child-transaction callback marks a refund `succeeded`**: `has_parent_transaction` and
   `is_refunded` (refund) or `is_voided` (void), same signed order id as the payment, `success`, amount equal to the open
   refund (matched by provider transaction id, else by order + kind + amount). The synchronous provider answer never confirms
   a refund, even when it claims `is_refunded`. On confirmation: `confirmed_at`, `payments.refunded_minor` and `refund_status`
   (`none | partial | full`) are updated. A mismatching amount is `rejected_amount` (422, key not burned), a parent id of another
   transaction `rejected_order`, a child callback with no matching open refund is `ignored` and audited
   `payment.refund_unmatched` (for example a refund made in the Paymob dashboard), a callback with `success=false` marks the
   refund `failed`.
4. A confirmed FULL refund cancels the subscription (`SubscriptionService::cancel`, reason `refunded`) or the service
   entitlement (`RelationshipService::revokeService`, reason `refunded`) created by that payment; a PARTIAL refund keeps
   access. A cancel failure is audited (`payment.refund_entitlement_cancel_failed`) and does not undo the confirmed refund.
5. Receipts stay immutable. Refunds are separate records: `refund_status`, `refunded_minor`, `refunded_display` and `refunds[]`
   on the payment resource, and `refund_status`, `refunded_minor`, `refunds[]` on the receipt resource (the owner sees
   `id, kind, status, amount_minor, amount_display, currency, requested_at, confirmed_at`; admins also `reason, requested_by,
   failure_reason, gateway_refund_transaction_id`).
6. `GET /api/v1/admin/payments/{id}/refunds` lists them. The admin web payment page has the form (reason required, confirm
   dialog) and the refund table.

Audit actions: `payment.refund_requested`, `payment.refund_provider_error`, `payment.refund_confirmed`,
`payment.refund_failed`, `payment.refund_unmatched`, `payment.refund_entitlement_cancel_failed`.

**UNVERIFIED against the Paymob sandbox** (no sandbox yet): refund `POST {base}/api/acceptance/void_refund/refund`
`{transaction_id, amount_cents}`, void `POST {base}/api/acceptance/void_refund/void` `{transaction_id}`, the authorization
header (`Authorization: Token <key>`; scheme and key configurable via `PAYMOB_REFUND_AUTH_SCHEME` / `PAYMOB_REFUND_AUTH_KEY`,
default the secret key; paths via `PAYMOB_REFUND_PATH` / `PAYMOB_VOID_PATH`), the response shape (`id`, `success`), whether the
refund callback carries the refund transaction id as `obj.id` and the parent as `obj.parent_transaction`, and whether a void is
still possible after settlement. Confirm all of them before enabling refunds in production.

7. Event keys: a refund / void child has its own states under one transaction id, so the idempotency key carries the state
   (`TRANSACTION:refunded_pending`, `TRANSACTION:refunded_success`, `TRANSACTION:voided_failed`, ...): the final callback is never
   dropped as a duplicate of the pending one. A child (`has_parent_transaction`) whose refunded/voided flags are false (a
   declined refund) is routed to the refund it matches (same order, amount, kind unknown) and marks it `failed`; a successful
   child without a refunded/voided flag never confirms anything. The amount fallback only claims a refund whose provider
   transaction id is still unknown; a refund that already has an id is only matched by that id.
8. Stuck refunds: `POST /api/v1/admin/payments/{id}/refunds/{refund}/resolve` `{reason}` (and the "Resolve as failed" button on
   the admin payment page) closes a refund that is `requested` / `pending` for longer than
   `PAYMOB_REFUND_RESOLVE_GRACE_MINUTES` (15) as `failed` (`failure_reason: resolved_by_admin`, audited `payment.refund_failed`
   with the resolution reason). Errors: 422 `refund_resolve_too_early`, 409 `refund_not_resolvable`. It never marks anything
   succeeded; if Paymob did execute the refund, its late callback finds no open refund and is flagged `payment.refund_unmatched`:
   check the Paymob dashboard before resolving.
   Resolve rules: a refund the provider ACCEPTED (provider id or success in its answer) is refused with 409
   `refund_not_resolvable` until `PAYMOB_REFUND_ACCEPTED_RESOLVE_GRACE_HOURS` (72) have passed, because freeing its amount could let
   a second refund return up to twice the payment; only `requested` / ambiguous (timeout) rows resolve after the short grace. A
   resolved refund stays reconcilable: its late success callback, matched by the EXACT provider transaction id only, marks it
   `succeeded` (`payment.refund_resolved_then_confirmed`), recomputes `refunded_minor` / `refund_status` and cancels access when full.
   If the total of succeeded refunds then exceeds `final_minor` it is audited `payment.refund_over_refunded` and listed by
   `payments:reconcile` (the column itself stays bounded to `final_minor` by its CHECK; the true sum is in `payment_refunds`).
   A declined child without reversal flags only fails a refund through an exact provider transaction id, never by amount.
9. A confirmed full refund revokes the entitlement even if the requesting admin was deactivated or de-identified since (the
   revoke is not re-authorized; if the requester row is gone, the oldest super admin or the payer is the system actor); a failure to cancel is audited `payment.refund_entitlement_cancel_failed`, never silent.

### Cancel an abandoned checkout (PM-08)

`POST /api/v1/payments/{id}/cancel` (verified, trainee or coach, own payment only: others 404). Only a PENDING gateway checkout:
status `canceled`, `failure_reason: canceled_by_user`, `checkout_url` null, voucher released, audited `payment.canceled`;
otherwise `409 payment_not_cancelable`. Response: the payment resource. A canceled payment no longer blocks account deletion.
If the user still pays in the already open hosted page the callback finds a closed payment: it is never delivered and is audited
`payment.gateway_late_success` (refund manually). The coach web subscription page has a "Cancel checkout" button.

Cancel does NOT cancel or void the Paymob intention (no intention cancel endpoint is relied upon; UNVERIFIED whether the current
Paymob API offers one). The hosted checkout therefore stays payable until Paymob's own expiry. If the customer pays after the
cancel, the signed callback finds a closed payment, nothing is delivered, `payment.gateway_late_success` is audited and
`payments:reconcile` lists it: refund it from the Paymob dashboard. See `docs/release/STAGING_RUNBOOK.md`.

### API contract additions (Flutter)

- New endpoint `POST /api/v1/payments/{id}/cancel` (above), throttled like checkout; not behind the activation gate.
- Payment resource (`GET /payments`, `/payments/{id}`) adds `refund_status` (`none|partial|full`), `refunded_minor`,
  `refunded_display`, and on `GET /payments/{id}` `refunds[]`. Receipt resource (`/receipts`, `/receipts/{id}`) adds
  `refund_status`, `refunded_minor`, and on the detail `refunds[]`. `total_minor` and `lines` never change.
- New error codes: `payment_not_cancelable` (409). Admin-only: `payment_not_refundable`, `refund_amount_exceeds_remaining`,
  `refund_amount_invalid`, `refund_in_progress`, `idempotency_key_reused`, `gateway_error`, `payments_unavailable`.
- The activation gate 403 message is now "Choose a plan to activate your account." (code `activation_required` unchanged).

### Operations notes (PM-10, PM-12)

`CACHE_STORE` must be shared (`database` or `redis`) and `TRUSTED_PROXIES` an explicit list, or per-IP limits and the voucher
distinct-account counter (atomic: `Cache::add` marker per address, account and hour plus `Cache::increment`) are wrong.
`LEGACY_MANUAL_PAYMENTS_ENABLED` and `LEGACY_CODE_ISSUANCE_ENABLED` must stay false. `app:production-check` fails on all of these.
`app:production-check` additionally fails when a configured gateway has no `PAYMOB_HMAC_SECRET`, or `PAYMOB_BASE_URL` /
the notification / redirection URLs (or the APP_URL they derive from) are not https, and warns that `payments:reconcile` must be
monitored once Paymob is live.
Migration convention for new constraints on existing tables: `docs/database/MIGRATION_CONVENTIONS.md` (NOT VALID, then VALIDATE).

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
