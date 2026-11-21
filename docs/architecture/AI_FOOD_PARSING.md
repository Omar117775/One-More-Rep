# AI food description parsing

Trainees can describe a meal in English or Egyptian Arabic ("اكلت 200 جرام فراخ وطبق كشري"). The local model
**only extracts foods and amounts**. Matching, grams and every nutrient are computed on the server from the food
database. Nothing is saved until the trainee confirms. Related: `FOOD_DATABASE.md`, `SPARTAN_AI.md`, `OLLAMA_RUNTIME.md`.

## Never-invent rules

1. **The model never produces nutrition numbers.** Its output schema is only
   `items[{food, quantity, unit, preparation, size}]`, `needs_clarification`, `clarification_question`. Extra keys
   (kcal, protein, ...) are discarded by `FoodParseSanitizer`. All nutrients come from the `NutritionEngine` on database foods.
2. **A model quantity is accepted only if the user's text contains it** (`QuantityExtractor`: Western and Arabic-Indic
   digits, decimals, fractions, English and Arabic/Egyptian number words, duals such as سندوتشين/رغيفين/بيضتين = 2,
   half/نص/نصف = 0.5, ربع = 0.25, "واحد ونص" = 1.5, and a bare singular unit word such as "رغيف" = 1). Otherwise the
   quantity becomes `null` and the line `needs: ["quantity"]`. If the model returned no quantity, the text has exactly one
   amount and there is one item, that amount is used (it comes from the text, not the model).
3. **A count unit is trusted only if the text mentions it.** `g`/`kg` apply only to a number the text ties to a measure word.
   Counts above 50 and weights above 20000 g are rejected.
4. **Grams are never invented.** `g`/`kg` map to grams. Portion units (piece, loaf, plate, sandwich, cup, slice, spoon)
   must match an existing `FoodPortion` of the matched food by normalized name (`FoodUnitResolver`); a unit-less count
   ("2 بيض") uses the food's default portion; otherwise the line `needs: ["portion"]`. `ml`/`l` always need a portion
   because no density is stored.
5. **Matching** goes through `FoodSearch` (names and aliases, same normalizer as storage; inactive and deleted foods never
   appear). A match is confident only when exactly one food has the phrase as exact normalized name/alias; otherwise the
   line has up to 5 `candidates` and `needs: ["food"]`. If the model translated a name, the original Arabic words in the
   text are matched against aliases, but only when the pairing is unambiguous.
6. **Parse saves nothing.** The only save is the explicit confirm.
7. **No fallback is fabricated.** AI off, down, slow or invalid ends in an error, never in a guessed result.

## Flow

```mermaid
sequenceDiagram
    participant App as Flutter
    participant API as Laravel
    participant Q as Cache (slot, breaker, parse)
    participant M as Ollama qwen2.5:3b
    participant DB as Food DB + NutritionEngine
    App->>API: POST /trainee/food-log/parse {text, meal?, date?}
    API->>API: auth, role, subscription.active, feature nutrition, limiter food-ai-parse
    API->>Q: breaker open? take slot (2 s max)
    API->>M: fixed system prompt + user text (temperature 0, JSON schema)
    M-->>API: items JSON (retry once on invalid JSON)
    API->>API: sanitize, quantity/unit guard (QuantityExtractor)
    API->>DB: FoodSearch match, portions, NutritionEngine preview
    API->>Q: store parse (user, lines, allowed foods) 30 min
    API-->>App: 200 parse_id, items, questions, totals_preview
    App->>API: POST /trainee/food-log/confirm {parse_id, items[...]}
    API->>Q: load parse (404 if other user / expired), lock
    API->>DB: one transaction: FoodLogService.create per line (source ai_parsed)
    API-->>App: 200/201 entries + day totals
```

## Cooking-state safety

Raw and cooked foods differ a lot (raw rice 359 kcal vs cooked about 130), so the matcher never substitutes one for the other (`FoodMatcher::matchPhrase`, `App\Support\Text\FoodState`):

