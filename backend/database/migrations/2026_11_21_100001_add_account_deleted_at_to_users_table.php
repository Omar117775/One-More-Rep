<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Account deletion (Google Play requirement): a user row is never hard-deleted (history FKs are RESTRICT).
 * Deleting an account de-identifies the row and stamps this column. Additive and nullable: existing rows stay
 * NULL (= live account). down() refuses to drop the column once any account has been deleted, because that would
 * silently turn de-identified accounts back into ordinary-looking ones.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('account_deleted_at')->nullable();
            $table->index('account_deleted_at', 'users_account_deleted_at_index');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'account_deleted_at') && DB::table('users')->whereNotNull('account_deleted_at')->exists()) {
            throw new RuntimeException('Refusing to drop users.account_deleted_at: de-identified accounts exist.');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_account_deleted_at_index');
            $table->dropColumn('account_deleted_at');
        });
    }
};
