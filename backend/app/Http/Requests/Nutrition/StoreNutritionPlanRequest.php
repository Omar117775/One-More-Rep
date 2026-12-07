<?php

namespace App\Http\Requests\Nutrition;

use App\Enums\Enums\FoodUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Nutrition plan payload shared by coach and trainee. Authorization is done by the route middleware
 * (role, service gate, subscription) and the service; ownership fields are prohibited from the client,
 * which also rejects `source: ai`.
 */
class StoreNutritionPlanRequest extends FormRequest
{
    /** Aggregate cap across all days and meals (per-meal and per-day caps are in the rules). */
    public const MAX_ITEMS_PER_PLAN = 300;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    protected function headerRules(bool $required): array
    {
        $presence = $required ? ['required'] : ['sometimes'];

        return [
            'title' => [...$presence, 'string', 'min:2', 'max:120'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
            'starts_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.now()->addYears(2)->toDateString()],
            'ends_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before_or_equal:'.now()->addYears(5)->toDateString()],
        ];
    }

    /** @return array<string, mixed> */
    protected function treeRules(bool $required): array
    {
        $presence = $required ? ['required'] : ['sometimes'];

        return [
            'days' => [...$presence, 'array', 'min:1', 'max:7'],
            'days.*.day_of_week' => ['present', 'nullable', 'integer', 'between:1,7'],
            'days.*.meals' => ['required', 'array', 'min:1', 'max:10'],
            'days.*.meals.*.name' => ['required', 'string', 'min:1', 'max:100'],
            'days.*.meals.*.meal_time' => ['nullable', 'date_format:H:i'],
            'days.*.meals.*.sort_order' => ['sometimes', 'integer', 'between:0,50'],
            'days.*.meals.*.notes' => ['nullable', 'string', 'max:1000'],
            'days.*.meals.*.items' => ['required', 'array', 'min:1', 'max:30'],
            // Food-database item: food_id (+ food_portion_id and quantity, or grams). The server computes grams, macros and name
            // from the food; any food_name / unit / kcal / macros sent with a food_id are ignored. Free text keeps the fields below.
            'days.*.meals.*.items.*.food_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'days.*.meals.*.items.*.food_portion_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'days.*.meals.*.items.*.grams' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:20000'],
            'days.*.meals.*.items.*.food_name' => ['required_without:days.*.meals.*.items.*.food_id', 'nullable', 'string', 'min:1', 'max:150'],
            'days.*.meals.*.items.*.quantity' => ['required_without:days.*.meals.*.items.*.food_id', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999'],
            'days.*.meals.*.items.*.unit' => ['required_without:days.*.meals.*.items.*.food_id', 'nullable', Rule::enum(FoodUnit::class)],
            'days.*.meals.*.items.*.kcal' => ['required_without:days.*.meals.*.items.*.food_id', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999'],
            'days.*.meals.*.items.*.protein_g' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999'],
            'days.*.meals.*.items.*.carbs_g' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999'],
            'days.*.meals.*.items.*.fat_g' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999'],
            'days.*.meals.*.items.*.sort_order' => ['sometimes', 'integer', 'between:0,100'],
        ];
    }

    /** E2E 2026-12-03: raw paths such as "days.0.meals" reached the Arabic dashboard. */
    public function messages(): array
    {
        return [
            'days.*.meals.required' => __('Add at least one meal to this day.'),
            'days.*.meals.min' => __('Add at least one meal to this day.'),
            'days.*.meals.*.items.required' => __('Add at least one food to this meal.'),
            'days.*.meals.*.items.min' => __('Add at least one food to this meal.'),
        ];
    }

    /** @return array<string, mixed> */
    protected function prohibitedRules(): array
    {
        return array_fill_keys(['source', 'coach_id', 'trainee_id', 'relationship_id', 'user_id', 'id', 'deleted_at', 'deleted_by'], ['prohibited']);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...$this->headerRules(true), ...$this->treeRules(true), ...$this->prohibitedRules()];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $days = $this->input('days');

            if (! is_array($days) || $validator->errors()->has('days')) {
                return;
            }

            if ($this->itemCount($days) > self::MAX_ITEMS_PER_PLAN) {
                $validator->errors()->add('days', __('A plan may contain at most :max food items in total.', ['max' => self::MAX_ITEMS_PER_PLAN]));
            }

            $values = array_map(fn ($day) => is_array($day) ? ($day['day_of_week'] ?? null) : null, $days);
            $everyDay = count(array_filter($values, fn ($v) => $v === null));
            $specific = array_filter($values, fn ($v) => $v !== null);

            if (($everyDay > 0 && count($values) > 1) || count($specific) !== count(array_unique($specific))) {
                $validator->errors()->add('days', __('Use either one every-day row, or distinct days of the week, not both.'));
            }
        });
    }

    private function itemCount(array $days): int
    {
        $total = 0;

        foreach ($days as $day) {
            foreach (is_array($day) ? ($day['meals'] ?? []) : [] as $meal) {
                $total += is_array($meal) && is_array($meal['items'] ?? null) ? count($meal['items']) : 0;
            }
        }

        return $total;
    }
}
