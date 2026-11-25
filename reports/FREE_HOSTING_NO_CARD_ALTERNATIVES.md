# One More Rep — free hosting without a payment card (research, corrected 2026-11-25)

**Correction:** the first version of this report recommended alwaysdata Free, with Choreo as second choice. Both are withdrawn.
- **alwaysdata:** the owner found, and alwaysdata's official pages confirm, that the Free plan forbids 24/7 services and commercial use, that services need a paid plan, that Docker is Private Cloud only, and that accounts without a card stay in Restricted Mode.
- **Choreo:** its Developer tier became a 14-day trial on 22 June 2026, and billing details are required to start it.

**Scope:** research only. Nothing was registered or deployed, and no DNS, database or configuration was changed. GitHub `staging` stays at `d07540d`; the laptop fallback staging keeps running; Neon is untouched.

**What the backend needs** (all at once, with no card and no trial):
- a persistent Laravel process on **PHP ≥ 8.4.1** (the lock file uses Symfony 8.1);
- a queue worker and a scheduler;
- outbound TLS connections to the **existing Neon project (AWS eu-central-1)**;
- a stable HTTPS URL for Build 9;
- documented free limits;
- terms that allow this use (a QA staging environment for an unreleased commercial app);
- a credible operator.

## Conclusion
**No credible provider currently offers genuinely free, no-card, persistent backend hosting that meets these requirements.** Every option fails on at least one of these:
- needs a card;
- is a time-limited trial or credits;
- serverless or static only;
- sleeps or is capped below 24/7;
- forbids commercial use;
- has terms that can't be verified.

**The safest architecture without paid services is the current laptop staging with a stable tunnel URL** (see "Recommended interim architecture" below). Stable URL options: Tailscale Funnel, or ngrok as a backup.

## Classification of everything checked

### 1. Static hosting only (cannot run Laravel)
- **DigitalOcean App Platform free:** 3 static apps; any process app is paid.
- **Cloudflare Pages:** its functions count against Workers limits.
- **Azure Static Web Apps Free.**

### 2. Serverless functions (no persistent process, no queue worker; PHP missing or unofficial)
| Provider | Why not |
|---|---|
| Cloudflare Workers | no card, but 10 ms CPU per request and no PHP runtime |
| Vercel Hobby | Hobby is restricted to "non-commercial, personal use only"; PHP only through a community runtime |
| Deno Deploy, Netlify Free | no PHP; idle apps shut down; Netlify's credits are capped |
| Wasmer Edge | free plan with 6 compute hours a month, "for personal, noncommercial projects"; PHP compiled to WebAssembly; young platform |
| AWS Lambda | card required |

### 3. Temporary trials or credits (excluded as a main solution)
| Provider | Terms |
|---|---|
| Choreo / WSO2 Developer Platform | 14-day trial since 22 June 2026, billing details required (owner-verified); the pricing page shows only "Start 2 Week Free Trial", Team at US$150 per component a month, and Enterprise |
| Railway | 30-day trial with a one-time $5; after it, the free plan gives $1 of usage a month, and services stop when it's spent ("covers a cron job and little else") |
| Laravel Cloud | first month free, then paid |
| Fly.io | without a card, $1 for 7 days; the $5 free plan needs a card |
| Google Cloud, AWS, Azure | credits for 30–90 days or 6 months; card required |
| Koyeb | Pro trial; free use needs a card ($29 pre-authorization) |

### 4. Free plans with a card, a paid plan, or a payment method required
| Provider | Requirement |
|---|---|
| Render | the owner was asked for card verification on 2026-11-25. A third-party survey says Render's free tier normally needs no card, so the prompt may depend on the account or the (Docker) service type. Either way it isn't available to us |
| Koyeb | "We require a credit card … $29 pre-authorization hold" (official FAQ) |
| Northflank | the billing docs say "all users must add a payment method to start creating resources … regardless of plan selection"; the pricing page's "No card needed" contradicts this |
| Hugging Face Spaces | "Gradio and Docker Spaces … require a paid plan to create: PRO for personal accounts" |
| Oracle, Google Cloud, AWS, Azure VMs; Heroku; every VPS provider (DigitalOcean, Hetzner, Vultr, Linode, Scaleway, OVHcloud, Contabo, netcup) | card or paid plan |

