# Paymob payment migration plan

Status: **APPROVED by the owner (2026-11-19); BACKEND IMPLEMENTED, migrations written but NOT yet applied** (pending security and database review, then backup + apply to the dev and test databases). Mobile (Flutter) payment screens are not done. The Paymob sandbox is UNVERIFIED (no credentials yet): the gateway is tested with a faked HTTP client and HMAC-signed fixtures. Contract and flow: `PAYMENTS.md`. Per `CLAUDE.md`, migrations are additive and payment changes require `security-reviewer`.

## 1. Existing payment architecture (verified by code inventory)

| Area | Today |
|---|---|
| Purchase | Trainee or coach submits a **manual** payment (`POST /api/v1/payments`, coach also via web `/coach/subscription/payments`): plan, optional discount id, method `vodafone_cash`/`bank_transfer`, reference, payer, reported amount, date, optional evidence. Status `submitted`. |
| Approval | Super admin approves (`admin/payments/{id}/approve`, exact amount) or rejects. Coach approval creates the subscription directly. **Trainee approval issues a single-use activation code**; the subscription starts when the trainee redeems it. |
| Activation gate | Trainees need `users.activated_at` (`activated` middleware, `activation_required`). Set by code redemption (`activation_source=code`), admin activation (`admin_grant`) or grandfathering. |
| Codes | `activation_codes` (+ items, batches, requests): admin-issued, batch, payment-issued; HMAC-hashed, single use, expiry, reveal/revoke/reissue. |
| Discounts | `discounts`: **id-based, no code string**, per trainee, fixed or percent (basis points), optional plan, single use, reserved by a submitted payment and consumed on approval. |
| Money | `int` minor units (piastres), currency EGP, `App\Support\Money`, `PriceCalculator::quote()`; DB CHECK `final_minor = price_minor - discount_minor`. |
| Receipts | `receipts` (`OMR-YYYY-NNNNNN`, one per payment), `receipt_lines` (price ≥ 0, discount < 0), voids. |
| Service purchases | Trainees buy coach services (relationship + service, per-coach price overrides) through the same payment/approval flow (`relationship_services.source=payment_approval|activation_code`). |
| Gateway | **None** (no Paymob, webhook or checkout code exists). |

## 2. Target architecture

```
Flutter checkout ──► POST /api/v1/checkout/quote      (plan [+ service/coach], voucher code) → price, %, discount, final
                 ──► POST /api/v1/checkout            (same inputs + idempotency key)
                        final = 0  → voucher redeemed, zero-value receipt, subscription/entitlement activated (no Paymob call)
                        final > 0  → internal payment (pending) + Paymob intention → {checkout_url, payment_id}
                 ──► opens checkout_url (Paymob Unified Checkout) in the system browser (url_launcher; no new dependency)
                 ──► polls GET /api/v1/payments/{id} until paid / failed / expired
Paymob ─────────► POST /api/v1/webhooks/paymob (HMAC-verified, idempotent) → payment paid → receipt → activation
```

Backend components (adapted to existing names, `app/Services/Payments/`):

| Component | Responsibility |
|---|---|
| `Contracts\PaymentGateway` | `createCheckout(PaymentAttempt): GatewayCheckout`, `verifyWebhook(array, string $hmac): GatewayEvent` |
| `Paymob\PaymobGateway` | Paymob Intention API (sandbox base URL from config), Unified Checkout URL, HMAC-SHA512 verification of the transaction callback; secrets only from config/env |
| `CheckoutService` | quote and checkout: authoritative plan/coach price (`PlanPriceResolver`), voucher validation, `PriceCalculator`, idempotency, zero-value path, internal payment creation |
| `PaymentWebhookService` | verify signature, match `special_reference` to the internal payment, validate amount/currency/success, idempotent state transition, record every event |
| `DiscountVoucherService` | admin CRUD, eligibility (active, dates, assignee, remaining redemptions), atomic redemption under row lock |
| `SubscriptionService` / `ActivationService` (existing) | activate subscription / service entitlement and set `activated_at` (`activation_source=payment`) after verified payment or zero-value checkout |
| `ReceiptService` (existing) | receipt with price line, voucher line (negative, with code and %), method `card`/`wallet`/`fully_discounted`, gateway reference |

## 3. Replace vs preserve

