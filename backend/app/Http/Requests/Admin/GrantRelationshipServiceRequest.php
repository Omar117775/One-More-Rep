<?php

namespace App\Http\Requests\Admin;

use App\Enums\Enums\CoachService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GrantRelationshipServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    public function rules(): array
    {
        return [
            'service' => ['required', Rule::enum(CoachService::class)],
            // Same-day backfill only; longer backdating is a service-level (grandfather) operation.
            'starts_at' => ['nullable', 'date', 'after_or_equal:'.now()->subDay()->toDateTimeString()],
            'ends_at' => ['nullable', 'date', 'after:now'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],

            // Always server-controlled.
            'source' => ['prohibited'],
            'granted_by' => ['prohibited'],
            'payment_id' => ['prohibited'],
            'relationship_id' => ['prohibited'],
            'revoked_at' => ['prohibited'],
        ];
    }

    public function startsAt(): ?CarbonImmutable
    {
        return $this->filled('starts_at') ? CarbonImmutable::parse($this->input('starts_at')) : null;
    }

    public function endsAt(): ?CarbonImmutable
    {
        return $this->filled('ends_at') ? CarbonImmutable::parse($this->input('ends_at')) : null;
    }
}
