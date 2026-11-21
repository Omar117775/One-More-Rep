<?php

namespace App\Http\Controllers\Api\V1\Trainee;

use App\Http\Controllers\Controller;
use App\Http\Resources\CoachSummaryResource;
use App\Http\Resources\SubscriptionPlanResource;
use App\Models\CoachTraineeRelationship;
use App\Services\Subscriptions\PlanPriceResolver;
use App\Services\Subscriptions\SubscriptionPlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Coaching service plans (D-5) the trainee can buy for one coach. Requires the trainee's own live
 * relationship with exactly that coach; anything else is the same 404 as an unknown coach, so the
 * response does not reveal other trainees' relationships. Plans are admin-managed and global per service; a Super Admin can set a coach-specific price.
 */
class CoachServicePlanController extends Controller
{
    public function __construct(
        private readonly SubscriptionPlanService $plans,
        private readonly PlanPriceResolver $prices,
    ) {}

    public function index(Request $request, int $coach): JsonResponse
    {
        $relationship = CoachTraineeRelationship::query()
            ->where('trainee_id', $request->user()->id)
            ->where('coach_id', $coach)
            ->active()
            ->with('coach.coachProfile')
            ->firstOrFail();

        // Owner decision I: the price shown is the one a payment would snapshot for this coach.
        $plans = $this->plans->servicePlansFor()->get();
        $resolved = $this->prices->resolveMany($plans, $relationship->coach_id);
        $plans->each(fn ($plan) => $plan->setAttribute('effective_price', $resolved[$plan->id]));

        return SubscriptionPlanResource::collection($plans)
            ->additional(['meta' => [
                'relationship_id' => $relationship->id,
                'coach' => (new CoachSummaryResource($relationship->coach))->resolve($request),
            ]])
            ->response();
    }
}
