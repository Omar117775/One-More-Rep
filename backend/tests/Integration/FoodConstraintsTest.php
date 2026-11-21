<?php

namespace Tests\Integration;

use App\Models\User;
use App\Services\Nutrition\Food\FoodSearch;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * PostgreSQL-only checks for migrations 2026_11_16_100001..5: every CHECK (including the NULL cases), every unique
 * and partial unique, the trigram indexes, the guarded down() methods and the trigram search ranking.
 */
class FoodConstraintsTest extends IntegrationTestCase
{
    private int $seq = 0;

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

    private function assertAccepted(callable $callback): void
    {
        DB::transaction($callback);
        $this->assertTrue(true);
    }

    private function user(): int
    {
        $this->seq++;

        return User::factory()->create(['email' => "food-pg-{$this->seq}-".uniqid().'@example.com', 'email_verified_at' => now(), 'is_active' => true])->id;
    }

    private function food(array $overrides = []): int
    {
        $this->seq++;

        return DB::table('foods')->insertGetId($this->row(array_merge([
            'name_en' => "Food {$this->seq}", 'name_en_normalized' => "food {$this->seq}", 'kind' => 'ingredient', 'category' => 'test',
            'kcal' => 100, 'protein_g' => 10, 'carbs_g' => 20, 'fat_g' => 5, 'data_quality' => 'measured',
            'source' => 'admin', 'source_note' => 'label',
        ], $overrides)));
    }

    private function portion(int $food, array $overrides = []): int
    {
        return DB::table('food_portions')->insertGetId($this->row(array_merge([
            'food_id' => $food, 'name_en' => '1 cup', 'grams' => 100, 'is_default' => false, 'source' => 'admin', 'source_note' => 'weighed',
        ], $overrides)));
    }

    private function entry(int $user, int $food, array $overrides = []): int
    {
        return DB::table('food_log_entries')->insertGetId($this->row(array_merge([
            'user_id' => $user, 'logged_on' => '2026-11-04', 'meal' => 'lunch', 'food_id' => $food, 'food_name_snapshot' => 'Food',
            'quantity' => 100, 'unit' => 'g', 'grams' => 100, 'kcal' => 100, 'protein_g' => 10, 'carbs_g' => 20, 'fat_g' => 5,
            'per100_snapshot' => json_encode(['kcal' => 100]), 'data_quality' => 'measured', 'confidence' => 'high', 'source' => 'manual',
        ], $overrides)));
    }

    // ------------------------------------------------------------------ foods

    public function test_food_enum_checks(): void
    {
        $this->assertRejected(fn () => $this->food(['kind' => 'snack']));
        $this->assertRejected(fn () => $this->food(['data_quality' => 'guess']));
        $this->assertRejected(fn () => $this->food(['source' => 'ai']));
        foreach (['ingredient', 'dish', 'packaged', 'restaurant'] as $kind) {
            $this->assertAccepted(fn () => $this->food(['kind' => $kind]));
        }
        foreach (['measured', 'calculated', 'estimate'] as $quality) {
            $this->assertAccepted(fn () => $this->food(['data_quality' => $quality]));
        }
    }

    public function test_food_nutrient_range_checks_including_null_cases(): void
    {
        foreach (['kcal' => [-0.01, 1000.01], 'protein_g' => [-1, 100.01], 'carbs_g' => [-1, 100.01], 'fat_g' => [-1, 100.01], 'fiber_g' => [-1, 100.01], 'sodium_mg' => [-1, 40000.01]] as $column => [$low, $high]) {
            $this->assertRejected(fn () => $this->food([$column => $low]));
            $this->assertRejected(fn () => $this->food([$column => $high]));
            $this->assertAccepted(fn () => $this->food([$column => 0]));
        }

        // The four core nutrients are NOT NULL (the engine never fills them); fiber and sodium may be unknown.
        foreach (['kcal', 'protein_g', 'carbs_g', 'fat_g'] as $column) {
            $this->assertRejected(fn () => $this->food([$column => null]));
        }
        $this->assertAccepted(fn () => $this->food(['fiber_g' => null, 'sodium_mg' => null]));
        $this->assertAccepted(fn () => $this->food(['kcal' => 1000, 'protein_g' => 100, 'fiber_g' => 100, 'sodium_mg' => 40000]));
    }

