<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ShortReasonRequest;
use App\Http\Resources\ActivationCodeResource;
use App\Http\Resources\ActivationRequestResource;
use App\Models\ActivationCode;
use App\Models\ActivationRequest;
use App\Models\User;
use App\Services\Activation\ActivationService;
use App\Support\Iso;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** One user's activation state and history, and activation without a code (audited, reason required). */
class UserActivationController extends Controller
{
    public function __construct(private readonly ActivationService $activation) {}

    public function show(Request $request, int $user): JsonResponse
    {
        $this->authorize('activate', ActivationRequest::class);

        $target = User::query()->with('roles')->findOrFail($user);

        return response()->json(['data' => $this->summary($target, $request)]);
    }

    public function activate(ShortReasonRequest $request, int $user): JsonResponse
    {
        $this->authorize('activate', ActivationRequest::class);

        $target = User::query()->findOrFail($user);
        $updated = $this->activation->adminActivate($request->user(), $target, $request->validated()['reason'])->load('roles');

        return response()->json(['data' => $this->summary($updated, $request)]);
    }

    /** @return array<string, mixed> */
    private function summary(User $target, Request $request): array
    {
        return [
            'user_id' => $target->id,
            'activated' => $target->isActivated(),
            'activated_at' => Iso::at($target->activated_at),
            'activation_source' => $target->activation_source?->value,
            'requires_activation' => $this->activation->requiresActivation($target),
            'requests' => ActivationRequestResource::collection(ActivationRequest::query()->where('user_id', $target->id)->orderByDesc('id')->limit(50)->get())->resolve($request),
            'codes' => ActivationCodeResource::collection(ActivationCode::query()->with('items')->where('user_id', $target->id)->orderByDesc('id')->limit(50)->get())->resolve($request),
        ];
    }
}
