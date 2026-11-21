<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Super admin: revoke unused plan codes, by an explicit id list or a whole batch (exactly one of the two). */
class BulkRevokeActivationCodesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'ids' => ['sometimes', 'array', 'max:'.config('activation.batch.max_bulk_revoke_ids', 500)],
            'ids.*' => ['integer', 'min:1', 'distinct'],
            'batch_id' => ['sometimes', 'integer', 'min:1', 'exists:activation_code_batches,id'],
        ];
    }

    /** @return list<int> */
    public function codeIds(): array
    {
        return array_map('intval', (array) ($this->validated()['ids'] ?? []));
    }

    public function batchId(): ?int
    {
        $id = $this->validated()['batch_id'] ?? null;

        return $id === null ? null : (int) $id;
    }
}
