# Ollama runtime and model decision

**Owner decision (2026-11-09):** Ollama is the selected AI runtime for Spartan AI. **qwen2.5:3b** is the provisional default model. Paid external AI APIs (Gemini, Grok, OpenAI, etc.) are not part of the production architecture.

## Architecture

```mermaid
flowchart LR
  F[Flutter app] -->|HTTPS + Sanctum| L[Laravel API]
  L --> O[AI orchestrator<br/>domain guard, quotas, concurrency slot, timeout]
  O -->|private network only| OL[(Ollama)]
  OL --> O
  O --> V[Schema validation + sanitizer]
  V --> E[Deterministic engines<br/>NutritionEngine, plan parsers]
  E --> L
```

- Flutter **never** calls Ollama. Ollama has no authentication and must never be reachable from the internet.
- `AiProviderFactory` enforces this in production. Ollama is used only when `OLLAMA_BASE_URL` is one of:
  - loopback (`127.x`, `::1`, `localhost`)
  - a private or reserved IP (`10/8`, `172.16/12`, `192.168/16`, `fc00::/7`)
  - a hostname the owner listed in `OLLAMA_ALLOWED_HOSTS` (for example a Docker service name)

  Anything else (public IPs, public hostnames, URLs with credentials, non-HTTP schemes, `0.0.0.0`) disables AI with a configuration warning. Covered by `AiProviderTest`.
- The model only extracts structure: food names and amounts, or plan drafts. **It never produces nutrition values.** All numbers come from the food database through `NutritionEngine`. See `AI_FOOD_PARSING.md`.

## Configuration (`config/ai.php`, environment variables)

| Variable | Default | Purpose |
|---|---|---|
| `AI_PROVIDER` | empty (AI disabled) | Set to `ollama` to enable |
| `OLLAMA_BASE_URL` | `http://127.0.0.1:11434` | Server-side only; private in production |
| `OLLAMA_MODEL` | `qwen2.5:3b` | The single place the model is named |
| `OLLAMA_ALLOWED_HOSTS` | empty | Comma-separated private hostnames accepted in production |
| `AI_TIMEOUT`, `AI_TURN_DEADLINE` | 30 / 40 s | Chat timeouts. Food parsing has its own CPU-sized timeout (see `AI_FOOD_PARSING.md`) |

Local setup (Windows):
1. Install Ollama.
2. Optional: set `OLLAMA_MODELS=D:\Ollama\Models`.
3. Run `ollama pull qwen2.5:3b`.
4. In `backend/.env`, set `AI_PROVIDER=ollama`.
5. Run `php artisan config:clear`.

Ollama listens on `127.0.0.1:11434` by default. Do **not** set `OLLAMA_HOST=0.0.0.0` on a machine with a public interface.

## Benchmark (measured 2026-11-09)

**Hardware:** i5-8250U laptop, 15.8 GB RAM, CPU only (no GPU), Ollama 0.40.15.

**Task:** extract foods, quantity, unit, preparation and size from 10 Egyptian-Arabic and English meal descriptions as schema-constrained JSON (temperature 0, `num_ctx` 2048). The cases are:
- 3 أرغفة عيش بلدي
- طبق كشري كبير
- سندوتشين كبدة
- 200 جرام فراخ مشوية
- بيض مسلوق + عيش
- Big Mac + fries
- فول بالزيت
- كوباية لبن
- أكلت فراخ (no quantity, so the model should ask)
- 150g oats + banana

The script and raw results are in `docs/qa/ollama-benchmark/`.

| Model | Size | JSON valid | Food recognised | Quantity correct | Unit correct | Asks when quantity missing | Latency avg / max |
|---|---|---|---|---|---|---|---|
| qwen2.5-coder:3b | 1.9 GB | 10/10 | 0.69 | 0.54 | 0.69 | yes | 12.8 s / 17.5 s |
| **qwen2.5:3b** (selected) | 1.9 GB | 10/10 | **0.85** | **0.62** | **0.85** | yes | 13.1 s / 17.2 s |
| gemma3:4b | 3.4 GB | not measured | | | | | |
| qwen3:4b | 2.5 GB | not measured | | | | | |

- **Errors seen with qwen2.5-coder:3b:** koshari became "large sandwich", foul became "Pasta", milk became "bread".
- **The 4B run was stopped:** Claude Code killed it because the laptop ran critically low on memory. At owner direction it was **not** restarted on this laptop. Re-run the 4B models on production-class hardware before changing the default.

## Known limitations and mandatory safeguards

- **Quantities are unreliable (about 62% correct).** The server cross-checks every model quantity against a deterministic extractor (digits, Arabic number words, dual forms). A quantity not supported by the text is discarded, and the user is asked for it.
- **Food recognition is about 85%.** Every item is matched against the food database (aliases included). A weak match returns candidates for the user to pick.
- **Preview, clarification and explicit user confirmation are mandatory.** Food logs are **never** saved automatically.
- **Latency is about 13 s per request on this CPU.** Calls run through a concurrency slot (default one at a time), a timeout, and at most one retry on invalid JSON. Production needs a GPU host, or at least a dedicated server; the owner's laptop is not a production host.
- **Memory:** about 2–3 GB while loaded. Ollama unloads idle models after 5 minutes by default.

## Food parsing runtime settings

The food parser adds `OLLAMA_TIMEOUT`, `OLLAMA_MAX_CONCURRENT`, `OLLAMA_QUEUE_WAIT_MS`, `OLLAMA_KEEP_ALIVE`, `OLLAMA_NUM_CTX` and `OLLAMA_BREAKER_*`. Behaviour, error codes and the live opt-in test: `AI_FOOD_PARSING.md`.

## Embeddings (Nutrition Knowledge Base)

`bge-m3` (about 1.2 GB RAM, 1024 dims) is used for knowledge-base embeddings through `POST /api/embed` with the same private-host guard, `OLLAMA_MAX_CONCURRENT` slot semaphore and circuit breaker as the chat model; indexing and query embedding therefore queue behind chat and food parsing. Measured 2026-11-09: about 3.5 s cold for two inputs; English to Arabic cosine of matching texts about 0.49 to 0.57, unrelated 0.28 to 0.42. See `NUTRITION_KNOWLEDGE_BASE.md`. Settings: `OLLAMA_EMBED_MODEL` and `AI_KNOWLEDGE_*`.
