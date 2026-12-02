# Spartan AI / AI Coach — provider evaluation

> **Current decision (2026-12-02, owner):** primary provider **xAI Grok** (`AI_PROVIDER=xai`), automatic fallback
> **Groq** (`AI_FALLBACK_PROVIDER=groq`, free plan). Local Ollama is **removed**. The previous decisions (Groq default
> 2026-11-04, Ollama `qwen2.5:3b` 2026-11-09) are history; see the end of this file.

Researched on 2026-12-02 from the official provider documentation (links below). **Prices, free tiers, model names and
limits change without notice.** Re-verify in the provider consoles before launch and treat every number as an
observation, not a guarantee.

## xAI (Grok) — findings, 2026-12-02

| Question | Finding |
|---|---|
| Free tier / credits | **No free tier and no signup credit** on the current billing page: it describes only *prepaid credits* and *monthly invoiced billing* (plus an optional promo code). The older "$150/month for opting in to data sharing" program is not mentioned in the docs any more; third-party guides from mid/late 2026 say to treat it as ended unless the console offers it. **Using Grok needs prepaid credits (a payment card).** |
| Models and prices (per 1M tokens, input / output, prompts under 200k tokens) | `grok-4.7` $2.00 / $6.00 (500k context, most capable); `grok-4.6`, `grok-4.5` $2.00 / $6.00; `grok-4.3`, `grok-4.20-0309-reasoning`, `grok-4.20-0309-non-reasoning`, `grok-4.20-multi-agent-0309` $1.25 / $2.50 (1M context). Prompts of 200k tokens or more cost double. |
| Rate limits (Tier 0, $0 spend) | Per model: `grok-4.3` / `grok-4.20-*-reasoning|non-reasoning` 37 requests/s and 10M tokens/min; `grok-4.7/4.6/4.5` 150 req/s, 50M TPM. HTTP 429 when exceeded. Tier 1 from $50 cumulative spend. Far above our needs; **cost is the real limit**. |
| JSON structured output | Yes. JSON schema (`json_schema`) and `json_object`; "guaranteed to match your schema" for supported schema features. Documented on the Responses API; the Chat Completions endpoint (`/v1/chat/completions`) still exists and is called "legacy" in the docs. |
| Tool / function calling | Yes (custom tools, parallel calls on by default, up to 1,000 tools per request). |
| OpenAI compatibility | Yes: base URL `https://api.x.ai/v1`, OpenAI SDK compatible; `/chat/completions` (legacy) and `/responses`. |
| Streaming | Yes, Server-Sent Events (`"stream": true`) for all text models. |
| Arabic / Egyptian Arabic | No official Arabic benchmark from xAI. A 2026 human-graded study (103 prompts, 70 Egyptian) scored `grok-4.3` clearly positive but **weaker than the best model** on Egyptian linguistic and cultural prompts. Treat Egyptian dialect quality as *acceptable, to be checked with our own prompts*; our answers are grounded in our libraries and post-processed, which reduces the risk. |
| Training on our data | Not confirmed from xAI's legal pages (they refuse automated access, HTTP 403). Third-party summaries of xAI's API FAQ say API inputs/outputs are **not used for training unless the team opts in to data sharing**. They also say requests are kept for **30 days** for abuse monitoring, and that zero data retention is self-serve per team. The (former) data-sharing credit program **did** give xAI the right to use requests, and reportedly could not be undone. **Owner action:** in the xAI console, confirm data sharing is **off** and consider enabling zero data retention. Never opt in to data sharing for this product: it sends health and fitness data. |

## Decision

1. **Primary: xAI `grok-4.20-0309-non-reasoning`** (`XAI_MODEL`, configurable).
   - It is in the cheapest price tier ($1.25 / $2.50) with a 1M-token context.
   - "Non-reasoning" means no hidden reasoning tokens. Those are billed and slow down every chat turn.
   - Switch to `grok-4.3` or `grok-4.7` by changing `XAI_MODEL` only, if quality on Arabic prompts is not good enough.
   - Called through the OpenAI-compatible `/v1/chat/completions` endpoint, so the existing `OpenAiCompatibleProvider` (strict JSON schema, timeouts, one retry) is reused without a new package.
