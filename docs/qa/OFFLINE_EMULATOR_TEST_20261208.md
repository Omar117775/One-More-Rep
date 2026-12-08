# Offline test on the emulator: 2026-12-08

Environment: emulator Pixel 7 API 35, debug build of the current offline work (uncommitted), against the local E2E server `10.0.2.2:8010`. Not tested against Neon/Vercel.
Offline was simulated with airplane mode. Every check that "it reached the database once" was made through the API (GET) after each sync. No database command was run.
Accounts:
- A = `qa-trainee-e2e1203` (has a coach program, no nutrition plan).
- B = `qa-tracker-162134` (has a nutrition plan).

Screenshots: `docs/qa/e2e/evidence/offline-20261208/` (01–11).

## Results

| # | Test | Result |
|---|---|---|
| 1 | Offline (A): start a workout, finish 3 of 4 sets, end the session | ✅ "Saved on this phone, it will sync when the connection returns" (01, 02) |
| 2 | Close and reopen the app while still offline | ✅ The session stays in the queue (but see bug 1 before the fix) |
| 3 | Back online | ✅ One session (#2) with 4 sets, 3 of them completed (03) |
| 4 | Offline and online again, plus restarting the app | ✅ Still 2 sessions in total, no duplicate |
| 5 | Offline (B): mark Dinner "Eaten" and add 250 ml water | ✅ Both show "Waiting to sync" (04) |
| 6 | Back online | ✅ Dinner = eaten, water 2750 → 3000 exactly once |
| 7 | Food offline (search while online, then the connection drops, choose fried egg, save) | ✅ Saved on the phone (05) |
| 8 | Sign out B while offline with unsynced food ("Keep and sign out") | ✅ Works (06, the dialog before the fix) |
| 9 | Sign in A on the same phone while online | ✅ B's food was **not** sent under A's account: A has 0 food, B unchanged, and none of B's data shows on A's screens (07) |
| 10 | Sign out A, sign in B | ✅ The egg synced once (#11, with `client_entry_id`) (08) |
| 11 | Reconnect and restart again | ✅ No duplicates: B has 4 food entries and 3000 ml water; A has 2 sessions and 0 food |
| 12 | After the fixes: offline water, then the sign-out dialog, then cancel, then online, then reconnect | ✅ Water 3250 once (11) |

Note: entry #10 (chicken, 150 g) was created automatically when Dinner was marked "Eaten". That is by design (it records the meal's items) and it appears once.

## Bugs found and fixed (still uncommitted)

1. **A cold start without network after a fresh sign-in showed "Connection lost"** even when the data was saved (09).
   - Cause: `/auth/me` at sign-in or registration ran while `user` was still null, so the cache owner was missing and it was never cached.
   - Fix: `AppController._meCachedFor()` sets the owner to the signed-in user for that one call only. If `/auth/me` returns a different id, that cache is cleared.
   - After the fix, the app opens Home without network (10).
2. **The sign-out dialog with unsynced data had no explanation, only buttons** (06).
   - Cause: `OmrDialog` shows `content` instead of `message`.
   - Fix: the explanation text became part of the `content` in `settings_screen.dart` (11).

Tests:
- `offline_security_test`: "after a fresh sign-in, a cold start offline restores from cache". It fails without the fix.
- `account_features_test`: "sign-out with unsynced entries explains them in the dialog".
- `flutter analyze`: clean.
- `flutter test`: **1106/1106 passed**.

## Known limits (not bugs)
- Food search needs network (search is not cached). Offline food only works if you searched before the connection dropped.
- Unsynced food does not appear in the food log list or in today's total until it syncs (the server computes the values).
- A screen never opened online after sign-in has no cache, so it shows "No connection" offline (the food log, for example).
- Cardio and body measurements still need network until the `client_entry_id` migration is approved (proposal in `docs/architecture/PROPOSAL_CLIENT_ENTRY_ID_CARDIO_MEASUREMENTS.md`).
