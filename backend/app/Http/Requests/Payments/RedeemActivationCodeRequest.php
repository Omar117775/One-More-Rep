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
        return ['code' => ['required', 'string', 'max:64']];
    }
}