2. **Automatic fallback: Groq `openai/gpt-oss-120b` on the free plan** (`AI_FALLBACK_PROVIDER=groq`).
   - Groq is used when Grok times out, returns 5xx or 429, or reports exhausted credits (402/403 with a quota or billing body).
   - Groq is chosen over the Gemini free tier and OpenRouter `:free` models for three reasons:
     - **It does not retain inference data by default** and offers Zero Data Retention. The Gemini unpaid tier uses content to improve Google products, with possible human review, which is unacceptable for health data. OpenRouter free models are routed to varying providers, some of which log prompts.
     - Strict JSON-schema output.
     - A real free plan without a card: about 30 requests/min, 1,000 requests/day, 8K tokens/min and 200K tokens/day for this model. Check the console limits page.
3. **During the Render test phase, Groq may be the primary provider** if the owner cannot add a card to xAI yet: `AI_PROVIDER=groq` and an empty `AI_FALLBACK_PROVIDER`. Switching providers is configuration only.
4. **No provider configured → AI disabled** (503 `ai_unavailable`). Answers are never faked.
5. **Gemini** stays available as a driver only with `GEMINI_PAID_TIER=true` (paid tier), as before.

## Expected cost (Grok primary)

One chat turn = one classifier call (about 1,500 input tokens / 60 output) plus one answer call (about 3,000 input
tokens with grounding / 400 output). That is about 4,500 input and 460 output tokens:
`4,500 × $1.25/1M + 460 × $2.50/1M ≈ $0.0068` per turn (prompt caching lowers it).

| Usage | Turns/day | Approx. cost/month |
|---|---|---|
| Testing (a few testers) | 50 | ≈ $10 |
| Early launch (≈100 active trainees × 3 turns) | 300 | ≈ $61 |
| Default global ceiling (`AI_LIMIT_GLOBAL_PER_DAY=800`) | 800 | ≈ $163 (hard cap) |

The `AI_TOKEN_BUDGET_PER_DAY` (default 150,000 tokens ≈ $0.25/day) is the spend guard. Raise it deliberately once
real usage is known. Fallback calls on the Groq free plan cost $0.

## Data minimization (all providers)

- **Sent:** the trainee's own message and conversation, coarse context (goal, experience, days per week, equipment, units). Also backend-retrieved facts the trainee is allowed to see: exercise-library records, food-database values, and **their own** active workout/nutrition plan summary (`AI_COACH.md`).
- **Never sent:** name, email, phone, payment data, coach identities, body measurements history, other users' data.
- Provider failures are logged as `{provider, status}` only; no prompt or answer text is logged.

## Sources (read 2026-12-02)

- xAI models and pricing: https://docs.x.ai/docs/models (redirects to https://docs.grok.com/docs/models)
- xAI billing (prepaid / invoiced, no free tier listed): https://docs.grok.com/docs/key-information/billing
- xAI rate limits: https://docs.grok.com/docs/key-information/consumption-and-rate-limits
- xAI structured outputs: https://docs.grok.com/docs/guides/structured-outputs
- xAI function calling: https://docs.grok.com/docs/guides/function-calling
- xAI streaming: https://docs.grok.com/docs/guides/streaming-response
- xAI free-credit status (third party, Nov 2026): https://freakyjolly.com/how-to-get-grok-api-key/ and https://toolfreebie.com/grok-api-free-credits/
- xAI data-sharing / training / 30-day retention (third-party summaries of xAI's FAQ): https://www.deai.org/news/does-xai-grok-train-on-your-data , https://meetily.ai/blog/which-ai-providers-train-on-your-data , https://pirouter.ai/blog/does-your-llm-provider-train-on-api-data
- Egyptian Arabic evaluation including grok-4.3: https://arxiv.org/pdf/2607.00139
- Groq rate limits: https://console.groq.com/docs/rate-limits
- Groq data retention: https://console.groq.com/docs/your-data
- Gemini free tier data use: https://ai.google.dev/gemini-api/docs/pricing and https://www.cloudzero.com/blog/gemini-pricing/

## History

- 2026-11-04: Groq `openai/gpt-oss-120b` default, Gemini paid-only, Ollama for local development.
- 2026-11-09: Ollama `qwen2.5:3b` selected as runtime (`OLLAMA_RUNTIME.md`, now historical). Measured on the dev laptop at about 7 tokens/s, so plan generation timed out (`docs/qa/full-system/AI_INTEGRATION_REPORT.md`). This is one reason it was replaced.
- 2026-12-02: Ollama removed; xAI Grok primary, Groq fallback (this document).
