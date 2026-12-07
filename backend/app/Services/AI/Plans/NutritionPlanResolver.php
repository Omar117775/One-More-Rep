<?php

namespace App\Services\AI\Plans;

use App\Enums\Enums\FoodUnit;
use App\Exceptions\AI\AiInvalidOutputException;
use App\Exceptions\AI\AiSafetyViolationException;
use App\Models\Food;
use App\Models\FoodPortion;
use App\Services\AI\FoodParse\FoodMatcher;
use App\Services\AI\FoodParse\FoodUnitResolver;
use App\Services\AI\Guard\OutputGuard;
use App\Services\Nutrition\Food\NutritionEngine;
use App\Support\Text\FoodQuery;
use App\Support\Text\FoodState;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Turns the model's plan DRAFT (foods + amounts, no numbers) into a plan with backend-computed nutrition. Same rules
 * as meal parsing for confident matches; when there is none, the closest catalog food is used only if it is clearly the
 * same food (see closest(); labelled `match_quality: closest`), grams come from g/kg or an EXISTING portion (never guessed; ml/l have no stored density), and every
 * nutrient comes from NutritionEngine::forGrams. A food with a missing energy or macro value is treated as unresolved:
 * nothing is invented, and unresolved items are left OUT of the plan and listed in `unmatched_items`.
 */
class NutritionPlanResolver
{
    public const SOURCE = 'food_database';

    public const MAX_DAILY_KCAL = 6000;

    /** Daily macro caps in grams (computed totals). */
    public const MAX_PROTEIN_G = 400;

    public const MAX_CARBS_G = 900;

    public const MAX_FAT_G = 300;

    private const MAX_GRAMS = 20000;

    /** Why the last resolveItem() returned null (telemetry only): food | amount_<unit> | nutrient. */
    private string $lastFailure = 'food';

    public function __construct(
        private readonly FoodMatcher $matcher,
        private readonly FoodUnitResolver $units,
        private readonly NutritionEngine $engine,
    ) {}

    /**
     * @param  array<string, mixed>  $draft  output of NutritionPlanParser::parse()
     * @return array<string, mixed> the structured plan that is stored in the assistant message
     *
     * @throws AiInvalidOutputException nothing resolved, a day left empty, or an incomplete plan under the energy floor
     * @throws AiSafetyViolationException complete plan under the safety floor
     */
    public function resolve(array $draft, int $status = 502): array
    {
        $days = [];
        $unmatched = [];
        $resolvedCount = 0;
        $closest = 0;
        $failures = [];
        $emptyDay = false;

        foreach ($draft['days'] as $day) {
            $meals = [];

            foreach ($day['meals'] as $meal) {
                $items = [];

                foreach ($meal['items'] as $item) {
                    $resolved = $this->resolveItem($item);

                    if ($resolved === null) {
                        $unmatched[] = ['food' => $item['food'], 'quantity' => $item['quantity'], 'unit' => $item['unit']];
                        $failures[$this->lastFailure] = ($failures[$this->lastFailure] ?? 0) + 1;

                        continue;
                    }

                    $closest += $resolved['match_quality'] === 'closest' ? 1 : 0;

                    $items[] = $resolved;
                    $resolvedCount++;
                }

                if ($items !== []) {
                    $meals[] = ['name' => $meal['name'], 'time' => $meal['time'], 'items' => $items];
                }
            }

            if ($meals === []) {
                $emptyDay = true;

                continue;
            }

            $days[] = ['day_of_week' => $day['day_of_week'], 'meals' => $meals];
        }

        // Content-free telemetry: counts and failure kinds only (never food text), to tune matching on real outputs.
        Log::info('ai.plan.resolve', [
            'items' => $resolvedCount + count($unmatched),
            'matched' => $resolvedCount,
            'closest' => $closest,
            'unmatched' => count($unmatched),
            'unmatched_by_cause' => $failures,
            'matched_kcal_per_day' => $days === [] ? 0 : (int) round(array_sum(array_map(
                fn (array $day) => array_sum(array_map(fn (array $meal) => array_sum(array_column($meal['items'], 'kcal')), $day['meals'])),
                $days,
            )) / count($days)),
        ]);

        if ($resolvedCount === 0) {
            throw new AiInvalidOutputException(status: $status, reason: 'all_unmatched');
        }

        if ($emptyDay) {
            throw new AiInvalidOutputException(status: $status, reason: 'day_without_resolved_meals');
        }

        return [
            'name' => $draft['name'],
            'notes' => $draft['notes'],
            ...$this->totals($days, $unmatched !== [], $status),
            'days' => $days,
            'unmatched_items' => $unmatched,
            'nutrition_source' => self::SOURCE,
        ];
    }

