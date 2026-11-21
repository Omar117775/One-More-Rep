# Coach web dashboard (M6)

Blade dashboard at `/coach/*` (routes `routes/web.php`, controllers `app/Http/Controllers/Web/Coach`, views `resources/views/coach`). It is a thin layer over the same services as the REST API; no business rule lives in the controllers or views.

## Access rules
- Middleware: `auth`, `web.verified`, `active`, `role:coach`. Trainees and admins get 403, guests redirect to login.
- Reads are always allowed to a coach (including an expired one). Every write route carries `subscription.active:coach` (the same middleware as the API); a blocked write redirects to the dashboard with the flash `Your subscription has expired...`. The layout banner and disabled buttons are only a UI hint (`coachCanManage`, view composer in `AppServiceProvider`); the server decides.
- Tenant isolation: `App\Services\Coaching\CoachTraineeAccess` resolves a trainee only through an active relationship plus the `access-trainee` gate, and assignments/schedule entries only when the program is coach-owned (`ownedByCoach`). Anything else is 404, never 403.
- All forms are `@csrf` forms in the `web` group (CSRF-protected); writes use POST/PUT/DELETE.

## Features
| Area | Routes | Service reused |
|---|---|---|
| Program builder (create / edit / deactivate / delete) | `programs`, `programs/create`, `programs/{id}`, `programs/{id}/edit`, `PUT/DELETE programs/{id}`, `programs/{id}/toggle-active` | `WorkoutProgramService` (`create`, `update`, `delete`), API FormRequests `StoreWorkoutProgramRequest` / `UpdateWorkoutProgramRequest` |
| Assign / end assignment | `programs/{id}/assignments`, `assignments/{id}/end` | `WorkoutProgramService::assign` / `end`, `StoreWorkoutAssignmentRequest` |
| Trainee schedule (agenda, generate, cancel) | `trainees/{trainee}?from&to`, `trainees/{trainee}/schedule/generate`, `.../schedule/{entry}/cancel` | `ScheduleService::range` / `generate` / `cancel`; web requests extend `ScheduleRangeRequest` / `GenerateScheduleRequest` (92-day limits) |
| Adherence | trainee page card | `ScheduleService::adherenceSummary` |
| PRs and recent sessions | trainee page | same coach-scoped queries as the API (`ownedByCoach`) |

Builder notes: the catalog (visible to the coach via `ExerciseService::visibleTo`) is embedded in the page with its `exercise_categories` slugs for category filtering and text search. Targets shown per row follow the exercise `metric_type`; hidden targets are disabled so they are not submitted, and the service re-validates them. `day_number` is the ISO weekday (1 = Monday ... 7 = Sunday). A program with assignment history cannot have its days replaced (service rule): the edit form then only exposes name / description / status, and an attempt to submit days shows the service message. Delete of a program with history is rejected with the service message (mark it inactive instead).

## Adherence definition
Window: the last 4 weeks (28 days) ending today in the trainee timezone, schedule entries on this coach's own programs only. `completed`, `missed` and `scheduled` are counted; rest days and canceled entries are ignored. `percent = completed / (completed + missed)` rounded; `null` (shown N/A) when nothing is resolved yet. Entries still `scheduled` in the window (today, or awaiting the missed sweep) are shown separately and do not lower the percentage.

## Timestamps: UTC (coach and super admin dashboards)

Until a timezone decision is approved, every date and time shown in the Blade web dashboards (coach and super admin: sessions, payments, receipts, audit log, subscriptions) is rendered in `config('app.timezone')`, which is **UTC**, without a zone label. The viewer's profile timezone is not applied. Example (QA 2026-11-17): a session completed at `2026-11-17T23:56:49Z` is shown as "Tue, Nov 17, 2026 11:56 PM" to a coach whose profile timezone is Africa/Cairo (local 01:56 on Nov 18).

- Stored instants are correct UTC; the mobile API returns ISO-8601 with an explicit offset (`API_CONVENTIONS.md`), and the app renders them in the device timezone.
- Support and operators must read dashboard times as UTC.
- Exception: adherence windows and "today" calculations use the trainee timezone (see "Adherence definition"), and receipt numbering uses `BUSINESS_TIMEZONE` (`PAYMENTS.md`).
- Changing dashboard rendering (viewer timezone or an explicit "UTC" label) needs owner approval; tracked as QA-1117-03 in `docs/qa/RELEASE_QA_PLAN.md`.

## Not in scope / blocked
Nutrition management (M6 second half) is blocked on M7 and the open nutrition entitlement product conflict (see `docs/EXECUTION_STATE.md`).
