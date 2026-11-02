# Subscription Rollout for Existing Accounts (M4)

Status: proposal. The M4/M5 migrations were applied to the local dev DB by the owner (2026-11-01); no subscription data has been created or changed by this rollout.

## Impact on existing accounts

The M4 migrations only create tables (`subscription_plans`, `subscriptions`; guarded `down()`). They do not modify existing rows. Snapshot immutability is enforced in the model only; a PostgreSQL trigger is proposed in `docs/database/SUBSCRIPTION_IMMUTABILITY_TRIGGER_PROPOSAL.md`, not written.

Behaviour changes for existing coaches and trainees once the code runs with `SUBSCRIPTIONS_ENFORCE=true` (the default) come from the absence of a `subscriptions` row:

| Who | Effect with enforcement on and no subscription |
|---|---|
| Trainee | Login, profile, history, measurements, PRs and schedule stay readable. **Blocked (403 `subscription_expired`):** logging sessions, cardio and measurements; own programs; schedule generate/cancel. |
| Trainee | **Coach assignments are hidden** unless they are trainee-owned or the trainee has already logged a session against them. Every pre-M4 assignment predates any subscription, so programs that were assigned but never started disappear from the trainee's view. |
| Coach | Reads stay allowed. **Blocked:** program create/update/delete, assignments, schedule generate/cancel, exercise requests (API and web). |
| Coach → their trainees | No effect. Trainee execution never depends on the coach's subscription (#7). |
| Multi-role (coach+trainee) | Ambiguous account type, never resolved to either one (SUBSCRIPTIONS.md, "Role resolution"): subscription endpoints return 409 `account_type_ambiguous`, protected routes return 403 with the same code, and grants, purchases and code redemption are refused. Resolve by removing the extra role. |
| Super admin | No effect. |

With `SUBSCRIPTIONS_ENFORCE=false`, `hasAccess()` is always true. Nothing is blocked or hidden, and behaviour is identical to pre-M4.

## Backward-compatible rollout (no entitlement invented)

1. **Deploy with enforcement off.** Set `SUBSCRIPTIONS_ENFORCE=false` and apply the additive migrations under gate 4 (backup first). Users see no change. Admins can create plans, sell subscriptions (M5), and grant subscriptions with a recorded reason.
2. **Measure.** Run `php artisan subscriptions:rollout-report` (add `--json` for machine output). It is strictly read-only (SELECTs only: no writes, no audit rows, no row locks) and prints counts only, never names or emails: accounts with and without current access per type (unambiguous coaches and trainees), ambiguous accounts (coach+trainee, or super_admin combined with coach or trainee), the current `SUBSCRIPTIONS_ENFORCE` value, the number of trainee-role accounts without access that would lose sight of coach assignments, and the number of such assignments. The hidden-assignment rule is `SubscriptionService::restrictToHistoricalAccess()`, the same query enforcement uses. Pure super admins are excluded from every count; super_admin+coach/trainee accounts are counted as ambiguous.
3. **Resolve.** Bring accounts into a covered state through the normal audited paths: payment approval, activation code, or admin grant with a reason. Fix ambiguous multi-role accounts by removing the extra role.
4. **Enable enforcement.** Set `SUBSCRIPTIONS_ENFORCE=true` once the report shows the intended state. Rollback is the same flag; it changes no data.

A warning is logged at boot if production runs with enforcement off.

## Decisions required from the owner (not implemented)

- **D-R1 Existing accounts:** Do current coaches and trainees receive an initial subscription (grandfathering)? If so, which plan, duration and price snapshot (for example a zero-price "legacy" plan), and is it granted in bulk or per account? Without a decision, accounts are covered only through the normal paid or admin-grant paths. No bulk grant command exists.
- **D-R2 Enforcement date:** When enforcement is switched on, and whether users are notified beforehand. #8 says "no grace period by default", so none is built in.
- **D-R3 Pre-M4 assignments:** Should coach assignments created before enforcement starts stay visible to a trainee without access, as a dated cut-off? The current rule follows #6 and hides them.
- **D-R4 Cancellation gap:** When an active subscription is canceled and a later one is already stacked, does the later one move forward, or do new purchases fill the gap? Currently dates are immutable: the gap remains (no access until the stacked one starts), and a new purchase stacks after the latest active or scheduled (non-canceled) subscription. This is locked by `SubscriptionStackingCancellationTest`; changing it is a product decision.
