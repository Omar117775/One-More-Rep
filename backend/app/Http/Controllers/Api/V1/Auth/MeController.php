<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Services\Activation\ActivationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function __construct(private readonly ActivationService $activation) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->user()->loadMissing(['roles', 'coachProfile', 'traineeProfile']);

        // `activation` is the only block the client needs for the gate: {status, pending_request}.
        return response()->json(['data' => (new UserResource($user))->resolve($request) + [
            'activation' => $this->activation->payload($user),
        ]]);
    }
}
