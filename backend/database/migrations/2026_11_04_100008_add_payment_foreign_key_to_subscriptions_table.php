<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * subscriptions.payment_id was created without a FK in M4. Add it on PostgreSQL (SQLite cannot add
     * a constraint to an existing table; tests there rely on application checks) together with a
     * source/payment consistency CHECK and one subscription per payment. Existing admin_grant rows
     * have payment_id NULL, so this is safe on populated tables.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_payment_id_foreign FOREIGN KEY (payment_id) REFERENCES payments (id) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_payment_source_check CHECK ((source = 'admin_grant' AND payment_id IS NULL) OR (source <> 'admin_grant' AND payment_id IS NOT NULL))");
        DB::statement('CREATE UNIQUE INDEX subscriptions_payment_unique ON subscriptions (payment_id) WHERE payment_id IS NOT NULL');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        if (DB::table('subscriptions')->whereNotNull('payment_id')->exists()) {
            throw new RuntimeException('Refusing to drop the subscriptions.payment_id foreign key: payment-linked rows exist.');
        }

        DB::statement('DROP INDEX IF EXISTS subscriptions_payment_unique');
        DB::statement('ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS subscriptions_payment_source_check');
        DB::statement('ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS subscriptions_payment_id_foreign');
    }
};