    public function test_sugars_saturated_fat_and_release_checks_including_null_cases(): void
    {
        foreach (['sugars_g', 'sat_fat_g'] as $column) {
            $this->assertRejected(fn () => $this->food([$column => -0.01]));
            $this->assertRejected(fn () => $this->food([$column => 100.01]));
            $this->assertAccepted(fn () => $this->food([$column => 0]));
            $this->assertAccepted(fn () => $this->food([$column => 100]));
        }
        $this->assertAccepted(fn () => $this->food(['sugars_g' => null, 'sat_fat_g' => null, 'source_release' => null]));
        $this->assertRejected(fn () => $this->food(['source_release' => '   ']));
        $this->assertAccepted(fn () => $this->food(['source_release' => 'FDC Foundation Foods 2026-10-29']));
    }

    public function test_food_barcode_check_and_unique(): void
    {
        $this->assertRejected(fn () => $this->food(['barcode' => 'abc12345']));
        $this->assertRejected(fn () => $this->food(['barcode' => '1234567']));
        $this->assertRejected(fn () => $this->food(['barcode' => '123456789012345']));
        $this->assertAccepted(fn () => $this->food(['barcode' => '12345678']));
        $this->assertRejected(fn () => $this->food(['barcode' => '12345678']));
        $this->assertAccepted(fn () => $this->food(['barcode' => null]));
        $this->assertAccepted(fn () => $this->food(['barcode' => null]));
    }

    public function test_food_name_and_provenance_checks(): void
    {
        $this->assertRejected(fn () => $this->food(['name_en' => '   ']));
        $this->assertRejected(fn () => $this->food(['name_en_normalized' => '']));
        $this->assertRejected(fn () => $this->food(['name_ar' => ' ']));
        $this->assertAccepted(fn () => $this->food(['name_ar' => 'أرز', 'name_ar_normalized' => 'ارز']));
        $this->assertAccepted(fn () => $this->food(['name_ar' => null]));

        $this->assertRejected(fn () => $this->food(['source' => 'usda_fdc', 'source_ref' => null]));
        $this->assertRejected(fn () => $this->food(['source' => 'usda_fdc', 'source_ref' => '']));
        $this->assertAccepted(fn () => $this->food(['source' => 'usda_fdc', 'source_ref' => '1', 'source_note' => null]));

        $this->assertRejected(fn () => $this->food(['source' => 'admin', 'source_note' => null]));
        $this->assertRejected(fn () => $this->food(['source' => 'admin', 'source_note' => '  ']));
        $this->assertRejected(fn () => $this->food(['source' => 'owner_dataset', 'source_note' => null]));
        $this->assertAccepted(fn () => $this->food(['source' => 'owner_dataset', 'source_note' => 'sheet 3']));
    }

    public function test_food_source_ref_is_unique_per_source_and_nulls_do_not_collide(): void
    {
        $this->assertAccepted(fn () => $this->food(['source' => 'usda_fdc', 'source_ref' => '170000']));
        $this->assertRejected(fn () => $this->food(['source' => 'usda_fdc', 'source_ref' => '170000']));
        $this->assertAccepted(fn () => $this->food(['source' => 'owner_dataset', 'source_ref' => '170000']));
        $this->assertAccepted(fn () => $this->food(['source' => 'admin', 'source_ref' => null]));
        $this->assertAccepted(fn () => $this->food(['source' => 'admin', 'source_ref' => null]));
    }

    public function test_recipe_shape_check(): void
    {
        $this->assertRejected(fn () => $this->food(['kind' => 'recipe', 'source' => 'admin', 'data_quality' => 'calculated']));
        $this->assertRejected(fn () => $this->food(['kind' => 'ingredient', 'source' => 'recipe', 'data_quality' => 'calculated']));
        $this->assertRejected(fn () => $this->food(['kind' => 'recipe', 'source' => 'recipe', 'data_quality' => 'measured']));
        $this->assertRejected(fn () => $this->food(['kind' => 'recipe', 'source' => 'recipe', 'data_quality' => 'estimate']));
        $this->assertAccepted(fn () => $this->food(['kind' => 'recipe', 'source' => 'recipe', 'data_quality' => 'calculated', 'source_note' => null]));
    }

