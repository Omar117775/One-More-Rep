<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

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