### 5. Free with no card, but not a persistent backend for this app
| Provider | No card | Blocking issue |
|---|---|---|
| **alwaysdata Free** | registration without a card, but without a card the account stays in **Restricted Mode** (stricter HTTP filtering, email limits) | the Free plan forbids "generic programs that need to run 24/7 without any user interaction (the services)" and use "for commercial/lucratives goals"; 24/7 services are "available from the Small plan" (paid); **Docker only on Private Cloud**; a free profile is suspended automatically after an unstated number of days without logging in. An older restrictions page also listed remote database connections (search excerpt; that page now returns 404) |
| **Back4App Containers** | "no credit card required" | free use is capped at **600 server hours a month, build time included**, so it can't run 24/7 (a month has 720–744 h); free containers are "blocked" when the cap is exceeded; **USA region only** (about 90–100 ms per query to Neon in Frankfurt, est.); meant for "exploring tech, personal projects"; sleep, commercial-use and suspension terms not published |
| **Zeabur Free (Serverless)** | "no credit card required" | services **sleep when idle**; "Serverless plans are restricted to non-commercial use only"; free users can be terminated immediately for unfair use; monthly credit "varies by account status" (undocumented) |
| **Serv00** (free shell hosting, FreeBSD, EU) | "completely free, no ads", described as "a non-profit initiative"; card not stated | technically capable: PHP 5.6–8.5, 512 MB RAM, 15 processes, 3 GB disk, cron, "run your own software", 3 TCP/UDP ports, free Let's Encrypt, `login.serv00.net` subdomain. But its **terms of service could not be read** (the page returns the homepage), so commercial use, background-process rules, outbound PostgreSQL and suspension are **unverified**. A 90-day login rule (account and data deleted) is reported only second-hand. Small operator (hostUNO / ADMIN.NET.PL S.C., Tarnów, Poland), no SLA. **Not recommended** while its terms can't be confirmed |
| **InfinityFree** (free shared PHP) | free | no SSH or Composer and no long-running worker; a forum thread reports outbound PDO_PGSQL connections to an external PostgreSQL failing; only forum sources, no official KB found |

## Recommended interim architecture (no paid services)
Keep the backend on the laptop, which already runs everything the app needs:
- persistent Laravel;
- the queue worker and scheduler in restart loops;
- a persistent disk;
- the connection to Neon.

Fix its weakest part, the **Cloudflare quick tunnel**. Cloudflare says Quick Tunnels are "intended for testing and development only", with "no uptime guarantee", a 200 in-flight request limit (429 above it), and a new random URL after every restart. That last point forces an app rebuild each time.

**1. Use a stable tunnel hostname.** Neither option needs a card or a domain.
- **Tailscale Funnel (preferred):**
  - free Personal plan ("free forever … for non-commercial use");
  - "available for all plans";
  - automatic valid HTTPS certificates on `https://<device>.<tailnet>.ts.net`, which stays the same while the device and tailnet names don't change (inferred, not stated in the docs);
  - caveats: "currently in beta", "non-configurable bandwidth limits" (not published), and only ports 443, 8443 and 10000.
- **ngrok free (backup):**
  - one auto-assigned dev domain, stable for the account;
  - caveats: **1 GB a month of outbound data**, 3 endpoints, 4,000 requests a minute.
- Both are personal or development grade: fine for internal QA, not for real users.

**2. Build 9 for the stable URL** (`-ApiTimeoutSeconds 90`), so the app doesn't need a rebuild after every laptop restart.

**3. Keep the laptop reliable:**
- start the staging automatically after a reboot (scheduled task);
- no sleep while plugged in;
- keep the documented PID-file handling for reboots;
- watch `/api/v1/health`.

