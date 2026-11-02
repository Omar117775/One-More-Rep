<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Shared catalog categories from the owner's exercise workbook. One exercise may sit in several.
     */
    public function up(): void
    {
        Schema::create('exercise_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name', 120)->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index('sort_order');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE exercise_categories ADD CONSTRAINT exercise_categories_name_check CHECK (char_length(trim(name)) >= 2)');
            DB::statement("ALTER TABLE exercise_categories ADD CONSTRAINT exercise_categories_slug_check CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$')");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('exercise_categories') && DB::table('exercise_categories')->exists()) {
            throw new RuntimeException('Refusing to drop exercise_categories: it contains rows.');
        }

        Schema::dropIfExists('exercise_categories');
    }
};
