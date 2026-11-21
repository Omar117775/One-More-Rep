<?php

namespace App\Http\Requests\Admin;

use App\Enums\Enums\CoachService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRelationshipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    public function rules(): array
    {
        return [
            'coach_id' => ['required', 'integer', 'exists:users,id'],
            'trainee_id' => ['required', 'integer', 'exists:users,id'],
            'services' => ['sometimes', 'array', 'max:2'],
            'services.*' => ['string', Rule::enum(CoachService::class), 'distinct'],
            'reason' => ['required_with:services', 'nullable', 'string', 'min:3', 'max:1000'],
            'source' => ['prohibited'],

            // Lifecycle fields are always server-controlled.
            'status' => ['prohibited'],
            'relationship_type' => ['prohibited'],
            'started_at' => ['prohibited'],
            'responded_at' => ['prohibited'],
            'ended_at' => ['prohibited'],
            'role' => ['prohibited'],
            'roles' => ['prohibited'],
        ];
    }
}