**4. Protect Neon's free compute.** While the laptop staging runs, its worker polls every 3 s and its scheduler runs every minute, so Neon never pauses. That is about 6 CU-hours a day at 0.25 CU, which would use up the 100 CU-hour monthly allowance in about 16 days (estimate; the Neon console's Usage page shows the real figure). Options, all owner decisions:
- (a) run the staging only during QA sessions;
- (b) a reviewed change that stops the idle polling when nothing needs it, for example skipping the every-minute Paymob retry task while Paymob is off and running the queue only on demand.

Neither has been done.

**5. Security stays as today:**
- API-only router, strict host check and rate limits;
- the tunnel's local proxy must be the only trusted proxy, checked with `qa_xff_burst.py` after switching;
- no secrets in Git;
- the laptop must stay patched, because it serves the internet through the tunnel.

**What each step needs from the owner:**
- install Tailscale and sign in (no card);
- enable MagicDNS and HTTPS for the tailnet;
- approve a reviewed change that makes the start script open the Funnel instead of the quick tunnel.

Then Build 9 is built for the `*.ts.net` URL.

## If money becomes available later (for comparison only)
- The **Render deployment is fully prepared** on `staging` (`d07540d`: reviewed Blueprint, Docker image, health-check fix, guides). It needs only a card for verification; the service itself stays on the free plan.
- A small paid VPS or PaaS, about US$4–6 a month, would remove the laptop dependency entirely.

## Sources (read 2026-11-25)
- alwaysdata: suspension and free-plan restrictions https://help.alwaysdata.com/en/docs/admin-billing/profile/suspension/ ; Restricted Mode https://help.alwaysdata.com/en/docs/admin-billing/profile/restricted-mode/ ; plan comparison (services from Small, Docker on Private Cloud) https://help.alwaysdata.com/en/docs/admin-billing/billing/choose-its-paas/ ; older restrictions page (now 404) https://help.alwaysdata.com/en/accounts/public-cloud-restrictions ; pricing https://www.alwaysdata.com/en/pricing/
- Choreo / WSO2: pricing (2-week trial, Team, Enterprise) https://choreolabs.com/choreo/pricing/ ; FAQ https://choreolabs.com/engineering-platform/developer-platform/docs/references/faq/
- Serv00: https://serv00.com/ ; docs https://docs.serv00.com/ ; second-hand 90-day rule https://lowendtalk.com/discussion/comment/3639933/
- Back4App: https://www.back4app.com/pricing/container-as-a-service , https://www.back4app.com/containers
- Zeabur: https://zeabur.com/docs/en-US/pricing/free-plan , fair use https://zeabur.com/docs/en-US/compliance/fair-use-guidelines , free quota https://zeabur.com/docs/subscription/free-quota
- Wasmer: https://wasmer.io/pricing , https://wasmer.io/php-hosting
- Railway: https://docs.railway.com/pricing/free-plan , https://docs.railway.com/pricing/free-trial
- Koyeb: https://www.koyeb.com/docs/faqs/pricing
- Northflank: https://northflank.com/pricing , https://northflank.com/docs/v1/application/billing/pricing-on-northflank
- Hugging Face: https://huggingface.co/docs/hub/en/spaces-overview , https://huggingface.co/pricing
- InfinityFree (forum only): https://forum.infinityfree.com/t/pdo-pgsql-outbound-connection-to-external-postgresql-database-fails/120562
- Cloudflare Quick Tunnels: https://developers.cloudflare.com/cloudflare-one/networks/connectors/cloudflare-tunnel/do-more-with-tunnels/trycloudflare/ , https://developers.cloudflare.com/tunnel/get-started/quick-tunnels/
- Tailscale: Funnel https://tailscale.com/kb/1223/funnel ; pricing https://tailscale.com/pricing
- ngrok free plan limits: https://ngrok.com/docs/pricing-limits/free-plan-limits
- Third-party survey used only to discover candidates (checked Sept 2026, updated 23 Nov 2026): https://flaviocopes.com/hosting-free-tiers/