    public function test_food_review_pair_check(): void
    {
        $admin = $this->user();

        $this->assertRejected(fn () => $this->food(['reviewed_by' => $admin, 'reviewed_at' => null]));
        $this->assertRejected(fn () => $this->food(['reviewed_by' => null, 'reviewed_at' => now()]));
        $this->assertAccepted(fn () => $this->food(['reviewed_by' => $admin, 'reviewed_at' => now()]));
        $this->assertAccepted(fn () => $this->food(['reviewed_by' => null, 'reviewed_at' => null]));
    }

    public function test_trigram_indexes_exist(): void
    {
        $indexes = DB::table('pg_indexes')->whereIn('tablename', ['foods', 'food_aliases'])->pluck('indexdef', 'indexname');

        foreach (['foods_name_en_trgm', 'foods_name_ar_trgm', 'food_aliases_normalized_trgm'] as $name) {
            $this->assertArrayHasKey($name, $indexes->all());
            $this->assertStringContainsString('gin', strtolower($indexes[$name]));
            $this->assertStringContainsString('gin_trgm_ops', $indexes[$name]);
        }
    }

    // ------------------------------------------------------------------ aliases

    public function test_alias_checks_and_unique(): void
    {
        $food = $this->food();
        $alias = fn (array $o = []) => DB::table('food_aliases')->insertGetId($this->row(array_merge(['food_id' => $food, 'alias' => 'Rice', 'alias_normalized' => 'rice', 'locale' => 'en'], $o)));

        $this->assertRejected(fn () => $alias(['locale' => 'fr']));
        $this->assertRejected(fn () => $alias(['locale' => null]));
        $this->assertRejected(fn () => $alias(['alias' => ' ']));
        $this->assertRejected(fn () => $alias(['alias_normalized' => '']));
        $this->assertAccepted(fn () => $alias());
        $this->assertRejected(fn () => $alias());
        $this->assertAccepted(fn () => $alias(['locale' => 'ar-EG']));
        $this->assertAccepted(fn () => $alias(['locale' => 'ar']));
        $this->assertAccepted(fn () => $alias(['alias_normalized' => 'rice2']));
    }

    public function test_alias_review_checks_including_null_cases(): void
    {
        $food = $this->food();
        $user = $this->user();
        $n = 0;
        $alias = function (array $o = []) use ($food, &$n) {
            $n++;

            return DB::table('food_aliases')->insertGetId($this->row(array_merge(['food_id' => $food, 'alias' => "A{$n}", 'alias_normalized' => "a{$n}", 'locale' => 'en'], $o)));
        };
        $reviewed = ['reviewed_by' => $user, 'reviewed_at' => now()];
        $curated = ['source' => 'curated_list', 'source_note' => 'Curated name list: x'];

        // Fail-closed default: a row without an explicit status is pending (source admin, no reviewer).
        $id = $alias();
        $row = DB::table('food_aliases')->find($id);
        $this->assertSame(['pending', 'admin', null], [$row->status, $row->source, $row->reviewed_at]);

        // status / source enums, including NULL; rejected is a valid tombstone status
        $this->assertAccepted(fn () => $alias(['status' => 'rejected'] + $reviewed));
        $this->assertRejected(fn () => $alias(['status' => 'bogus']));
        $this->assertRejected(fn () => $alias(['status' => null]));
        $this->assertRejected(fn () => $alias(['source' => 'import']));
        $this->assertRejected(fn () => $alias(['source' => null]));

        // curated rows need a non-blank note (NULL and blank rejected; admin rows may have none)
        $this->assertRejected(fn () => $alias(['source' => 'curated_list', 'status' => 'pending', 'source_note' => null]));
        $this->assertRejected(fn () => $alias(['source' => 'curated_list', 'status' => 'pending', 'source_note' => '   ']));
        $this->assertAccepted(fn () => $alias($curated + ['status' => 'pending']));
        $this->assertAccepted(fn () => $alias(['source_note' => null]));

        // approved curated rows must carry the review; approved admin rows need not
        $this->assertRejected(fn () => $alias($curated + ['status' => 'approved']));
        $this->assertAccepted(fn () => $alias($curated + ['status' => 'approved'] + $reviewed));
        $this->assertAccepted(fn () => $alias(['status' => 'approved', 'source' => 'admin']));

        // reviewed_by / reviewed_at come as a pair
        $this->assertRejected(fn () => $alias(['reviewed_by' => $user]));
        $this->assertRejected(fn () => $alias(['reviewed_at' => now()]));
        $this->assertAccepted(fn () => $alias($reviewed));
    }

