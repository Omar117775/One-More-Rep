# Spartan AI — optimization report

**Date:** 2026-11-16.
**Runtime:** Ollama kept (owner decision). Same model (`qwen2.5:3b`), same hardware, no new models.
**Baseline:** `SPARTAN_AI_PERFORMANCE_AUDIT.md`.
**Raw data:** `docs/performance/data/ai_latency_before.json`, `ai_latency_after.json`, `ai_latency_np-run{1,2,3}.json`, `ai_latency_np2-run{1,2,3}.json`.

## 1. Changes (each grounded in an audit finding)
| # | Change | Finding | Files |
|---|---|---|---|
| O1 | **Grammar-enforced size bounds** in the plan schemas. Nutrition: one every-day template, at most 4 meals × 4 items, short strings. Workout: at most 7 days × 6 exercises; instructions ≤ 140 chars, notes ≤ 90, names ≤ 60. Ollama's constrained decoding enforces `maxItems`/`maxLength` (probe-verified). Providers that may reject these keywords in strict mode get them stripped centrally | F1, F2, F3, F8 | `app/Services/AI/Parsers/Schemas.php`, `Providers/OpenAiCompatibleProvider.php` (`prepareSchema`), `Providers/OllamaProvider.php` |
| O2 | **Prompts aligned with the bounds:** 1–6 exercises per day, brief instructions, exactly one every-day nutrition template | F2, F3 | `app/Services/AI/Prompts/PromptManager.php` |
| O3 | **`keep_alive` on every Ollama call** (`OLLAMA_KEEP_ALIVE`, default now 30m; `.env.example` updated), so the model stays loaded between turns | F4, F9 | `OllamaProvider.php`, `config/ai.php`, `.env.example` |
| O4 | **Catalog-backed food guidance** in the nutrition prompt: a list of common foods verified present in the food database, plus realistic portion guidance. The model still supplies **no** nutrient numbers; values come only from `NutritionEngine` | Resolver telemetry: unmatched foods and small portions caused `incomplete_below_floor` | `PromptManager.php` |
| O5 | **Content-free telemetry:** `ai.call` (duration, prompt and completion tokens, schema), `ai.plan.resolve` (matched, closest and unmatched counts, failure causes, computed kcal/day). Never logs text; switch `AI_TELEMETRY` | Needed to measure; enables production capacity planning | `OpenAiCompatibleProvider.php`, `Plans/NutritionPlanResolver.php`, `config/ai.php` |

**Not changed, with justification:**
- **Classifier call kept** (F5). It is a safety layer and selects knowledge grounding.
- **History caps kept** (F6). Prompt size is not the bottleneck.
- **No DB or query changes** (F7). Under 0.5 s per turn.
- **Streaming not implemented** (audit §5). The output safety guard must see the complete answer first, and plans are validated JSON.
- **No Flutter changes for AI speed.** The client waits on the server: chat is one request, plans are polled with back-off. No measurable client-side cost was found.

## 2. Before / after (same inputs; quiet CPU for the latency rows)
| Scenario | Before | After | Change |
|---|---|---|---|
| Nutrition plan, outcome | **FAILED** (truncated ×2) | **Succeeded 3/3** on the first attempt (final batch) | Broken → working |
| Nutrition plan, generation call | 407 s and 422 s (2,500-token cap) | 60–94 s (372–537 tokens) | **About 5× faster** |
| Nutrition plan, end to end | 871.9 s (failure) | 78.6 / 85.7 / 102.6 s (success) | — |
| Workout plan, generation call | 288.0 s, 1,773 tokens | 163.1 s, 1,069 tokens | **−43 %** |
| Workout plan, end to end | 297.0 s | 171.2 s | **−42 %** |
| Chat, warm | 13.7 s | 15.1 s | Unchanged (run-to-run variance; two model calls of about 26 + 40–50 tokens) |
| Contextual chat (3 turns) | 13.0 / 17.3 / 14.5 s | 14.0 / 17.3 / 13.6 s | Unchanged |
| Chat, first turn after a deliberate unload | 27.6 s | 24.9 s | A cold load is still about 10 s when the model is evicted. With O3 it stays loaded for 30 minutes after each call instead of 5 (verified: `/api/ps` `expires_at` = last call + 30 min) |
| Food description parse | — (benchmark URL error) | 23.1 s (2 items; 22.8 s model call) | Unchanged path |

**Nutrition-plan success-rate evidence:**

| Batch | Runs | Outcome |
|---|---|---|
| Before O1 | 1 | Failed (truncated) |
| After O1, before O4 | 3 | 2 succeeded (with the built-in regeneration); 1 failed (`incomplete_below_floor`; 6 and 1 unmatched foods; 929–1150 kcal) |
| After O4 | 3 | **3 succeeded**; 0 unmatched foods; 1,560–1,889 kcal/day |

The "after O1" and "after O4" batches ran while another agent was running test suites, so their latencies are pessimistic. They were used for the success rate, not for latency.

## 3. Correctness preserved (tests)
- AI suites: 677 / 677 passing after O1–O3, plus new provider tests:
  - Ollama keeps bounds and sends `keep_alive`;
  - Groq gets the size keywords stripped and no `keep_alive`.
- Resolver, plan request, adoption and assistant suites: 100 / 100 after O5. Prompt suites: 79 / 79 after O4.
- Invariants unchanged:
  - Laravel orchestrates; Flutter never calls Ollama.
  - Nutrition numbers come only from the food database (D29).
  - Unmatched foods are listed, never guessed.
  - Explicit confirmation and adoption are still required.
  - No fallback answers; Ollama stays private.

## 4. Remaining hardware limits (honest)
- **About 6 tokens/s generation on this CPU.** That is the floor for every answer:
  - chat about 14 s per warm turn (two calls);
  - workout plan about 3 minutes;
  - nutrition plan about 1.5 minutes.
- **One request at a time.** Concurrent users queue behind each other (`OLLAMA_MAX_CONCURRENT=1`). Capacity for internal testing is a handful of testers, not a public launch.
- **Plans still under-shoot large energy requests** (O14). The plan shows honest database totals; the user reviews before saving.
- **Production:** a GPU host or a faster CPU (with the same Ollama runtime) is the main lever. Generation speed scales roughly with memory bandwidth, so a modest GPU typically yields a 10–50× higher token rate. Owner decision (G23).
