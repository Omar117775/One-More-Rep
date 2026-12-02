# AI Coach (Spartan AI on xAI Grok with Groq fallback)

Status: implemented 2026-12-02. Provider decision and costs: `AI_PROVIDER_EVALUATION.md`. Base design (domain guard, plans,
adoption, limits): `SPARTAN_AI.md`. Food parsing: `AI_FOOD_PARSING.md`. Nutrition knowledge base: `NUTRITION_KNOWLEDGE_BASE.md`.

## Features (trainee only; coaches and super admins get 403)

- Chat about training and nutrition, answered in the user's language (Egyptian Arabic when they write Arabic).
- Questions about the trainee's **own plans**: "what's my workout today?", "explain my plan", "تمرين النهارده ايه؟", "وجبات النهارده".
- Exercise questions (name, muscles, how to, alternatives) answered from our exercise library first.
- Meal and calorie questions answered from our food database; a food that is not in the library is clearly marked as an AI estimate.
- Suggestions (alternative exercises, meals that fit the goal and daily calories) in a separate, labelled section.
- Describe-what-you-ate food parsing (`/trainee/food-log/parse`) uses the same provider and fallback.

## Grounding approach: backend context injection (not model tool calling)

For each question the **backend** decides which rows of the **current trainee** are sent, builds one DATA block and makes
**one** model call. The model has no tools, cannot ask for data, and never sees an id.

Why not tool calling:

- One model call per answer: lower latency and cost (a tool loop needs two or more calls), important on a small Render instance.
- Identical behaviour on the fallback provider (no dependence on a provider's tool-call dialect).
- Tenant isolation is enforced by our queries, not by what a model chooses to request. A manipulated or confused model cannot
  widen the data it receives.

Order of the grounding classes per question (first match wins, one block per question): `PlanGrounding` (own plans),
`NutritionGrounding` (calorie/macro of a food), `ExerciseGrounding` (exercise library). Nutrition questions may also receive
Knowledge Base excerpts (`KnowledgeGrounding`, keyword-only retrieval).

### Data sent per question type

| Question | Sent to the provider (besides the system rules, the quoted question, the last messages and the coarse client context) |
|---|---|
| Own workout ("my workout today", "explain my program") | Today's date (trainee timezone), today's session from the schedule (or the program day for today's weekday, or "rest day" / "none planned"), up to 2 active programs: program and day titles, exercise names, sets, reps, rest, cardio type/duration. Capped to 3,500 characters. |
| Own nutrition ("وجبات النهارده", "suggest a dinner that fits my calories") | The active nutrition plan: title, source (coach / own / AI), daily target totals (kcal, protein, carbs, fat), today's meals with food names, amounts and kcal. The goal only if the client sent it. |
| Food calories/macros | The matched food name, the amount and the values the backend computed from the food database (and its data quality). |
| Exercise | Up to 2 library records (name, muscle group, primary/secondary muscles, equipment, difficulty, instructions, common mistakes, safety notes) and up to 3 alternatives chosen by muscle, equipment and difficulty. The trainee's own custom exercises are included; nobody else's. |

Never sent: name, e-mail, phone, payment data, coach identity, coach descriptions and notes, plan notes, body measurement
history, other users' data. Plan, program, day, meal and exercise titles are cleaned to one short line and are placed in an
untrusted-data block (angle brackets escaped) that the prompt rules tell the model to treat as data.

### Isolation guarantees

- Every plan query is scoped to the conversation owner (`trainee_id`); the owner is the authenticated trainee (conversations of
  other users are 404).
- Coach assignments use the same visibility rule as the trainee endpoints (`SubscriptionService::applyTraineeVisibility`);
  the schedule uses `ScheduleService::range` for the trainee.
- Exercises are limited to public ones plus the trainee's own active custom ones.
- Tests: `AiCoachGroundingTest` (request body of trainee A contains A's plan and never B's, another trainee's coach plan never
  appears, custom exercises are not shared, other users' conversations are 404, coach/admin 403 in `AiHardeningTest`).

### Grounding metadata on the answer (additive API contract)

Stored in `ai_messages.knowledge.grounding` (existing JSON column, no migration) and returned by `AiMessageResource`:

```json
"grounding": null | {
  "sources": [{"type": "exercise|food|workout_plan|nutrition_plan", "label": "..."}],
  "nutrition_estimate": false,
  "has_suggestion": false
}
```

- `sources` labels are database values (exercise name, food name in the message language when available, plan or program
  title). They are never taken from model text.
- `nutrition_estimate` is true when the food is not in the library, or the matched food row has `data_quality = estimate`
  (for example the Arab dishes dataset). The server appends a fixed line to the answer:
  EN "Not in our nutrition library — any numbers above are an AI estimate.",
  AR "الصنف ده مش موجود في مكتبة التغذية عندنا — أي أرقام فوق تقديرية من الذكاء الاصطناعي." For an estimate-quality food the
  authoritative line itself says "estimate".
- `has_suggestion` is true when the data invites suggestions (library alternatives; nutrition plan questions asking for
  ideas). The prompt asks the model to keep them in a section starting with "AI suggestion:" / "اقتراح من الذكاء الاصطناعي:".
  This label is a prompt rule: the backend does not rewrite the model's text.
- The existing `knowledge` field is still `null` when the Knowledge Base was not consulted.

## Providers, fallback and circuit breaker

- Primary `AI_PROVIDER=xai` (`XaiProvider`, `https://api.x.ai/v1/chat/completions`, bearer key, strict `json_schema`,
  default model `grok-4.20-0309-non-reasoning`). Fallback `AI_FALLBACK_PROVIDER=groq` (default model `openai/gpt-oss-120b`).
  Gemini stays available only with `GEMINI_PAID_TIER=true`. Nothing configured means AI is disabled (503 `ai_unavailable`).
- `AiProviderFactory::make()` returns a `FallbackProvider` when both are configured and usable.
- The secondary answers **only** after a transient or quota failure of the primary: connection error or timeout, HTTP 429,
  5xx, 402, or 401/403 whose body mentions credits, quota or billing. Never after our own errors (400 schema error, other
  401/403/404/422), never after invalid model output, and never to retry a refusal (refusals are answers).
- The primary is called without a same-provider retry and with at most `AI_FALLBACK_PRIMARY_TIMEOUT` (15 s); the secondary gets
  what is left of the turn deadline (`AI_TURN_DEADLINE`, 40 s), at least 3 s, otherwise the primary's error is returned.
- The stored `model` of the message is the model that answered.
- **Circuit breaker** (cache): `AI_BREAKER_THRESHOLD` (3) consecutive transient primary failures within `AI_BREAKER_WINDOW`
  (60 s) skip the primary for `AI_BREAKER_COOLDOWN` (60 s). A success resets the count.
- Both providers failing gives 502 `ai_provider_error` and nothing is saved.
- **Logging**: `ai.fallback` warnings carry `{provider, status, fallback: true}` (status = HTTP code, `timeout`, `connection` or
  `breaker_open`) and `ai.call` telemetry carries durations and token counts. Never prompt or answer text, never keys, never health data.

## Limits, timeouts and error codes

- Chat route: `throttle:ai-messages` (5/min and 100/day per trainee, 25/min and 800/day global). Food parse route:
  `throttle:food-ai-parse` (6/min and 60/day per trainee, 20/min and 1000/day global). Over the limit: 429 `too_many_requests`.
- Timeouts: `AI_TIMEOUT` 30 s per answer call, `AI_CLASSIFIER_TIMEOUT` 10 s, `AI_TURN_DEADLINE` 40 s for the whole turn.
- Daily token budget `AI_TOKEN_BUDGET_PER_DAY`: 503 `ai_quota_exhausted`. A provider 429 that cannot be absorbed by the fallback also gives 503 `ai_quota_exhausted`.

| Code | HTTP | Meaning |
|---|---|---|
| `ai_unavailable` | 503 | no usable provider configured, or (food parse) the provider is unreachable |
| `ai_provider_error` | 502 / 504 | provider failed (after fallback), or the turn deadline passed; nothing saved |
| `ai_invalid_output` | 502 | model output failed validation; nothing saved |
| `ai_quota_exhausted` | 503 | provider rate limit or the daily token budget |
| `ai_timeout` | 504 | food parse only: the model did not answer in time |
| `too_many_requests` | 429 | per-trainee or global limiter |

All messages have Arabic translations in `lang/ar.json`.

## No streaming (decision 2026-12-02)

Every answer is one JSON response. `OutputGuard` must validate the **whole** answer before the user sees any of it, the
sources, grounding and estimate lines are finalized on the full text, and streaming on a 512 MB Render instance would hold PHP
workers open for the whole generation. Revisit with a queue/SSE design if latency becomes a product problem.

## Owner setup

1. xAI console: add prepaid credits (no free tier), make sure **data sharing is off**, enable **zero data retention** if offered, create an API key.
2. Groq console: Data Controls > **Zero Data Retention** on, create an API key (free plan).
3. Set in the server environment only (Render dashboard / DigitalOcean): `AI_PROVIDER=xai`, `XAI_API_KEY`, `XAI_MODEL` (optional),
   `AI_FALLBACK_PROVIDER=groq`, `GROQ_API_KEY`, `GROQ_MODEL` (optional). Never put keys in Flutter, Git, logs or screenshots.
4. `php artisan config:clear`; check `GET /api/v1/ai/suggestions` (`meta.available: true`).
5. Watch the xAI credit balance: an exhausted balance is handled by the fallback (and the breaker) but answers then come from Groq's free plan limits.
