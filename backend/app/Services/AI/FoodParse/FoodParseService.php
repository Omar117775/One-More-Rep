<?php

namespace App\Services\AI\FoodParse;

use App\Exceptions\ApiException;
use App\Models\Food;
use App\Models\FoodPortion;
use App\Models\User;
use App\Services\Nutrition\Food\FoodLogService;
use App\Services\Nutrition\Food\NutritionEngine;
use App\Support\Text\FoodState;
use App\Support\Text\FoodTextNormalizer;
use App\Support\Text\QuantityExtractor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * "Describe what you ate": the model extracts foods and amounts, everything else is deterministic. A model quantity
 * or unit survives only if the user's own text supports it, foods come from the database (FoodSearch), grams come
 * from the user's grams or an EXISTING portion, and every nutrient comes from the NutritionEngine. Nothing is
 * saved here; the parse is kept in the cache so a later confirm can only touch lines of this parse.
 */
class FoodParseService
{
    public const DISCLAIMER = 'AI-extracted foods and amounts; nutrition values are calculated from the food database.';

    private const MAX_COUNT = 50;

    private const MAX_GRAMS = 20000;

    public function __construct(
        private readonly FoodParseModel $model,
        private readonly FoodMatcher $matcher,
        private readonly FoodUnitResolver $units,
        private readonly NutritionEngine $engine,
        private readonly FoodLogService $log,
    ) {}

    public static function cacheKey(string $parseId): string
    {
        return 'food_parse:'.$parseId;
    }

    /** @return array{data: array<string, mixed>, meta: array<string, mixed>} */
    public function parse(User $user, string $text, ?string $meal, ?string $date, string $requestId): array
    {
        if ($date !== null) {
            $this->log->assertDate($user, $date);
        }

        $started = microtime(true);

        try {
            $output = $this->model->extract($text);
        } catch (ApiException $e) {
            $this->logOutcome($requestId, $user, $started, $e->errorCode, 0);

            throw $e;
        }

        $data = $this->build($user, $text, $output, $meal, $date ?? $this->log->today($user));
        $this->logOutcome($requestId, $user, $started, 'ok', count($data['items']));

        return [
            'data' => $data,
            'meta' => ['ai_generated' => true, 'model' => $this->model->modelName(), 'disclaimer' => self::DISCLAIMER],
        ];
    }

    /**
     * @param  array{items: list<array<string, mixed>>, needs_clarification: bool, clarification_question: string|null}  $output
     * @return array<string, mixed>
     */
    private function build(User $user, string $text, array $output, ?string $meal, string $date): array
    {
        $mentions = QuantityExtractor::extract($text);
        $textUnits = QuantityExtractor::unitsIn($text);
        $arabic = preg_match('/\p{Arabic}/u', $text) === 1;
        $single = count($output['items']) === 1;

        $textStates = FoodState::inText($text);

        $rows = [];
        foreach ($output['items'] as $item) {
            $rows[] = $this->supported($item, $mentions, $textUnits, $single) + $this->matcher->matchPhrase($item['food'], $this->preparedState($item, $textStates));
        }

        // The model translated a name: pair the unmatched items with foods named verbatim in the Arabic text, but
        // only when the pairing is unambiguous (same number of unmatched items and unclaimed foods).
        $unmatched = array_keys(array_filter($rows, fn (array $row) => $row['match'] === null));
        if ($arabic && $unmatched !== []) {
            $claimed = array_filter(array_map(fn (array $row) => $row['match']?->id, $rows));
            $named = array_values(array_filter($this->matcher->foodsNamedIn($text), fn (Food $f) => ! in_array($f->id, $claimed, true)));
            if (count($named) === count($unmatched)) {
                foreach ($unmatched as $position => $index) {
                    // A verbatim Arabic alias never overrides cooking-state safety (raw chicken for "grilled").
                    $reason = $this->matcher->stateReason($named[$position], $rows[$index]['state']['requested']);
                    if ($reason === null) {
                        $rows[$index]['match'] = $named[$position];
                    } else {
                        $rows[$index]['state']['reason'] ??= $reason;
                    }
                }
            }
        }

        $reasons = array_map(fn (array $row) => $row['match'] === null ? $row['state'] : null, $rows);

        $lines = [];
        $stored = [];
        $previews = [];
        foreach ($rows as $index => $row) {
            $lineId = 'line_'.($index + 1);
            $line = $this->line($lineId, $row);
            $lines[] = $line;
            $stored[$lineId] = [
                'food_text' => $row['food'],
                'allowed' => array_values(array_unique(array_filter([$row['match']?->id, ...array_map(fn (Food $f) => $f->id, $row['candidates'])]))),
            ];
            if ($line['needs'] === [] && $line['preview'] !== null) {
                $previews[] = $line['preview'];
            }
        }

        $questions = $this->questions($lines, $output, $arabic, $reasons);
        $ready = $lines !== [] && array_filter($lines, fn (array $l) => $l['needs'] !== []) === [];
        $parseId = (string) Str::uuid();

        Cache::put(self::cacheKey($parseId), [
            'user_id' => $user->id, 'meal' => $meal, 'date' => $date, 'lines' => $stored, 'confirmed' => [],
        ], now()->addMinutes((int) config('ai.food_parse.ttl_minutes', 30)));

        return [
            'parse_id' => $parseId,
            'status' => $ready ? 'ready' : 'needs_clarification',
            'meal' => $meal,
            'date' => $date,
            'items' => $lines,
            'questions' => $questions,
            'totals_preview' => $previews === [] ? null : $this->engine->sum($previews),
        ];
    }

