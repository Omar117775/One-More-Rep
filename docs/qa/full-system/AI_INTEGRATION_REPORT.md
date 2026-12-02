# AI integration report (Spartan AI)

> **Historical report (2026-12-02 note).** This report describes the local **Ollama** runtime (`qwen2.5:3b`), which was removed on 2026-12-02. The AI Coach now uses xAI Grok with an automatic Groq fallback (`docs/architecture/AI_COACH.md`, `docs/architecture/AI_PROVIDER_EVALUATION.md`). Latencies and accuracy below do not apply to the current runtime.


**Path tested:** Flutter (emulator) → Laravel `/api/v1/ai/*` and `/trainee/food-log/parse` → Ollama `qwen2.5:3b` on 127.0.0.1:11434 → Laravel → Flutter.

No mock or fallback provider was used. Ollama stayed on loopback.

## Real responses observed

| Request | Language | Latency | Outcome |
|---|---|---|---|
| Meal: "I had 2 boiled eggs and 150 grams of cooked white rice" | EN | 50.5 s | `ai_timeout` (clean error, nothing saved) |
| Same, retried | EN | 31.7 s | `status ok, items 2`; asked a clarifying question because the DB has no boiled egg or cooked white rice; candidates listed |
| Confirm (eggs, 100 g) | — | <1 s | entry 2, 148 kcal **from DB food 76** (not from the model) |
| "How do I apply progressive overload?" | EN | 24 s | real answer |
| "How much protein should I eat per day to build muscle?" | EN | 45 s | real answer, but **with literal `<assistant_message>` tags (D12)** |
| "How do I estimate my daily calories and macros?" | EN | 65 s | real answer, no tags (D12 fixed), "No approved sources" notice and medical disclaimer |
| "كم عدد المجموعات والتكرارات المناسبة لبناء العضلات؟" | AR | 32 s | real Arabic answer: 3–4 sets per muscle, 8–12 reps |
| "Build me a 3-day full body workout plan." (`workout_plan`) | EN | 26–88 s ×4 | timed out every time (classifier, then the generation budget) |

## Behaviour verified
- **Preview and confirm.** AI meal parsing never saved without "Confirm and save" (`source: ai_parsed`).
- **Deterministic nutrition.** Calories and macros come only from the food database. The preview says so, and the saved entry matches DB values.
- **Ambiguity handling.** No auto-selection on a cooked/raw mismatch; the trainee chooses or removes the item. I removed rice rather than log raw rice for cooked.
- **Failures.** Provider timeouts return localized messages with nothing saved. D10 (PHP fatal) and D11 (raw text) were found and fixed.
- **Knowledge base.** With no approved documents, every nutrition answer showed "No approved sources are available yet — this answer is general guidance".
- **Consistency caveat.** Protein advice differed between runs (1.6–2.2 g/kg vs 0.8–1.2 g/kg). The UI labels such answers as unverified guidance, which is appropriate.

## Throughput and timeouts (this laptop: i5-8250U, 4 cores, no GPU, emulator running)
- **Measured generation speed:** **7.32 tokens/s** for generation and 70.7 tokens/s for prompt processing (`evidence/emulator-2026-11-11/ollama-throughput.txt`).
- **Default budgets are too small here:**
  - `AI_CLASSIFIER_TIMEOUT` = 10 s;
  - `AI_TIMEOUT` = 30 s;
  - `OLLAMA_TIMEOUT` = 45 s, which caps every call (`OpenAiCompatibleProvider::timeoutFor`);
  - `AI_TURN_DEADLINE` = 40 s.
- **QA-only overrides:** for this QA run the dev server was started with **process-only** overrides (`AI_CLASSIFIER_TIMEOUT` 20–25, `AI_TIMEOUT` 55–80, `OLLAMA_TIMEOUT` 80, `AI_TURN_DEADLINE` 85–88). `.env` was not read or changed.
- **Plan generation:** a schema-compliant 3-day plan is hundreds of tokens and cannot finish within the app's 90 s client timeout at about 7 tokens/s. **AI workout and nutrition plan generation is BLOCKED on this hardware.** Plan preview and adoption are verified by widget and backend tests only.
- **Owner decision:** production on CPU needs a faster CPU or a GPU, a smaller or faster model for plans, or streaming or asynchronous plan generation.
