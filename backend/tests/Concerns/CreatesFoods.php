<?php

namespace Tests\Concerns;

use App\Models\Food;
use App\Models\FoodAlias;
use App\Models\FoodPortion;
use App\Models\User;
use App\Support\Text\FoodTextNormalizer;

/** Test-only helpers that write food rows directly (no admin or audit needed). */
trait CreatesFoods
{
    /** @param  array<string, mixed>  $attributes */
    public function makeFood(array $attributes = []): Food
    {
        $attributes = array_merge([
            'name_en' => 'Test food '.uniqid(), 'name_ar' => null, 'kind' => 'ingredient', 'category' => 'test',
            'kcal' => 100, 'protein_g' => 10, 'carbs_g' => 20, 'fat_g' => 5, 'fiber_g' => 2, 'sodium_mg' => 50,
            'data_quality' => 'measured', 'source' => 'admin', 'source_note' => 'test fixture', 'is_active' => true,
        ], $attributes);

        $food = new Food;
        $food->forceFill($attributes);
        $food->name_en_normalized = FoodTextNormalizer::normalize($attributes['name_en']);
        $food->name_ar_normalized = $attributes['name_ar'] ? FoodTextNormalizer::normalize($attributes['name_ar']) : null;
        $food->save();

        return $food->fresh();
    }

    /** @param  string  $status  'approved' (admin alias), 'pending' (curated list, awaiting review) or 'rejected' (curated tombstone) */
    public function makeAlias(Food $food, string $alias, string $locale = 'en', string $status = 'approved'): FoodAlias
    {
        $row = new FoodAlias;
        $row->forceFill(['food_id' => $food->id, 'alias' => $alias, 'alias_normalized' => FoodTextNormalizer::normalize($alias), 'locale' => $locale])
            ->forceFill($status === 'approved'
                ? ['status' => 'approved', 'source' => 'admin']
                : ['status' => $status, 'source' => 'curated_list', 'source_note' => 'test fixture'] + ($status === 'rejected' ? ['reviewed_by' => User::query()->value('id'), 'reviewed_at' => now()] : []))
            ->save();

        return $row->fresh();
    }

    public function makePortion(Food $food, string $name, float $grams, bool $default = false): FoodPortion
    {
        $row = new FoodPortion;
        $row->forceFill(['food_id' => $food->id, 'name_en' => $name, 'grams' => $grams, 'is_default' => $default, 'source' => 'admin', 'source_note' => 'test fixture'])->save();

        return $row;
    }
}
