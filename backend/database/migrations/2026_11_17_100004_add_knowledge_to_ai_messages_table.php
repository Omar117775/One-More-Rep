<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spartan AI answers that involved the Nutrition Knowledge Base keep what was provided to the model: `knowledge` holds
 * {used, reason, degraded, sources[]} built only from database metadata of the chunks given to the model, never from
 * model text. NULL for every message that did not involve the knowledge base. Additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_messages', function (Blueprint $table) {
            $table->json('knowledge')->nullable()->after('structured');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('ai_messages', 'knowledge') && DB::table('ai_messages')->whereNotNull('knowledge')->exists()) {
            throw new RuntimeException('Refusing to drop ai_messages.knowledge: rows hold data.');
        }

        Schema::table('ai_messages', function (Blueprint $table) {
            $table->dropColumn('knowledge');
        });
    }
};
