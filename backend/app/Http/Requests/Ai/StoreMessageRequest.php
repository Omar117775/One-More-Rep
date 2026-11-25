<?php

namespace App\Http\Requests\Ai;

use App\Models\AiConversation;
use App\Services\AI\Guard\TextNormalizer;
use App\Services\AI\Prompts\ClientContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A user turn. `context` is optional, coarse and enumerated (see ClientContext); unknown keys are rejected so nothing
 * personal can be passed along by accident. `intent` only selects the output format; scope is enforced server-side.
 */
class StoreMessageRequest extends FormRequest
{
    /** Ownership first: a foreign or missing conversation is a 404 before any validation detail is shown. */
    public function authorize(): bool
    {
        abort_unless(
            $this->user() !== null && AiConversation::query()->ownedBy($this->user()->id)->whereKey($this->route('conversation'))->exists(),
            404,
        );

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'min:1', 'max:2000', function (string $attribute, mixed $value, \Closure $fail) {
                if (is_string($value) && TextNormalizer::hasTagCharacters($value)) {
                    $fail(__('The content contains unsupported hidden characters.'));
                }
            }],
            'intent' => ['sometimes', 'nullable', Rule::in(['chat', 'workout_plan', 'nutrition_plan'])],
            'context' => ['sometimes', 'nullable', 'array:goal,experience,days_per_week,equipment,units'],
            'context.goal' => ['sometimes', 'nullable', Rule::in(ClientContext::GOALS)],
            'context.experience' => ['sometimes', 'nullable', Rule::in(ClientContext::EXPERIENCE)],
            'context.days_per_week' => ['sometimes', 'nullable', 'integer', 'between:1,7'],
            'context.equipment' => ['sometimes', 'nullable', 'array', 'max:10'],
            'context.equipment.*' => ['string', Rule::in(ClientContext::EQUIPMENT)],
            'context.units' => ['sometimes', 'nullable', Rule::in(ClientContext::UNITS)],
            'user_id' => ['prohibited'],
            'role' => ['prohibited'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('content'))) {
            $this->merge(['content' => trim($this->input('content'))]);
        }
    }
}
