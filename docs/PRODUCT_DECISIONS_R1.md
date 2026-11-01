# Release 1.0 — Product Decisions Required

These milestones cannot start schema work until the owner answers (playbook §2: "request a decision before implementation").
Each item has a **recommended default**. Reply "accept defaults" or override per item.

## M3 — Training Model V2
1. **Missed workout:** A `Scheduled` entry becomes `Missed` when no session is completed by the end of its date. *Default:* end of the date in the **trainee's profile timezone** (IANA, e.g. `Africa/Cairo`), evaluated by an hourly scheduler. `Rest Day` and `Canceled` never become `Missed`.
2. **Independent trainees:** Trainees without a coach may create their own programs and log sessions. *Default:* yes. Trainee-owned programs are private and visible only to the trainee. They are not visible to a future coach unless shared later (post-R1).
3. **Exercise metric types:** *Default:* `weight_reps`, `bodyweight_reps`, `duration`, `distance_duration` (cardio). One metric type per exercise.
4. **Cardio in programs:** *Default:* cardio stays in the separate `cardio_sessions` log. A program day may include a cardio item with target duration/distance.
5. **Personal records:** *Default:* per exercise, track max weight (any reps), estimated 1RM (Epley), and max reps at bodyweight. PRs are computed only from completed sessions.

## M4 — Subscriptions
6. **Trainee free/read-only boundary after expiry:** *Default:* the trainee can log in and view their history, measurements and profile. Logging new sessions/cardio/measurements and viewing new coach programs are blocked (HTTP 402/403 with code `subscription_expired`).
7. **Coach expiry:** As specified. Management is blocked, and trainees continue executing existing programs.
8. **Plans:** *Default:* durations of 1, 3, 6 and 12 months. One currency per plan, with a price snapshot on each subscription. Is there a grace period? *Default:* none.

## M5 — Codes, discounts, payments, receipts
9. **Currency:** *Default:* EGP, 2 decimals, banker's-rounding-free (half-up).
10. **Payment methods / evidence:** *Default:* Vodafone Cash and bank transfer. Required fields: payer phone or account, transaction reference, amount and date; screenshot upload is optional.
11. **Receipt numbering:** *Default:* `OMR-YYYY-000001`, sequential per year, issued on admin approval.
12. **Discount stacking:** *Default:* at most one active discount per purchase. The discount is a fixed amount or a percentage, the final amount is never below 0, and discounts are not combinable with a code.
13. **Activation code ↔ payment:** *Default:* a code is issued after payment approval for a specific plan and trainee. It is single-use and expires 30 days after issue if unredeemed.
14. **Refunds/corrections:** *Default:* no refunds in-app. An admin can void a receipt with a reason; the original is kept and a voiding record is added.

## M7 — Nutrition
15. **Structure:** *Default:* Plan → Days (or "every day") → Meals → Items. Each item has a food name, quantity and unit, plus kcal, protein, carbs and fat per item. There is no food database in R1; items are entered free-form.
16. **Who edits:** *Default:* a coach edits plans they created for their active trainees, and a trainee edits only their own trainee-created plans. Source is one of `coach`, `trainee`, `ai`; `ai` is reserved and cannot be created.

## M11 — Achievements
17. **Rules:** *Default set:* first workout; 10/50/100 completed workouts; 4-week streak (the weekly target is met, and rest days don't break it); first PR; 10 PRs. Each achievement is earned once per user.

## Other open items (from EXECUTION_STATE)
18. Trainee delete endpoints for sessions/cardio/measurements. *Default:* replace hard delete with soft delete (history kept, hidden from the trainee).
19. Legacy coach-private exercises. *Default:* keep them visible read-only to their creator.
