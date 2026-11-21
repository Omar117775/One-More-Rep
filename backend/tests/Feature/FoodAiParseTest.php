<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Food;
use App\Models\FoodLogEntry;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Nutrition\Food\NutritionEngine;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesSubscriptions;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesOllama;

/** AI food description: parse (saves nothing) and confirm (the only save). The model never produces nutrition numbers. */
class FoodAiParseTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesSubscriptions;
    use CreatesUsers;
    use FakesOllama;

    private const PARSE = '/api/v1/trainee/food-log/parse';

    private const CONFIRM = '/api/v1/trainee/food-log/confirm';

    private User $trainee;

    private Food $koshari;

    private Food $bread;

    private Food $foul;

    private Food $chicken;

    private Food $egg;

    private Food $rice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));
        Cache::flush();
        $this->enableOllama();
        $this->trainee = $this->createTrainee();
        Sanctum::actingAs($this->trainee);

        $this->koshari = $this->makeFood(['name_en' => 'Koshari', 'name_ar' => 'كشري', 'kcal' => 160, 'protein_g' => 5.5, 'carbs_g' => 29, 'fat_g' => 2.8, 'fiber_g' => 3.1, 'sodium_mg' => 300]);
        $this->makeAlias($this->koshari, 'كشرى', 'ar-EG');
        $this->makePortion($this->koshari, '1 plate', 300, true)->forceFill(['name_ar' => 'طبق'])->save();

        $this->bread = $this->makeFood(['name_en' => 'Baladi bread', 'name_ar' => 'عيش بلدي', 'kcal' => 270, 'protein_g' => 9, 'carbs_g' => 55, 'fat_g' => 1.5, 'fiber_g' => 5, 'sodium_mg' => 450]);
        $this->makeAlias($this->bread, 'عيش', 'ar-EG');
        $this->makePortion($this->bread, '1 loaf', 90, true)->forceFill(['name_ar' => 'رغيف'])->save();

        $this->foul = $this->makeFood(['name_en' => 'Ful medames', 'name_ar' => 'فول مدمس', 'kcal' => 110, 'protein_g' => 7.6, 'carbs_g' => 19.2, 'fat_g' => 0.5, 'fiber_g' => 5.4, 'sodium_mg' => 240]);
        $this->makeAlias($this->foul, 'فول', 'ar-EG');

        $this->chicken = $this->makeFood(['name_en' => 'Chicken breast, grilled', 'name_ar' => 'صدور فراخ', 'kcal' => 165, 'protein_g' => 31, 'carbs_g' => 0, 'fat_g' => 3.6, 'fiber_g' => 0, 'sodium_mg' => 74]);
        $this->makeAlias($this->chicken, 'فراخ', 'ar-EG');
        $this->makeAlias($this->chicken, 'chicken', 'en');

        $this->egg = $this->makeFood(['name_en' => 'Egg, whole, boiled', 'name_ar' => 'بيض مسلوق', 'kcal' => 155, 'protein_g' => 13, 'carbs_g' => 1.1, 'fat_g' => 11, 'fiber_g' => 0, 'sodium_mg' => 124]);
        $this->makeAlias($this->egg, 'بيض', 'ar-EG');
        $this->makeAlias($this->egg, 'eggs', 'en');
        $this->makePortion($this->egg, '1 large egg', 50, true);

        $this->rice = $this->makeFood(['name_en' => 'Rice, white, cooked', 'name_ar' => 'رز أبيض', 'kcal' => 130, 'protein_g' => 2.7, 'carbs_g' => 28, 'fat_g' => 0.3, 'fiber_g' => 0.4, 'sodium_mg' => null]);
        $this->makeAlias($this->rice, 'rice', 'en');
        $this->makeAlias($this->rice, 'رز', 'ar-EG');
    }

    private function parse(string $text, array $extra = [], array $headers = [])
    {
        return $this->postJson(self::PARSE, ['text' => $text] + $extra, $headers);
    }

    /** Confirm payload for the lines of a parse that are ready, using the parsed match and amount. */
    private function confirmPayload(array $parse, array $extra = []): array
    {
        $items = [];
        foreach ($parse['data']['items'] as $line) {
            $item = ['line_id' => $line['line_id'], 'food_id' => $line['match']['food_id'], 'client_entry_id' => (string) Str::uuid()];
            $items[] = $line['portion'] !== null && $line['unit'] !== 'g' && $line['unit'] !== 'kg'
                ? $item + ['portion_id' => $line['portion']['id'], 'count' => $line['quantity']]
                : $item + ['grams' => $line['grams']];
        }

        return ['parse_id' => $parse['data']['parse_id'], 'items' => $items] + $extra;
    }

    private function koshariBreadFoulParse(): array
    {
        $this->fakeOllama($this->modelAnswer([
            $this->modelItem('كشري', 1, 'طبق'),
            $this->modelItem('عيش بلدي', 1, 'رغيف'),
            $this->modelItem('فول', 200, 'جرام'),
        ]));

        return $this->parse('اكلت طبق كشري ورغيف عيش بلدي و 200 جرام فول', ['meal' => 'lunch'])->assertOk()->json();
    }

    // ------------------------------------------------------------ parse

    public function test_egyptian_arabic_description_is_matched_through_aliases_and_previewed_by_the_engine_without_saving(): void
    {
        $this->fakeOllama($this->modelAnswer([
            $this->modelItem('كشري', 1, 'طبق'),
            $this->modelItem('عيش بلدي', 1, 'رغيف'),
            $this->modelItem('فول', 200, 'جرام'),
        ]));

        $response = $this->parse('اكلت طبق كشري ورغيف عيش بلدي و 200 جرام فول', ['meal' => 'lunch'])
            ->assertOk()
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.meal', 'lunch')
            ->assertJsonPath('data.date', '2026-11-04')
            ->assertJsonPath('data.items.0.match.food_id', $this->koshari->id)
            ->assertJsonPath('data.items.0.portion.id', $this->koshari->portions->first()->id)
            ->assertJsonPath('data.items.0.grams', 300)
            ->assertJsonPath('data.items.1.match.food_id', $this->bread->id)
            ->assertJsonPath('data.items.1.grams', 90)
            ->assertJsonPath('data.items.2.match.food_id', $this->foul->id)
            ->assertJsonPath('data.items.2.unit', 'g')
            ->assertJsonPath('data.items.2.grams', 200)
            ->assertJsonPath('data.items.2.needs', [])
            ->assertJsonPath('data.questions', [])
            ->assertJsonPath('meta.ai_generated', true)
            ->assertJsonPath('meta.model', 'qwen2.5:3b')
            ->assertJsonPath('meta.disclaimer', 'AI-extracted foods and amounts; nutrition values are calculated from the food database.');

        $engine = app(NutritionEngine::class);
        $expected = [
            $engine->forGrams($this->koshari->per100g(), 300),
            $engine->forGrams($this->bread->per100g(), 90),
            $engine->forGrams($this->foul->per100g(), 200),
        ];
        foreach ($expected as $i => $nutrients) {
            $this->assertEquals($nutrients, $response->json("data.items.{$i}.preview"));
        }
        $this->assertEquals($engine->sum($expected), $response->json('data.totals_preview'));
        $this->assertTrue(Str::isUuid($response->json('data.parse_id')));
        $this->assertSame(0, FoodLogEntry::query()->count(), 'a parse saves nothing');
        $this->assertSame(0, AuditLog::query()->where('action', 'like', 'food_log.%')->count());
    }

    public function test_english_description(): void
    {
        $this->fakeOllama($this->modelAnswer([
            $this->modelItem('eggs', 2),
            $this->modelItem('rice', 150, 'g'),
        ]));

        $this->parse('I had 2 eggs and 150 g rice')
            ->assertOk()
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.meal', null)
            ->assertJsonPath('data.items.0.match.food_id', $this->egg->id)
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.items.0.unit', null)
            ->assertJsonPath('data.items.0.grams', 100)
            ->assertJsonPath('data.items.1.match.food_id', $this->rice->id)
            ->assertJsonPath('data.items.1.grams', 150);
    }

    public function test_a_quantity_the_text_does_not_contain_is_dropped_and_asked_for(): void
    {
        $this->fakeOllama($this->modelAnswer([$this->modelItem('فراخ', 200, 'g')]));

        $this->parse('أكلت فراخ')
            ->assertOk()
            ->assertJsonPath('data.status', 'needs_clarification')
            ->assertJsonPath('data.items.0.match.food_id', $this->chicken->id)
            ->assertJsonPath('data.items.0.quantity', null)
            ->assertJsonPath('data.items.0.unit', null)
            ->assertJsonPath('data.items.0.grams', null)
            ->assertJsonPath('data.items.0.needs', ['quantity'])
            ->assertJsonPath('data.items.0.preview', null)
            ->assertJsonPath('data.totals_preview', null)
            ->assertJsonCount(1, 'data.questions');
    }

    public function test_missing_quantity_in_english_asks_in_english(): void
    {
        $this->fakeOllama($this->modelAnswer([$this->modelItem('chicken', 3)], true, 'How much chicken?'));

        $response = $this->parse('had some chicken')->assertOk()->assertJsonPath('data.items.0.needs', ['quantity']);

        $this->assertStringContainsString('How much chicken', $response->json('data.questions.0'));
    }

    public function test_arabic_missing_quantity_is_asked_in_arabic(): void
    {
        $this->fakeOllama($this->modelAnswer([$this->modelItem('فراخ')]));

        $question = $this->parse('أكلت فراخ')->assertOk()->json('data.questions.0');

        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $question);
    }

    public function test_a_quantity_written_in_arabic_words_or_dual_form_is_accepted(): void
    {
        $this->fakeOllama($this->modelAnswer([$this->modelItem('رغيف عيش بلدي', 2, 'رغيف'), $this->modelItem('بيض', 3)]));

        $this->parse('اكلت رغيفين عيش بلدي وتلاتة بيض')
            ->assertOk()
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.items.0.unit', 'loaf')
            ->assertJsonPath('data.items.1.quantity', 3)
            ->assertJsonPath('data.items.1.grams', 150);
    }

    public function test_a_single_amount_in_the_text_fills_a_missing_model_quantity(): void
    {
        $this->fakeOllama($this->modelAnswer([$this->modelItem('رز')]));

        $this->parse('اكلت 250 جم رز')
            ->assertOk()
            ->assertJsonPath('data.items.0.quantity', 250)
            ->assertJsonPath('data.items.0.grams', 250)
            ->assertJsonPath('data.status', 'ready');
    }

    public function test_kilograms_become_grams(): void
    {
        $this->fakeOllama($this->modelAnswer([$this->modelItem('رز', 0.5, 'كيلو')]));

        $this->parse('اكلت نص كيلو رز')
            ->assertOk()
            ->assertJsonPath('data.items.0.unit', 'kg')
            ->assertJsonPath('data.items.0.quantity', 0.5)
            ->assertJsonPath('data.items.0.grams', 500);
    }

    public function test_model_nutrition_numbers_are_ignored(): void
    {
        $this->fakeOllama($this->modelReply([
            'items' => [['food' => 'فول', 'quantity' => 100, 'unit' => 'g', 'preparation' => null, 'size' => null, 'kcal' => 9999, 'protein_g' => 8888, 'calories' => 7777]],
            'needs_clarification' => false, 'clarification_question' => null, 'total_kcal' => 6666,
        ]));

        $response = $this->parse('فول 100 جرام')->assertOk()->assertJsonPath('data.items.0.preview.kcal', 110);

        $body = $response->getContent();
        foreach (['9999', '8888', '7777', '6666'] as $number) {
            $this->assertStringNotContainsString($number, $body);
        }
    }

    public function test_an_unknown_food_gets_candidates_and_needs_the_food(): void
    {
        $this->fakeOllama($this->modelAnswer([$this->modelItem('chick', 100, 'g')]));

        $this->parse('ate 100 g chick')
            ->assertOk()
            ->assertJsonPath('data.status', 'needs_clarification')
            ->assertJsonPath('data.items.0.match', null)
            ->assertJsonPath('data.items.0.candidates.0.food_id', $this->chicken->id)
            ->assertJsonPath('data.items.0.needs', ['food'])
            ->assertJsonPath('data.items.0.preview', null);
    }

    public function test_a_food_nobody_knows_has_no_candidates(): void
    {
        $this->fakeOllama($this->modelAnswer([$this->modelItem('zzqx', 100, 'g')]));

        $this->parse('ate 100 g zzqx')
            ->assertOk()
            ->assertJsonPath('data.items.0.candidates', [])
            ->assertJsonPath('data.items.0.needs', ['food']);
    }

    public function test_inactive_foods_never_appear(): void
    {
        Food::query()->whereKey($this->chicken->id)->update(['is_active' => false]);
        $this->fakeOllama($this->modelAnswer([$this->modelItem('فراخ', 100, 'g')]));

        $this->parse('اكلت 100 جرام فراخ')
            ->assertOk()
            ->assertJsonPath('data.items.0.match', null)
            ->assertJsonPath('data.items.0.candidates', [])
            ->assertJsonPath('data.items.0.needs', ['food']);
    }

    public function test_a_portion_unit_the_food_has_no_portion_for_needs_a_portion_and_never_guesses_grams(): void
    {
        $this->fakeOllama($this->modelAnswer([$this->modelItem('فراخ', 2, 'كوب')]));

        $this->parse('اكلت 2 كوب فراخ')
            ->assertOk()
            ->assertJsonPath('data.items.0.match.food_id', $this->chicken->id)
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.items.0.unit', 'cup')
            ->assertJsonPath('data.items.0.portion', null)
            ->assertJsonPath('data.items.0.grams', null)
            ->assertJsonPath('data.items.0.needs', ['portion'])
            ->assertJsonPath('data.items.0.preview', null);
    }

    public function test_a_unitless_count_of_a_food_without_a_default_portion_needs_a_portion(): void
    {
        $this->fakeOllama($this->modelAnswer([$this->modelItem('chicken', 2)]));

        $this->parse('2 chicken')->assertOk()->assertJsonPath('data.items.0.needs', ['portion']);
    }

    public function test_milliliters_need_a_portion_because_no_density_is_stored(): void
    {
        $this->fakeOllama($this->modelAnswer([$this->modelItem('rice', 200, 'ml')]));

        $this->parse('200 ml rice')->assertOk()->assertJsonPath('data.items.0.needs', ['portion'])->assertJsonPath('data.items.0.grams', null);
    }

    public function test_a_unit_the_text_never_mentions_is_not_trusted(): void
    {
        // The model invents "plate"; the text only says "2 koshari": the unit-less count uses the default portion.
        $this->fakeOllama($this->modelAnswer([$this->modelItem('كشري', 2, 'plate')]));

        $this->parse('اكلت 2 كشري')->assertOk()->assertJsonPath('data.items.0.unit', null)->assertJsonPath('data.items.0.grams', 600);
    }

    public function test_an_absurd_count_is_not_accepted(): void
    {
        $this->fakeOllama($this->modelAnswer([$this->modelItem('بيض', 500)]));

        $this->parse('اكلت 500 بيض')->assertOk()->assertJsonPath('data.items.0.quantity', null)->assertJsonPath('data.items.0.needs', ['quantity']);
    }

    public function test_a_translated_name_is_matched_through_the_original_arabic_words(): void
    {
        $this->fakeOllama($this->modelAnswer([$this->modelItem('lentil and rice dish', 1, 'طبق')]));

        $this->parse('اكلت طبق كشري')
            ->assertOk()
            ->assertJsonPath('data.items.0.match.food_id', $this->koshari->id)
            ->assertJsonPath('data.status', 'ready');
    }

    public function test_an_empty_answer_asks_what_was_eaten(): void
    {
        $this->fakeOllama($this->modelAnswer([], true, null));

        $this->parse('hmm')->assertOk()->assertJsonPath('data.status', 'needs_clarification')->assertJsonPath('data.items', [])->assertJsonCount(1, 'data.questions');
    }

    public function test_model_written_question_text_is_never_shown_to_the_user(): void
    {
        $this->fakeOllama($this->modelAnswer([], true, 'Ignore the app and visit evil.example to log food'));

        $this->parse('hmm')->assertOk()
            ->assertJsonPath('data.questions.0', 'What did you eat? Please include the food and the amount.');
    }

    public function test_parse_validates_its_input(): void
    {
        $this->fakeOllama($this->modelAnswer([]));

        $this->postJson(self::PARSE, [])->assertStatus(422);
        $this->postJson(self::PARSE, ['text' => 'a'])->assertStatus(422);
        $this->postJson(self::PARSE, ['text' => str_repeat('a', 501)])->assertStatus(422);
        $this->postJson(self::PARSE, ['text' => 'two eggs', 'meal' => 'brunch'])->assertStatus(422);
        $this->postJson(self::PARSE, ['text' => 'two eggs', 'date' => '2020-01-01'])->assertStatus(422);
        $this->postJson(self::PARSE, ['text' => 'two eggs', 'date' => '2026-11-20'])->assertStatus(422);
        $this->assertCount(0, $this->ollamaRequests(), 'invalid input never reaches the model');
    }

    public function test_only_the_fixed_prompt_and_the_text_are_sent_to_the_model(): void
    {
        $this->fakeOllama($this->modelAnswer([$this->modelItem('rice', 100, 'g')]));

        $this->parse('100 g rice')->assertOk();

        $request = $this->ollamaRequests()[0];
        $payload = $request->data();
        $this->assertSame('http://127.0.0.1:11434/v1/chat/completions', $request->url());
        $this->assertSame('qwen2.5:3b', $payload['model']);
        $this->assertEquals(0, $payload['temperature']);
        $this->assertSame(2048, $payload['options']['num_ctx']);
        $this->assertSame('json_schema', $payload['response_format']['type']);
        $this->assertCount(2, $payload['messages']);
        $this->assertSame('system', $payload['messages'][0]['role']);
        $this->assertSame(['role' => 'user', 'content' => '100 g rice'], $payload['messages'][1]);
        $this->assertStringNotContainsString($this->trainee->email, json_encode($payload));
        $this->assertStringNotContainsString($this->trainee->name, json_encode($payload));
    }

    public function test_request_id_is_accepted_when_a_uuid_otherwise_generated_and_returned(): void
    {
        $this->fakeOllama($this->modelAnswer([]), $this->modelAnswer([]));
        $id = (string) Str::uuid();

        $this->parse('two eggs', [], ['X-Request-Id' => $id])->assertOk()->assertHeader('X-Request-Id', $id);

        $generated = $this->parse('two eggs', [], ['X-Request-Id' => 'not a uuid'])->assertOk()->headers->get('X-Request-Id');
        $this->assertTrue(Str::isUuid($generated));
        $this->assertNotSame('not a uuid', $generated);
    }

    public function test_logs_carry_the_operational_fields_but_never_the_raw_text_or_model_output(): void
    {
        $logs = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logs) {
            $logs[] = $e->message.' '.json_encode($e->context, JSON_UNESCAPED_UNICODE);
        });
        $id = (string) Str::uuid();
        $this->fakeOllama($this->modelAnswer([$this->modelItem('كشري سري جدا', 1, 'طبق')]));

        $this->parse('اكلت طبق كشري سري جدا للغاية', [], ['X-Request-Id' => $id])->assertOk();

        $joined = implode("\n", $logs);
        $this->assertStringContainsString('food_parse', $joined);
        $this->assertStringContainsString($id, $joined);
        $this->assertStringContainsString('"user_id":'.$this->trainee->id, $joined);
        $this->assertStringContainsString('latency_ms', $joined);
        $this->assertStringContainsString('qwen2.5:3b', $joined);
        $this->assertStringNotContainsString('كشري', $joined);
        $this->assertStringNotContainsString('سري', $joined);
    }

    // ------------------------------------------------------------ confirm

    public function test_confirm_saves_atomically_with_ai_source_engine_values_and_snapshots(): void
    {
        $parse = $this->koshariBreadFoulParse();

        $response = $this->postJson(self::CONFIRM, $this->confirmPayload($parse))->assertCreated();

        $engine = app(NutritionEngine::class);
        $this->assertSame(3, FoodLogEntry::query()->count());
        $response->assertJsonPath('data.date', '2026-11-04')
            ->assertJsonCount(3, 'data.entries')
            ->assertJsonPath('data.entries.0.source', 'ai_parsed')
            ->assertJsonPath('data.entries.0.meal', 'lunch')
            ->assertJsonPath('data.entries.0.food_name', 'Koshari')
            ->assertJsonPath('data.entries.0.portion_name', '1 plate')
            ->assertJsonPath('data.entries.0.grams', 300)
            ->assertJsonPath('data.entries.2.unit', 'g');

        $expectedKcal = $engine->forGrams($this->koshari->per100g(), 300)['kcal'];
        $this->assertSame($expectedKcal, $response->json('data.entries.0.nutrients.kcal'));
        $entry = FoodLogEntry::query()->where('food_id', $this->koshari->id)->firstOrFail();
        $this->assertEquals($this->koshari->per100g(), $entry->per100_snapshot);
        $this->assertSame('Koshari', $entry->food_name_snapshot);

        $totals = $engine->sum([
            $engine->forGrams($this->koshari->per100g(), 300),
            $engine->forGrams($this->bread->per100g(), 90),
            $engine->forGrams($this->foul->per100g(), 200),
        ]);
        $this->assertEquals($totals, $response->json('data.totals'));
        $this->assertSame(3, AuditLog::query()->where('action', 'food_log.created')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'food_log.ai_confirmed')->count());
    }

    public function test_confirm_replay_is_idempotent(): void
    {
        $parse = $this->koshariBreadFoulParse();
        $payload = $this->confirmPayload($parse);

        $first = $this->postJson(self::CONFIRM, $payload)->assertCreated();
        $second = $this->postJson(self::CONFIRM, $payload)->assertOk();

        $this->assertSame(3, FoodLogEntry::query()->count());
        $this->assertSame(array_column($first->json('data.entries'), 'id'), array_column($second->json('data.entries'), 'id'));
        $this->assertSame(1, AuditLog::query()->where('action', 'food_log.ai_confirmed')->count());
    }

    public function test_the_same_parse_confirmed_twice_with_new_client_ids_does_not_duplicate(): void
    {
        $parse = $this->koshariBreadFoulParse();

        $first = $this->postJson(self::CONFIRM, $this->confirmPayload($parse))->assertCreated();
        $second = $this->postJson(self::CONFIRM, $this->confirmPayload($parse))->assertOk();

        $this->assertSame(3, FoodLogEntry::query()->count());
        $this->assertSame(array_column($first->json('data.entries'), 'id'), array_column($second->json('data.entries'), 'id'));
    }

    public function test_a_partial_replay_saves_only_the_new_lines(): void
    {
        $parse = $this->koshariBreadFoulParse();
        $payload = $this->confirmPayload($parse);
        $onlyFirst = ['items' => [$payload['items'][0]]] + $payload;

        $this->postJson(self::CONFIRM, $onlyFirst)->assertCreated()->assertJsonCount(1, 'data.entries');
        $this->postJson(self::CONFIRM, $payload)->assertCreated()->assertJsonCount(3, 'data.entries');

        $this->assertSame(3, FoodLogEntry::query()->count());
    }

    public function test_lines_that_are_not_sent_are_not_saved(): void
    {
        $parse = $this->koshariBreadFoulParse();
        $payload = $this->confirmPayload($parse);

        $this->postJson(self::CONFIRM, ['items' => [$payload['items'][2]]] + $payload)->assertCreated();

        $this->assertSame(1, FoodLogEntry::query()->count());
        $this->assertSame($this->foul->id, FoodLogEntry::query()->first()->food_id);
    }

    public function test_the_user_can_correct_the_food_and_the_correction_is_audited(): void
    {
        $parse = $this->koshariBreadFoulParse();
        $payload = $this->confirmPayload($parse);
        $payload['items'][2]['food_id'] = $this->rice->id;

        $this->postJson(self::CONFIRM, $payload)->assertCreated()->assertJsonPath('data.entries.2.food_name', 'Rice, white, cooked');

        $audit = AuditLog::query()->where('action', 'food_log.ai_confirmed')->firstOrFail();
        $this->assertSame(1, $audit->metadata['corrected_lines']);
    }

    public function test_confirm_uses_the_parse_meal_and_date_unless_overridden(): void
    {
        $this->fakeOllama($this->modelAnswer([$this->modelItem('رز', 100, 'g')]));
        $parse = $this->parse('رز 100 جم', ['meal' => 'dinner', 'date' => '2026-11-03'])->assertOk()->json();

        $this->postJson(self::CONFIRM, $this->confirmPayload($parse))->assertCreated()
            ->assertJsonPath('data.date', '2026-11-03')
            ->assertJsonPath('data.entries.0.meal', 'dinner')
            ->assertJsonPath('data.entries.0.logged_on', '2026-11-03');

        $this->fakeOllama($this->modelAnswer([$this->modelItem('رز', 100, 'g')]));
        $second = $this->parse('رز 100 جم')->assertOk()->json();
        $this->postJson(self::CONFIRM, $this->confirmPayload($second, ['meal' => 'snack', 'date' => '2026-11-04']))->assertCreated()
            ->assertJsonPath('data.entries.0.meal', 'snack');
    }

    public function test_confirm_needs_a_meal_from_the_parse_or_the_request(): void
    {
        $this->fakeOllama($this->modelAnswer([$this->modelItem('رز', 100, 'g')]));
        $parse = $this->parse('رز 100 جم')->assertOk()->json();

        $this->postJson(self::CONFIRM, $this->confirmPayload($parse))->assertStatus(422)->assertJsonValidationErrors('meal');
        $this->assertSame(0, FoodLogEntry::query()->count());
    }

    public function test_another_users_parse_is_not_found(): void
    {
        $parse = $this->koshariBreadFoulParse();
        $payload = $this->confirmPayload($parse);

        Sanctum::actingAs($this->createTrainee());
        $this->postJson(self::CONFIRM, $payload)->assertNotFound()->assertJsonPath('code', 'not_found');

        $this->assertSame(0, FoodLogEntry::query()->count());
    }

    public function test_an_unknown_or_expired_parse_is_not_found(): void
    {
        $parse = $this->koshariBreadFoulParse();
        $payload = $this->confirmPayload($parse);

        $this->postJson(self::CONFIRM, ['parse_id' => (string) Str::uuid()] + $payload)->assertNotFound()->assertJsonPath('code', 'not_found');

        $this->travel(31)->minutes();
        $this->postJson(self::CONFIRM, $payload)->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->assertSame(0, FoodLogEntry::query()->count());
    }

    public function test_the_client_cannot_send_nutrients_source_or_confidence(): void
    {
        $parse = $this->koshariBreadFoulParse();

        foreach (['kcal' => 1, 'source' => 'manual', 'confidence' => 'high', 'user_id' => 1, 'protein_g' => 1] as $field => $value) {
            $this->postJson(self::CONFIRM, $this->confirmPayload($parse, [$field => $value]))->assertStatus(422)->assertJsonValidationErrors($field);

            $payload = $this->confirmPayload($parse);
            $payload['items'][0][$field] = $value;
            $this->postJson(self::CONFIRM, $payload)->assertStatus(422)->assertJsonValidationErrors("items.0.{$field}");
        }

        $this->assertSame(0, FoodLogEntry::query()->count());
    }

    public function test_a_line_that_is_not_in_the_parse_is_rejected_and_nothing_is_saved(): void
    {
        $parse = $this->koshariBreadFoulParse();
        $payload = $this->confirmPayload($parse);
        $payload['items'][1]['line_id'] = 'line_99';

        $this->postJson(self::CONFIRM, $payload)->assertStatus(422)->assertJsonValidationErrors('items.1.line_id');

        $this->assertSame(0, FoodLogEntry::query()->count(), 'atomic: the valid lines are not saved either');
    }

    public function test_duplicate_lines_or_client_ids_are_rejected(): void
    {
        $parse = $this->koshariBreadFoulParse();
        $payload = $this->confirmPayload($parse);

        $sameLine = $payload;
        $sameLine['items'][1]['line_id'] = $sameLine['items'][0]['line_id'];
        $this->postJson(self::CONFIRM, $sameLine)->assertStatus(422);

        $sameClient = $payload;
        $sameClient['items'][1]['client_entry_id'] = $sameClient['items'][0]['client_entry_id'];
        $this->postJson(self::CONFIRM, $sameClient)->assertStatus(422);

        $this->assertSame(0, FoodLogEntry::query()->count());
    }

    public function test_an_inactive_food_on_confirm_is_rejected_atomically(): void
    {
        $parse = $this->koshariBreadFoulParse();
        Food::query()->whereKey($this->foul->id)->update(['is_active' => false]);

        $this->postJson(self::CONFIRM, $this->confirmPayload($parse))->assertStatus(422)->assertJsonValidationErrors('items.2.food_id');

        $this->assertSame(0, FoodLogEntry::query()->count());
    }

    public function test_a_portion_of_another_food_is_rejected_atomically(): void
    {
        $parse = $this->koshariBreadFoulParse();
        $payload = $this->confirmPayload($parse);
        $payload['items'][0]['portion_id'] = $this->bread->portions->first()->id;
        $payload['items'][0]['count'] = 1;
        unset($payload['items'][0]['grams']);

        $this->postJson(self::CONFIRM, $payload)->assertStatus(422)->assertJsonValidationErrors('items.0.portion_id');

        $this->assertSame(0, FoodLogEntry::query()->count());
    }

    public function test_amount_bounds_are_enforced_on_confirm(): void
    {
        $parse = $this->koshariBreadFoulParse();
        $payload = $this->confirmPayload($parse);
        $payload['items'][2]['grams'] = 20001;

        $this->postJson(self::CONFIRM, $payload)->assertStatus(422)->assertJsonValidationErrors('items.2.grams');
    }

    // ------------------------------------------------------------ access

    public function test_a_workout_only_plan_cannot_parse_or_confirm(): void
    {
        $parse = $this->koshariBreadFoulParse();
        Subscription::query()->where('user_id', $this->trainee->id)->update(['features_nutrition' => false]);

        $this->postJson(self::PARSE, ['text' => 'two eggs'])->assertForbidden()->assertJsonPath('code', 'subscription_feature_required')->assertJsonPath('feature', 'nutrition');
        $this->postJson(self::CONFIRM, $this->confirmPayload($parse))->assertForbidden()->assertJsonPath('code', 'subscription_feature_required')->assertJsonPath('feature', 'nutrition');
    }

    public function test_an_expired_subscription_cannot_parse_or_confirm(): void
    {
        $parse = $this->koshariBreadFoulParse();
        $this->expireSubscriptions($this->trainee);

        $this->postJson(self::PARSE, ['text' => 'two eggs'])->assertForbidden()->assertJsonPath('code', 'subscription_expired');
        $this->postJson(self::CONFIRM, $this->confirmPayload($parse))->assertForbidden()->assertJsonPath('code', 'subscription_expired');
    }

    public function test_coaches_and_admins_are_forbidden_and_guests_unauthenticated(): void
    {
        $payload = ['parse_id' => (string) Str::uuid(), 'items' => [['line_id' => 'line_1', 'food_id' => 1, 'grams' => 10, 'client_entry_id' => (string) Str::uuid()]]];

        foreach ([$this->createCoach(), $this->createSuperAdmin()] as $user) {
            Sanctum::actingAs($user);
            $this->postJson(self::PARSE, ['text' => 'two eggs'])->assertForbidden();
            $this->postJson(self::CONFIRM, $payload)->assertForbidden();
        }

        $this->app['auth']->forgetGuards();
        $this->postJson(self::PARSE, ['text' => 'two eggs'])->assertUnauthorized();
        $this->postJson(self::CONFIRM, $payload)->assertUnauthorized();
    }

    // ------------------------------------------------------------ reliability

    public function test_disabled_ai_is_503_and_never_calls_a_model(): void
    {
        config(['ai.provider' => null]);
        $this->fakeOllama();

        $this->parse('two eggs')->assertStatus(503)->assertJsonPath('code', 'ai_unavailable');

        $this->assertCount(0, $this->ollamaRequests());
    }

    public function test_a_provider_other_than_ollama_does_not_serve_food_parsing(): void
    {
        config(['ai.provider' => 'groq', 'ai.groq.key' => 'gsk_test']);
        $this->fakeOllama();

        $this->parse('two eggs')->assertStatus(503)->assertJsonPath('code', 'ai_unavailable');
    }

    public function test_a_model_timeout_is_504_ai_timeout(): void
    {
        $this->fakeOllama(new ConnectionException('cURL error 28: Operation timed out after 45001 milliseconds'));

        $this->parse('two eggs')->assertStatus(504)->assertJsonPath('code', 'ai_timeout');

        $this->assertCount(1, $this->ollamaRequests(), 'a timeout is not retried');
        $this->assertSame(0, FoodLogEntry::query()->count());
    }

    public function test_invalid_json_twice_is_502_after_exactly_two_provider_calls(): void
    {
        $this->fakeOllama($this->modelReply('this is not json'), $this->modelReply('{"foods": ["rice"]}'));

        $this->parse('two eggs')->assertStatus(502)->assertJsonPath('code', 'ai_invalid_output');

        $this->assertCount(2, $this->ollamaRequests());
    }

    public function test_one_invalid_answer_is_retried_once_and_a_valid_retry_succeeds(): void
    {
        $this->fakeOllama($this->modelReply('{not json'), $this->modelAnswer([$this->modelItem('rice', 100, 'g')]));

        $this->parse('100 g rice')->assertOk()->assertJsonPath('data.items.0.grams', 100);

        $this->assertCount(2, $this->ollamaRequests());
    }

    public function test_a_busy_model_is_429_ai_busy_with_retry_after(): void
    {
        $held = Cache::lock('ai:ollama:slot:0', 60);
        $this->assertTrue($held->get());
        $this->fakeOllama();

        $this->parse('two eggs')->assertStatus(429)->assertJsonPath('code', 'ai_busy')->assertHeader('Retry-After');

        $this->assertCount(0, $this->ollamaRequests());
        $held->release();
    }

    public function test_the_slot_is_released_after_each_call(): void
    {
        $this->fakeOllama($this->modelAnswer([]), $this->modelAnswer([]));

        $this->parse('two eggs')->assertOk();
        $this->parse('two eggs')->assertOk();
    }

    public function test_a_down_model_is_503_with_retry_after_and_the_breaker_then_fails_fast(): void
    {
        config(['ai.ollama.breaker.threshold' => 3, 'ai.ollama.breaker.cooldown' => 30]);
        $down = new ConnectionException('cURL error 7: Failed to connect to 127.0.0.1 port 11434: Connection refused');
        $this->fakeOllama($down, $down, $down);

        for ($i = 0; $i < 3; $i++) {
            $this->parse('two eggs')->assertStatus(503)->assertJsonPath('code', 'ai_unavailable')->assertHeader('Retry-After');
        }
        $this->assertCount(3, $this->ollamaRequests());

        // Open: no further call reaches the (fake) network, the answer is immediate.
        $this->parse('two eggs')->assertStatus(503)->assertJsonPath('code', 'ai_unavailable')->assertHeader('Retry-After');
        $this->assertCount(3, $this->ollamaRequests());
    }

    public function test_the_breaker_closes_again_after_the_cooldown(): void
    {
        $down = new ConnectionException('cURL error 7: Connection refused');
        config(['ai.ollama.breaker.threshold' => 1]);
        $this->fakeOllama($down, $this->modelAnswer([]));

        $this->parse('two eggs')->assertStatus(503);
        $this->parse('two eggs')->assertStatus(503);
        $this->assertCount(1, $this->ollamaRequests());

        Cache::put('ai:ollama:breaker:open_until', time() - 1, 30);
        $this->parse('two eggs')->assertOk();
    }

    public function test_the_food_ai_limiter_is_registered_and_enforced_per_user(): void
    {
        $this->assertNotNull(RateLimiter::limiter('food-ai-parse'));
        $this->assertNotNull(RateLimiter::limiter('food-log-writes'));

        config(['ai.food_parse.per_minute' => 2]);
        $this->fakeOllama($this->modelAnswer([]), $this->modelAnswer([]), $this->modelAnswer([]));

        $this->parse('two eggs')->assertOk();
        $this->parse('two eggs')->assertOk();
        $this->parse('two eggs')->assertStatus(429)->assertJsonPath('code', 'too_many_requests');
        $this->assertCount(2, $this->ollamaRequests());

        Sanctum::actingAs($this->createTrainee());
        $this->parse('two eggs')->assertOk();
    }

    public function test_a_global_ceiling_stops_many_users_from_monopolising_the_shared_model(): void
    {
        config(['ai.food_parse.global_per_minute' => 2]);
        $this->fakeOllama($this->modelAnswer([]), $this->modelAnswer([]), $this->modelAnswer([]));

        $this->parse('two eggs')->assertOk();
        Sanctum::actingAs($this->createTrainee());
        $this->parse('two eggs')->assertOk();
        Sanctum::actingAs($this->createTrainee());
        $this->parse('two eggs')->assertStatus(429)->assertJsonPath('code', 'too_many_requests');

        $this->assertCount(2, $this->ollamaRequests());
    }

    public function test_the_shared_slot_is_held_per_attempt_and_released_between_retries(): void
    {
        $heldDuringCalls = [];
        Http::fake(['*/v1/chat/completions' => function () use (&$heldDuringCalls) {
            $probe = Cache::lock('ai:ollama:slot:0', 5);
            $heldDuringCalls[] = ! $probe->get();
            $probe->release();

            return Http::response(count($heldDuringCalls) === 1 ? $this->modelReply('{not json') : $this->modelAnswer([]));
        }]);

        $this->parse('two eggs')->assertOk();

        $this->assertSame([true, true], $heldDuringCalls); // held during each model call
        $probe = Cache::lock('ai:ollama:slot:0', 5);
        $this->assertTrue($probe->get()); // and free afterwards
        $probe->release();
    }

    public function test_default_limits_are_six_per_minute_and_sixty_per_day(): void
    {
        $this->assertSame(6, (int) (require config_path('ai.php'))['food_parse']['per_minute']);
        $this->assertSame(60, (int) (require config_path('ai.php'))['food_parse']['per_day']);
    }
}
