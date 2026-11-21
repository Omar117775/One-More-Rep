<?php

namespace Tests\Live;

use App\Models\Food;
use App\Models\FoodAlias;
use App\Models\FoodLogEntry;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Integration\FlowTestCase;

/**
 * Opt-in END-TO-END check of the Spartan AI food flow on the real stack, run against the guarded PostgreSQL TEST
 * database (never the development database):
 *   real USDA Foundation import -> curated alias import (pending) -> Super Admin approval over the API
 *   -> Arabic search -> real Ollama parse (qwen2.5:3b) -> explicit confirm -> daily summary -> Spartan chat on Ollama.
 *
 * Run (PowerShell):  $env:OLLAMA_LIVE_TESTS='1'; $env:USDA_FOUNDATION_JSON='<path to FoodData_Central_foundation_food_json_2026-10-29.json>';
 *                    vendor/bin/phpunit -c phpunit.integration.xml tests/Live/SpartanEndToEndLiveTest.php
 * Model output is not deterministic, so model-dependent steps assert SAFETY properties (no wrong-state auto-match,
 * engine-computed numbers, nothing saved before confirm) rather than exact wording.
 */
#[Group('ollama-live')]
class SpartanEndToEndLiveTest extends FlowTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $json = (string) getenv('USDA_FOUNDATION_JSON');
        if (getenv('OLLAMA_LIVE_TESTS') !== '1' || $json === '' || ! is_file($json)) {
            $this->markTestSkipped('Set OLLAMA_LIVE_TESTS=1 and USDA_FOUNDATION_JSON to run the end-to-end Spartan test.');
        }

        // Real local runtime, private loopback only (the production guard is unchanged).
        config([
            'ai.provider' => 'ollama', 'ai.ollama.base_url' => 'http://127.0.0.1:11434', 'ai.ollama.model' => 'qwen2.5:3b',
            'ai.ollama.timeout' => 120, 'ai.timeout' => 120, 'ai.turn_deadline' => 240, 'cache.default' => 'array',
        ]);
        Cache::flush();
    }

    public function test_spartan_food_flow_end_to_end(): void
    {
        $log = fn (string $line) => fwrite(STDERR, "[e2e] {$line}\n");

        // 1. Real Foundation Foods import into the TEST database (same command and option as the approved dev import).
        $this->assertSame(0, Artisan::call('foods:import-usda', ['path' => getenv('USDA_FOUNDATION_JSON'), '--apply' => true, '--negative-carbs-as-zero' => true]));
        $this->assertSame(374, Food::query()->count());
        $log('imported foods: '.Food::query()->count());

        // 2. Curated aliases arrive as PENDING.
        $this->assertSame(0, Artisan::call('foods:import-aliases', ['file' => base_path('database/data/food_aliases_ar.csv'), '--apply' => true]));
        $this->assertSame(316, FoodAlias::query()->where('status', 'pending')->count());

        // 3. Super Admin approves the chicken-breast and rice names through the real API.
        $admin = $this->createSuperAdmin(['email_verified_at' => now()]);
        $ids = FoodAlias::query()->whereIn('alias', ['صدور فراخ', 'صدر فراخ', 'رز أبيض', 'رز'])->pluck('id')->all();
        $this->as($admin)->postJson('/api/v1/admin/food-aliases/approve', ['ids' => $ids])->assertOk();
        $this->assertSame(count($ids), FoodAlias::query()->where('status', 'approved')->count());

        // 4. A subscribed trainee searches in Arabic with the Arabic UI locale.
        $trainee = $this->createTrainee();
        $this->giveSubscription($trainee, 'active', null, 60);
        $this->as($trainee);
        $names = collect($this->getJson('/api/v1/foods?q='.rawurlencode('صدور فراخ').'&locale=ar')->assertOk()->json('data'))->pluck('name_en');
        $log('search صدور فراخ: '.$names->take(3)->implode(' | '));
        $this->assertTrue($names->contains(fn ($n) => str_contains($n, 'breast')), 'Arabic name finds chicken breast foods');

        // 5. Real model parse: cooked chicken breast. Nothing is saved; any automatic match must be a COOKED breast.
        $t = microtime(true);
        $parse = $this->postJson('/api/v1/trainee/food-log/parse', ['text' => 'اكلت 200 جرام صدور فراخ مطبوخة', 'meal' => 'lunch']);
        $log('parse 1 status '.$parse->status().' in '.round(microtime(true) - $t, 1).' s: '.json_encode($parse->json('data.items'), JSON_UNESCAPED_UNICODE));
        $parse->assertOk();
        $this->assertSame(0, FoodLogEntry::query()->count(), 'parse never saves');
        foreach ($parse->json('data.items') as $item) {
            if ($item['match'] !== null && str_contains(strtolower($item['match']['name_en']), 'breast')) {
                $this->assertStringContainsString('cooked', strtolower($item['match']['name_en']), 'never a raw breast for "مطبوخة"');
                if ($item['preview'] !== null && $item['grams'] !== null) {
                    $food = Food::query()->findOrFail($item['match']['food_id']);
                    $this->assertEquals((int) round($food->kcal * $item['grams'] / 100), $item['preview']['kcal'], 'engine, not model, computed kcal');
                }
            }
        }

        // 6. Real model parse: "white rice" without a state is NEVER auto-selected as raw rice.
        $parse2 = $this->postJson('/api/v1/trainee/food-log/parse', ['text' => 'اكلت طبق رز أبيض', 'meal' => 'lunch'])->assertOk();
        $log('parse 2: '.json_encode(['status' => $parse2->json('data.status'), 'items' => $parse2->json('data.items'), 'questions' => $parse2->json('data.questions')], JSON_UNESCAPED_UNICODE));
        foreach ($parse2->json('data.items') as $item) {
            $this->assertFalse(
                $item['match'] !== null && str_contains(strtolower($item['match']['name_en']), 'rice') && str_contains(strtolower($item['match']['name_en']), 'raw'),
                'raw rice is never auto-selected for a meal of rice'
            );
        }

        // 7. Explicit confirmation saves engine values (user picks the cooked breast explicitly if the model missed it).
        $cooked = Food::query()->where('source_ref', '331960')->firstOrFail();
        $line = collect($parse->json('data.items'))->first();
        $confirm = $this->postJson('/api/v1/trainee/food-log/confirm', [
            'parse_id' => $parse->json('data.parse_id'),
            'items' => [['line_id' => $line['line_id'], 'food_id' => $cooked->id, 'grams' => 200, 'client_entry_id' => (string) Str::uuid()]],
        ]);
        $log('confirm status '.$confirm->status());
        $confirm->assertSuccessful();
        $entry = FoodLogEntry::query()->firstOrFail();
        $this->assertSame((int) round($cooked->kcal * 2), (int) $entry->kcal);
        $this->assertSame('ai_parsed', $entry->source->value ?? $entry->source);
        $this->getJson('/api/v1/trainee/food-log/summary?date=2026-11-04')->assertOk()->assertJsonPath('data.totals.kcal', (int) $entry->kcal);

        // 8. Spartan chat on Ollama: a nutrition question answered; the empty knowledge base is reported honestly.
        $conversation = $this->postJson('/api/v1/ai/conversations', [])->assertSuccessful()->json('data.id');
        $t = microtime(true);
        $reply = $this->postJson("/api/v1/ai/conversations/{$conversation}/messages", ['content' => 'كام جرام بروتين أحتاج في اليوم لو وزني 80 كيلو وبلعب حديد؟']);
        $log('chat status '.$reply->status().' in '.round(microtime(true) - $t, 1).' s, knowledge='.json_encode($reply->json('data.knowledge')).' sources='.count((array) $reply->json('data.sources')));
        $reply->assertSuccessful();
        $this->assertNotSame('', trim((string) $reply->json('data.content')));
        $this->assertSame([], $reply->json('data.sources'), 'no approved knowledge content, so no citations');
    }
}
