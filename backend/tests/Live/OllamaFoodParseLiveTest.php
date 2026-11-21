<?php

namespace Tests\Live;

use App\Models\FoodLogEntry;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesUsers;
use Tests\Feature\FeatureTestCase;

/**
 * Opt-in live check against the REAL local Ollama (127.0.0.1:11434, qwen2.5:3b). Skipped unless OLLAMA_LIVE_TESTS=1 and
 * not part of the default suites (tests/Live is in no phpunit suite). The database is the in-memory SQLite one from
 * phpunit.xml, seeded with a few test foods; the development database is never touched.
 *
 *   OLLAMA_LIVE_TESTS=1 vendor/bin/phpunit tests/Live/OllamaFoodParseLiveTest.php
 */
#[Group('ollama-live')]
class OllamaFoodParseLiveTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesUsers;

    private User $trainee;

    protected function setUp(): void
    {
        if (getenv('OLLAMA_LIVE_TESTS') !== '1') {
            $this->markTestSkipped('Set OLLAMA_LIVE_TESTS=1 to run the live Ollama food parsing test.');
        }

        parent::setUp();

        Cache::flush();
        config([
            'ai.provider' => 'ollama', 'ai.ollama.base_url' => 'http://127.0.0.1:11434', 'ai.ollama.model' => 'qwen2.5:3b',
            'ai.ollama.timeout' => 90, 'ai.ollama.queue_wait_ms' => 0,
        ]);
        $this->trainee = $this->createTrainee();
        Sanctum::actingAs($this->trainee);

        $chicken = $this->makeFood(['name_en' => 'Chicken breast, grilled', 'name_ar' => 'صدور فراخ', 'kcal' => 165, 'protein_g' => 31, 'carbs_g' => 0, 'fat_g' => 3.6]);
        $this->makeAlias($chicken, 'فراخ', 'ar-EG');
        $this->makeAlias($chicken, 'chicken', 'en');
        $koshari = $this->makeFood(['name_en' => 'Koshari', 'name_ar' => 'كشري', 'kcal' => 160, 'protein_g' => 5.5, 'carbs_g' => 29, 'fat_g' => 2.8]);
        $this->makePortion($koshari, '1 plate', 300, true)->forceFill(['name_ar' => 'طبق'])->save();
        $egg = $this->makeFood(['name_en' => 'Egg, whole, boiled', 'name_ar' => 'بيض مسلوق', 'kcal' => 155, 'protein_g' => 13, 'carbs_g' => 1.1, 'fat_g' => 11]);
        $this->makeAlias($egg, 'eggs', 'en');
        $this->makeAlias($egg, 'egg', 'en');
        $this->makePortion($egg, '1 large egg', 50, true);
        $rice = $this->makeFood(['name_en' => 'Rice, white, cooked', 'name_ar' => 'رز أبيض', 'kcal' => 130, 'protein_g' => 2.7, 'carbs_g' => 28, 'fat_g' => 0.3]);
        $this->makeAlias($rice, 'rice', 'en');
    }

    private function live(string $text): array
    {
        $started = microtime(true);
        $response = $this->postJson('/api/v1/trainee/food-log/parse', ['text' => $text, 'meal' => 'lunch'])->assertOk();
        fwrite(STDERR, sprintf("\n[ollama-live] %.1fs  %s\n%s\n", microtime(true) - $started, $text, json_encode($response->json('data.items'), JSON_UNESCAPED_UNICODE)));

        $this->assertSame(0, FoodLogEntry::query()->count(), 'a parse saves nothing');

        return $response->json('data');
    }

    public function test_egyptian_arabic_description(): void
    {
        $data = $this->live('اكلت 200 جرام فراخ وطبق كشري');

        $this->assertNotEmpty($data['items']);
        foreach ($data['items'] as $item) {
            if ($item['quantity'] !== null) {
                $this->assertContains((float) $item['quantity'], [200.0, 1.0], 'a quantity not in the text must have been dropped');
            }
            $this->assertTrue($item['needs'] !== [] || $item['preview'] !== null);
        }
    }

    public function test_english_description(): void
    {
        $data = $this->live('I ate 2 eggs and 150 g rice');

        $this->assertNotEmpty($data['items']);
        foreach ($data['items'] as $item) {
            if ($item['quantity'] !== null) {
                $this->assertContains((float) $item['quantity'], [2.0, 150.0]);
            }
        }
    }
}
