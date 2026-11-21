# PostgreSQL audit report

## Scope and safety
- **Dev database:** PostgreSQL **18.6**, **62 tables**, from `php artisan db:show` (read-only).
- **No schema changes, no destructive commands, and no direct data edits.**
  - Every row written this cycle went through the application's own API, as the synthetic QA trainee, or through the owner-authorized admin endpoints.
  - No production database was touched.
- **Largest tables:** foods 736 KB, food_aliases 408 KB, audit_logs 200 KB, food_portions 168 KB, exercises 160 KB, activation_codes 152 KB, schedule_entries 128 KB, subscriptions 128 KB.

## Integrity evidence
| Check | Method | Result |
|---|---|---|
| FK, unique and CHECK constraints, concurrency (discount redemption, activation code claim, food search) | PostgreSQL integration suite on the guarded test DB | **217 / 217 passed** |
| Transactions and rollback on failure | Feature tests: activation redemption rolls back on a plan mismatch; AI turn over the deadline saves nothing; food confirm is idempotent | passed |
| Idempotency | Live: repeated activation request returns the open one; food confirm carries `client_entry_id`; schedule generation is idempotent (tests) | passed |
| Referential audit trail | Live: audit ids 313–323 link user 8, requests 2/3, code 6 and subscription 3 | consistent |
| Timezone behaviour | Live: found D9 (app sent offset-less local timestamps, stored 8 h off) and D3 (profile vs account zone). Both fixed | fixed |
| Decimal precision | Live: `weight_kg 82.50`, `body_fat_percentage 18.00`, `distance_km 4.20`, nutrients to 0.1 g | as designed |

## Not performed (stated honestly)
- **Read-only SQL sweeps not run:** no orphan or duplicate scans, and no `EXPLAIN ANALYZE` on the dev DB in this cycle. The project rules require explicit owner approval per database command, and this cycle used only `db:show`.
- **Earlier work this relies on:** the schema review in `docs/database/*`, and the 2026-11-11 migration adding FK RESTRICT on history, CHECK constraints and indexes.
- **Recommended next step, with owner approval:** run read-only orphan and duplicate checks on the core relations, plus `EXPLAIN` on food search and schedule queries.

## Data notes from this cycle
- **Session 6 timestamps.** They were recorded before the D9 fix and are 8 h off. The row was left unchanged (QA data; no direct DB edits).
- **QA rows left in place.** The synthetic QA trainee and all its rows remain in the dev database.
