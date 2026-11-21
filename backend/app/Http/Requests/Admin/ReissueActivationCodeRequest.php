<?php

namespace App\Http\Requests\Admin;

class ReissueActivationCodeRequest extends ReasonRequest
{
    /** `override_reason` is required to reissue for a payment whose receipt is voided (S-L5); it is audited. */
    public function rules(): array
    {
        return parent::rules() + ['override_reason' => ['nullable', 'string', 'min:3', 'max:1000']];
    }
}
