# Data retention and account deletion: owner decisions

> **STATUS: OWNER DECISIONS REQUIRED.**
> The account-deletion feature implements a conservative technical default, described below. Every retention **period** and the rules marked **DECISION** are business or legal choices that Claude did not invent. Until the owner decides, the defaults stay in force: financial and audit records are retained with no automatic expiry, and personal fitness data is deleted immediately.

## What deletion does today (technical default, implemented 2026-11-14)
| Data | On deletion | Why |
|---|---|---|
| Name, email, password, remember token, email verification | **Replaced or cleared.** The email becomes a non-routable `deleted-…@deleted.invalid` placeholder, so the original address can register again | Identity removal |
| API tokens, browser sessions, password-reset tokens | **Deleted** | Immediate sign-out everywhere |
| Profile (date of birth, sex, height, goals, timezone) | **Deleted or cleared** | Personal and health data |
| Workouts, sets, cardio, body measurements, personal records, schedule, achievements | **Deleted** | Health and fitness data |
| Set revision journal (`workout_set_revisions`) and the sessions it references | **Retained** (sessions are kept as scrubbed stubs: notes, program name and client id cleared, sets deleted). The journal is append-only on PostgreSQL, so deleting it needs a trigger change (**DECISION D-R10**) | Immutable correction journal |
| Food log, own nutrition plans, own workout programs, custom exercises | **Deleted** | Personal data |
| AI conversations, messages, plan requests and adoptions | **Deleted** | Personal data (gap item L8) |
| Payments, receipts, receipt lines and voids, subscriptions, service entitlements, activation codes and requests | **Retained**, linked only to the de-identified account | Accounting, tax and fraud prevention |
| Payment evidence images | **Retained** | Dispute evidence (**DECISION D-R3**) |
| Audit log entries | **Retained**; a new `account.deleted` entry is added without the email | Security and accountability |
| Ended coach–trainee relationships (history) | **Retained**, linked to the de-identified account | Coach history integrity |

The exact deletion set is defined in code by `AccountDeletionService` and covered by its tests. If code and table disagree, the code and its tests are authoritative; update this table.

## Decisions required
| ID | Decision | Current default | Notes |
|---|---|---|---|
| D-R1 | Retention period for payments, receipts and subscriptions after deletion | Kept indefinitely | Tax and accounting law of the operating country; then a purge job can be added |
| D-R2 | Retention period for audit logs | Kept indefinitely | Typically 1–7 years |
| D-R3 | Payment evidence images: keep for the financial period, or delete at account deletion | Kept | They contain personal financial information |
| D-R4 | **Accounts with an active coach relationship.** The authoritative rule says only the Super Admin ends relationships, so self-deletion is **blocked** (409 `account_deletion_blocked_relationship`) and the user must contact support | Blocked | Play requires a working in-app deletion path. Alternative: let deletion end the relationship automatically with a system audit entry. That changes the rule, so it is the owner's decision |
| D-R5 | **Accounts with a submitted payment awaiting review, or an open online checkout (`pending`).** Self-deletion is blocked until an admin approves or rejects the payment, or the checkout is paid or expires (30 minutes) | Blocked | Avoids delivering payments to deleted users. Any stray reserved voucher slot is released at deletion |
| D-R6 | Remaining subscription time on deletion is forfeited; refund wording | Forfeited, no refund logic | Payment phase |
| D-R7 | Grace period (undo window) before deletion | None (immediate) | A grace period requires a scheduled purge |
| D-R8 | Minimum user age | Profile refuses dates of birth less than 13 years ago | Legal (for example GDPR-K, COPPA) |
| D-R10 | Allow erasure of `workout_set_revisions` (and so of the sessions they pin) at account deletion. Needs a migration that relaxes the immutability trigger for the erasure path | Revisions retained, linked to the de-identified account | The journal holds set metrics and an optional free-text reason |
| D-R11 | PII inside retained financial records: legal basis and retention. Receipt snapshots keep the customer name and email, payments keep the payer identifier and the evidence file, set revisions keep an optional reason text | Kept unchanged, indefinitely | Decide the legal basis, a retention period, and whether a purge or redaction job is acceptable (receipts are append-only, so redaction needs a migration) |
| D-R9 | Security logs (IP addresses in server logs) | Server log rotation (14 days in `.env.production.example`) | — |

## Technical notes on account deletion
- **Sessions.** Browser sessions are revoked at deletion only with `SESSION_DRIVER=database`. Production must use the database session driver. With another driver the `active` middleware still blocks the deleted (inactive) account on its next request, and API tokens are always deleted.
- **Disabled accounts.** A disabled account cannot self-delete on the public web page or in the app (it fails authentication). Disabled accounts must request deletion via support or through the Super Admin delete action.
- **Retained PII inside financial and journal records (D-R11).** `receipts.customer_name` and `receipts.customer_email`, `payments.payer_identifier`, payment evidence files (`payments.evidence_path`) and `workout_set_revisions.reason` are knowingly kept as they were. Everything else linked to the account is de-identified. A test lists exactly these columns.
- **Online payments (Paymob).** `payments` (gateway ids, reference, voucher snapshot), `receipts` (payment method, gateway reference) and `discount_voucher_redemptions` are retained like other financial records, linked only to the de-identified account. `payments.checkout_url` (it carries the hosted-checkout client secret) is set to NULL as soon as a payment leaves `pending`. Callback bodies in `payment_gateway_events` are stored through a whitelist (ids, flags, amounts, the card number as masked by Paymob): no billing name, email or phone is kept, and events with a bad signature keep only the key names, the body size and a keyed hash of the IP address.
- **Audit entry.** `account.deleted` records origin, actor id, reason (admin only) and the ids of any pending relationships cancelled by the deletion.
