# One More Rep: owner actions required

**Updated:** 2026-11-14 (stabilization phase).
Claude cannot perform these, because each needs your credentials, a legal or business decision, money, hardware, an external account or publication. Each item lists the exact steps. Gap IDs refer to [`ONE_MORE_REP_COMPLETE_RELEASE_GAP_ANALYSIS.md`](ONE_MORE_REP_COMPLETE_RELEASE_GAP_ANALYSIS.md).

**Payment and Google Play billing remain DEFERRED.** Those decisions (G04, D-R5, D-R6) come in the final payment phase and are not listed as actions here.

## A. Do first (protects the work)
| # | Action | Exact steps | Unblocks |
|---|---|---|---|
| A1 | **Commit and push** the roughly 850 uncommitted entries (G01) | Review `git status` and `git diff`; commit in focused commits; push to the remote. Or tell Claude "prepare commits" and review each before pushing | Protection against total loss; CI (`.github/workflows/ci.yml`) starts running after the push |
| A2 | **Create the upload keystore** (G07) | `cd D:\FitnessApp\mobile`, then `powershell -ExecutionPolicy Bypass -File scripts\release\new-upload-keystore.ps1 -KeystoreDir "D:\SecureKeys\OneMoreRep"`. Then make two encrypted offline backups and store the password in a password manager (`docs/release/KEYSTORE_PROCEDURE.md`) | Signed build |

## B. Decisions
| # | Decision | Where | Default until decided |
|---|---|---|---|
| B1 | Data-retention periods and deletion rules D-R1 to D-R10 | `docs/legal/DATA_RETENTION_DECISIONS.md` | Financial and audit records kept indefinitely; personal fitness data deleted immediately; set-revision journal retained |
| B2 | **D-R4:** self-deletion while a coach relationship is active | Same file | Blocked, with a "contact support" message (keeps the rule that only the Super Admin ends relationships) |
| B3 | Approve, edit or have a lawyer review the **Privacy Policy and Terms drafts**; fill every `[OWNER: …]` | `docs/legal/PRIVACY_POLICY_DRAFT.md`, `TERMS_OF_SERVICE_DRAFT.md` | Not published; the app hides the legal links until URLs are configured |
| B4 | AI at launch: provide a GPU or CPU host, or launch with AI disabled (G23) | `docs/operations/PRODUCTION_READINESS.md` | AI disabled when `AI_PROVIDER` is empty |
| B5 | Content imports: exercise guidance as draft (name the operator) and the FNDDS decision (G26/G27) | `docs/release/DATA_IMPORT_REVIEW_2026-11-12.md` | Nothing imported |
| B6 | Confirm the permanent application ID `com.onemorerep.mobile` (G37) | `mobile/android/app/build.gradle.kts` | Unchanged |
| B7 | Approve the generated launcher artwork, or supply final artwork (G36) | `mobile/BRAND_ASSETS.md` | Generated artwork |
| B8 | Error-tracking provider (for example Sentry), before Claude adds the dependency (G20) | `docs/operations/PRODUCTION_READINESS.md` "Monitoring" | None installed |

## C. Credentials and local test access
| # | Action | Exact steps |
|---|---|---|
| C1 | **Super Admin token** for coach and admin live tests (G14/G17). You said in this session that you would run it | `powershell -ExecutionPolicy Bypass -File docs\qa\fixtures\admin-token.ps1`, run from `D:\FitnessApp`. The token is written to `docs\qa\fixtures\admin-token.txt` (git-ignored). Tell Claude when it exists; never paste it in chat |
| C2 | Admin and coach web dashboard credentials for browser QA (G17) | Sign in yourself during a browser session, or provide synthetic fixture accounts |

## D. Money, accounts, infrastructure (production)
| # | Action | Steps |
|---|---|---|
| D1 | Hosting: Linux VPS or PaaS with PHP 8.4+, nginx and TLS (G09) | Follow `docs/operations/DEPLOYMENT.md` and fill `docs/operations/env.production.template` **on the server** |
| D2 | Production PostgreSQL with backups (G10) | Nightly `pg_dump` plus off-site copies; monthly restore drill (`PRODUCTION_READINESS.md`) |
| D3 | Domain and DNS | API domain plus pages for Privacy, Terms and `/account/delete` |
| D4 | Transactional mail provider (G11) | Set the `MAIL_*` values on the server |
| D5 | Cron plus supervised workers (G18) | `PRODUCTION_READINESS.md` "Required cron and workers" |
| D6 | Uptime and error monitoring accounts (G20) | Same document, "Monitoring" |
| D7 | Publish the approved Privacy Policy, Terms and the account-deletion page on the production domain (G03/G05) | After B3 and D1–D3 |

## E. Hardware and Google Play (billing excluded)
| # | Action | Steps |
|---|---|---|
| E1 | Two physical Android phones, one on Android 13 or later and one on Android 10–12 (G13) | Enable USB debugging, connect, run `docs\qa\real-device\device-preflight.ps1`, then `docs\qa\REAL_PHONE_TEST_CHECKLIST.md` |
| E2 | Signed build (G08) | `cd D:\FitnessApp\mobile`, then `powershell -ExecutionPolicy Bypass -File scripts\release\build-release.ps1 -ApiBaseUrl "https://<api>/api/v1" -TermsUrl "https://<site>/terms" -PrivacyUrl "https://<site>/privacy"`. It must end with "ALL CHECKS PASSED" |
| E3 | Play developer account (G15) | A personal account needs a closed test with **12 or more testers opted in for 14 consecutive days** before production access |
| E4 | Play Console App content (G16) | Privacy policy URL, account-deletion URL, data safety form, content rating questionnaire, Health apps declaration, target audience and ads, store listing EN/AR, phone screenshots, feature graphic 1024×500, and the "not a medical device" disclaimer in the description. Claude can draft the texts on request |
