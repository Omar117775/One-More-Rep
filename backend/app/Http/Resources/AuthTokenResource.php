<?php

namespace App\Http\Resources;

use App\Services\Activation\ActivationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuthTokenResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $this->user ?? $request->user();

        return [
            'token' => $this->plainTextToken ?? null,
            'token_type' => 'Bearer',
            'expires_at' => $this->accessToken->expires_at ?? null,
            'user' => new UserResource($user),
            'activation' => app(ActivationService::class)->payload($user),
        ];
    }
}