    public function test_alias_down_refuses_while_pending_or_curated_aliases_exist(): void
    {
        $food = $this->food();
        DB::table('food_aliases')->insert($this->row([
            'food_id' => $food, 'alias' => 'Pending', 'alias_normalized' => 'pending', 'locale' => 'en',
            'status' => 'pending', 'source' => 'curated_list', 'source_note' => 'Curated name list: x',
        ]));

        $migration = require database_path('migrations/2026_11_19_100001_add_review_fields_to_food_aliases_table.php');
        $this->expectException(RuntimeException::class);
        $migration->down();
    }

    public function test_rejected_status_migration_down_refuses_while_rejected_aliases_exist(): void
    {
        $food = $this->food();
        DB::table('food_aliases')->insert($this->row([
            'food_id' => $food, 'alias' => 'Gone', 'alias_normalized' => 'gone', 'locale' => 'en',
            'status' => 'rejected', 'source' => 'curated_list', 'source_note' => 'Curated name list: x',
            'reviewed_by' => $this->user(), 'reviewed_at' => now(),
        ]));

        $migration = require database_path('migrations/2026_11_19_100003_allow_rejected_food_alias_status.php');
        $this->expectException(RuntimeException::class);
        $migration->down();
    }

    // ------------------------------------------------------------------ portions

    public function test_portion_checks_including_null_cases(): void
    {
        $food = $this->food();

        foreach ([0, -1, 20000.01, null] as $grams) {
            $this->assertRejected(fn () => $this->portion($food, ['grams' => $grams]));
        }
        $this->assertAccepted(fn () => $this->portion($food, ['grams' => 20000]));
        $this->assertAccepted(fn () => $this->portion($food, ['grams' => 0.01]));

        $this->assertRejected(fn () => $this->portion($food, ['source' => 'ai']));
        $this->assertRejected(fn () => $this->portion($food, ['name_en' => ' ']));
        $this->assertRejected(fn () => $this->portion($food, ['name_ar' => ' ']));
    }

    public function test_a_portion_must_be_sourced(): void
    {
        $food = $this->food();

        $this->assertRejected(fn () => $this->portion($food, ['source_ref' => null, 'source_note' => null]));
        $this->assertRejected(fn () => $this->portion($food, ['source_ref' => null, 'source_note' => '  ']));
        $this->assertAccepted(fn () => $this->portion($food, ['source' => 'usda_fdc', 'source_ref' => '9001', 'source_note' => null]));
        $this->assertAccepted(fn () => $this->portion($food, ['source_ref' => null, 'source_note' => 'weighed']));
    }

    public function test_portion_uniques_one_live_default_and_source_ref(): void
    {
        $food = $this->food();
        $other = $this->food();

        $first = $this->portion($food, ['is_default' => true]);
        $this->assertRejected(fn () => $this->portion($food, ['is_default' => true]));
        $this->assertAccepted(fn () => $this->portion($food, ['is_default' => false]));
        $this->assertAccepted(fn () => $this->portion($other, ['is_default' => true]));

        DB::table('food_portions')->where('id', $first)->update(['deleted_at' => now()]);
        $this->assertAccepted(fn () => $this->portion($food, ['is_default' => true]));

        $this->assertAccepted(fn () => $this->portion($food, ['source_ref' => '1']));
        $this->assertRejected(fn () => $this->portion($food, ['source_ref' => '1']));
        $this->assertAccepted(fn () => $this->portion($other, ['source_ref' => '1']));
        $this->assertAccepted(fn () => $this->portion($food, ['source_ref' => null]));
        $this->assertAccepted(fn () => $this->portion($food, ['source_ref' => null]));
    }

