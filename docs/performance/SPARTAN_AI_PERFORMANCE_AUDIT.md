# Spartan AI — performance audit (baseline)

**Date:** 2026-11-16.

**Runtime and hardware:**
- Ollama 0.40.16 with `qwen2.5:3b` (Q4_K_M, 2.17 GB resident, context 4096, `size_vram: 0`, so pure CPU) for chat, classifier and plans; `bge-m3` for knowledge embeddings.
- Laptop with 16 GB RAM and Intel integrated graphics (no GPU offload).
- Laravel dev server (`php artisan serve`) and one `database-ai` queue worker.

**Method:**
- `docs/performance/tools/ai_latency_bench.py` runs fixed inputs end to end through the Laravel API as the synthetic QA trainee.
- Per-call breakdown comes from the new content-free `ai.call` telemetry (`OpenAiCompatibleProvider::send`: duration, prompt and completion tokens, schema name; never text) for the same window.
- Raw data: `docs/performance/data/ai_latency_before.json`.
- The CPU was otherwise idle: emulator off, no test suites running.

## 1. End-to-end results (before optimization)
| Scenario | Input | Wall time | Outcome |
|---|---|---|---|
| Simple chat, cold model | "How many sets per week should I do for chest?" | **27.6 s** | Answer, 181 chars |
| Simple chat, warm | same | **13.7 s** | Answer, 141 chars |
| Contextual chat, turn 1 | "I train 4 days a week and want to build muscle." | 13.0 s | Answer |
| Contextual chat, turn 2 | "What rep range should I use for compound lifts?" | 17.3 s | Answer |
| Contextual chat, turn 3 | "And how long should I rest between those sets?" | 14.5 s | Answer |
| Food description | "150 grams of raw ripe banana and 200 grams of greek yogurt" | not measured: the benchmark used a wrong URL (404) | Re-measured in the "after" run; this path was unchanged by the optimizations |
| Nutrition plan (async job) | "Make me a simple high-protein daily meal plan of about 2400 kcal." | **871.9 s** | **FAILED** `ai_invalid_output`, reason `truncated`, on both generations |
| Workout plan (async job) | "Build me a 3-day full body workout plan." | **297.0 s** | Succeeded |

## 2. Per-call breakdown (`ai.call` telemetry)
| Call | Prompt tokens | Completion tokens | Duration |
|---|---|---|---|
| Classifier (cold, includes model load) | 207 | 27 | 14.6 s |
| Classifier (warm, ×6) | 207–284 | 26–27 | 3.5–7.8 s |
| Chat answer (×5) | 362–526 | 31–54 | 5.9–12.8 s |
| Nutrition plan, attempt 1 | 645 | **2500 (cap)** | **407.3 s** |
| Nutrition plan, attempt 2 | 645 | **2500 (cap)** | **422.1 s** |
| Workout plan | 503 | 1773 | 288.0 s |

**Derived generation speed:** about **6.0–6.2 tokens/s** (2500 / 407 s; 1773 / 288 s). Prompt ingestion is fast by comparison: a 500–650 token prompt adds only seconds. Ollama also reports `cached_tokens` for repeated prefixes.

## 3. Findings
| # | Finding | Evidence | Impact |
|---|---|---|---|
| F1 | **Output length dominates every latency.** At about 6 tok/s each output token costs about 0.17 s | Table 2 | All scenarios |
| F2 | **Nutrition plans are broken by truncation.** The model writes past the 2,500-token cap (it ignores "at most 4 meals × 4 items" in the prompt and writes up to 7 days), so the JSON is cut off and rejected, twice (one automatic regeneration) | 2 × 2500 completion tokens; reason `truncated` | Feature fails after about 14.5 minutes |
| F3 | **Workout plans are verbose.** Free-text `instructions` and `notes` for every exercise, plus up to 12 exercises per day allowed by the prompt | 1773 tokens | About 5 minutes per plan |
| F4 | **Cold start doubles the first turn.** The model unloads after Ollama's default 5-minute keep-alive; the OpenAI-compatible calls sent no `keep_alive` (only food parsing did) | 27.6 s cold vs 13.7 s warm | First message after idle |
| F5 | **Two model calls per chat turn** (safety/domain classifier, then answer), roughly half the time each | Table 2 | 13–17 s per warm turn. The classifier is a safety layer and also selects knowledge grounding, so it is **kept** |
| F6 | **History is not a bottleneck.** Prompts with three prior turns were only 445–526 tokens (history caps: 10 messages / 6,000 chars) | Table 2 | No change needed |
| F7 | **Database and context construction are negligible.** End-to-end chat time minus the two model calls is under 0.5 s | e.g. 13.68 s wall vs 7.5 + 5.9 s calls | No change needed |
| F8 | **Grammar-constrained decoding enforces schema size bounds.** A probe asking for 10 items with `maxItems: 3` / `maxLength: 40` returned exactly 3 items with descriptions of at most 40 chars | Probe output, recorded in the optimization report | Enables hard caps on plan size |
| F9 | **`keep_alive` is honoured on Ollama's `/v1` endpoint.** A request with `"keep_alive":"47m"` moved the model's `expires_at` 47 minutes ahead (`/api/ps`) | `/api/ps` output | Enables F4's fix without changing the transport |

## 4. CPU and memory
- `qwen2.5:3b` is resident at 2.17 GB, CPU only. The Ollama service process is about 25 MB.
- Inference saturates the CPU during generation. Concurrent work (emulator, test suites) measurably slowed earlier runs: a workout plan took 8 m 32 s on 2026-11-14 while tests ran.
- One Ollama request is processed at a time (`OLLAMA_MAX_CONCURRENT=1` slot in the app), so concurrent users queue.

## 5. Streaming evaluation
Streaming (Ollama → Laravel SSE → Flutter) was evaluated and **not implemented**, for correctness reasons:
1. **Safety ordering.** Every chat answer passes the `OutputGuard` (unsafe nutrition, medical claims, injected tags) on the **complete** text before it is saved or shown. Streaming would display unchecked text that the guard might then reject. That violates the "no unsafe advice" rule.
2. **Little latency gain.** Answers are short (31–54 tokens, about 6–9 s) and the classifier must finish first anyway, so streaming would bring the first visible word forward by only a few seconds at the cost of the guard.
3. **Plans are structured JSON** that must be fully parsed, resolved against the food database and validated before display, so they cannot be shown progressively.

Plans already use the asynchronous job with a "drafting" state, cancel, polling and resume. That is the appropriate long-task pattern.
