# Performance report (measured; test conditions stated)

**Host:** Intel i5-8250U (4 cores / 8 threads), 15.8 GB RAM, Intel UHD 620, Windows 10.

**Running at the same time:** Android emulator (2.5 GB), Ollama `qwen2.5:3b`, Laravel `php artisan serve` (single-threaded PHP built-in server), PostgreSQL 18.6.

These numbers describe a development laptop, **not** production capacity.

| Metric | Measured | Notes |
|---|---|---|
| App cold start, debug build (`am start -W` TotalTime) | 8.8–11.6 s | Debug JIT on an emulator; a release AOT build will be far faster (not measured; release build needs the owner keystore) |
| Secure-storage token read on cold start | 4.2–5.6 s | Caused D7 (old 2 s budget). Fixed with a 10 s budget |
| Typical API request (dev server) | ~0.5 s each | Constant overhead in local dev (database-backed cache and session, built-in server). Not representative of PHP-FPM |
| `POST /auth/register` | 26 s once | Not reproducible in tests (mail render 350 ms cold / 39 ms warm). Client now recovers (D2) |
| Network recovery after airplane mode | 7 s | Auto, no logout |
| AI chat answer | 24–65 s | ~7.3 tokens/s generation |
| AI meal parse | 31.7 s (warm) / 50.5 s (timeout) | |
| AI plan generation | >88 s (never finished) | BLOCKED on this hardware |
| Emulator frame times under memory pressure | 1–14 s per frame | Only 1.57 GB free RAM. Recovered after stopping the idle Gradle daemon (+1.3 GB) |
| Backend feature suite | 1709 tests in 235 s | |
| PostgreSQL integration suite | 217 tests in 53 s | |
| Flutter suite | 743 tests in ~84 s | |

## Findings and recommendations
1. **AI capacity is the main performance risk.** At about 7 tokens/s on a 4-core CPU, plan generation cannot meet the 90 s client budget, and chat sits at 24–65 s.
   - Use a GPU or a faster CPU host, or an asynchronous job with streaming or polling for plans.
   - Keep the model warm (`OLLAMA_KEEP_ALIVE`, already in `DEPLOYMENT.md`).
   - Raise the timeouts consistently: classifier ≤ answer ≤ `OLLAMA_TIMEOUT`, and `AI_TURN_DEADLINE` below the app's 90 s.
2. **Run QA with a production-like server** (PHP-FPM, Redis cache) before release-candidate sign-off. The constant 0.5 s per request seen here is an artefact of the dev setup.
3. **Not performed:** Flutter DevTools profiling (frame-build timings, memory) and query `EXPLAIN` plans. Both are recommended for the release-candidate round.