    // ------------------------------------------------------------------ recipe ingredients

    public function test_recipe_ingredient_checks_and_unique(): void
    {
        $recipe = $this->food(['kind' => 'recipe', 'source' => 'recipe', 'data_quality' => 'calculated']);
        $a = $this->food();
        $b = $this->food();
        $ingredient = fn (int $ingredientId, $grams = 100, ?int $recipeId = null) => DB::table('recipe_ingredients')->insertGetId($this->row([
            'recipe_id' => $recipeId ?? $recipe, 'ingredient_id' => $ingredientId, 'grams' => $grams, 'sort_order' => 0,
        ]));

        foreach ([0, -5, null, 100000.01] as $grams) {
            $this->assertRejected(fn () => $ingredient($a, $grams));
        }
        $this->assertRejected(fn () => $ingredient($recipe, 10));
        $this->assertAccepted(fn () => $ingredient($a, 100000));
        $this->assertRejected(fn () => $ingredient($a, 5));
        $this->assertAccepted(fn () => $ingredient($b, 5));
    }

    public function test_an_ingredient_row_blocks_hard_deleting_the_ingredient(): void
    {
        $recipe = $this->food(['kind' => 'recipe', 'source' => 'recipe', 'data_quality' => 'calculated']);
        $a = $this->food();
        DB::table('recipe_ingredients')->insert($this->row(['recipe_id' => $recipe, 'ingredient_id' => $a, 'grams' => 10, 'sort_order' => 0]));

        $this->assertRejected(fn () => DB::table('foods')->where('id', $a)->delete());
    }

    // ------------------------------------------------------------------ food log

    public function test_log_entry_enum_checks(): void
    {
        $user = $this->user();
        $food = $this->food();

        $this->assertRejected(fn () => $this->entry($user, $food, ['meal' => 'brunch']));
        $this->assertRejected(fn () => $this->entry($user, $food, ['data_quality' => 'guess']));
        $this->assertRejected(fn () => $this->entry($user, $food, ['confidence' => 'certain']));
        $this->assertRejected(fn () => $this->entry($user, $food, ['source' => 'ai']));
        $this->assertRejected(fn () => $this->entry($user, $food, ['unit' => 'kg']));
        foreach (['breakfast', 'lunch', 'dinner', 'snack', 'other'] as $meal) {
            $this->assertAccepted(fn () => $this->entry($user, $food, ['meal' => $meal]));
        }
        $this->assertAccepted(fn () => $this->entry($user, $food, ['source' => 'ai_parsed', 'confidence' => 'low', 'data_quality' => 'estimate']));
    }

    public function test_log_entry_shape_check_ties_portion_columns_to_the_unit(): void
    {
        $user = $this->user();
        $food = $this->food();
        $portion = $this->portion($food);

        $this->assertRejected(fn () => $this->entry($user, $food, ['unit' => 'g', 'portion_id' => $portion]));
        $this->assertRejected(fn () => $this->entry($user, $food, ['unit' => 'g', 'portion_id' => null, 'portion_name_snapshot' => '1 cup']));
        $this->assertRejected(fn () => $this->entry($user, $food, ['unit' => 'portion', 'portion_id' => null]));
        $this->assertAccepted(fn () => $this->entry($user, $food, ['unit' => 'portion', 'portion_id' => $portion, 'portion_name_snapshot' => '1 cup']));
        $this->assertAccepted(fn () => $this->entry($user, $food, ['unit' => 'g', 'portion_id' => null]));
    }