- The requested state comes from the food phrase (`cooked rice`, `مشوي`). The model's `preparation` counts only if the **same canonical state** is detectable in the user's own text (like the quantity guard).
- Auto-selection requires one confident food: an exact name/alias, or exactly one whole-word match among non-processed foods that is compatible with the requested state. A food with an incompatible state is never auto-selected (grilled needs grilled; cooked accepts boiled, braised... ; raw only raw).
- With **no** state, a food normally cooked first (categories Poultry, Beef, Pork, Lamb/Veal/Game, Finfish and Shellfish, Cereal Grains and Pasta, Legumes, or a name starting with egg) whose state is raw, dried, frozen or unspecified is not auto-selected.
- `matchPhrase` returns an additive internal key `state: {requested, reason: null|state_unavailable|state_ambiguous, available}`; it is not part of the API response. Arabic names paired from the user's own words (`foodsNamedIn`) go through the same state check.
- `state_unavailable` or `state_ambiguous` keeps the line as `needs: ["food"]` (values unchanged) with a question in the user's language built from the user's own food words, e.g. "There is no cooked rice in the food database. Did you mean another item, or do you want to log the raw (uncooked) weight?" / "مفيش رز مطبوخ في قاعدة البيانات. ..." or "Raw or cooked? ..." / "نيء ولا مطبوخ؟ ...". Candidates stay listed; confirm still accepts any allowed active food chosen by the user.

## Contract

### `POST /api/v1/trainee/food-log/parse`

Trainee only; needs an active subscription with the `nutrition` feature. Limiter `food-ai-parse` (default 6/min and 60/day per user).

Request: `text` (required, 2..500), `meal` (optional `breakfast|lunch|dinner|snack|other`), `date` (optional `Y-m-d`, same bounds as the food log: last 365 days to tomorrow).

```json
{
  "data": {
    "parse_id": "6f1d2c1e-0a54-4c4d-8a45-0d3f8b8f5d11",
    "status": "ready",
    "meal": "lunch",
    "date": "2026-11-04",
    "items": [
      {
        "line_id": "line_1",
        "food_text": "كشري",
        "quantity": 1,
        "unit": "plate",
        "preparation": null,
        "size": null,
        "match": {"food_id": 2, "name_en": "Koshari", "name_ar": "كشري", "data_quality": "measured", "reviewed": false},
        "candidates": [],
        "portion": {"id": 1, "name_en": "1 plate", "name_ar": "طبق", "grams": 300},
        "grams": 300,
        "needs": [],
        "preview": {"kcal": 480, "protein_g": 16.5, "carbs_g": 87, "fat_g": 8.4, "fiber_g": 6, "sodium_mg": 150}
      },
      {
        "line_id": "line_2",
        "food_text": "فراخ",
        "quantity": null,
        "unit": null,
        "preparation": null,
        "size": null,
        "match": {"food_id": 1, "name_en": "Chicken breast, grilled", "name_ar": "صدور فراخ", "data_quality": "measured", "reviewed": false},
        "candidates": [],
        "portion": null,
        "grams": null,
        "needs": ["quantity"],
        "preview": null
      }
    ],
    "questions": ["كمية فراخ كانت قد إيه؟"],
    "totals_preview": null
  },
  "meta": {"ai_generated": true, "model": "qwen2.5:3b", "disclaimer": "AI-extracted foods and amounts; nutrition values are calculated from the food database."}
}
```

`status` is `ready` only when there is at least one line and no line has `needs`. `preview` and `totals_preview` are computed
only for lines without `needs` (`totals_preview` is `null` when there is none). `unit` is the canonical unit (`g`, `kg`,
`ml`, `l`, `piece`, `loaf`, `plate`, `sandwich`, `cup`, `slice`, `spoon`, `tbsp`, `tsp`) or `null`; `quantity` is the number
in that unit (for `kg`, kilograms), `grams` the resolved weight. Questions are in Arabic when the text contains Arabic.