| Replace (stop using for new purchases) | Preserve |
|---|---|
| Manual payment submission UI (Flutter payments form, coach web form) and `POST /payments` for new manual submissions | All existing payments, receipts, voids, subscriptions, entitlements, codes, discounts, audit logs (read-only history) |
| Payment-issued activation codes and trainee code redemption as the activation path | `GET /payments`, `/payments/{id}`, `/receipts` (history), admin payment/receipt views (history, voids) |
| Admin approve/reject as the normal activation mechanism (kept only to close already-submitted legacy payments) | `admin_grant` subscriptions and admin activation (super admin override, audited) |
| Id-based `discounts` for new purchases (replaced by code vouchers) | Activation gate concept (now satisfied by verified payment / zero-value voucher / admin grant) |
| Activation batches/requests UI and endpoints for new issuance | Workouts, programs, progress, coach relationships, dashboards (untouched) |

Old endpoints become read-only or return `410 gone` with a stable error code after a deprecation step; nothing is dropped from the database.

## 4. Proposed database changes (all additive; nothing dropped or rewritten)

1. **`discount_vouchers`**: id, `code` (citext or normalized upper `varchar(32)` + UNIQUE on normalized), `percent_bp int` CHECK 1500..10000, `trainee_id` nullable FK users (restrict), `plan_id` nullable FK, `max_redemptions int` default 1 CHECK ≥1, `redeemed_count int` default 0 CHECK 0..max, `valid_from`/`valid_until` nullable CHECK until > from, `is_active bool`, created_by/updated_by FK users, timestamps, `deactivated_at/by/reason`.
2. **`discount_voucher_redemptions`**: id, voucher_id FK, user_id FK, payment_id FK nullable UNIQUE, status `reserved|redeemed|released`, timestamps; partial UNIQUE(voucher_id, user_id) where status in (reserved, redeemed) for single-use-per-user; concurrency via `SELECT ... FOR UPDATE` on the voucher row + CHECK on counts.
3. **`payments` (add columns)**: `gateway varchar(20)` null (`paymob`), `gateway_order_id`, `gateway_intention_id`, `gateway_transaction_id` (partial UNIQUE when not null), `checkout_expires_at`, `idempotency_key uuid` (UNIQUE per user), `voucher_id` FK null, `voucher_code` snapshot, `voucher_percent_bp` snapshot, `paid_at`, `failure_reason`; new enum values: status `pending|paid|failed|expired|canceled|fully_discounted` (existing `submitted|approved|rejected` kept for history), method `card|wallet|fully_discounted` (existing kept). Existing CHECK `final_minor = price_minor - discount_minor` stays; the manual-only columns become nullable for gateway rows (CHECK by `gateway`).
4. **`payment_gateway_events`**: id, gateway, event type, gateway transaction id, payment_id FK null, `hmac_valid bool`, outcome (`applied|duplicate|rejected_signature|rejected_amount|rejected_currency|unknown_order|ignored`), payload JSON (card PAN masked by Paymob; no secrets stored), received_at; UNIQUE(gateway, gateway transaction id, event type) for idempotency.
5. **Enum additions**: `ActivationSource::PAYMENT`, `SubscriptionSource::GATEWAY_PAYMENT` and `ZERO_VALUE_VOUCHER`, `EntitlementSource` likewise, `ReceiptLineKind` unchanged (discount line carries voucher code/% in its description).
6. **`receipts`**: add `payment_method`, `gateway_reference`, `paid_at` snapshot columns (nullable for legacy).

A `database-specialist` review and `security-reviewer` review will be run on the final migration files before they are applied (dev database `one_more_rep` only after a `dev:backup-database`; the integration suite on `one_more_rep_test`).

## 5. API changes

- New: `POST /checkout/quote`, `POST /checkout` (throttled, idempotent), `POST /webhooks/paymob` (no auth, HMAC only, no CSRF, rate-limited), `GET /payments/{id}` gains gateway status.
- Admin: `admin/discount-vouchers` CRUD (index, store, update, activate, deactivate, redemptions) + Blade pages using existing components.
- Deprecated: manual `POST /payments`, `POST /activation-codes/redeem`, activation requests, code batches (read-only history, issuance disabled).

## 6. Flutter changes (payment screens only)

