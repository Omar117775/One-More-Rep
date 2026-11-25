<?php

namespace App\Http\Controllers\Api\V1\Subscriptions;

use App\Enums\Enums\SubscriptionAccountResolution;
use App\Enums\Enums\SubscriptionAccountType;
use App\Http\Controllers\Controller;
use App\Http\Resources\SubscriptionPlanResource;
use App\Http\Resources\SubscriptionResource;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionAccountTypeResolver;
use App\Services\Subscriptions\SubscriptionPlanService;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Self-service view for coaches and trainees. Plans are always filtered to the caller's own
 * account type, so a coach never sees trainee plans and vice versa.
 */
class SubscriptionController extends Controller
{
    private const HISTORY_LIMIT = 50;

    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly SubscriptionPlanService $plans,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $type = $this->resolveType($user);

        $current = $this->subscriptions->currentAccess($user, $type);
        $history = Subscription::query()
            ->where('user_id', $user->id)
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->limit(self::HISTORY_LIMIT)
            ->get();

        return response()->json(['data' => [
            'account_type' => $type->value,
            'has_access' => $this->subscriptions->hasAccess($user, $type),
            'current' => $current ? (new SubscriptionResource($current))->resolve($request) : null,
            // Union of the features of the subscriptions covering now (same rule as enforcement; both false without access).
            'features' => $this->subscriptions->featuresFor($user, $type),
            'history' => SubscriptionResource::collection($history)->resolve($request),
            'available_plans' => SubscriptionPlanResource::collection($this->plans->availableFor($type)->get())->resolve($request),
        ]]);
    }

    public function plans(Request $request): JsonResponse
    {
        $type = $this->resolveType($request->user());

        return SubscriptionPlanResource::collection($this->plans->availableFor($type)->get())->response();
    }

    /** 409 account_type_ambiguous for multi-role accounts; 403 for super admins and role-less users. */
    private function resolveType(User $user): SubscriptionAccountType
    {
        if ($this->subscriptions->resolution($user) === SubscriptionAccountResolution::AMBIGUOUS) {
            abort(response()->json([
                'message' => __(SubscriptionAccountTypeResolver::AMBIGUOUS_MESSAGE),
                'code' => SubscriptionAccountTypeResolver::AMBIGUOUS_CODE,
            ], 409));
        }

        $type = $this->subscriptions->accountTypeFor($user);
        abort_if($type === null, 403, 'Forbidden.');

        return $type;
    }
}
