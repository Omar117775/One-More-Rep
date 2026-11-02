<?php

namespace Tests\Integration;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL-only: pivot uniqueness and restrictive foreign keys for the exercise catalog.
 * Not run on SQLite.
 */
class ExerciseCategoryConstraintsTest extends IntegrationTestCase
{
    private function seedPair(): array
    {
        $now = now();
        $exerciseId = DB::table('exercises')->insertGetId(['name' => 'Test Press', 'muscle_group' => 'chest', 'is_public' => true, 'metric_type' => 'weight_reps', 'created_at' => $now, 'updated_at' => $now]);
        $categoryId = DB::table('exercise_categories')->insertGetId(['slug' => 'test-cat', 'name' => 'Test Cat', 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $link = ['exercise_id' => $exerciseId, 'exercise_category_id' => $categoryId, 'created_at' => $now, 'updated_at' => $now];
        DB::table('exercise_category_exercise')->insert($link);

        return [$exerciseId, $categoryId, $link];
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

    public function test_pair_is_unique(): void
    {
        [, , $link] = $this->seedPair();

        $this->assertRejected(fn () => DB::table('exercise_category_exercise')->insert($link));
    }

    public function test_linked_exercise_and_category_cannot_be_deleted(): void
    {
        [$exerciseId, $categoryId] = $this->seedPair();

        $this->assertRejected(fn () => DB::table('exercises')->where('id', $exerciseId)->delete());
        $this->assertRejected(fn () => DB::table('exercise_categories')->where('id', $categoryId)->delete());
    }

    public function test_category_slug_and_name_are_unique(): void
    {
        $this->seedPair();
        $now = now();

        $this->assertRejected(fn () => DB::table('exercise_categories')->insert(['slug' => 'test-cat', 'name' => 'Other', 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now]));
        $this->assertRejected(fn () => DB::table('exercise_categories')->insert(['slug' => 'other', 'name' => 'Test Cat', 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now]));
    }
}
