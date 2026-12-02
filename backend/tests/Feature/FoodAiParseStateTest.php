<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesFoodParseModel;

/** AI food parse: cooking-state safety (never substitute raw for cooked, dried for boiled...) with questions in the user's language. */
class FoodAiParseStateTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesUsers;
    use FakesFoodParseModel;

    private const PARSE = '/api/v1/trainee/food-log/parse';

    private User $trainee;

    /** @var array<string, Food> */
    private array $f = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));
        Cache::flush();
        $this->enableFoodParseModel();
        $this->trainee = $this->createTrainee();
        Sanctum::actingAs($this->trainee);

        $this->f['rice_raw'] = $this->makeFood(['name_en' => 'Rice, white, long grain, unenriched, raw', 'category' => 'Cereal Grains and Pasta', 'kcal' => 359]);
        $this->f['egg_dried'] = $this->makeFood(['name_en' => 'Egg, whole, dried', 'category' => 'Dairy and Egg Products', 'kcal' => 594]);
        $this->f['chicken_raw'] = $this->makeFood(['name_en' => 'Chicken, breast, boneless, skinless, raw', 'category' => 'Poultry Products', 'kcal' => 120]);
        $this->f['tuna_canned'] = $this->makeFood(['name_en' => 'Fish, tuna, light, canned in water, drained solids', 'category' => 'Finfish and Shellfish Products', 'kcal' => 116]);
        $this->makeAlias($this->f['chicken_raw'], 'صدور فراخ', 'ar-EG');
        $this->makeAlias($this->f['rice_raw'], 'رز', 'ar-EG');
        $this->makeAlias($this->f['tuna_canned'], 'تونة', 'ar-EG');
    }

    private function parseLine(string $text, array $item): array
    {
        $this->fakeFoodParseModel($this->modelAnswer([$item]));

        return $this->postJson(self::PARSE, ['text' => $text, 'meal' => 'lunch'])->assertOk()->json('data');
    }

    public function test_cooked_rice_is_not_in_the_catalog_so_raw_rice_is_never_substituted_english(): void
    {
        $data = $this->parseLine('ate 150 g cooked rice', $this->modelItem('cooked rice', 150, 'g'));
        $line = $data['items'][0];

        $this->assertSame('needs_clarification', $data['status']);
        $this->assertNull($line['match']);
        $this->assertSame(['food'], $line['needs']);
        $this->assertNull($line['preview']);
        $this->assertContains($this->f['rice_raw']->id, array_column($line['candidates'], 'food_id'), 'raw rice stays selectable by the user');
        $this->assertSame(
            ['There is no cooked rice in the food database. Did you mean another item, or do you want to log the raw (uncooked) weight?'],
            $data['questions'],
        );
    }

    public function test_the_models_preparation_counts_when_the_users_text_says_it(): void
    {
        $data = $this->parseLine('ate 150 g rice cooked', $this->modelItem('rice', 150, 'g', 'cooked'));

        $this->assertNull($data['items'][0]['match']);
        $this->assertSame(['There is no cooked rice in the food database. Did you mean another item, or do you want to log the raw (uncooked) weight?'], $data['questions']);
    }

    public function test_a_preparation_the_user_never_wrote_is_ignored(): void
    {
        // The model invented "grilled": the user's text has no state word, so raw chicken is "ambiguous", not "no grilled chicken".
        $data = $this->parseLine('ate 200 g chicken breast boneless', $this->modelItem('chicken breast boneless', 200, 'g', 'grilled'));

        $this->assertNull($data['items'][0]['match']);
        $this->assertSame(['Raw or cooked? Was the chicken breast boneless weighed raw or cooked?'], $data['questions']);
    }

    public function test_cooked_rice_is_unavailable_in_arabic_with_the_arabic_question(): void
    {
        $data = $this->parseLine('اكلت 150 جرام رز مطبوخ', $this->modelItem('رز مطبوخ', 150, 'جرام'));
        $line = $data['items'][0];

        $this->assertNull($line['match']);
        $this->assertSame(['food'], $line['needs']);
        $this->assertSame(['مفيش رز مطبوخ في قاعدة البيانات. تحب تختار صنف تاني ولا تسجل الوزن قبل الطبخ (نيء)؟'], $data['questions']);
    }

    public function test_boiled_egg_never_picks_dried_egg(): void
    {
        $data = $this->parseLine('ate 2 boiled egg', $this->modelItem('boiled egg', 2, null));
        $line = $data['items'][0];

        $this->assertNull($line['match']);
        $this->assertSame('There is no boiled egg in the food database. Did you mean another item, or do you want to log the raw (uncooked) weight?', $data['questions'][0]);
        $this->assertContains($this->f['egg_dried']->id, array_column($line['candidates'], 'food_id'));
    }

    public function test_a_stateless_raw_chicken_is_ambiguous_in_english_and_arabic(): void
    {
        $en = $this->parseLine('ate 200 g chicken breast boneless', $this->modelItem('chicken breast boneless', 200, 'g'));
        $this->assertNull($en['items'][0]['match']);
        $this->assertStringStartsWith('Raw or cooked?', $en['questions'][0]);

        $ar = $this->parseLine('اكلت 200 جرام صدور فراخ', $this->modelItem('صدور فراخ', 200, 'جرام'));
        $this->assertNull($ar['items'][0]['match']);
        $this->assertSame(['نيء ولا مطبوخ؟ صدور فراخ كان قبل الطبخ ولا بعده؟'], $ar['questions']);
        $this->assertContains($this->f['chicken_raw']->id, array_column($ar['items'][0]['candidates'], 'food_id'));
    }

    public function test_a_translated_name_cannot_pair_a_raw_alias_food_with_a_grilled_request(): void
    {
        // The model translated the name; the verbatim Arabic alias would match raw chicken, but the user asked for grilled.
        $data = $this->parseLine('اكلت 200 جرام صدور فراخ مشوية', $this->modelItem('grilled chicken breast', 200, 'جرام'));
        $line = $data['items'][0];

        $this->assertNull($line['match']);
        $this->assertSame(['food'], $line['needs']);
        $this->assertSame(['مفيش chicken breast مشوي في قاعدة البيانات. تحب تختار صنف تاني ولا تسجل الوزن قبل الطبخ (نيء)؟'], $data['questions']);
    }

    public function test_a_state_compatible_single_food_still_auto_matches(): void
    {
        $tuna = $this->parseLine('ate 100 g canned tuna', $this->modelItem('canned tuna', 100, 'g'));
        $this->assertSame($this->f['tuna_canned']->id, $tuna['items'][0]['match']['food_id']);
        $this->assertSame([], $tuna['items'][0]['needs']);
        $this->assertSame('ready', $tuna['status']);

        $arabic = $this->parseLine('اكلت 100 جرام تونة معلبة', $this->modelItem('تونة معلبة', 100, 'جرام'));
        $this->assertSame($this->f['tuna_canned']->id, $arabic['items'][0]['match']['food_id']);
        $this->assertSame('ready', $arabic['status']);

        $cooked = $this->makeFood(['name_en' => 'Rice, white, long grain, cooked', 'category' => 'Cereal Grains and Pasta', 'kcal' => 130]);
        $rice = $this->parseLine('ate 150 g cooked rice', $this->modelItem('cooked rice', 150, 'g'));
        $this->assertSame($cooked->id, $rice['items'][0]['match']['food_id']);
        $this->assertSame('ready', $rice['status']);
        $this->assertSame(195.0, (float) $rice['items'][0]['preview']['kcal']);
    }

    public function test_raw_rice_is_selected_when_the_user_says_raw(): void
    {
        $data = $this->parseLine('ate 100 g raw rice', $this->modelItem('raw rice', 100, 'g'));

        $this->assertSame($this->f['rice_raw']->id, $data['items'][0]['match']['food_id']);
        $this->assertSame('ready', $data['status']);
    }

    public function test_the_response_shape_is_unchanged_by_the_internal_state_info(): void
    {
        $data = $this->parseLine('ate 150 g cooked rice', $this->modelItem('cooked rice', 150, 'g'));

        $this->assertSame(['parse_id', 'status', 'meal', 'date', 'items', 'questions', 'totals_preview'], array_keys($data));
        $this->assertEqualsCanonicalizing(
            ['line_id', 'food_text', 'quantity', 'unit', 'preparation', 'size', 'match', 'candidates', 'portion', 'grams', 'needs', 'preview'],
            array_keys($data['items'][0]),
        );
        $this->assertArrayNotHasKey('state', $data['items'][0]);
    }
}