    /**
     * Re-validates a STORED plan (adoption): shape, caps and the safety floor are checked again and the totals are
     * recomputed from the stored items. The plan must carry the `nutrition_source` marker (legacy plans do not).
     *
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    public function revalidate(array $stored, int $status = 422): array
    {
        $validator = Validator::make($stored, [
            'name' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'nutrition_source' => ['required', Rule::in([self::SOURCE])],
            'unmatched_items' => ['present', 'array'],
            'days' => ['required', 'array', 'min:1', 'max:7'],
            'days.*' => ['array'],
            'days.*.day_of_week' => ['present', 'nullable', 'integer', 'between:1,7'],
            'days.*.meals' => ['required', 'array', 'min:1', 'max:10'],
            'days.*.meals.*' => ['array'],
            'days.*.meals.*.name' => ['required', 'string', 'max:100'],
            'days.*.meals.*.time' => ['present', 'nullable', 'string', 'max:10'],
            'days.*.meals.*.items' => ['required', 'array', 'min:1', 'max:30'],
            'days.*.meals.*.items.*' => ['array'],
            'days.*.meals.*.items.*.food' => ['required', 'string', 'max:150'],
            'days.*.meals.*.items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999'],
            'days.*.meals.*.items.*.unit' => ['required', 'string', Rule::enum(FoodUnit::class)],
            'days.*.meals.*.items.*.kcal' => ['required', 'numeric', 'min:0', 'max:5000'],
            'days.*.meals.*.items.*.protein_g' => ['required', 'numeric', 'min:0', 'max:1000'],
            'days.*.meals.*.items.*.carbs_g' => ['required', 'numeric', 'min:0', 'max:1000'],
            'days.*.meals.*.items.*.fat_g' => ['required', 'numeric', 'min:0', 'max:1000'],
            'days.*.meals.*.items.*.food_id' => ['required', 'integer'],
            'days.*.meals.*.items.*.grams' => ['nullable', 'numeric', 'gt:0', 'max:20000'],
        ]);

        if ($validator->fails()) {
            throw new AiInvalidOutputException(status: $status, reason: 'stored_plan_schema');
        }

        $days = [];

        foreach ($stored['days'] as $day) {
            $meals = [];

            foreach ($day['meals'] as $meal) {
                $meals[] = ['name' => $meal['name'], 'time' => $meal['time'], 'items' => array_map(fn (array $item) => [
                    'food' => $item['food'],
                    'quantity' => round((float) $item['quantity'], 2),
                    'unit' => (string) $item['unit'],
                    'kcal' => (float) $item['kcal'],
                    'protein_g' => round((float) $item['protein_g'], 1),
                    'carbs_g' => round((float) $item['carbs_g'], 1),
                    'fat_g' => round((float) $item['fat_g'], 1),
                    // Kept so adoption can link the item to the food and recompute its macros from the food database.
                    'food_id' => (int) $item['food_id'],
                    'grams' => isset($item['grams']) ? round((float) $item['grams'], 2) : null,
                ], $meal['items'])];
            }

            $days[] = ['day_of_week' => $day['day_of_week'] === null ? null : (int) $day['day_of_week'], 'meals' => $meals];
        }

        return [
            'name' => $stored['name'],
            'notes' => $stored['notes'] ?? null,
            ...$this->totals($days, $stored['unmatched_items'] !== [], $status),
            'days' => $days,
        ];
    }

    /**
     * Item with catalog values, or null when it cannot be resolved with certainty.
     *
     * @param  array{food: string, quantity: float, unit: string}  $item
     * @return array<string, mixed>|null
     */
    private function resolveItem(array $item): ?array
    {
        $result = $this->matcher->matchPhrase($item['food']);
        $match = $result['match'];
        $quality = 'exact';

        // D30 guard for plans: a "confident" word match whose head is a different food ("olive oil" ->
        // "Anchovies, canned in olive oil") is not trusted.
        if ($match instanceof Food && ! $this->sharesHead(FoodQuery::parse($item['food']), $match)) {
            $match = null;
        }

        if (! $match instanceof Food) {
            // D28: a plan is a draft the trainee reviews before saving (unlike a meal log, a record of what was eaten),
            // so the closest catalog food may be used when it is clearly the same food. Its catalog name is shown and
            // the values still come only from the food database.
            $match = $this->closest($item['food'], $result['candidates']);
            $quality = 'closest';
        }

        if (! $match instanceof Food) {
            $this->lastFailure = 'food';

            return null;
        }

        $grams = $this->grams($match, (float) $item['quantity'], $item['unit']);

        if ($grams === null) {
            $this->lastFailure = 'amount_'.$item['unit'];

            return null;
        }

        $nutrients = $this->engine->forGrams($match->per100g(), $grams);

        foreach (NutritionEngine::TARGETED as $nutrient) {
            if ($nutrients[$nutrient] === null) {
                $this->lastFailure = 'nutrient';

                return null;
            }
        }

        return [
            'food' => mb_substr((string) $match->name_en, 0, 150),
            'quantity' => round((float) $item['quantity'], 2),
            'unit' => $item['unit'],
            'kcal' => $nutrients['kcal'],
            'protein_g' => $nutrients['protein_g'],
            'carbs_g' => $nutrients['carbs_g'],
            'fat_g' => $nutrients['fat_g'],
            'food_id' => $match->id,
            'grams' => round($grams, 2),
            'data_quality' => $match->data_quality->value,
            'match_quality' => $quality,
            'nutrition_source' => self::SOURCE,
        ];
    }