    public function test_log_entry_amount_and_nutrient_checks_including_null_cases(): void
    {
        $user = $this->user();
        $food = $this->food();

        foreach ([0, -1] as $value) {
            $this->assertRejected(fn () => $this->entry($user, $food, ['quantity' => $value]));
            $this->assertRejected(fn () => $this->entry($user, $food, ['grams' => $value]));
        }
        $this->assertRejected(fn () => $this->entry($user, $food, ['food_name_snapshot' => ' ']));
        $this->assertRejected(fn () => $this->entry($user, $food, ['kcal' => -1]));
        $this->assertRejected(fn () => $this->entry($user, $food, ['protein_g' => -0.1]));
        $this->assertRejected(fn () => $this->entry($user, $food, ['carbs_g' => -0.1]));
        $this->assertRejected(fn () => $this->entry($user, $food, ['fat_g' => -0.1]));
        $this->assertRejected(fn () => $this->entry($user, $food, ['fiber_g' => -0.1]));
        $this->assertRejected(fn () => $this->entry($user, $food, ['sodium_mg' => -1]));
        $this->assertRejected(fn () => $this->entry($user, $food, ['kcal' => null]));
        $this->assertAccepted(fn () => $this->entry($user, $food, ['fiber_g' => null, 'sodium_mg' => null]));
        $this->assertAccepted(fn () => $this->entry($user, $food, ['kcal' => 0, 'protein_g' => 0, 'carbs_g' => 0, 'fat_g' => 0, 'fiber_g' => 0, 'sodium_mg' => 0]));
    }

    public function test_client_entry_id_is_unique_per_user_among_live_rows(): void
    {
        $a = $this->user();
        $b = $this->user();
        $food = $this->food();
        $uuid = (string) Str::uuid();

        $first = $this->entry($a, $food, ['client_entry_id' => $uuid]);
        $this->assertRejected(fn () => $this->entry($a, $food, ['client_entry_id' => $uuid]));
        $this->assertAccepted(fn () => $this->entry($b, $food, ['client_entry_id' => $uuid]));
        $this->assertAccepted(fn () => $this->entry($a, $food, ['client_entry_id' => null]));
        $this->assertAccepted(fn () => $this->entry($a, $food, ['client_entry_id' => null]));

        DB::table('food_log_entries')->where('id', $first)->update(['deleted_at' => now()]);
        $this->assertAccepted(fn () => $this->entry($a, $food, ['client_entry_id' => $uuid]));
    }

    public function test_foods_referenced_by_the_log_cannot_be_hard_deleted(): void
    {
        $user = $this->user();
        $food = $this->food();
        $this->entry($user, $food);

        $this->assertRejected(fn () => DB::table('foods')->where('id', $food)->delete());
    }

    // ------------------------------------------------------------------ down() guards and PostgreSQL search

    public function test_down_refuses_while_tables_hold_rows(): void
    {
        $this->food();

        $migration = require database_path('migrations/2026_11_16_100001_create_foods_table.php');
        $this->expectException(RuntimeException::class);
        $migration->down();
    }

    public function test_trigram_search_ranks_exact_then_prefix_then_similar_and_tolerates_typos(): void
    {
        $this->food(['name_en' => 'Chicken', 'name_en_normalized' => 'chicken']);
        $this->food(['name_en' => 'Chicken soup', 'name_en_normalized' => 'chicken soup']);
        $this->food(['name_en' => 'Roasted chickens', 'name_en_normalized' => 'roasted chickens']);
        $hen = $this->food(['name_en' => 'Poultry meat', 'name_en_normalized' => 'poultry meat']);
        DB::table('food_aliases')->insert($this->row(['food_id' => $hen, 'alias' => 'Chicken', 'alias_normalized' => 'chicken', 'locale' => 'en']));
        $this->food(['name_en' => 'Beef', 'name_en_normalized' => 'beef']);

        $search = app(FoodSearch::class);

        $names = fn (string $q, ?string $locale = null) => $search->query(['q' => $q, 'locale' => $locale])->pluck('name_en')->all();

        $this->assertSame(['Chicken', 'Poultry meat', 'Chicken soup', 'Roasted chickens'], $names('chicken'));
        $this->assertContains('Chicken', $names('chiken'), 'a one-letter typo is found by trigram similarity');
        $this->assertNotContains('Beef', $names('chiken'));
        $this->assertSame([], $names('zzzzzz'));
        $this->assertSame(['Chicken', 'Poultry meat'], array_slice($names('chicken', 'en'), 0, 2));
    }
}
