# Migration conventions (PostgreSQL)

Added 2026-11-23 (Paymob finding PM-07). Applies to every NEW migration; migrations already applied are never edited.

1. **Additive only**, proposed and approved first. A destructive `down()` refuses to run when it would drop financial or history data.
2. **New table**: constraints (CHECK, FK, partial unique indexes) are created with the table. The table is empty, so there is nothing to scan.
3. **New CHECK / FK on an EXISTING table** must not scan the table under an exclusive lock:

   ```sql
   ALTER TABLE payments ADD CONSTRAINT payments_x_check CHECK (...) NOT VALID;   -- brief lock, no scan
   ALTER TABLE payments VALIDATE CONSTRAINT payments_x_check;                   -- scans with SHARE UPDATE EXCLUSIVE: reads and writes continue
   ```

   Because the `NOT VALID` lock is held until the end of the surrounding transaction, such a migration sets
   `public $withinTransaction = false;` and must be **re-runnable**: guard column additions with `Schema::hasColumn` and
   precede each `ADD CONSTRAINT` with `DROP CONSTRAINT IF EXISTS`.
4. **New columns on a big table**: nullable, or `NOT NULL DEFAULT <constant>` (metadata-only since PostgreSQL 11). No volatile defaults, no type rewrites.
5. **New indexes on an existing table**: `CREATE [UNIQUE] INDEX CONCURRENTLY IF NOT EXISTS` (needs `$withinTransaction = false`). SQLite (tests) gets the plain statement.
6. PostgreSQL-only statements are wrapped in `DB::getDriverName() === 'pgsql'`; SQLite (the test database) skips them. Every new constraint gets a PostgreSQL integration test in `tests/Integration`.
7. Apply to local/test databases only after review and a backup; production is changed by deploy only.

Examples: `2026_11_23_100002_add_refund_columns_to_payments`, `2026_11_23_100003_add_processing_columns_to_payment_gateway_events`.
