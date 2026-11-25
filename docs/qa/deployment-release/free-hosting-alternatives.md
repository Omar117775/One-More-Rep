# Permanent free hosting alternatives (no credit card) — research 2026-11-22

Requirements: Laravel 13 / PHP ≥ 8.4.1 with `pdo_pgsql`, `bcmath`, `zip`; outbound TLS to Neon on port 5432; HTTPS; Composer;
a way to run migrations; ideally a scheduler/worker; **no card at signup**. **None of these is validated yet.**
Validating means deploying the real backend and passing `/api/v1/health`, login and a DB write. That needs the owner to create an account first.

| Provider | Card at signup | PHP / Laravel | RAM / CPU | Storage | Sleep | Postgres to Neon | Deploy | Fit |
|---|---|---|---|---|---|---|---|---|
| **alwaysdata** (Free) | Not required (per freetier.co) | Native PHP (versions selectable), managed PostgreSQL included | ~256 MB / 0.25 CPU (third-party figure) | 1 GB (some older docs say 100 MB) | Not documented as sleeping | Outbound 5432 not confirmed | SSH/Git: free-plan SSH is disputed between sources | **Best candidate to validate.** Personal-use terms; the public-cloud restrictions page forbids daemons over SSH, so the scheduler/worker may need its "scheduled tasks" feature |
| **Wasmer Edge** (Free) | Not required (vendor page) | Laravel template, PHP compiled to WebAssembly | Serverless | Ephemeral | Scale to zero | Extension support (`pdo_pgsql`) unverified | Git / CLI | Promising but exotic runtime; high validation risk |
| **Hugging Face Spaces** (Docker, CPU basic) | Not required | Any (Docker); our `backend/Dockerfile` would fit | 2 vCPU / 16 GB (official) | 50 GB, not persistent | After 48 h idle | Outbound allowed generally | Git push to Space | 2026 forum reports of CPU-basic quota limits and restrictions; the platform is meant for ML demos, so a ToS fit is doubtful. Not recommended |
| **SnapDeploy** (Free) | Not required (one 2026 source) | Docker | 512 MB / 0.25 vCPU | ? | ? | ? | Docker | Single unverified source; unknown vendor. Not recommended without more evidence |
| Render (Free) | **Asked for card verification** in practice (owner, 2026-11-22), despite marketing | Docker | 512 MB | Ephemeral | 15 min | Yes | Blueprint | Excluded by the owner |
| Koyeb, Fly.io, Railway, Northflank, Oracle Cloud, Google Cloud Run, Azure | Card required (roundups / known policy) | — | — | — | — | — | — | Excluded |
| cPanel shared free hosts (InfinityFree etc.) | No | PHP, but typically no Composer/SSH, outbound DB ports blocked, a JS bot-challenge breaks API clients | — | — | — | Usually blocked | FTP | Unsuitable for a mobile API |

## Recommendation
Keep **local staging + Cloudflare quick tunnel** for active QA; it costs nothing and is fully under the owner's control.
For a permanent free staging, **validate alwaysdata first**. With the owner's account, check: PHP 8.4+ with `pdo_pgsql`, Composer over SSH,
outbound 5432 to Neon with TLS, an HTTPS default subdomain, and a cron/scheduled task for `schedule:run`.
Migrate only if all of those pass; the Render Docker files remain for any card-enabled host later.

Sources: deployhq.com free PHP hosting 2026; wasmer.io/laravel-hosting; snapdeploy.dev free backend hosting 2026; huggingface.co/docs/hub/spaces-overview
and 2026 HF forum threads on CPU-basic quotas; freetier.co (alwaysdata); help.alwaysdata.com plan and restriction pages. The figures are third-party
unless noted and change often.
