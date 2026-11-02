# Achievements (M11, PRODUCT_DECISIONS_R1 #17)

Rule-based only. No AI states. Definitions are code (`App\Enums\Enums\AchievementKey`), not admin-editable.

## 1. Achievements

| Key | Rule |
|---|---|
| `first_workout`, `workouts_10`, `workouts_50`, `workouts_100` | 1/10/50/100 completed workout sessions (`completed_at` set, not soft-deleted) |
| `streak_4_weeks` | 4 consecutive met weeks (section 3) |
| `first_pr`, `prs_10` | 1 / 10 qualifying PRs, counted as distinct exercises with a current `personal_records` row |

Cardio sessions and body measurements affect no rule, so they are not hooked.

## 2. Storage and awarding

- `user_achievements`: unique `(user_id, achievement_key)`, so each achievement is earned once per user. `earned_at` is the time of the source event (the completion time of the Nth session, the PR's `achieved_at`, the session that met the 4th week). `source_type`/`source_id` are soft references (no FK) to a workout session or PR; `meta` holds the streak `week_start`.
- `AchievementService::evaluate()` locks the trainee row, computes what the live data supports and inserts with insert-or-ignore; reruns and concurrent runs cannot duplicate (the unique index is the backstop). `pending()` is the same computation without writing.
- Hooks: `WorkoutSessionService` create, update and delete call `evaluateAfterCommit()` (`DB::afterCommit`). A failure is reported, never surfaced to the training write; the backfill repairs it.
- **No revocation.** Rows are history: soft-deleting or editing a source later never removes an award (#17 does not specify revocation). Only valid data can earn a new award.
- Subscription: evaluation runs regardless of subscription state. Reads are open to an expired trainee (#6) and carry no `subscription.active` middleware.

## 3. Weekly streak

- Weeks are ISO weeks (Monday to Sunday) of local dates in `trainee_profiles.timezone` (same default fallback as `ScheduleService`).
- A week is evaluable only if exactly one assignment overlaps it and that assignment covers all seven days. Its target is the number of days of its program (`workout_program_days`). Assignment status is not used for past weeks; dates are.
- A training day is a distinct local date (of `completed_at`) with a completed, non-deleted session on that assignment. Met means distinct days >= target.
- Ineligible week (no program, program change, any second overlapping assignment, zero-day program): breaks the run. Never skipped, never assumed met.
- A finished week below target breaks the run. The current, still running week that is not yet met is pending: it neither counts nor breaks.
- Rest days never break a streak: only the count of training days matters; a missed day breaks the streak only when the week ends under target.
- Awarded when the run first reaches 4. `current_weeks` and `best_weeks` are reported live.

## 4. API

- `GET /api/v1/trainee/achievements` (own data only).
- `GET /api/v1/coach/trainees/{trainee}/achievements` (`access-trainee` gate: active relationship and active trainee; 403 otherwise).
- The coach response is a restricted projection (`CoachAchievementResource`): `data.earned[]` with only `key`, `type`, `target`, `earned_at`. No source references, locked progress, streak or warrior state, because those derive from data beyond the coach's own programs. Warrior state is trainee-only.
- Trainee response `data`: `earned[]` (`key`, `type`, `target`, `earned_at`, `source_type`, `source_id`), `locked[]` (`key`, `type`, `target`, `progress{current,target}`), `streak{current_weeks,best_weeks,target_weeks}`, `warrior_state`.
- Locked progress reflects live data (soft-deleted sources excluded).

## 5. Warrior state (Spartan companion hint)

Derived only from stored data, deterministic for a given `now`. First match wins:

1. `milestone_earned`: an achievement with `earned_at` in the last 24 hours.
2. `personal_record`: a current PR with `achieved_at` in the last 24 hours.
3. `trained_today`: a completed session on today's local date.
4. `rest_day`: a `rest_day` schedule entry for today's local date and nothing trained.
5. `inactive`: last completed workout 3 or more local days ago.
6. `ready`: otherwise (including no workouts yet).

`signals` exposes the raw inputs (`trained_today`, `rest_day_today`, `pr_last_24h`, `milestones_last_24h`, `days_since_last_workout`, `inactive_after_days`). The thresholds (24 h, 3 days) are implementation choices, not part of #17.

## 6. Backfill

`php artisan achievements:backfill` is a dry run (prints counts, writes nothing). `--apply` awards; it is idempotent. Never run automatically.

## 7. Conservative readings and open questions

1. "Completed workouts" means workout sessions only; cardio does not count, and cardio-only days are not training days.
2. "PRs" means distinct exercises with a current PR (one set can create several record types; PR rows are rebuilt, so improvement history is not countable). Confirm whether 10 PRs should mean 10 record rows or 10 improvements.
3. Ineligible weeks break the streak (skipping them would be more lenient).
4. Any overlapping second assignment makes a week ineligible, even a private program beside a coach program. The first week of a new program (starting mid-week) is ineligible.
5. A training day is dated by `completed_at`, not `started_at`.
6. The coach view shows badge ownership and date only (see section 4). Confirm that is acceptable.
7. Awards are never revoked when the source is later deleted (revocation is unspecified).
8. Warrior-state thresholds (24 h, 3 days) need product confirmation.
9. Streak horizon: only the last 260 weeks (5 years) are evaluated, which bounds the work per request. Needs product confirmation. Assignment `starts_on` validation is unchanged.
10. An evaluation failure after commit is reported (exception only, no extra user context) and never fails the training write.
