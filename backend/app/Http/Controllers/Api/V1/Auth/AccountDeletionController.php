<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\DeleteAccountRequest;
use App\Services\Account\AccountDeletionService;
use Illuminate\Http\JsonResponse;

class AccountDeletionController extends Controller
{
    public function __construct(private readonly AccountDeletionService $deletion) {}

    /** Deletes the caller's own account (de-identification + personal data erasure). The user is always the token owner. */
    public function store(DeleteAccountRequest $request): JsonResponse
    {
        $this->deletion->delete($request->user(), AccountDeletionService::ORIGIN_SELF_APP);

        return response()->json(['message' => __('Your account has been deleted.'), 'code' => 'account_deleted'], 200);
    }
}