    /**
     * Quantity and unit after the text-support guard. A quantity the model reports must appear in the text; a unit
     * must be tied to that number (measures) or at least mentioned (counts). Anything else becomes null.
     *
     * @param  array<string, mixed>  $item
     * @param  list<array{value: float, unit: string|null, hint: string|null}>  $mentions
     * @param  list<string>  $textUnits
     * @return array<string, mixed>
     */
    private function supported(array $item, array $mentions, array $textUnits, bool $single): array
    {
        $quantity = $item['quantity'];
        $mention = null;

        if ($quantity !== null) {
            $mention = QuantityExtractor::supporting($mentions, (float) $quantity, QuantityExtractor::canonicalUnit($item['unit']));
        } elseif ($single && count($mentions) === 1) {
            $mention = $mentions[0];
        }

        $unit = null;
        if ($mention === null) {
            $quantity = null;
        } else {
            $quantity = $mention['value'];
            $modelUnit = QuantityExtractor::canonicalUnit($item['unit']);
            $unit = $mention['unit'] ?? $mention['hint'];
            if ($unit === null && $modelUnit !== null && ! in_array($modelUnit, ['g', 'kg', 'ml', 'l'], true) && in_array($modelUnit, $textUnits, true)) {
                $unit = $modelUnit;
            }

            $limit = in_array($unit, ['g', 'ml'], true) ? self::MAX_GRAMS : (in_array($unit, ['kg', 'l'], true) ? self::MAX_GRAMS / 1000 : self::MAX_COUNT);
            if ($quantity <= 0 || $quantity > $limit) {
                $quantity = null;
                $unit = null;
            }
        }

        return $item + ['q' => $quantity, 'u' => $unit];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function line(string $lineId, array $row): array
    {
        /** @var Food|null $food */
        $food = $row['match'];
        $quantity = $row['q'];
        $unit = $row['u'];
        $portion = null;
        $grams = null;
        $needs = [];

        if ($food === null) {
            $needs[] = 'food';
        }
        if ($quantity === null) {
            $needs[] = 'quantity';
        }

        if ($food !== null) {
            $isMeasure = in_array($unit, ['g', 'kg', 'ml', 'l'], true);
            if (! $isMeasure) {
                $portion = $unit === null ? $this->units->defaultPortion($food, $row['size']) : $this->units->forUnit($food, $unit, $row['size']);
            }

            if ($quantity !== null) {
                if ($unit === 'g' || $unit === 'kg') {
                    $grams = $unit === 'kg' ? $quantity * 1000 : $quantity;
                } elseif ($portion instanceof FoodPortion) {
                    $grams = $this->engine->gramsForPortion($portion->grams, $quantity);
                } else {
                    // ml/l (no density is stored) or a portion-style unit the food has no portion for: never guess grams.
                    $needs[] = 'portion';
                }
                if ($grams !== null && $grams > self::MAX_GRAMS) {
                    $grams = null;
                    $needs = array_values(array_diff($needs, ['portion']));
                    $needs[] = 'quantity';
                }
            }
        }

        $needs = array_values(array_unique($needs));

        return [
            'line_id' => $lineId,
            'food_text' => $row['food'],
            'quantity' => $quantity,
            'unit' => $unit,
            'preparation' => $row['preparation'],
            'size' => $row['size'],
            'match' => $food === null ? null : $this->foodPayload($food, true),
            'candidates' => array_map(fn (Food $f) => $this->foodPayload($f, false), $row['candidates']),
            'portion' => $portion === null ? null : ['id' => $portion->id, 'name_en' => $portion->name_en, 'name_ar' => $portion->name_ar, 'grams' => $portion->grams],
            'grams' => $grams === null ? null : round($grams, 2),
            'needs' => $needs,
            'preview' => ($needs === [] && $food !== null && $grams !== null) ? $this->engine->forGrams($food->per100g(), $grams) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function foodPayload(Food $food, bool $detailed): array
    {
        $base = ['food_id' => $food->id, 'name_en' => $food->name_en, 'name_ar' => $food->name_ar];

        return $detailed ? $base + ['data_quality' => $food->data_quality->value, 'reviewed' => $food->reviewed_at !== null] : $base;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $output
     * @param  list<array{requested: string|null, reason: string|null, available: list<string>}|null>  $reasons  cooking-state outcome per line (null when matched)
     * @return list<string>
     */
    private function questions(array $lines, array $output, bool $arabic, array $reasons = []): array
    {
        if ($lines === []) {
            $fallback = $arabic ? 'أكلت إيه بالظبط؟ اكتب الأكلة والكمية.' : 'What did you eat? Please include the food and the amount.';

            // Always the fixed text: model-written free text is never shown to the user.
            return [$fallback];
        }

        $questions = [];
        foreach ($lines as $index => $line) {
            $name = $line['food_text'];
            $state = $reasons[$index] ?? null;
            foreach ($line['needs'] as $need) {
                if ($need === 'food' && ($state['reason'] ?? null) !== null) {
                    $questions[] = $this->stateQuestion($name, $state['reason'], $state['requested'], $arabic);

                    continue;
                }
                $questions[] = match ($need) {
                    'food' => $arabic ? "قصدك أنهي أكلة بـ \"{$name}\"؟" : "Which food did you mean by \"{$name}\"?",
                    'quantity' => $arabic ? "كمية {$name} كانت قد إيه؟" : "How much {$name} did you have?",
                    default => $arabic ? "حجم {$name} كان قد إيه؟ اكتب بالجرام أو اختار حصة." : "How big was the {$name} portion? Enter grams or pick a portion.",
                };
            }
        }

        return array_values(array_unique($questions));
    }

    /**
     * The state a model-reported preparation may contribute: only when the user's own text names that same state.
     *
     * @param  array<string, mixed>  $item
     * @param  list<string>  $textStates
     */
    private function preparedState(array $item, array $textStates): ?string
    {
        $prepared = FoodState::requested(FoodState::inWords(explode(' ', FoodTextNormalizer::normalize($item['preparation'] ?? null))));

        return $prepared !== null && in_array($prepared, $textStates, true) ? $prepared : null;
    }

    /** Clarification for an unavailable or ambiguous cooking state. Names come from the user's own words; no food is claimed to exist. */
    private function stateQuestion(string $foodText, string $reason, ?string $requested, bool $arabic): string
    {
        $name = trim(implode(' ', array_filter(
            preg_split('/\s+/u', trim($foodText)) ?: [],
            fn (string $word) => FoodState::ofWord(FoodTextNormalizer::normalize($word)) === null,
        )));
        $name = $name === '' ? $foodText : $name;

        if ($reason === 'state_ambiguous') {
            return $arabic ? "نيء ولا مطبوخ؟ {$name} كان قبل الطبخ ولا بعده؟" : "Raw or cooked? Was the {$name} weighed raw or cooked?";
        }

        $requested ??= 'cooked';
        $label = FoodState::label($requested, $arabic);
        $cookedFamily = in_array($requested, FoodState::compatibleStates('cooked'), true);

        if ($arabic) {
            return $cookedFamily
                ? "مفيش {$name} {$label} في قاعدة البيانات. تحب تختار صنف تاني ولا تسجل الوزن قبل الطبخ (نيء)؟"
                : "مفيش {$name} {$label} في قاعدة البيانات. تحب تختار صنف تاني؟";
        }

        return $cookedFamily
            ? "There is no {$label} {$name} in the food database. Did you mean another item, or do you want to log the raw (uncooked) weight?"
            : "There is no {$label} {$name} in the food database. Did you mean another item?";
    }

    /** Operational log only: never the text, the model output or the food names. */
    private function logOutcome(string $requestId, User $user, float $started, string $status, int $items): void
    {
        Log::info('food_parse', [
            'request_id' => $requestId,
            'user_id' => $user->id,
            'latency_ms' => (int) round((microtime(true) - $started) * 1000),
            'model' => $this->model->modelName(),
            'status' => $status,
            'items' => $items,
        ]);
    }
}