The response carries the `X-Request-Id` header (a valid UUID sent by the client is echoed, otherwise one is generated).

### `POST /api/v1/trainee/food-log/confirm`

Trainee only; same subscription/feature gate; limiter `food-log-writes`.

```json
{
  "parse_id": "6f1d2c1e-0a54-4c4d-8a45-0d3f8b8f5d11",
  "meal": "lunch",
  "date": "2026-11-04",
  "items": [
    {"line_id": "line_1", "food_id": 2, "portion_id": 1, "count": 1, "client_entry_id": "0b9c1a3e-4a6c-4a0f-9d0e-2f6f0a6a7c11"},
    {"line_id": "line_2", "food_id": 1, "grams": 200, "client_entry_id": "5d7e8b1a-2c3d-4e5f-8a9b-1c2d3e4f5a6b"}
  ]
}
```

- Per item exactly one of `grams` or `portion_id` + `count`. `meal`/`date` default to the parse's; a meal must come from one of them.
- `line_id` must belong to this parse (422 `items.N.line_id` otherwise). Lines not sent are not saved. Duplicate lines or `client_entry_id`s are 422.
- `food_id` may be any **active** food so the user can correct the match; a correction is counted in the audit entry (`corrected_lines`).
- The server recomputes everything with `FoodLogService::create` (active food, portion belongs to the food, 20000 g / count bounds, day capacity, snapshots). `source`, `confidence`, nutrients, `user_id`, `data_quality` are rejected with 422 at the top level and per item. Entries are saved with `source = ai_parsed` (the existing enum value and DB check, so no migration is needed).
- Atomic: one transaction; any invalid line saves nothing. Idempotent: a repeated `client_entry_id` returns the existing entry; a line of the parse that was already saved under another `client_entry_id` is not saved again. Response `201` when at least one entry was created, `200` when everything was a replay.
- Unknown, expired (30 min) or another user's `parse_id` is `404 not_found`.
- Audit: the usual `food_log.created` per entry plus one `food_log.ai_confirmed` per confirm.

```json
{"data": {"date": "2026-11-04", "entries": [ /* FoodLogEntryResource */ ], "totals": {"kcal": 680, "protein_g": 0, "carbs_g": 0, "fat_g": 0, "fiber_g": null, "sodium_mg": null, "unknown": []}}}
```

## Error codes

Shape `{message, code, errors?}`.

| Status | `code` | When |
|---|---|---|
| 401 | `unauthenticated` | no token |
| 403 | `forbidden` / `subscription_expired` / `subscription_feature_required` (`feature: nutrition`) | wrong role, no subscription, plan without nutrition |
| 404 | `not_found` | confirm with unknown, expired or foreign `parse_id` |
| 422 | `validation_failed` | bad input, line not in parse, inactive food, client-supplied nutrients/source |
| 429 | `too_many_requests` | `food-ai-parse` / `food-log-writes` limiter |
| 429 | `ai_busy` + `Retry-After` | no model slot within about 2 s |
| 502 | `ai_invalid_output` | invalid JSON/shape twice (exactly 2 provider calls) |
| 502 | `ai_provider_error` | model HTTP error |
| 503 | `ai_unavailable` | AI disabled, provider not `ollama`, or model down (with `Retry-After`) and circuit breaker open |
| 504 | `ai_timeout` | the model did not answer within `OLLAMA_TIMEOUT` (not retried) |

## Reliability