Plan selection → price → voucher field (apply, shows %, discount, final) → method (card / wallet when enabled) → "Pay" opens the Paymob checkout URL externally → returning to the app polls the backend → result screen (success, failed, canceled, pending, expired, retry with the same idempotency key). 100 % voucher: payment method hidden, "Activate subscription" calls checkout, success only after the backend response. The activation screen after registration switches from "enter code" to this checkout. Strings in EN/AR, existing tokens and components.

## 7. Paymob integration (sandbox first)

Paymob Intention API + Unified Checkout and the transaction-processed callback HMAC (SHA-512 over the documented ordered field list) will be implemented exactly from https://developers.paymob.com/ and verified against the sandbox. Required owner-provided sandbox values (set in `backend/.env` by the owner; never committed, never read or printed by QA): secret key, public key, HMAC secret, card integration id, wallet integration id (if enabled), and a publicly reachable https callback URL.

## 8. Risks

| Risk | Mitigation |
|---|---|
| Forged success / replay | HMAC verification, amount + currency + order match, idempotent event table, activation only in the webhook service |
| Double charge / double activation | idempotency key per checkout, UNIQUE gateway transaction id, row locks, UNIQUE payment_id on subscriptions/receipts (existing) |
| Voucher race | voucher row lock + redemption UNIQUE + count CHECK |
| Webhook unreachable locally | sandbox requires a public https callback (tunnel or staging); until then webhook logic is tested with signed fixtures |
| Legacy pending manual payments | admin can still approve/reject them; no new manual submissions |
| Existing unredeemed codes | owner decision (honour until expiry vs revoke) |

## 9. Test plan

Unit: price/discount math (15/20/50/100 %, rounding, int only), HMAC verification (valid, tampered, missing). Feature: quote/checkout authorization, voucher rules (inactive, expired, other trainee, exhausted, concurrent), zero-value path never calls the gateway (fake gateway asserts no call), webhook success/failure/duplicate/bad signature/wrong amount/currency/unknown order, activation only after webhook, invoice lines. PostgreSQL integration: new constraints. Flutter: checkout widget tests (voucher states, zero-value, polling, errors), RTL. Sandbox: real Paymob test cards/wallet (owner credentials). Full regression + release APK (blocked on signing/staging).

## 10. Owner decisions (2026-11-19) and implementation spec

Decisions: schema in §4 **approved** (write, review, back up the dev DB, apply to local dev and test DBs only); scope **all three** purchase types (trainee platform plans, trainee coach-service purchases, coach subscriptions); legacy **honoured until done** (existing unredeemed codes still redeemable until expiry, pending manual payments still approvable/rejectable by admin, no new codes or manual submissions); **no Paymob sandbox yet** (fake HTTP gateway + HMAC-signed webhook fixtures; real sandbox scenarios reported UNVERIFIED).

Paymob protocol (from developers.paymob.com, 2026-11-19; items marked * must be confirmed against the sandbox):
- Create intention: `POST {PAYMOB_BASE_URL}/v1/intention/`, header `Authorization: Token {secret_key}`, JSON `amount` (int cents, must equal the sum of `items[].amount`), `currency` ("EGP"), `payment_methods` (int integration ids), `items[{name, amount, quantity}]`, `billing_data` (with `phone_number`, `email`, `first_name`, `last_name`), `special_reference` (our unique payment reference, echoed as `merchant_order_id`), `notification_url`, `redirection_url`, `expiration` (seconds). Response 201: `id`, `intention_order_id`, `client_secret`.
- Checkout URL*: `{PAYMOB_BASE_URL}/unifiedcheckout/?publicKey={public_key}&clientSecret={client_secret}`.
- Transaction processed callback: POST JSON `{type: "TRANSACTION", obj: {...}}` to `notification_url`, HMAC in query `hmac`*. HMAC-SHA512 (key: HMAC secret) over the concatenation, no separators, booleans as `true`/`false`, of: `obj.amount_cents, obj.created_at, obj.currency, obj.error_occured, obj.has_parent_transaction, obj.id, obj.integration_id, obj.is_3d_secure, obj.is_auth, obj.is_capture, obj.is_refunded, obj.is_standalone_payment, obj.is_voided, obj.order.id, obj.owner, obj.pending, obj.source_data.pan, obj.source_data.sub_type, obj.source_data.type, obj.success`. Compare with `hash_equals`.
- Vouchers: percent 15 %..100 % (basis points 1500..10000), redeemable by trainees only (assigned trainee or any trainee when unassigned); coaches pay full price.
