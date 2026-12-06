# Proposal: asynchronous, queue-based AI plan generation (CPU-constrained hosts)

**Status:** IMPLEMENTED (single-phase generation: one structured model call per plan, run by a queue worker with a long per-call timeout). Two-phase generation (skeleton + one call per day, section 2.3) remains a later optimization. Migration `2026_11_20_100001_create_ai_plan_requests_table` is additive and owner-approved.

**Deviations from the design below (as built):** `request_payload` is split into `content` (text) and `context` (json, sanitized by `ClientContext::sanitize`); no `OllamaSlot` semaphore, no streaming, no `WithoutOverlapping`/`ShouldBeUnique` (the one-open-request-per-user partial unique index and status guards cover duplicates; one worker per Ollama host); no progress field; `poll_after_seconds` is a fixed 3 while open. The synchronous plan path (`POST /ai/conversations/{id}/messages` with a plan intent) is unchanged and still works.

## Live verification (2026-11-12)
`OLLAMA_LIVE_TESTS=1 vendor/bin/phpunit -c phpunit.integration.xml tests/Live/AiPlanJobLiveTest.php` on the QA laptop (i5-8250U, CPU only, `qwen2.5:3b`, guarded PostgreSQL test DB): **PASS**. The job ended `succeeded` on attempt 1 in **246.3 s** with 2,236 tokens. It produced a validated `workout_plan` message, "Full Body Workout", 3 days × 5 exercises. The same request could never finish inside the synchronous 90 s HTTP turn. One run is a sample, not a throughput guarantee; larger plans or a cold model can approach the 540 s per-call cap.

**Not yet applied to the dev database:** the migration `2026_11_20_100001`. The session permission policy blocked database commands. Until the owner runs `php artisan migrate` (after `php artisan migrate:status` shows only this file pending) and starts the worker, the updated app's plan requests return a server error on the dev backend. Chat is unaffected.

## 0. Implemented contract

All endpoints are under `/api/v1/ai`, trainee only (`auth:sanctum`, `active`, `verified`, `role:trainee`, `activated`; coach/admin get 403, no token 401). `POST` needs an active trainee subscription (like the message endpoint); `GET` and cancel do not. Errors use the standard body `{"message": "...", "code": "...", ...extra}` (validation: `{"message","code":"validation_failed","errors":{...}}`).

### POST /plan-requests
Request: `{"conversation_id": 12, "intent": "workout_plan|nutrition_plan", "content": "Build me a 3 day plan", "context": {"goal": "build_muscle", "days_per_week": 3}}`. `content` and `context` follow the message endpoint rules; `intent` is required and cannot be `chat`.

202:
```json
{"data": {"id": "9d2f...-uuid", "conversation_id": 12, "intent": "workout_plan", "status": "queued", "error_code": null,
  "attempts": 0, "created_at": "2026-11-20T10:00:00Z", "started_at": null, "finished_at": null,
  "poll_after_seconds": 3, "result_message": null}}
```
| Status | `code` | When |
|---|---|---|
| 401 / 403 | `unauthenticated` / `forbidden` | no token / not a trainee |
| 403 | `subscription_expired` | no active trainee subscription (same gate as the message endpoint, when enforced) |
| 404 | `not_found` | conversation missing or not the caller's |
| 409 | `ai_plan_request_open` (+ `open_request_id`) | a request is queued or running, OR was canceled while its worker is still inside the model call (slot-holding, see Cancel) |
| 422 | `validation_failed` | invalid body |
| 429 | `ai_plan_daily_limit` | `AI_PLAN_DAILY_LIMIT` (separate, lower plan-only cap) requests (all statuses) already created today (UTC) |
| 429 | `ai_quota_exhausted` | global daily token budget spent |
| 429 | `too_many_requests` | route throttle: 5 per minute per user, plus the SAME per-user per-day (`AI_LIMIT_PER_DAY`) and global per-minute / per-day counters as the message endpoint (shared keys, so plan requests count toward them) |
| 503 | `ai_unavailable` | provider is the NullProvider (AI disabled), or the job could not be queued |

409 body: `{"message": "...", "code": "ai_plan_request_open", "open_request_id": "<uuid>"}`.

### GET /plan-requests/{id}
200 with the same resource. `status` is `queued|running|succeeded|failed|canceled`; `poll_after_seconds` is 3 while queued/running, else null. When `succeeded`, `result_message` is the conversation message resource (same shape as `POST /ai/conversations/{id}/messages` `data`): `kind` is `workout_plan` or `nutrition_plan` with `structured`, or `refusal` (see below). 404 `not_found` for another user's id or a non-uuid.

