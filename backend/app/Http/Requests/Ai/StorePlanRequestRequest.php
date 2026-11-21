<?php

namespace App\Http\Requests\Ai;

use App\Models\AiConversation;
use Illuminate\Validation\Rule;

/**
 * Starts an asynchronous plan generation. Content and context rules are the message rules. Ownership of the
 * conversation is checked first: a foreign or missing conversation is a 404 before any validation detail is shown.
 */
class StorePlanRequestRequest extends StoreMessageRequest
{
    public function authorize(): bool
    {
        $id = $this->input('conversation_id');

        if (is_int($id) || (is_string($id) && ctype_digit($id))) {
            abort_unless(
                $this->user() !== null && AiConversation::query()->ownedBy($this->user()->id)->whereKey((int) $id)->exists(),
                404,
            );
        }

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['intent']);

        return $rules + [
            'conversation_id' => ['required', 'integer', 'min:1'],
            'intent' => ['required', Rule::in(['workout_plan', 'nutrition_plan'])],
        ];
    }
}
