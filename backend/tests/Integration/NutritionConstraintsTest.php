<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * PostgreSQL-only checks for the nutrition migrations 2026_11_09_100001..4: every CHECK (including the NULL cases),
 * the composite FK, the partial uniques and the guarded down() methods. Run against the isolated test database
 * (phpunit.integration.xml).
 */
class NutritionConstraintsTest extends IntegrationTestCase
{
    private int $seq = 0;

    private function user(): User
    {
        $this->seq++;

        return User::factory()->create(['email' => "nutrition-pg-{$this->seq}-".uniqid().'@example.com', 'email_verified_at' => now(), 'is_active' => true]);
    }

    private function row(array $attributes = []): array
    {
        return array_merge(['created_at' => now(), 'updated_at' => now()], $attributes);
    }

    private function assertRejected(callable $callback): void
    {
        try {
            DB::transaction($callback);
            $this->fail('Expected a database constraint violation.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    private function relationship(User $coach, User $trainee): int
    {
        return DB::table('coach_trainee_relationships')->insertGetId($this->row([
            'coach_id' => $coach->id, 'trainee_id' => $trainee->id, 'relationship_type' => 'primary', 'status' => 'active', 'started_at' => now(),
        ]));
    }

    /** A valid trainee plan; override to break exactly one rule. */
    private function plan(User $trainee, array $overrides = []): int
    {
        return DB::table('nutrition_plans')->insertGetId($this->row(array_merge([
            'trainee_id' => $trainee->id, 'source' => 'trainee', 'title' => 'Plan', 'is_active' => true,
        ], $overrides)));
    }

    private function day(int $plan, array $overrides = []): int
    {
        return DB::table('nutrition_plan_days')->insertGetId($this->row(array_merge(['nutrition_plan_id' => $plan, 'day_of_week' => null], $overrides)));
    }

    private function meal(int $day, array $overrides = []): int
    {
        return DB::table('nutrition_meals')->insertGetId($this->row(array_merge(['nutrition_plan_day_id' => $day, 'name' => 'Meal', 'sort_order' => 0], $overrides)));
    }

    private function item(int $meal, array $overrides = []): int
    {
        return DB::table('nutrition_items')->insertGetId($this->row(array_merge([
            'nutrition_meal_id' => $meal, 'food_name' => 'Food', 'quantity' => 1, 'unit' => 'g', 'kcal' => 10,
            'protein_g' => 1, 'carbs_g' => 1, 'fat_g' => 1, 'sort_order' => 0,
        ], $overrides)));
    }

    // ------------------------------------------------------------------ nutrition_plans

    public function test_source_and_owner_checks_including_null_cases(): void
    {
        $coach = $this->user();
        $trainee = $this->user();
        $rel = $this->relationship($coach, $trainee);

        // Valid shapes.
        $this->plan($trainee);
        $this->plan($trainee, ['source' => 'ai']);
        $this->plan($trainee, ['source' => 'coach', 'coach_id' => $coach->id, 'relationship_id' => $rel]);

        $bad = [
            'unknown source' => ['source' => 'robot'],
            'null source' => ['source' => null],
            'coach without coach/relationship' => ['source' => 'coach'],
            'coach without relationship' => ['source' => 'coach', 'coach_id' => $coach->id],
            'coach without coach_id' => ['source' => 'coach', 'relationship_id' => $rel],
            'trainee with coach_id' => ['source' => 'trainee', 'coach_id' => $coach->id],
            'trainee with relationship' => ['source' => 'trainee', 'relationship_id' => $rel],
            'ai with coach' => ['source' => 'ai', 'coach_id' => $coach->id],
            'ai with coach and relationship' => ['source' => 'ai', 'coach_id' => $coach->id, 'relationship_id' => $rel],
        ];

        foreach ($bad as $label => $overrides) {
            $this->assertRejected(fn () => $this->plan($trainee, $overrides));
        }
    }

    public function test_composite_foreign_key_rejects_a_mismatched_coach_or_trainee_and_restricts_deletes(): void
    {
        $coach = $this->user();
        $otherCoach = $this->user();
        $trainee = $this->user();
        $otherTrainee = $this->user();
        $rel = $this->relationship($coach, $trainee);

        $this->assertRejected(fn () => $this->plan($trainee, ['source' => 'coach', 'coach_id' => $otherCoach->id, 'relationship_id' => $rel]));
        $this->assertRejected(fn () => $this->plan($otherTrainee, ['source' => 'coach', 'coach_id' => $coach->id, 'relationship_id' => $rel]));
        $this->assertRejected(fn () => $this->plan($trainee, ['source' => 'coach', 'coach_id' => $coach->id, 'relationship_id' => $rel + 999]));

        $this->plan($trainee, ['source' => 'coach', 'coach_id' => $coach->id, 'relationship_id' => $rel]);
        $this->assertRejected(fn () => DB::table('coach_trainee_relationships')->where('id', $rel)->delete());
        $this->assertRejected(fn () => DB::table('users')->where('id', $trainee->id)->delete());
    }

    public function test_title_period_and_soft_delete_checks(): void
    {
        $trainee = $this->user();

        $this->plan($trainee, ['starts_on' => '2026-11-01', 'ends_on' => '2026-11-01']);
        $this->plan($trainee, ['starts_on' => '2026-11-01', 'ends_on' => null]);
        $this->plan($trainee, ['starts_on' => null, 'ends_on' => '2026-10-01']);
        $this->plan($trainee, ['deleted_at' => now(), 'deleted_by' => $trainee->id]);
        $this->plan($trainee, ['deleted_at' => now(), 'deleted_by' => null]);

        $this->assertRejected(fn () => $this->plan($trainee, ['title' => '']));
        $this->assertRejected(fn () => $this->plan($trainee, ['title' => '   ']));
        $this->assertRejected(fn () => $this->plan($trainee, ['title' => null]));
        $this->assertRejected(fn () => $this->plan($trainee, ['starts_on' => '2026-11-02', 'ends_on' => '2026-11-01']));
        $this->assertRejected(fn () => $this->plan($trainee, ['deleted_by' => $trainee->id, 'deleted_at' => null]));
        $this->assertRejected(fn () => $this->plan($trainee, ['trainee_id' => null]));
        $this->assertRejected(fn () => $this->plan($trainee, ['is_active' => null]));
    }

    // ------------------------------------------------------------------ nutrition_plan_days

    public function test_day_of_week_check_and_partial_uniques_per_active_row(): void
    {
        $trainee = $this->user();
        $plan = $this->plan($trainee);

        foreach ([null, 1, 7] as $dow) {
            $this->day($plan, ['day_of_week' => $dow]);
        }
        foreach ([0, 8, -1, 100] as $dow) {
            $this->assertRejected(fn () => $this->day($plan, ['day_of_week' => $dow]));
        }

        // Duplicates among active rows are rejected, for a weekday and for the NULL every-day row.
        $this->assertRejected(fn () => $this->day($plan, ['day_of_week' => 1]));
        $this->assertRejected(fn () => $this->day($plan, ['day_of_week' => null]));

        // A soft-deleted row frees the slot, and another plan is independent.
        DB::table('nutrition_plan_days')->where('nutrition_plan_id', $plan)->where('day_of_week', 1)->update(['deleted_at' => now(), 'deleted_by' => $trainee->id]);
        $this->day($plan, ['day_of_week' => 1]);
        DB::table('nutrition_plan_days')->where('nutrition_plan_id', $plan)->whereNull('day_of_week')->update(['deleted_at' => now()]);
        $this->day($plan, ['day_of_week' => null]);
        $this->day($this->plan($trainee), ['day_of_week' => 1]);

        $this->assertRejected(fn () => $this->day($plan, ['deleted_by' => $trainee->id, 'deleted_at' => null, 'day_of_week' => 5]));
        $this->assertRejected(fn () => DB::table('nutrition_plans')->where('id', $plan)->delete());
    }

    // ------------------------------------------------------------------ nutrition_meals

    public function test_meal_checks_and_active_sort_unique(): void
    {
        $trainee = $this->user();
        $day = $this->day($this->plan($trainee));

        $this->meal($day, ['sort_order' => 0, 'meal_time' => '08:00:00']);
        $this->meal($day, ['sort_order' => 50]);

        $this->assertRejected(fn () => $this->meal($day, ['sort_order' => 0]));
        $this->assertRejected(fn () => $this->meal($day, ['sort_order' => 51]));
        $this->assertRejected(fn () => $this->meal($day, ['sort_order' => -1]));
        $this->assertRejected(fn () => $this->meal($day, ['sort_order' => null]));
        $this->assertRejected(fn () => $this->meal($day, ['sort_order' => 3, 'name' => '']));
        $this->assertRejected(fn () => $this->meal($day, ['sort_order' => 3, 'name' => '  ']));
        $this->assertRejected(fn () => $this->meal($day, ['sort_order' => 3, 'name' => null]));
        $this->assertRejected(fn () => $this->meal($day, ['sort_order' => 3, 'deleted_by' => $trainee->id, 'deleted_at' => null]));

        DB::table('nutrition_meals')->where('nutrition_plan_day_id', $day)->where('sort_order', 0)->update(['deleted_at' => now(), 'deleted_by' => $trainee->id]);
        $this->meal($day, ['sort_order' => 0]);
    }

    // ------------------------------------------------------------------ nutrition_items

    public function test_item_checks_including_negatives_units_and_nulls(): void
    {
        $trainee = $this->user();
        $meal = $this->meal($this->day($this->plan($trainee)));

        foreach (['g', 'kg', 'ml', 'l', 'piece', 'cup', 'tbsp', 'tsp', 'serving'] as $unit) {
            $this->item($meal, ['unit' => $unit]);
        }
        $this->item($meal, ['quantity' => 0, 'kcal' => 0, 'protein_g' => 0, 'carbs_g' => 0, 'fat_g' => 0, 'sort_order' => 100]);
        $this->item($meal, ['quantity' => 123.45, 'kcal' => 99999.99]);

        $bad = [
            'bad unit' => ['unit' => 'pound'],
            'null unit' => ['unit' => null],
            'negative quantity' => ['quantity' => -0.01],
            'null quantity' => ['quantity' => null],
            'negative kcal' => ['kcal' => -1],
            'null kcal' => ['kcal' => null],
            'negative protein' => ['protein_g' => -1],
            'null protein' => ['protein_g' => null],
            'negative carbs' => ['carbs_g' => -1],
            'null carbs' => ['carbs_g' => null],
            'negative fat' => ['fat_g' => -1],
            'null fat' => ['fat_g' => null],
            'blank name' => ['food_name' => '  '],
            'empty name' => ['food_name' => ''],
            'null name' => ['food_name' => null],
            'sort too high' => ['sort_order' => 101],
            'sort negative' => ['sort_order' => -1],
            'sort null' => ['sort_order' => null],
            'deleted_by without deleted_at' => ['deleted_by' => $trainee->id, 'deleted_at' => null],
        ];

        foreach ($bad as $label => $overrides) {
            $this->assertRejected(fn () => $this->item($meal, $overrides));
        }
    }

    public function test_every_check_on_a_not_null_column_asserts_not_null_explicitly(): void
    {
        $checks = DB::select("SELECT conrelid::regclass::text AS tbl, conname, pg_get_constraintdef(oid) AS def FROM pg_constraint WHERE contype = 'c' AND conrelid::regclass::text IN ('nutrition_plans', 'nutrition_plan_days', 'nutrition_meals', 'nutrition_items')");
        $names = array_map(fn ($c) => $c->conname, $checks);

        foreach ([
            'nutrition_plans_source_check', 'nutrition_plans_owner_check', 'nutrition_plans_title_check', 'nutrition_plans_period_check', 'nutrition_plans_deleted_by_check',
            'nutrition_plan_days_day_check', 'nutrition_plan_days_deleted_by_check',
            'nutrition_meals_name_check', 'nutrition_meals_sort_check', 'nutrition_meals_deleted_by_check',
            'nutrition_items_name_check', 'nutrition_items_unit_check', 'nutrition_items_quantity_check', 'nutrition_items_kcal_check',
            'nutrition_items_protein_check', 'nutrition_items_carbs_check', 'nutrition_items_fat_check', 'nutrition_items_sort_check', 'nutrition_items_deleted_by_check',
        ] as $expected) {
            $this->assertContains($expected, $names, $expected);
        }

        // day_of_week is the only column where NULL is a valid value (every day).
        foreach ($checks as $check) {
            $nullable = in_array($check->conname, ['nutrition_plan_days_day_check', 'nutrition_plans_period_check'], true)
                || str_ends_with($check->conname, '_deleted_by_check');

            if (! $nullable) {
                $this->assertStringContainsString('IS NOT NULL', $check->def, $check->conname);
            }
        }
    }

    public function test_the_composite_foreign_key_and_partial_uniques_exist(): void
    {
        $fk = DB::selectOne("SELECT pg_get_constraintdef(oid) AS def FROM pg_constraint WHERE conname = 'nutrition_plans_relationship_composite_foreign'");
        $this->assertNotNull($fk);
        $this->assertStringContainsString('(relationship_id, coach_id, trainee_id)', $fk->def);
        $this->assertStringContainsString('ON DELETE RESTRICT', $fk->def);

        $indexes = array_map(fn ($i) => $i->indexname, DB::select("SELECT indexname FROM pg_indexes WHERE tablename IN ('nutrition_plan_days', 'nutrition_meals')"));
        foreach (['nutrition_plan_days_active_day_unique', 'nutrition_plan_days_active_every_day_unique', 'nutrition_meals_active_sort_unique'] as $name) {
            $this->assertContains($name, $indexes);
        }
    }

    // ------------------------------------------------------------------ down() guards

    public function test_down_methods_refuse_while_history_exists(): void
    {
        $trainee = $this->user();
        $meal = $this->meal($this->day($this->plan($trainee)));
        $this->item($meal);

        foreach ([
            '2026_11_09_100004_create_nutrition_items_table.php' => 'nutrition_items',
            '2026_11_09_100003_create_nutrition_meals_table.php' => 'nutrition_meals',
            '2026_11_09_100002_create_nutrition_plan_days_table.php' => 'nutrition_plan_days',
            '2026_11_09_100001_create_nutrition_plans_table.php' => 'nutrition_plans',
        ] as $file => $table) {
            $migration = require database_path('migrations/'.$file);

            try {
                $migration->down();
                $this->fail("down() must refuse while {$table} holds rows.");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('Refusing to drop', $e->getMessage());
            }

            $this->assertTrue(Schema::hasTable($table));
        }
    }

    public function test_down_drops_empty_tables_in_dependency_order(): void
    {
        // Rollback order: the (empty) AI tables reference nutrition_plans and go first.
        // ai_plan_requests references ai_messages, so it is rolled back before the AI tables.
        (require database_path('migrations/2026_11_20_100001_create_ai_plan_requests_table.php'))->down();
        (require database_path('migrations/2026_11_13_100001_create_ai_tables.php'))->down();

        foreach ([
            '2026_11_09_100004_create_nutrition_items_table.php',
            '2026_11_09_100003_create_nutrition_meals_table.php',
            '2026_11_09_100002_create_nutrition_plan_days_table.php',
            '2026_11_09_100001_create_nutrition_plans_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->down();
        }

        foreach (['nutrition_items', 'nutrition_meals', 'nutrition_plan_days', 'nutrition_plans'] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
    }
}
