# Hosted read-only smoke test, 2026-12-03

- **Target:** `https://one-more-rep-psi.vercel.app`, the current Vercel deployment.
- **What is deployed:** the last pushed `staging`. The local commits and today's uncommitted work are **not** on it.
- **Scope (approved by the owner):** `/api/v1/health`, public endpoints and validation-only calls. No login, no account, no data written.
- **Client:** curl with a generic user agent. 23 requests in total, all well under the rate limits.

## API

| Request | Expected | Result |
|---|---|---|
| `GET /api/v1/health` (cold) | 200 | ✅ 200 in 3.9 s (scale-to-zero wake-up). Body `{"status":"ok","service":"one-more-rep","api":"v1"}` |
| `GET /api/v1/health` (warm) | 200 | ✅ 200 in 0.38 s |
| `POST /auth/login` `{}` | 422, no oracle | ✅ 422 `validation_failed` (email, password) |
| `POST /auth/login` with a malformed email | 422 | ✅ 422 |
| `POST /auth/register` `{}` | 422, nothing created | ✅ 422 (name, email, password…) |
| `POST /auth/forgot-password` `{}` | 422, no mail sent | ✅ 422 |
| `POST /auth/reset-password` `{}` | 422 | ✅ 422 (token, email, password) |
| `GET /auth/me`, `/exercises`, `/foods`, `/admin/users`, `/payments/1` without a token | 401 | ✅ 401 `unauthenticated` on all five. No 403 or 404, so whether an id exists can't be probed through the answer. |
| `POST /vouchers/validate` and `GET /does-not-exist` | 404 JSON | ✅ 404 `not_found` |

## Web

| Request | Expected | Result |
|---|---|---|
| `GET /login`, `/privacy`, `/terms` | 200 | ✅ 200. Rendered in Arabic: the default locale when no `omr_locale` cookie is set. |
| `GET /admin/dashboard`, `/coach/dashboard`, `/admin/vouchers` as a guest | 302 → `/login` | ✅ |
| `GET /admin`, `/coach` (no index route) | 404 | ✅ Branded 404 page |

## Headers (`/api/v1/health`)

- **Present:**
  - `Strict-Transport-Security: max-age=63072000; includeSubDomains; preload`
  - `X-Content-Type-Options: nosniff`
  - `X-Frame-Options: DENY`
  - `Referrer-Policy: strict-origin-when-cross-origin`
  - `X-RateLimit-Limit: 60`
- **Absent:** `X-Powered-By`, which is correct.

## Findings

- No failures.
- Cold start is about 4 s, as expected for Vercel's container runtime scaling to zero after 5 minutes.
- Not covered here (needs accounts; this is the hosted E2E run, waiting for the owner's "go"): authenticated flows, role isolation, vouchers, the mock payment path.