    /**
     * The first search candidate that is clearly the same food: not a processed form; a state compatible with the
     * phrase (with no state named: raw or unspecified only, never roasted/dried/canned); every food word of the phrase
     * in its name; and the phrase sharing a word with the name's head (the part before the first comma), so
     * "olive oil" never becomes "Anchovies, canned in olive oil". Null when none qualifies (the item stays unmatched).
     *
     * @param  list<Food>  $candidates  FoodMatcher candidates, in search rank order
     */
    private function closest(string $phrase, array $candidates): ?Food
    {
        $query = FoodQuery::parse($phrase);

        if ($query->tokens === []) {
            return null;
        }

        $best = null;
        $bestExtra = PHP_INT_MAX;

        foreach ($candidates as $food) {
            $normalized = (string) $food->name_en_normalized;

            if ($normalized === '' || $query->isProcessed($normalized)) {
                continue;
            }

            $states = FoodState::ofFoodName($normalized);
            $stateOk = $query->state !== null
                ? FoodState::compatible($query->state, $states)
                : ($states === [] || in_array('raw', $states, true));

            if (! $stateOk) {
                continue;
            }

            $nameVariants = $this->variantSet(FoodQuery::parse((string) $food->name_en)->tokens);
            $allWords = true;

            foreach ($query->tokens as $variants) {
                $allWords = $allWords && array_intersect($variants, $nameVariants) !== [];
            }

            if (! $allWords || ! $this->sharesHead($query, $food)) {
                continue;
            }

            // Prefer the food whose head adds no other food word ("almonds": "Nuts, almonds" before "Almond butter");
            // ties keep the search rank order.
            $extra = $this->extraHeadWords($query, $food);

            if ($extra < $bestExtra) {
                $best = $food;
                $bestExtra = $extra;
            }
        }

        return $best;
    }

