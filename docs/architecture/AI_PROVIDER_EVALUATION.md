# Spartan AI — provider evaluation (2026-11-04)

> **Superseded (owner decision O, 2026-11-09):** Ollama with `qwen2.5:3b` is the selected runtime. This document is kept as history. See `OLLAMA_RUNTIME.md`.

Researched from official provider pages on 2026-11-04. **Free tiers, limits and model lists change without notice.** Re-verify before launch, and treat every number below as an observation, not a guarantee.

## Summary

| | Groq (recommended default) | Google Gemini API | Ollama (local dev) |
|---|---|---|---|
| Cost | Free plan; Developer plan raises limits | Free tier ("Active project or free trial"); Tier 1 needs billing | Free, self-hosted |
| Egypt | Not region-restricted on the docs pages reviewed (no published region list; **verify at sign-up**) | **Egypt is listed** in the official available-regions page | n/a (local) |
| Limits seen | Per model, e.g. `openai/gpt-oss-120b`: 30 RPM, 1K RPD, 8K TPM, 200K TPD. The table sits under "Free/Developer plan" tabs and the page says the base limits shown are Developer ones, so **free limits may be lower**. Check the org limits page | Not published per model. "Can be viewed in Google AI Studio"; "Specified rate limits are not guaranteed" | Hardware-bound |
| Structured output | **Strict JSON-schema** (constrained decoding) on `openai/gpt-oss-20b`, `openai/gpt-oss-120b`, `qwen/qwen3.8-27b`, `meta-models/muse-spark-open`. No streaming or tool use together with structured outputs. Strict mode: all properties required, `additionalProperties:false`, optional fields as a `null` union | JSON schema response format supported | JSON mode (`format: json` / schema), model-dependent |
| Data use | "By default, Groq does not retain customer data for inference requests." Reliability and abuse logs up to 30 days; **Zero Data Retention** can be enabled in Data Controls | **Unpaid tier:** Google uses content "to provide, improve, and develop" products; "human reviewers may read, annotate, and process your API input and output"; "Do not submit sensitive, confidential, or personal information to the Unpaid Services." Paid tier: not used for improvement | Stays on the machine |
| API | OpenAI-compatible | Native Gemini API (also an OpenAI-compatible endpoint) | OpenAI-compatible `/v1` |

## Decision

1. **Default production provider: Groq** with `openai/gpt-oss-120b` (fallback `openai/gpt-oss-20b`). Reasons:
   - strict JSON-schema output, which the actionable workout and nutrition plans require;
   - no default retention, plus a ZDR option;
   - a usable free plan;
   - an OpenAI-compatible API, which keeps the provider abstraction thin.
   - **Owner action:** create a Groq account, enable **Zero Data Retention**, create an API key, and set `AI_PROVIDER=groq`, `GROQ_API_KEY=…` in `backend/.env` (never in Flutter).
2. **Gemini free tier is NOT used for user conversations.** Its terms allow human review and product-improvement use, and fitness, nutrition and body data is personal. Gemini stays available as a driver for the **paid** tier only (`AI_PROVIDER=gemini`, billing enabled).
3. **Ollama** is the local development driver (`AI_PROVIDER=ollama`), matching the AGENTS.md "Local AI development: Ollama" rule.
4. **No provider configured → AI disabled.** The API returns `503 {code: "ai_unavailable"}` and the app shows an honest "Spartan AI is not connected yet" state. Responses are **never faked**.

## Data minimization (all providers)

- **Allowed in prompts:** the user's own message and conversation, plus optional coarse training context: goal, experience level, training days per week, equipment, units. Profile fields are sent only with explicit, per-feature consent.
- **Never sent:** name, email, phone, payment data, coach identities or other users' data.
- Prompts and responses are stored in our database for conversation history. Provider-side storage depends on the provider settings above.

## Sources

- Gemini available regions: https://aistudio.google.com/docs/available-regions
- Gemini rate limits: https://aistudio.google.com/docs/rate-limits
- Gemini API terms (unpaid vs paid data use): https://aistudio.google.com/docs/terms
- Groq rate limits: https://console.groq.com/docs/rate-limits
- Groq structured outputs: https://console.groq.com/docs/structured-outputs
- Groq data retention: https://console.groq.com/docs/your-data
