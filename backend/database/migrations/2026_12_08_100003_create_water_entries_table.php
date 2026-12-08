<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Water a trainee drank: one row per drink, summed per day. `client_entry_id` makes retries idempotent. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('water_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('logged_on');
            $table->unsignedSmallInteger('amount_ml');
            $table->uuid('client_entry_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE INDEX water_entries_user_date_index ON water_entries (user_id, logged_on) INCLUDE (amount_ml) WHERE deleted_at IS NULL');
        } else {
            DB::statement('CREATE INDEX water_entries_user_date_index ON water_entries (user_id, logged_on)');
        }

        DB::statement('CREATE UNIQUE INDEX water_entries_user_client_id_unique ON water_entries (user_id, client_entry_id) WHERE client_entry_id IS NOT NULL AND deleted_at IS NULL');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE water_entries ADD CONSTRAINT water_entries_amount_check CHECK (amount_ml IS NOT NULL AND amount_ml BETWEEN 1 AND 2000)');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('water_entries') && DB::table('water_entries')->exists()) {
            throw new RuntimeException('Refusing to drop water_entries: the table holds rows.');
        }

        Schema::dropIfExists('water_entries');
    }
};
