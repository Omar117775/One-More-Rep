<?php

namespace Tests\Integration;

use App\Models\FoodLogEntry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\FakesFoodParseModel;

/** Real PostgreSQL flow: search, log add with an idempotent replay, snapshot immutability and the daily summary. */
class FoodLogFlowTest extends FlowTestCase
{
    use CreatesFoods;
    use FakesFoodParseModel;

    public function test_search_log_replay_and_summary_on_postgresql(): void
    {
        $trainee = $this->createTrainee();
        $this->giveSubscription($trainee, 'active', null, 60);
        $rice = $this->makeFood(['name_en' => 'Rice, white, cooked', 'kcal' => 130, 'protein_g' => 2.7, 'carbs_g' => 28, 'fat_g' => 0.3, 'fiber_g' => null]);
        $this->makeAlias($rice, 'Ruz', 'ar-EG');

        $this->as($trainee);
        $this->getJson('/api/v1/foods?q=ruz')->assertOk()->assertJsonPath('data.0.id', $rice->id);
        $this->getJson('/api/v1/foods?q=ruzz')->assertOk()->assertJsonPath('data.0.id', $rice->id);

        $uuid = (string) Str::uuid();
        $body = ['food_id' => $rice->id, 'grams' => 200, 'meal' => 'dinner', 'client_entry_id' => $uuid];
        $id = $this->postJson('/api/v1/trainee/food-log', $body)->assertCreated()->assertJsonPath('data.nutrients.kcal', 260)->json('data.id');
        $this->postJson('/api/v1/trainee/food-log', $body)->assertOk()->assertJsonPath('data.id', $id);
        $this->assertSame(1, FoodLogEntry::query()->count());

        $rice->forceFill(['kcal' => 900])->save();

        $this->getJson('/api/v1/trainee/food-log/summary?date=2026-11-04')->assertOk()
            ->assertJsonPath('data.totals.kcal', 260)
            ->assertJsonPath('data.totals.unknown', ['fiber_g'])
            ->assertJsonPath('data.targets', null);
    }

    public function test_ai_parse_and_confirm_on_postgresql_with_the_source_check_constraint(): void
    {
        Cache::flush();
        $this->enableFoodParseModel();
        $trainee = $this->createTrainee();
        $this->giveSubscription($trainee, 'active', null, 60);
        $koshari = $this->makeFood(['name_en' => 'Koshari', 'name_ar' => 'كشري', 'kcal' => 160, 'protein_g' => 5.5, 'carbs_g' => 29, 'fat_g' => 2.8]);
        $this->makeAlias($koshari, 'كشرى', 'ar-EG');
        $this->makePortion($koshari, '1 plate', 300, true)->forceFill(['name_ar' => 'طبق'])->save();

        $this->as($trainee);
        $this->fakeFoodParseModel($this->modelAnswer([$this->modelItem('كشري', 1, 'طبق')]));
        $parse = $this->postJson('/api/v1/trainee/food-log/parse', ['text' => 'اكلت طبق كشري', 'meal' => 'lunch'])
            ->assertOk()->assertJsonPath('data.status', 'ready')->assertJsonPath('data.items.0.grams', 300)->json();
        $this->assertSame(0, FoodLogEntry::query()->count());

        $line = $parse['data']['items'][0];
        $body = ['parse_id' => $parse['data']['parse_id'], 'items' => [[
            'line_id' => $line['line_id'], 'food_id' => $line['match']['food_id'], 'portion_id' => $line['portion']['id'], 'count' => 1, 'client_entry_id' => (string) Str::uuid(),
        ]]];
        $this->postJson('/api/v1/trainee/food-log/confirm', $body)->assertCreated()->assertJsonPath('data.entries.0.source', 'ai_parsed')->assertJsonPath('data.entries.0.nutrients.kcal', 480);
        $this->postJson('/api/v1/trainee/food-log/confirm', $body)->assertOk();
        $this->assertSame(1, FoodLogEntry::query()->count());
    }
}