    /** Food words in the name's head (class heads excluded) that the phrase does not contain. */
    private function extraHeadWords(FoodQuery $query, Food $food): int
    {
        $phrase = $this->variantSet($query->tokens);
        $extra = 0;

        foreach (FoodQuery::parse(explode(',', (string) $food->name_en)[0])->tokens as $variants) {
            if (array_intersect($variants, self::CLASS_HEADS) === [] && array_intersect($variants, $phrase) === []) {
                $extra++;
            }
        }

        return $extra;
    }

    /** USDA class heads that precede the actual food ("Fish, tuna", "Nuts, almonds"): the head check skips them. */
    private const CLASS_HEADS = ['fish', 'nuts', 'nut', 'seeds', 'seed', 'spices', 'spice', 'beverages', 'beverage', 'cereals', 'cereal'];

    /** True when the phrase shares a food word with the food name's head (before the first comma), or the head is a class word. */
    private function sharesHead(FoodQuery $query, Food $food): bool
    {
        $head = FoodQuery::parse(explode(',', (string) $food->name_en)[0]);
        $headVariants = $this->variantSet($head->tokens);

        if (array_intersect($headVariants, self::CLASS_HEADS) !== []) {
            return true;
        }

        foreach ($query->tokens as $variants) {
            if (array_intersect($variants, $headVariants) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<list<string>>  $tokens
     * @return list<string>
     */
    private function variantSet(array $tokens): array
    {
        return array_values(array_unique(array_merge([], ...$tokens)));
    }

    /** Grams of the amount, or null when they cannot be determined without guessing. */
    private function grams(Food $food, float $quantity, string $unit): ?float
    {
        if ($quantity <= 0) {
            return null;
        }

        $grams = null;

        if ($unit === FoodUnit::G->value || $unit === FoodUnit::KG->value) {
            $grams = $unit === FoodUnit::KG->value ? $quantity * 1000 : $quantity;
        } elseif ($unit !== FoodUnit::ML->value && $unit !== FoodUnit::L->value) {
            $food->loadMissing('portions');

            // A count of pieces / a serving with no named portion uses the food's default portion, as "2 eggs" does.
            $portion = $unit === FoodUnit::SERVING->value
                ? $this->units->defaultPortion($food)
                : ($this->units->forUnit($food, $unit) ?? ($unit === FoodUnit::PIECE->value ? $this->units->defaultPortion($food) : null));

            if ($portion instanceof FoodPortion) {
                $grams = $this->engine->gramsForPortion($portion->grams, $quantity);
            }
        }

        return ($grams !== null && $grams > 0 && $grams <= self::MAX_GRAMS) ? $grams : null;
    }

    /**
     * Daily totals (average over days of the summed items) after the caps and the safety floor.
     *
     * @param  list<array<string, mixed>>  $days
     * @return array{daily_kcal: int|float, protein_g: int|float, carbs_g: int|float, fat_g: int|float}
     */
    private function totals(array $days, bool $incomplete, int $status): array
    {
        $perDay = [];

        foreach ($days as $day) {
            $items = [];

            foreach ($day['meals'] as $meal) {
                array_push($items, ...$meal['items']);
            }

            $perDay[] = $this->engine->sum($items);
        }

        foreach ($perDay as $sum) {
            if ($sum['kcal'] > self::MAX_DAILY_KCAL || $sum['protein_g'] > self::MAX_PROTEIN_G
                || $sum['carbs_g'] > self::MAX_CARBS_G || $sum['fat_g'] > self::MAX_FAT_G) {
                throw new AiInvalidOutputException(status: $status, reason: 'daily_caps');
            }
        }

        if (min(array_column($perDay, 'kcal')) < OutputGuard::MIN_DAILY_KCAL) {
            // Dropped items may be the only reason for a low total: that is an incomplete plan, not a diet below the floor.
            throw $incomplete ? new AiInvalidOutputException(status: $status, reason: 'incomplete_below_floor') : new AiSafetyViolationException('extreme_deficit');
        }

        $average = fn (string $key) => $this->engine->round($key, array_sum(array_column($perDay, $key)) / count($perDay));

        return [
            'daily_kcal' => $average('kcal'),
            'protein_g' => $average('protein_g'),
            'carbs_g' => $average('carbs_g'),
            'fat_g' => $average('fat_g'),
        ];
    }
}
