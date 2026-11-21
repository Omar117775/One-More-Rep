<?php

namespace App\Http\Requests\Payments;

use Illuminate\Foundation\Http\FormRequest;

class RedeemActivationCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        // Shape errors stay generic: only presence and a sane length are checked here.
        // plan_id is optional: the plan the user believes the code is for. It is only compared with the code's own
        // plan (422 code_plan_mismatch, code NOT consumed); the backend always uses the code's plan.
        return [
            'code' => ['required', 'string', 'max:64'],
            'plan_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }
}
