<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M1 (docs/architecture/ACTIVATION_AND_PROGRESS.md): permanent "first unlock" flag for the strict activation
 * gate. Both columns are added together and are NULL together. Existing trainee accounts are grandfathered
 * ('grandfathered'); coaches and super admins keep NULL (exempt in middleware). Nothing in subscriptions,
 * entitlements, relationships or payments is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('activated_at')->nullable();
            $table->string('activation_source', 16)->nullable();
        });

        DB::statement('CREATE INDEX users_unactivated_index ON users (created_at) WHERE activated_at IS NULL');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users ADD CONSTRAINT users_activation_pair_check CHECK ((activated_at IS NULL) = (activation_source IS NULL))');
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_activation_source_check CHECK (activation_source IS NULL OR activation_source IN ('grandfathered', 'code', 'admin_grant'))");
        }

        // Grandfather every existing trainee-role account (idempotent: only rows not yet activated).
        $now = now();
        DB::table('users')
            ->whereNull('activated_at')
            ->whereIn('id', function ($query): void {
                $query->select('user_roles.user_id')
                    ->from('user_roles')
                    ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                    ->where('roles.name', 'trainee');
            })
            ->update(['activated_at' => $now, 'activation_source' => 'grandfathered']);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_activation_source_check');
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_activation_pair_check');
        }

        DB::statement('DROP INDEX IF EXISTS users_unactivated_index');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['activated_at', 'activation_source']);
        });
    }
};
