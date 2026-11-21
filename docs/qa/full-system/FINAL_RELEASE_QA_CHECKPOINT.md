# Final release QA checkpoint

| Time | Phase | Status | Evidence / note |
|---|---|---|---|
| 2026-11-20 | 0 State audit | DONE | Redmi Note 9 Pro (****c553) authorized; installed `com.onemorerep.mobile` 1.0.0 (1), non-debuggable, byte-identical to signed build SHA-256 `de4a671b…` (`final-release-device-qa/evidence/D02`); cold starts 1.63/1.43/1.41 s, warm 0.16 s, PSS ~122 MB, 0 logcat errors (`D03`) |
| 2026-11-20 | 1 Connection Lost root cause | IDENTIFIED | Release compiled with placeholder `https://api-staging.onemorerep.invalid/api/v1` (never resolves); release requires https; backend is http on laptop loopback. Not a code defect. Fix route approved by owner: temporary Cloudflare quick tunnel (public https, valid TLS) + fresh signed build |
| 2026-11-20 | 1 Wording | FINDING (P3) | Connection Lost screen says "No internet connection" while the phone is online (host unresolvable) |
| 2026-11-20 | 1 Fix verified | DONE | Temporary Cloudflare quick tunnel (cloudflared 2026.11.1, Cloudflare-signed) -> https with Google Trust Services cert; fresh signed release (ALL CHECKS PASSED, APK sha256 6f54b81f..., AAB 4429d753...) installed with install -r, on-device hash verified; app passes the connectivity gate (splash shown, backend logged GET /api/v1/health from the device) |
| 2026-11-20 | 3 Accounts | DONE | f1120: super admin 34, Coach A 35, fixture trainee 36, Coach B 37 (invite), Trainee B 38, Unassigned 39; credentials in backend/storage/app/private/qa-credentials-f1120*.json (git-ignored, owner-only) |
| 2026-11-20 | 14 Device UI | INTERRUPTED | ADB dropped right after launch (tap on Enter not delivered); resume point: splash -> Enter -> register Trainee A |
| 2026-11-20 | USB recovery | APPLIED | Owner-approved: Windows USB selective suspend disabled on the active power plan (AC/DC 1 -> 0; restore with powercfg /setacvalueindex and /setdcvalueindex SCHEME_CURRENT 2a737441-1930-4402-8d77-b2bebba308a3 48e6b7a6-50f5-4782-a5d4-53bb8f07e226 1) |
| 2026-11-20 | Tunnel | STOPPED | Quick tunnel stopped after device QA paused (ADB lost); public URL no longer serves the backend. Resuming device QA needs a new tunnel URL and a rebuild |