### POST /plan-requests/{id}/cancel
queued/running becomes `canceled` (`error_code: "canceled"`, `finished_at` set), 200 with the resource. Already canceled: 200 unchanged (idempotent). succeeded/failed: 409 `ai_plan_request_finished`. 404 for other users. A worker that is mid-call finishes the call but the result is discarded and never attached. **Slot-holding:** a running request that is canceled keeps the user's single slot until the worker exits (the job sets a cache marker `ai:plan-running:<id>` for its run, TTL = job timeout; the POST 409 check looks for a canceled row with `started_at` within the job timeout and a live marker). A canceled queued request frees the slot immediately. The job also re-checks the status between the guard call and the plan call and stops without calling the plan model if canceled. The marker is written BEFORE the row becomes `running` and removed when the worker exits; its TTL and the slot window are `timeout x 2 + 30` s (two attempts plus backoff; `started_at` keeps the attempt-1 value). The marker needs a cache store shared by the API and the worker (database/redis/file on one host, not `array`); `php artisan app:production-check` warns when the cache store is `array` or `null`.

**Rejected POSTs still count.** The route throttle runs before the controller, so POSTs rejected with 409 (`ai_plan_request_open`) or 429 (`ai_plan_daily_limit`, `ai_quota_exhausted`) still consume the shared per-user per-day and global per-minute / per-day limiter counters (same keys as the message endpoint). Clients should poll the open request instead of re-posting.

### Failure codes (`error_code` when `status` is `failed`)
`ai_timeout` (provider timeout, deadline exceeded, worker killed, or swept as stale), `ai_invalid_output` (model output failed validation; nothing saved), `ai_unavailable` (provider down/HTTP error; retried once after 30 s first), `ai_budget_exhausted` (daily token budget), `subscription_inactive` (the trainee subscription lapsed while queued; no model call), `ai_unavailable` also covers an account that became inactive, unverified or not activated while queued (no model call), `ai_conversation_full`, `ai_conversation_unavailable` (deleted), `ai_internal_error`. No plan is ever fabricated.

### Refusals
If the domain guard or the output safety guard refuses, the refusal text is saved as a normal assistant message (`kind: "refusal"`, same as the sync path) and the request is `succeeded` with that message as `result_message`. Clients must branch on `result_message.kind`.

### Adoption
Unchanged: the preview is adopted through the existing `POST /ai/messages/{id}/adopt-workout|adopt-nutrition` endpoints with `result_message.id`.

