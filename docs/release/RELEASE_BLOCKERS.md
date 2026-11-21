# One More Rep: release blockers

**Date:** 2026-11-14
**Source:** [`ONE_MORE_REP_COMPLETE_RELEASE_GAP_ANALYSIS.md`](ONE_MORE_REP_COMPLETE_RELEASE_GAP_ANALYSIS.md), section 9. Audit only; nothing was changed.

**Overall:** functionality PARTIALLY READY · infrastructure NOT READY · Google Play NOT READY. **Not releasable today.**

## P0: must be fixed before any release, including closed testing (15)
| ID | Blocker | Who | Unblocked by |
|---|---|---|---|
| G01 | 830 uncommitted entries and 22 unpushed commits exist only on this laptop | Owner (approval) | Review, commit and push |
| G02 | **No account deletion** in the app (Play policy; deactivation does not count) | Claude, after the owner's retention decision | Deletion and anonymization design, API, Flutter, admin, tests, security review |
| G03 | No public account-deletion web link (required in the Data safety form) | Claude builds; owner hosts | Production domain |
| G04 | **Payments-policy conflict:** digital subscriptions are sold via manual Vodafone Cash in the app; Play requires Play Billing for digital subscriptions unless exempt | Owner and legal | Decision: Play Billing, no in-app purchase or steering, or a documented exemption |
| G05 | No published Privacy Policy or Terms | Owner (Claude can draft) | Legal text and hosting |
| G06 | Privacy and terms links missing after sign-in | Claude | Small change |
| G07 | No permanent upload keystore (`D:\SecureKeys\OneMoreRep` is empty) | Owner | Enter the password; back up |
| G08 | No signed, verified AAB/APK | Claude, after G07, G05 and G09 | `build-release.ps1` |
| G09 | No production API host, domain or TLS | Owner (account, money) | Provider choice |
| G10 | No production PostgreSQL or backups | Owner | Provider choice |
| G11 | No production mail, so verification and reset emails cannot be sent | Owner | Provider account |
| G12 | 8 dependency advisories (`composer audit`) | Claude (approval) | Patch-level `composer update`, then the suites |
| G13 | 0 / 27 real-phone checks | Owner (hardware) | Two Android phones |
| G14 | Coach, payment, receipt and expiry journeys never run live | Owner token, then Claude | `admin-token.ps1`, fixtures, expiry decision |
| G15 | No Play developer account; a new personal account needs 12 testers × 14 days of closed testing | Owner | Account and testers |

## P1: must be fixed before the production launch (22)
| ID | Item |
|---|---|
| G16 | Play declarations: data safety, content rating, health apps, target audience, medical disclaimer, listing EN/AR, screenshots, feature graphic |
| G17 | Browser QA of the Super Admin and coach dashboards |
| G18 | Supervised queue workers (default and `database-ai`), and cron for the scheduler |
| G19 | Persistent private file storage and backup (payment evidence) |
| G20 | Error tracking, uptime monitoring and alerts |
| G21 | Backup restore drill |
| G22 | Deployment and rollback rehearsal |
| G23 | AI hosting decision (GPU or CPU latency), or launch with AI disabled |
| G24 | Cold-model first chat turn fails (L6) |
| G25 | Dev DB: apply `ai_plan_requests` and run R19 |
| G26 | Exercise guidance import and coach review |
| G27 | Arabic food names, staples, FNDDS decision |
| G28 | Data-retention policy |
| G29 | Penetration test or DAST |
| G30 | Release-build performance on real phones |
| G31 | Password-reset completion end to end |
| G32 | Arabic-keyboard digits on a real phone |
| G33 | Live verification of nutrition-plan generation |
| G34 | Admin handling of deletion and export requests |
| G35 | Retention and access policy for payment evidence |
| G36 | Owner design sign-off and final launcher artwork |
| G37 | Confirm the permanent application ID `com.onemorerep.mobile` |

The P2 and P3 items (25) are in the main report.

## Critical path (calendar)
1. G04 decision, G07 keystore, G09–G11 infrastructure.
2. Signed build (G08), alongside G02, G06 and G12.
3. Device QA (G13, G14).
4. Internal track, then a **closed test of at least 14 days** (G15).
5. Production application, then Play review (usually 7 days or less).
