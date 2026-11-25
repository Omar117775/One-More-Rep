# Free-tier limitations and operational risks (checked 2026-11-21)

Sources were checked on 2026-11-21: Render free docs (render.com/docs/free), Neon plan docs and FAQ (neon.com/docs/introduction/plans,
neon.com/faqs/free-plan-limits-and-quotas), and Codemagic pricing docs (docs.codemagic.io/billing/pricing). Providers change these limits
often; the Neon pages even disagree with each other, so recheck before relying on a number.

| Provider | Limit | Impact on One More Rep staging | Mitigation |
|---|---|---|---|
| Render | Free web service **spins down after 15 min** without inbound traffic; the next request triggers a cold start (tens of seconds; measured in backend-smoke-tests.md) | The first app launch after idle may hit the connection timeout and show Connection Lost; Retry succeeds once awake | Open `/api/v1/health` before a test session; the mobile Retry button |
| Render | **750 free instance hours per workspace per month**; suspended when exhausted | One always-on service fits in a 31-day month; a second free service would not | Keep only one free service; don't run keep-alive pings unnecessarily |
| Render | **Ephemeral filesystem**: lost on every deploy, restart or spin-down | Uploaded exercise images, knowledge documents and legacy payment evidence disappear | QA doesn't depend on uploads; production needs object storage (S3/R2), not implemented here |
| Render | No shell, no background-worker or cron services on free | Queue worker and scheduler run inside the web container, **only while it is awake**: checkout expiry, webhook retry and subscription sync sweeps pause during sleep and catch up on wake | Acceptable for staging; production needs a real worker and cron |
| Render | Free services may be restarted at any time | A restart reruns migrations (no-op) and recaches config | — |
| Render | Free Render Postgres **expires** (30 days per official docs) | Not used | Neon is used instead |
| Neon | Compute **scales to zero after 5 min** idle (fixed on free) | Adds roughly 0.5–2 s to the first query after idle, on top of the Render cold start | — |
| Neon | Free compute quota per project per month (100 CU-hours per the Oct 2026 FAQ) | Ample for staging QA | — |
| Neon | Free storage cap (0.5–1 GB per project; sources disagree) | Schema plus catalogs are small; the full USDA FNDDS import is large | Import Foundation Foods only |
| Neon | Point-in-time restore window is limited on free | Rollback horizon is short | Additive migrations only; Neon branch restore |
| Mailtrap | Free sandbox has a small monthly email quota | Enough for QA verifications and resets | — |
| Codemagic | **500 free macOS M2 minutes per month** (personal account only; teams excluded) | One iOS build takes roughly 10–20 min | Manual triggers only (`triggering.events: []`) |
| Apple (free Apple ID) | Personal-team signing: app valid **7 days**, max 3 sideloaded apps, 10 App IDs per 7 days, no TestFlight, iPhone must be in **Developer Mode** | Reinstall weekly; TestFlight needs the paid Apple Developer Program | Owner decision; not purchased |
| AI | No free hosting for Ollama in this architecture | Staging AI answers 503 `ai_unavailable` | Optional later: the code also supports `AI_PROVIDER=gemini` or `groq` free-tier keys (owner's choice, not configured) |
