# Spartan AI (P7-P9)

Status: backend implemented 2026-11-05 (SQLite feature suite and PostgreSQL integration suite). Migrations `2026_11_13_100001_create_ai_tables` and `2026_11_13_100002_add_origin_to_workout_programs` are written and **not applied to the dev DB** (the main session applies them). Provider decision: `AI_PROVIDER_EVALUATION.md`. Owner decision of 2026-11-04 (AI plans may be saved as the trainee's independent plans): `PRODUCT_DECISIONS_R1.md`.

Spartan AI is a fitness-only assistant: workout programming, training, nutrition (meals, calories, macros). Trainee only for Release 1.0 (coaches and admins get 403).

## Architecture (`app/Services/AI/`)

| Part | Role |
|---|---|
| `Contracts/AiProvider`, `AiResult` | `chat()` and `structured()` (strict JSON schema) returning content/data, usage, model, finish reason. |
| `Providers/Xai|Groq|Gemini|Null`, `Providers/FallbackProvider` | OpenAI-compatible `/chat/completions` through Laravel's `Http` client (no new package). `AiProviderFactory` resolves the provider per call from `config/ai.php`. |
| `Guard/DomainGuard` | Two layers, see below. |
| `Guard/OutputGuard`, `Lexicon`, `Refusals` | Deterministic safety scan of user input and every model string; fixed texts. |
| `Prompts/PromptManager`, `ClientContext` | Versioned prompts (`spartan-1`), quoting of user text, coarse context whitelist. |
| `Parsers/WorkoutPlanParser`, `NutritionPlanParser`, `Schemas` | Validation of model JSON, cleaning, bounds, safety. |
| `Grounding/ExerciseGrounding`, `NutritionGrounding`, `PlanGrounding`, `LibraryContext` | Backend-retrieved facts for one turn (exercise library, computed food values, the trainee's own plans) and the grounding metadata stored on the answer. See `AI_COACH.md`. |
| `CircuitBreaker` | Cache breaker used by `FallbackProvider` to skip a failing primary provider. |
| `SpartanAssistant` | One turn: provider check, history, guard, answer, validation, save. |
| `PlanAdoptionService` | Saves a plan as the trainee's own program / nutrition plan (P9). |

## Domain restriction (server-side only)

1. **Layer 1, deterministic (no tokens):** prompt-injection markers (EN/AR) and blocked topics (code, programming, politics, general knowledge) are refused with the fixed out-of-scope sentence. Safety triggers (drugs/steroids, medical requests such as diagnosis, daily intake under 1200 kcal, extreme diets) are answered with the safety redirect to a doctor or dietitian. A message with no fitness vocabulary is refused, **even inside an existing conversation** (only an explicit plan intent skips the vocabulary rule; the classifier still decides).
2. **Layer 2, model classifier:** strict JSON `{in_scope, category, language}`; category enum `workout_planning, exercise_programming, training_split, sets_reps, rest, progression, fitness_question, nutrition_planning, meal_structure, calories_macros, nutrition_question, out_of_scope`. A classifier failure or invalid JSON is an error (502), never an "allow".
3. **Output validation:** free text and every plan string are scanned for drugs, medical claims, injury diagnosis, guaranteed outcomes, daily intake under 1200 kcal and code/politics. A hit is replaced by the safety redirect (kind `refusal`); the model text is never stored or returned. A model answer equal to the out-of-scope sentence is stored as a refusal.

Out-of-scope reply, exactly: `I'm Spartan AI, your specialized fitness assistant. I can help with workout programming, training, and nutrition.` Arabic (when the message is mostly Arabic script): `أنا Spartan AI، مساعدك المتخصص في اللياقة البدنية. يمكنني مساعدتك في برمجة التمارين والتدريب والتغذية.`

Safety rules in the prompt (2026-11-05): no medical or injury diagnosis, no guaranteed outcomes, refer to a qualified professional, ask a short question or use conservative defaults when information is missing. Every assistant answer carries a `disclaimer` (EN/AR).

## Data minimization

The model receives only: the system prompt, the user's own (quoted) messages in this conversation, the last answers, and optional **coarse** `context` (`goal`, `experience`, `days_per_week`, `equipment[]`, `units`, each an enum or small integer; unknown keys are 422). Never name, email, payment data, coach data, other users' data or any DB access/tools. User text is escaped and wrapped in `<user_message>` tags and declared to be data. History is capped (last 10 turns, 6000 characters, 1500 per message; refusals and refused user turns are not replayed; plan messages are replayed as their one-line summary).

## Plans

- Workout schema: `name, split, notes, days[{day_number 1-7, name, exercises[{name, sets 1-10, reps_min, reps_max 1-100, rest_seconds 30-600, instructions, notes}]}]` (max 7 days, 12 exercises per day, name 2-80 characters).
- Nutrition schema (model output): `name, notes, days[{day_of_week|null, meals[{name, time|null, items[{food, quantity, unit}]}]}]`; `unit` is a `FoodUnit`; one `day_of_week: null` row = every day, or distinct 1..7. The model supplies NO nutrient or total fields (any it adds are ignored). **AI nutrition plans use catalog-computed values (D29):** `Plans/NutritionPlanResolver` resolves each food with `FoodMatcher` (one confident match only) and grams from g/kg or an existing portion (ml/l, unknown portions and foods missing energy/macros are never guessed), then computes every value with `NutritionEngine::forGrams`. Unresolved items are left out of the plan and listed in `unmatched_items` ("not in the food database, not included"); a day or plan without resolved items is `ai_invalid_output`. Plan totals are the average over days of the summed items. A computed day under 1200 kcal is a safety refusal when nothing was dropped, `ai_invalid_output` when items were dropped; over 6000 kcal or the macro caps is `ai_invalid_output`. Stored items keep `food` (catalog name), `quantity`, `unit`, `kcal`, `protein_g`, `carbs_g`, `fat_g` and add `food_id`, `grams`, `data_quality`, `nutrition_source: food_database`; the plan adds `unmatched_items` and `nutrition_source`.
- Strict-mode rules (Groq): every property required, `additionalProperties:false`, optionals as `["string","null"]`; numeric bounds are enforced by the parsers, not the schema.
- Invalid or out-of-bounds JSON gives 502 `ai_invalid_output` and nothing is saved.

## Adoption (P9)

`POST /ai/messages/{id}/adopt-workout|adopt-nutrition`: only the message owner (identical 404 otherwise, also for deleted conversations and user turns); the message must be an assistant plan of the right kind (422 otherwise); the stored plan is re-validated (422 `ai_invalid_output`); the message row is locked, an existing adoption is returned with 200, `UNIQUE(message, type)` is the backstop. A deleted adopted nutrition plan is not silently recreated (422). Nutrition plans stored before D29 (no `nutrition_source`, model-invented numbers) are refused with 409 `ai_plan_outdated`; adoption recomputes the totals from the stored items.
- Workout: `WorkoutProgramService::createOwn(..., 'ai')`: catalog exercise matched by case-insensitive name (public, rep-based metric only), otherwise a private custom exercise via the inline path; sets, reps min/max, rest and notes are stored exactly. `workout_programs.origin = 'ai'`. Active-program cap, custom-exercise quota, `trainee-program-writes` limiter and the trainee subscription apply. Self-assignment only; never a coach.
- Nutrition: `NutritionPlanService::createOwnFromAi` (source `ai`, the only path that writes it; client payloads still reject `source`). The targets are appended to the notes. Plan cap and `nutrition-writes` apply. AI plans are listed (`source=ai` filter) and editable/deletable by their owner; coaches never see them.
- Audit: `ai.conversation_created`, `ai.plan_adopted` (ids only). Refusals are logged by reason category only (`Spartan AI refusal.`), never with text.

## Limits and gates

Messages: 5/min and 100/day per user plus a global 25/min and 800/day ceiling (`ai-messages`; env `AI_LIMIT_PER_MINUTE|PER_DAY|GLOBAL_PER_MINUTE|GLOBAL_PER_DAY`), 429 `too_many_requests`. Conversations: 20/min, 100 live per user, 200 messages per conversation, 2000 characters per message. Writes (create conversation, send, adopt) need `subscription.active:trainee`; reads and delete stay open. **TODO:** the `activated` middleware (owner requirement 2026-11-05) is added by another change; a TODO sits in `routes/api.php`.

## Provider configuration

| Env | Meaning |
|---|---|
| `AI_PROVIDER` | `xai` \| `groq` \| `gemini`; empty = disabled |
| `XAI_API_KEY`, `XAI_MODEL` | primary provider (owner decision 2026-12-02); default model `grok-4.20-0309-non-reasoning` |
| `AI_FALLBACK_PROVIDER` | optional second provider (for example `groq`), used automatically only after a transient or quota failure of the primary; see `AI_COACH.md` |
| `GROQ_API_KEY`, `GROQ_MODEL` | fallback; default model `openai/gpt-oss-120b` |
| `GEMINI_API_KEY`, `GEMINI_PAID_TIER` | Gemini starts only when `GEMINI_PAID_TIER=true` and a key exists |
| `AI_FALLBACK_PRIMARY_TIMEOUT` (15), `AI_BREAKER_THRESHOLD` (3), `AI_BREAKER_WINDOW` (60), `AI_BREAKER_COOLDOWN` (60) | primary share of the call budget and the circuit breaker when a fallback exists |
| `AI_TIMEOUT` (30), `AI_CLASSIFIER_TIMEOUT` (10), `AI_TURN_DEADLINE` (40), `AI_MAX_TOKENS` (2500) | answer call, classifier call, whole turn, output size |
| `AI_LIMIT_PER_MINUTE` (5), `AI_LIMIT_PER_DAY` (100), `AI_LIMIT_GLOBAL_PER_MINUTE` (25), `AI_LIMIT_GLOBAL_PER_DAY` (800), `AI_TOKEN_BUDGET_PER_DAY` (150000, 0 = off) | quotas |

Keys are read from config only, sent as a bearer header, never logged or returned. Provider failures are logged as `{provider, status}` only (`ai.fallback` lines: `{provider, status, fallback: true}`). Ollama was removed on 2026-12-02 (`OLLAMA_RUNTIME.md`).

**No streaming.** Every answer is one JSON response: the `OutputGuard` must validate the whole answer before the user sees any of it, the knowledge and grounding finalization runs on the full text, and streaming would hold PHP workers open on a small instance (512 MB Render). Details in `AI_COACH.md`.

## Owner steps to enable

1. xAI: add prepaid credits, make sure data sharing is **off**, enable zero data retention if offered, create an API key. Groq: in Data Controls enable **Zero Data Retention**; create an API key.
2. In the server environment variables (Render / DigitalOcean; never in Flutter or git): `AI_PROVIDER=xai`, `XAI_API_KEY=...`, `AI_FALLBACK_PROVIDER=groq`, `GROQ_API_KEY=...` (optionally `XAI_MODEL`, `GROQ_MODEL`). Groq alone also works: `AI_PROVIDER=groq` and an empty `AI_FALLBACK_PROVIDER`.
3. `php artisan config:clear` (or re-cache config). Verify with `GET /api/v1/ai/suggestions` (`meta.available: true`).
4. Re-check Groq limits for your plan; adjust `AI_LIMIT_*` to stay below them (each chat turn is two provider calls: classifier and answer).
5. Apply the two migrations (main session).

## Failure modes

| Situation | Response |
|---|---|
| No/invalid provider config, Gemini unpaid | 503 `ai_unavailable` (messages, new conversations); suggestions `meta.available=false` |
| Primary provider transient or quota failure with a fallback configured | the fallback answers (the stored `model` is the fallback's); no error |
| Provider timeout/HTTP error (no fallback, or both failed) | 502 `ai_provider_error`, nothing saved |
| Provider rate limit (429) or daily token budget spent | 503 `ai_quota_exhausted` |
| Truncated/non-JSON/invalid model output, bad classifier output | 502 `ai_invalid_output`, nothing saved |
| Unsafe model output | 201 refusal message (safety redirect) |
| Out of scope / injection | 201 refusal message (exact sentence), counted |
| Limits | 429 `too_many_requests` |
| Not owner / missing | 404 `not_found` |

## Review hardening (2026-11-05)

- **Scope is never relaxed by a conversation.** There is no "follow-up" bypass: every message needs fitness/nutrition vocabulary (or an explicit plan intent) and, when it reaches the classifier, the previous assistant answer is given only as quoted context (`<assistant_message>`) to resolve references. The classifier prompt says an earlier fitness chat never makes an off-topic message in scope.
- **Normalization (input and output).** Matching uses NFKC (ext-intl when present, otherwise a full-width/ideographic-space fallback), removal of every Unicode format character (`\p{Cf}`: zero-width, bidi, soft hyphen, tag characters), variation selectors and Arabic diacritics, Arabic letter unification, and a confusables skeleton (Cyrillic/Greek look-alikes become Latin). The normalized form is used for matching only. `StoreMessageRequest` rejects U+E0000-E007F tag characters with 422.
- **Quotas.** Per user 5/min and 100/day; global 25/min and 800 turns/day (429 `too_many_requests`). A daily token budget (`AI_TOKEN_BUDGET_PER_DAY`, UTC day) is summed from the stored `tokens` of today's messages (cached 30 s); when spent, messages answer 503 `ai_quota_exhausted` ("daily capacity ... try again tomorrow"). Failed turns (502/504) save nothing and are therefore not counted in the token budget; the request limiters still count them.
- **Timeouts.** The classifier call uses `AI_CLASSIFIER_TIMEOUT` (10 s), answer calls `AI_TIMEOUT`, each shortened to what is left of the per-turn deadline `AI_TURN_DEADLINE` (40 s). A turn that overran the deadline returns 504 `ai_provider_error` and saves nothing.
- **Parser bounds.** Nutrition: daily energy (6000 kcal) and macro caps (protein 400 g, carbs 900 g, fat 300 g) apply to the computed totals. Workout: at most 30 sets per day and 150 per week, never 7 training days (a rest day is required), rest at least 30 s.
- **Replay.** Plan messages are replayed to the model as fixed templates (`[Earlier answer: a workout plan with N training days]`), and assistant free text is replayed escaped inside `<assistant_message>` tags, never as bare text. The stored model name is cut to 100 characters.
- **Providers.** A misconfiguration (missing key, unknown name, unpaid Gemini) disables AI and is logged once per process (provider and reason, never a key). With `AI_FALLBACK_PROVIDER` set, a usable second provider takes over after transient failures of the first (`AI_COACH.md`).
- **Edited after adoption.** AI nutrition plans keep `source: ai` when the trainee edits them. Their resource carries `edited_after_adoption` (computed: `updated_at` later than the adoption's `created_at`; header edits, activation changes and tree replacements all touch `updated_at`). Other plans do not have the field.
- **Food description parsing.** `POST /trainee/food-log/parse` and `/confirm` use the same provider layer with a cache-lock semaphore, circuit breaker and strict output validation; the model never produces nutrition numbers. See `AI_FOOD_PARSING.md`.

- **Nutrition Knowledge Base (RAG).** Nutrition questions can be answered from admin-approved, licensed publications with server-built citations (`sources`, `knowledge` on the message). Retrieval, workflow, contract and licensing policy: `NUTRITION_KNOWLEDGE_BASE.md`.


## Nutrition plans: catalog values, closest match and one regeneration (2026-11-15)
- The model never supplies nutrient numbers. `NutritionPlanResolver` resolves each food with `FoodMatcher`. If there is no confident match, it uses the closest catalog food only when that food contains every food word of the phrase, starts with a word of the phrase (USDA class heads such as "Fish," and "Nuts," are exempt), and is in a compatible cooking state; it prefers foods whose head adds no other word. Such items carry `match_quality: closest`, and the catalog name is shown.
- The dev catalog (USDA Foundation) lists meat, fish, grains and legumes raw or dry, so the prompt asks for raw or dry weights.
- `GenerateAiPlan` regenerates once on `ai_invalid_output`, because the small local model's output varies. Timeouts stay terminal. Every invalid answer logs a content-free `reason` code (for example `truncated`, `draft_schema`, `all_unmatched`, `day_without_resolved_meals`, `incomplete_below_floor`) and no user text.
