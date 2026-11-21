<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ExtendRelationshipServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    /** `ends_at: null` makes the service open-ended; otherwise it must be in the future (the service checks it extends the period). */
    public function rules(): array
    {
        return [
            'ends_at' => ['present', 'nullable', 'date', 'after:now', 'before_or_equal:'.now()->addYears(10)->toDateString()],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
