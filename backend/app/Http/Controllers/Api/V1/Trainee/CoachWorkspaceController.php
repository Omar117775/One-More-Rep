<?php

namespace App\Http\Controllers\Api\V1\Trainee;

use App\Enums\Enums\CoachService;
use App\Enums\Enums\WorkoutAssignmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\CoachSummaryResource;
use App\Http\Resources\NutritionPlanResource;
use App\Http\Resources\ServiceEntitlementResource;
use App\Http\Resources\WorkoutAssignmentResource;
use App\Models\CoachTraineeRelationship;
use App\Models\NutritionPlan;
use App\Models\WorkoutAssignment;
use App\Services\Nutrition\NutritionTotals;
use App\Services\Subscriptions\PurchasableServices;
use App\Services\Subscriptions\SubscriptionService;
use App\Support\Iso;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One coach's workspace as the trainee sees it: the coach card, the services that coach currently holds,
 * that coach's assigned programs and that coach's nutrition plans (only while the nutrition entitlement is live). Requires an active
 * relationship with exactly that coach; other coaches' programs and data are never included.
 */
class CoachWorkspaceController extends Controller
{
    /** Most recent active assignments returned in the workspace payload. */
    public const MAX_PROGRAMS = 50;

    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly NutritionTotals $totals,
        private readonly PurchasableServices $purchasable,
    ) {}

    public function show(Request $request, int $coach): JsonResponse
    {
        $user = $request->user();

        $relationship = CoachTraineeRelationship::query()
            ->where('trainee_id', $user->id)
            ->where('coach_id', $coach)
            ->active()
            ->with(['coach.coachProfile', 'services' => fn ($q) => $q->live()->with('payment:id,user_id')])
            ->firstOrFail();

        $this->purchasable->attach([$relationship]);

        $assignments = $this->subscriptions->applyTraineeVisibility(
            WorkoutAssignment::query()
                ->where('trainee_id', $user->id)
                ->where('status', WorkoutAssignmentStatus::ACTIVE)
                ->whereHas('program', fn ($program) => $program->ownedByCoach($relationship->coach_id)),
            $user,
        )
            ->with(['program.days.exercises.exercise', 'program.days.cardioItems'])
            ->orderByDesc('id')
            // Q-M15: the Flutter assignment detail screen reads the program tree from this list, so the tree stays;
            // the payload is bounded by capping the number of assignments instead.
            ->limit(self::MAX_PROGRAMS)
            ->get();

        return response()->json(['data' => [
            'coach' => new CoachSummaryResource($relationship->coach),
            'relationship_id' => $relationship->id,
            'started_at' => Iso::at($relationship->started_at),
            'services' => ServiceEntitlementResource::collection($relationship->services),
            'purchasable_services' => $relationship->purchasableServices,
            'programs' => WorkoutAssignmentResource::collection($assignments),
            'nutrition' => $this->nutrition($relationship),
        ]]);
    }

    /**
     * Only this coach's plans for this trainee, and only while the nutrition entitlement is live (`services` is
     * already filtered to live rows). A lapsed entitlement hides the section here; the trainee keeps the
     * historical plans through /trainee/nutrition-plans (D-4).
     *
     * @return array{status: string, plans: mixed}
     */
    private function nutrition(CoachTraineeRelationship $relationship): array
    {
        $live = $relationship->services->contains(fn ($service) => $service->service === CoachService::NUTRITION);

        if (! $live) {
            return ['status' => 'not_included', 'plans' => []];
        }

        $plans = NutritionPlan::query()
            ->authoredByCoachFor($relationship->coach_id, $relationship->trainee_id)
            ->with('days.meals.items')
            ->activeFirst()
            ->get();

        $this->totals->attach($plans);

        return ['status' => 'available', 'plans' => NutritionPlanResource::collection($plans)];
    }
}