### Operations
- **Worker timeout needs Linux.** The job sets `failOnTimeout = true`, so a worker timeout calls `failed()` (`ai_timeout`) instead of re-running attempt 2. Laravel enforces the worker timeout with `pcntl`, which is Linux only: production workers MUST run on Linux. On Windows (dev) only the per-call HTTP timeouts (`AI_PLAN_CALL_TIMEOUT`) and the job deadline bound the job.
- Worker: `php artisan queue:work database-ai --queue=ai --timeout=600 --tries=2 --sleep=2` (one per Ollama host, under Supervisor/systemd). The `database-ai` connection has `retry_after` 660 (`DB_AI_QUEUE_RETRY_AFTER`) which must exceed the job timeout (`AI_PLAN_JOB_TIMEOUT`, 600); a test enforces this. `AI_PLAN_CALL_TIMEOUT` (540) caps one model call.
- Sweep: `php artisan ai:sweep-plan-requests` (scheduled every 5 minutes) fails running rows whose `COALESCE(started_at, created_at)` is older than retry_after x 2, and queued rows older than retry_after x 3 (backlog allowance), as `ai_timeout`.
- **No-worker hosts (Vercel test environment): `AI_PLAN_QUEUE_CONNECTION=sync`, `AI_PLAN_JOB_TIMEOUT=90`.** The job runs inside the `POST` request (one attempt, no retry, never re-queued) and the response (HTTP 200) already carries `succeeded` with the result message, or `failed` with the real `error_code`. The model deadline is `max(30, timeout - 30)` (60 s), enforced on every provider HTTP call (plan calls pass `long_timeout` with the remaining deadline; the fallback provider's second call is bounded by the same deadline). If dispatch throws after the job finished the row, the stored row is returned unchanged. Defaults stay `database-ai` / 600 for hosts with a worker (POST then answers 202 `queued`).
- **Stale requests never hang.** `ai.plan_jobs.stale_after` (`AI_PLAN_STALE_AFTER`, default 0 = `slotWindowSeconds() + 60`, i.e. 270 s at timeout 90). A queued request older than it (from `created_at`) or a running one (from `started_at`) is failed as `ai_timeout` with `finished_at` by a single conditional `UPDATE ... WHERE status IN (queued, running)`, scoped to the owner, on `GET /plan-requests/{id}` and in `POST` before the open-slot check. Only ids/counts and the code are logged.
- Cleanup command: `php artisan ai:plan-requests:expire-stale` (dry run: counts by status) and `--apply --operator="<name>"` (fails the stale rows, writes an `ai_plan_request.expired_stale` audit row). Complements `ai:sweep-plan-requests` (scheduled, retry_after based) on hosts without a scheduler.
- Config: `config/ai.php` `plan_jobs`, `config/queue.php` `database-ai`, keys in `.env.example`.

## 1. Problem (measured)
- **Current flow.** Workout and nutrition plans are generated **inside the HTTP request**: `POST /ai/conversations/{id}/messages` with `intent=workout_plan|nutrition_plan` calls `SpartanAssistant::workoutPlan()` / `nutritionPlan()`. Those call `provider->structured()` under a turn deadline of 40 s by default, while the app waits up to 90 s.
- **Measured throughput.** On the QA laptop (i5-8250U, no GPU) `qwen2.5:3b` produces **7.3 tokens/s**. A schema-valid 3-day plan plus a long system prompt therefore needs well over 90 s. Four attempts with every timeout raised to the maximum (88 s) all failed (`AI_INTEGRATION_REPORT.md`).
- **Why longer timeouts are not the fix.** Raising timeouts only moves the failure:
  1. PHP-FPM workers stay blocked for minutes, starving other requests.
  2. Mobile networks and proxies drop long idle requests.
  3. The user cannot leave the screen.
  4. A retry repeats the whole cost.

## 2. Design

### 2.1 Flow
```
App ──POST /ai/plan-requests──▶ API: validate, authorize, rate-limit, create ai_plan_requests row (queued)
   ◀─ 202 {id, status: queued, poll_after: 3}
                                 └─ dispatch GenerateAiPlan(id) on queue "ai" (dedicated connection)
Worker (1 per Ollama host) ── OllamaSlot semaphore ── Ollama (stream=true, keep-alive) ── validate JSON
   └─ success: AiMessage(kind=workout_plan|nutrition_plan, structured) = PREVIEW ONLY; row → succeeded
   └─ failure: row → failed {code}; never a fabricated plan
App ──GET /ai/plan-requests/{id}──▶ {status, progress, message_id?, error?}  (poll 3 s → 10 s back-off)
App shows the PREVIEW → user taps "Add to my plans" → EXISTING adopt endpoints (explicit confirmation, caps,
coach-priority rules unchanged)
```

### 2.2 Data (additive migration, needs approval)
New table `ai_plan_requests`:

| Column | Notes |
|---|---|
| `id` | uuid PK |
| `user_id` | FK users, RESTRICT |
| `conversation_id` | FK ai_conversations, RESTRICT (as built; `down()` refuses to drop the table while it has rows) |
| `intent` | `workout_plan` \| `nutrition_plan` |
| `status` | `queued`, `running`, `succeeded`, `failed`, `canceled`; CHECK constraint |
| `request_payload` | jsonb: sanitized user text and context snapshot |
| `result_message_id` | nullable FK ai_messages |
| `error_code` | nullable: `ai_timeout`, `ai_invalid_output`, `ai_unavailable`, `canceled` |
| `attempts` | smallint |
| `tokens` | |
| `started_at`, `finished_at`, timestamps | |

Indexes: `(user_id, status)` and `(status, created_at)`. A partial unique index allows **one open request per user**: `WHERE status IN ('queued','running')`.

### 2.3 Job `GenerateAiPlan` (ShouldQueue, ShouldBeUnique by request id)
- **Dedicated queue connection** `database-ai` (or Redis in production) with **`retry_after` above the job timeout**, for example timeout 600 s and retry_after 660 s. The current `database` connection has `retry_after` 90 s: a long job there would be picked up a second time while still running.
- **Limits:** `$tries = 2` and `$backoff = [30]`, only for `ai_unavailable` and connection errors. Never retry `ai_invalid_output` more than once.
- **Concurrency:** `WithoutOverlapping` per user, and the existing `OllamaSlot` semaphore so plans never compete with chat and food parsing beyond `ai.ollama.max_concurrent`.
- **Ollama options:**
  - `stream: true`, read incrementally, so there is no single long idle socket and progress updates can come from token counts;
  - `keep_alive` so the model stays warm;
  - `num_predict` capped per intent;
  - JSON schema / format enforced.
- **Two-phase generation** (recommended for CPU): first a short **skeleton** (days, focus, exercise names; about 150 tokens), then **one call per day** filling in sets, reps and rest.
  - Each call is short, so a failure retries one day, not the whole plan.
  - Progress becomes meaningful ("day 2 of 3").
  - The library-match and validation rules already in `SpartanAssistant` run on the assembled plan.
- **Validation:** the same structured-output validation and output safety guard as today. On failure, `failed/ai_invalid_output`, and nothing is saved as a plan.
- **Timeouts:** per call it is `OLLAMA_TIMEOUT`; the job has a wall-clock budget. No PHP-FPM worker is held. Workers run under CLI with `--timeout=600`.

### 2.4 API (all trainee-scoped, policy-checked, rate-limited)

| Endpoint | Behaviour |
|---|---|
| `POST /api/v1/ai/plan-requests` | `{conversation_id, intent, content, context}` → 202 with the request resource. 409 if one is already open. 429 when the daily budget is reached |
| `GET /api/v1/ai/plan-requests/{id}` | status, progress, `message_id` when done. 404 for other users' requests (tenant isolation) |
| `POST /api/v1/ai/plan-requests/{id}/cancel` | queued: canceled immediately. Running: cooperative cancel checked between phase-2 calls |

The existing synchronous message endpoint keeps chat as it is. Plan intents move to the async endpoint, and the old synchronous plan path returns 410 or redirects once the app is updated (versioned rollout).

### 2.5 Flutter
- **Drafting state.** "Spartan is drafting your plan", with progress text and a Cancel button, shown in place of the chat spinner.
- **Polling:** 3 s, 5 s, 8 s, then 10 s. Stop on succeeded, failed or canceled. Resume after an app restart (request id persisted with the conversation).
- **Result.** Opens the existing **plan preview** widgets; adoption stays an explicit "Add to my plans" tap.
- **Errors** map to the existing localized `AiFailure` kinds; nothing is shown as a plan unless the server says succeeded.
- **Optional later:** a local notification when the plan is ready.

### 2.6 Business rules preserved
- Preview and explicit confirmation: the job only writes a preview message; adoption is the existing endpoint.
- Coach-managed plans keep priority; nothing is overwritten. Adoption caps and coach-priority checks are unchanged.
- No fake output: failures are stored as `failed` with a code.
- Ollama stays private (worker on the same host or private network).
- Daily token budget and per-user rate limits apply at request creation and are charged with actual tokens on completion.

### 2.7 Operations
- **Workers:** `php artisan queue:work database-ai --queue=ai --timeout=600 --tries=2 --sleep=2 --max-jobs=200`, one process per Ollama host, supervised by Supervisor or a systemd unit.
- **Stale-request sweep:** a scheduled command marks `running` rows older than retry_after × 2 as `failed/ai_timeout`.
- **Observability:** log per request (id, user id, intent, latency, tokens, status, phase count), with no prompt text in logs.
- **Capacity on the measured CPU:** a 3-day plan in two phases is about 150 + 3 × ~250 tokens ≈ 900 tokens at 7.3 tok/s, roughly 2 min of worker time. One worker can serve about 25–30 plans per hour. A GPU host is 10–50× faster.

## 3. Tests to add with the implementation
- **Feature:**
  - 202 and status lifecycle;
  - one open request per user (409);
  - tenant isolation (404 for another user's request);
  - cancel;
  - daily budget (429);
  - failed paths store no plan;
  - adoption still requires the explicit endpoint.
- **Job (queue fake and HTTP fake):**
  - skeleton then per-day calls;
  - a day retry after a transient error;
  - invalid JSON leads to `failed`;
  - `OllamaSlot` acquired and released, including on exceptions;
  - `retry_after` greater than the timeout (config test).
- **Flutter:** polling back-off, resume after restart, cancel, preview rendering, error mapping.
- **Live (opt-in, `OLLAMA_LIVE_TESTS=1`):** one real 3-day plan end to end on the CPU host, asserting that it completes within the job budget.

## 4. Rollout
1. Approve the migration and the design.
2. Implement backend, job and tests.
3. Implement Flutter polling and tests.
4. Run the worker in dev, then the live test on the CPU host.
5. Switch the app's plan intents to the async endpoint.
6. Retire the synchronous plan path.
