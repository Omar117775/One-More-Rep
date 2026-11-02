# One More Rep - Payments, Discounts, Receipts and Activation Codes (M5)

Source decisions: `docs/PRODUCT_DECISIONS_R1.md` #9-#14 and interpretations I-1...I-7. There is no payment gateway. Payment is manual (Vodafone Cash or bank transfer) and is only real once a super admin approves it. A WhatsApp message or a client-side success screen is never proof of payment.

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
