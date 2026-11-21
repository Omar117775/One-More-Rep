<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\AuthTokenResource;
use App\Services\Auth\RegistrationService;
use App\Services\Auth\TokenService;
use Illuminate\Http\JsonResponse;

/** Public trainee registration (owner decision G). Rate limited by `throttle:register`; a token is issued at once. */
class RegisterController extends Controller
{
    public function __construct(
        private readonly RegistrationService $registration,
        private readonly TokenService $tokens,
    ) {}

    public function store(RegisterRequest $request): JsonResponse
    {
        $user = $this->registration->register($request->validated());
        $token = $this->tokens->issue($user, $request->input('device_name', 'mobile'));

        $resource = new AuthTokenResource((object) [
            'plainTextToken' => $token->plainTextToken,
            'accessToken' => $token->accessToken,
            'user' => $user,
        ]);

        return response()->json($resource->response()->getData(true), 201, ['Cache-Control' => 'no-store']);
    }
}
