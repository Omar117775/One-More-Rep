<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CancelSubscriptionRequest;
use App\Http\Requests\Admin\GrantSubscriptionRequest;
use App\Http\Resources\SubscriptionResource;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Super-admin subscription history, grant and cancel for one user. */
class UserSubscriptionController extends Controller
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    public function index(Request $request, User $user): JsonResponse
    {
        $this->authorize('viewAny', Subscription::class);

        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        $page = Subscription::query()
            ->where('user_id', $user->id)
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->paginate(PaginationConfig::perPage($request->integer('per_page') ?: null));

        return SubscriptionResource::collection($page)->response();
    }

    public function grant(GrantSubscriptionRequest $request, User $user): JsonResponse
    {
        $this->authorize('grant', Subscription::class);

        $plan = SubscriptionPlan::query()->findOrFail($request->validated()['plan_id']);

        $subscription = $this->subscriptions->grant($request->user(), $user, $plan, $request->validated()['reason']);

        return (new SubscriptionResource($subscription))->response()->setStatusCode(201);
    }

    public function cancel(CancelSubscriptionRequest $request, Subscription $subscription): JsonResponse
    {
        $this->authorize('cancel', $subscription);

        $canceled = $this->subscriptions->cancel($request->user(), $subscription, $request->validated()['reason']);

        return (new SubscriptionResource($canceled))->response();
    }
}
