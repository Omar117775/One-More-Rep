<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** One row per receipt year; the row lock serialises number allocation (PRODUCT_DECISIONS_R1 #11). */
    public function up(): void
    {
        Schema::create('receipt_counters', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedBigInteger('last_sequence')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('receipt_counters') && DB::table('receipt_counters')->exists()) {
            throw new RuntimeException('Refusing to drop receipt_counters: it contains rows.');
        }

        Schema::dropIfExists('receipt_counters');
    }
};
