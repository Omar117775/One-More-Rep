<?php

namespace App\Services\AI\Parsers;

use App\Enums\Enums\FoodUnit;
use App\Exceptions\AI\AiInvalidOutputException;
use App\Services\AI\Guard\OutputGuard;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Never trusts model JSON (see WorkoutPlanParser). The model may only propose a plan name, notes, meals and
 * food + quantity + unit items. Any nutrient or total key it adds (kcal, protein_g, daily_kcal...) is IGNORED: only the
 * whitelisted fields below are copied into the draft, and the numbers are computed later by NutritionPlanResolver from
 * the food database. Units come from FoodUnit and every day has the shape the nutrition service accepts.
 */
class NutritionPlanParser
{
    public const MAX_ITEMS = 300;

    public function __construct(private readonly OutputGuard $guard) {}

    /**
     * @param  array<string, mixed>  $raw
     * @return array{name: string, notes: ?string, days: list<array{day_of_week: ?int, meals: list<array{name: string, time: ?string, items: list<array{food: string, quantity: float, unit: string}>}>}>}
     */
    public function parse(array $raw, int $status = 502): array
    {
        $validator = Validator::make($raw, [
            'name' => ['required', 'string', 'max:300'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'days' => ['required', 'array', 'min:1', 'max:7'],
            'days.*' => ['array'],
            'days.*.day_of_week' => ['present', 'nullable', 'integer', 'between:1,7'],
            'days.*.meals' => ['required', 'array', 'min:1', 'max:10'],
            'days.*.meals.*' => ['array'],
            'days.*.meals.*.name' => ['required', 'string', 'max:300'],
            'days.*.meals.*.time' => ['nullable', 'string', 'max:10'],
            'days.*.meals.*.items' => ['required', 'array', 'min:1', 'max:30'],
            'days.*.meals.*.items.*' => ['array'],
            'days.*.meals.*.items.*.food' => ['required', 'string', 'max:300'],
            'days.*.meals.*.items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999'],
            'days.*.meals.*.items.*.unit' => ['required', 'string', Rule::enum(FoodUnit::class)],
        ]);

        if ($validator->fails()) {
            throw new AiInvalidOutputException(status: $status, reason: 'draft_schema');
        }

        $this->assertDayShape($raw['days'], $status);

        $days = [];
        $itemCount = 0;

        foreach ($raw['days'] as $day) {
            $meals = [];

            foreach ($day['meals'] as $meal) {
                $mealName = PlanText::clean($meal['name']);
                $items = [];

                foreach ($meal['items'] as $item) {
                    $food = PlanText::clean($item['food']);

                    if ($food === '') {
                        throw new AiInvalidOutputException(status: $status, reason: 'empty_food');
                    }

                    $items[] = [
                        'food' => mb_substr($food, 0, 150),
                        'quantity' => round((float) $item['quantity'], 2),
                        'unit' => (string) $item['unit'],
                    ];
                    $itemCount++;
                }

                if ($mealName === '') {
                    throw new AiInvalidOutputException(status: $status, reason: 'empty_meal_name');
                }

                $meals[] = ['name' => mb_substr($mealName, 0, 100), 'time' => $this->time($meal['time'] ?? null), 'items' => $items];
            }

            $days[] = ['day_of_week' => $day['day_of_week'] === null ? null : (int) $day['day_of_week'], 'meals' => $meals];
        }

        if ($itemCount > self::MAX_ITEMS) {
            throw new AiInvalidOutputException(status: $status, reason: 'too_many_items');
        }

        $name = PlanText::clean($raw['name']);

        if (mb_strlen($name) < 2) {
            throw new AiInvalidOutputException(status: $status, reason: 'empty_plan_name');
        }

        $plan = [
            'name' => mb_substr($name, 0, 120),
            'notes' => PlanText::nullable($raw['notes'] ?? null, 1000),
            'days' => $days,
        ];

        $this->guard->assertSafe($this->strings($plan));

        return $plan;
    }

    /** One every-day row (null) OR distinct weekdays, never both. */
    private function assertDayShape(array $days, int $status): void
    {
        $values = array_map(fn (array $day) => $day['day_of_week'], $days);
        $specific = array_filter($values, fn ($v) => $v !== null);
        $everyDay = count($values) - count($specific);

        if (($everyDay > 0 && count($values) > 1) || count($specific) !== count(array_unique($specific))) {
            throw new AiInvalidOutputException(status: $status, reason: 'day_shape');
        }
    }

    private function time(mixed $value): ?string
    {
        if (is_string($value) && preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($value), $m)) {
            return sprintf('%02d:%s', (int) $m[1], $m[2]);
        }

        return null;
    }

    /** @return list<string|null> */
    private function strings(array $plan): array
    {
        $strings = [$plan['name'], $plan['notes']];

        foreach ($plan['days'] as $day) {
            foreach ($day['meals'] as $meal) {
                $strings[] = $meal['name'];

                foreach ($meal['items'] as $item) {
                    $strings[] = $item['food'];
                }
            }
        }

        return $strings;
    }
}
