<?php

namespace App\Http\Controllers\Api\V1\Ai;

use App\Exceptions\AI\AiUnavailableException;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\StorePlanRequestRequest;
use App\Http\Resources\AiPlanRequestResource;
use App\Jobs\GenerateAiPlan;
use App\Models\AiConversation;
use App\Models\AiPlanRequest;
use App\Services\AI\AiProviderFactory;
use App\Services\AI\Prompts\ClientContext;
use App\Services\AI\Providers\NullProvider;
use App\Services\AI\SpartanAssistant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Asynchronous plan generation (docs/architecture/AI_PLAN_ASYNC_PROPOSAL.md). Trainee only; every lookup is
 * owner-scoped (404 for anything else). Adoption of the generated plan stays on the existing adopt endpoints.
 */
class PlanRequestController extends Controller
{
    public function __construct(
        private readonly AiProviderFactory $providers,
        private readonly SpartanAssistant $assistant,
    ) {}

    public function store(StorePlanRequestRequest $request): JsonResponse
    {
        $user = $request->user();

        if ($this->providers->make() instanceof NullProvider) {
            throw new AiUnavailableException;
        }

        $conversation = AiConversation::query()->ownedBy($user->id)->findOrFail((int) $request->validated('conversation_id'));

        AiPlanRequest::expireStale($user->id);

        $open = $this->slotHolder($user->id);
        if ($open !== null) {
            throw $this->openConflict($open);
        }

        $limit = (int) config('ai.plan_jobs.daily_limit', 10);
        if ($limit > 0 && AiPlanRequest::query()->ownedBy($user->id)->where('created_at', '>=', now('UTC')->startOfDay())->count() >= $limit) {
            throw new ApiException(429, __('You have reached the daily limit of AI plan requests. Please try again tomorrow.'), 'ai_plan_daily_limit');
        }

        try {
            $this->assistant->assertDailyTokenBudget();
        } catch (ApiException $e) {
            throw new ApiException(429, $e->getMessage(), $e->errorCode);
        }

        try {
            $planRequest = new AiPlanRequest;
            $planRequest->forceFill([
                'user_id' => $user->id,
                'conversation_id' => $conversation->id,
                'intent' => (string) $request->validated('intent'),
                'status' => AiPlanRequest::STATUS_QUEUED,
                'content' => (string) $request->validated('content'),
                'context' => ClientContext::sanitize($request->validated('context')),
            ])->save();
        } catch (UniqueConstraintViolationException) {
            // Lost a race with a concurrent request: the partial unique index allows one open request per user.
            throw $this->openConflict(AiPlanRequest::query()->ownedBy($user->id)->whereIn('status', AiPlanRequest::OPEN)->value('id'));
        }

        try {
            GenerateAiPlan::dispatch($planRequest->id);
        } catch (Throwable) {
            // Only a request that is still open is failed here: on the sync connection the job may already have finished
            // the row (real error code stored), which must be returned as is.
            $changed = AiPlanRequest::query()->whereKey($planRequest->id)->whereIn('status', AiPlanRequest::OPEN)->update([
                'status' => AiPlanRequest::STATUS_FAILED, 'error_code' => 'ai_unavailable', 'finished_at' => now(), 'updated_at' => now(),
            ]);

            if ($changed > 0) {
                throw new AiUnavailableException;
            }
        }

        $fresh = $planRequest->fresh()->load('resultMessage');

        // Finished inside the request (sync connection): 200 with the final state; otherwise accepted for a worker.
        return (new AiPlanRequestResource($fresh))->response()->setStatusCode($fresh->isOpen() ? 202 : 200);
    }

    public function show(Request $request, string $planRequest): AiPlanRequestResource
    {
        // A stuck request of this owner is failed (ai_timeout) before it is read, so the client never polls forever.
        AiPlanRequest::expireStale($request->user()->id);

        return new AiPlanRequestResource($this->owned($request, $planRequest));
    }

    /**
     * queued/running -> canceled (200). Already canceled: 200 unchanged (idempotent). Succeeded/failed: 409
     * `ai_plan_request_finished`. A worker that is mid-call finishes its call but cannot attach a result.
     */
    public function cancel(Request $request, string $planRequest): AiPlanRequestResource
    {
        $row = $this->owned($request, $planRequest);

        $changed = AiPlanRequest::query()->whereKey($row->id)->whereIn('status', AiPlanRequest::OPEN)->update([
            'status' => AiPlanRequest::STATUS_CANCELED,
            'error_code' => 'canceled',
            'finished_at' => now(),
            'updated_at' => now(),
        ]);

        $row = $this->owned($request, $planRequest);

        if ($changed === 0 && $row->status !== AiPlanRequest::STATUS_CANCELED) {
            throw new ApiException(409, __('This plan request has already finished.'), 'ai_plan_request_finished');
        }

        return new AiPlanRequestResource($row);
    }

    /**
     * The request that holds the user's single slot: queued/running, or canceled while a worker is still inside its model
     * call (marker set by the job, bounded by GenerateAiPlan::slotWindowSeconds(): all attempts plus backoff), so cancel-then-repost cannot run two generations.
     */
    private function slotHolder(int $userId): ?string
    {
        $open = AiPlanRequest::query()->ownedBy($userId)->whereIn('status', AiPlanRequest::OPEN)->value('id');

        if ($open !== null) {
            return $open;
        }

        $since = now()->subSeconds(GenerateAiPlan::slotWindowSeconds());

        return AiPlanRequest::query()->ownedBy($userId)
            ->where('status', AiPlanRequest::STATUS_CANCELED)
            ->whereNotNull('started_at')
            ->where('started_at', '>=', $since)
            ->pluck('id')
            ->first(fn (string $id) => Cache::has(GenerateAiPlan::runningKey($id)));
    }

    private function owned(Request $request, string $id): AiPlanRequest
    {
        // A non-uuid id is a 404, never a PostgreSQL cast error.
        if (! Str::isUuid($id)) {
            throw new NotFoundHttpException;
        }

        return AiPlanRequest::query()->ownedBy($request->user()->id)->with('resultMessage')->findOrFail($id);
    }

    private function openConflict(?string $openId): ApiException
    {
        return new ApiException(409, __('A plan is already being generated. Wait for it to finish or cancel it first.'), 'ai_plan_request_open', ['open_request_id' => $openId]);
    }
}