- **Concurrency**: a cache-lock semaphore (`OLLAMA_MAX_CONCURRENT`, default 1) wraps the model call; waiting is limited to `OLLAMA_QUEUE_WAIT_MS` (2 s), then `ai_busy`. The lock is always released.
- **Timeout**: `OLLAMA_TIMEOUT` (default 45 s, CPU-sized).
- **Request options**: temperature 0, `num_ctx` 2048, `keep_alive` (`OLLAMA_KEEP_ALIVE`, default 5m), `response_format` JSON schema. The OpenAI-compatible `/v1` endpoint may ignore `options`/`keep_alive`; the server-side Ollama settings then apply. The output is validated strictly regardless.
- **Retry**: at most one retry, only on invalid JSON or an unusable shape. Never on timeout or connection failure.
- **Circuit breaker** (cache based): `OLLAMA_BREAKER_THRESHOLD` (3) consecutive connection failures within `OLLAMA_BREAKER_WINDOW` (60 s) open it for `OLLAMA_BREAKER_COOLDOWN` (30 s). While open the API answers 503 `ai_unavailable` immediately; it closes by itself. Timeouts do not count.
- **Production host guard**: unchanged in `AiProviderFactory` (private/loopback or `OLLAMA_ALLOWED_HOSTS` only).
- **Cache**: parses (and the semaphore/breaker) use the default cache store; use a shared store (database/redis) when running several PHP workers.

## Privacy

The model receives the fixed system prompt and the user text, nothing else (no name, e-mail, profile or history). Logs
contain only `request_id`, `user_id`, `latency_ms`, `model`, `status`, `items`; never the text, the model output or food
names. The parse cache holds the user id, meal, date, the food names the model returned and allowed food ids for 30 minutes.

## Limitations

- qwen2.5:3b quantity accuracy is about 62% and food recognition about 85% (`OLLAMA_RUNTIME.md`); the guard turns doubtful quantities into questions, so some meals need an extra answer.
- Latency on CPU is 13-26 s per parse (live check: 25.8 s cold, 14.5 s warm). Production needs better hardware; the laptop is not a production host.
- Only foods and portions already in the database can be matched; there is no density for `ml`; unusual dialect words need aliases.
- A phrase that matches several foods exactly is not guessed; the user picks.
- Arabic food words match only through reviewed aliases; none ship in code (owner decision), so until the reviewed-alias phase an Arabic food word without an alias gets the plain "which food" question. Arabic cooking-state words and prefixes (`ال`, `و`...) already work.

## Tests

`QuantityExtractorTest`, `FoodStateTest`, `FoodQueryTest`, `FoodParseSanitizerTest`, `FoodUnitResolverTest`, `FoodParseBreakerTest` (unit), `FoodAiParseTest`, `FoodAiParseStateTest`
(`Http::fake`, SQLite), `Integration/FoodLogFlowTest` (PostgreSQL). Opt-in live check against the real local model (skipped by
default, in no suite): `OLLAMA_LIVE_TESTS=1 vendor/bin/phpunit tests/Live/OllamaFoodParseLiveTest.php` (in-memory SQLite, never the dev database).

## Security hardening (2026-11-10)

- **Shared model slot:** the slot is held for **one model call at a time**. It is released between the invalid-output retry and the second call, and the lock expires after `OLLAMA_TIMEOUT + 10` s. A web request's `max_execution_time` is raised (never imposed) so that a PHP timeout cannot skip the release.
- **Global ceilings:** besides 6 per minute and 60 per day per user, all users together are limited to `AI_FOOD_PARSE_GLOBAL_PER_MINUTE` (20) and `AI_FOOD_PARSE_GLOBAL_PER_DAY` (1000). The answer is 429 `too_many_requests`.
- **Private-host guard:** hostnames are lowercased and a trailing dot is stripped, in both `OLLAMA_ALLOWED_HOSTS` and the URL. IPv6 forms that embed an IPv4 address are judged by that IPv4 or refused:
  - IPv4-mapped (`::ffff:a.b.c.d`) and IPv4-compatible (`::a.b.c.d`): judged by the embedded IPv4.
  - NAT64, 6to4 and Teredo: refused.
- **Redirects:** never followed. Any non-2xx answer, including 3xx, is a provider error.
- **Clarification questions:** always the fixed app text. The model's free text is never shown.
- **Residual risk:** if the process crashes between the database commit of a confirm and the cache write of its "lines confirmed" marker, one line could be saved again under a **new** `client_entry_id`. An unchanged retry still replays safely. A failed cache write is logged.
