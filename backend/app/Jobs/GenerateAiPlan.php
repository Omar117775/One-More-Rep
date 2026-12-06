<?php

namespace App\Jobs;

use App\Enums\Enums\SubscriptionAccountType;
use App\Exceptions\AI\AiBusyException;
use App\Exceptions\AI\AiConnectionFailedException;
use App\Exceptions\AI\AiInvalidOutputException;
use App\Exceptions\AI\AiPlanCanceledException;
use App\Exceptions\AI\AiProviderException;
use App\Exceptions\AI\AiTimeoutException;
use App\Exceptions\AI\AiUnavailableException;
use App\Exceptions\ApiException;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiPlanRequest;
use App\Models\User;
use App\Services\Activation\ActivationService;
use App\Services\AI\SpartanAssistant;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Generates one workout/nutrition plan outside the HTTP request (docs/architecture/AI_PLAN_ASYNC_PROPOSAL.md).
 *
 * - Runs on the dedicated `database-ai` connection (retry_after above the job timeout) and the `ai` queue.
 * - Skips a request that is canceled or already finished. A refusal (guard or output safety) is saved as a normal
 *   `refusal` message and the request SUCCEEDS with that message as its result: the client shows the message by kind.
 * - Retries (tries = 2, backoff 30 s) only provider-unavailable / connection errors. Timeouts and invalid output fail
 *   immediately; nothing is ever saved as a plan unless it passed validation.
 * - Cancel is cooperative: the result is attached inside the save transaction only while the row is still `running`.
 * - Logs ids and codes only, never prompt or model text.
 */
class GenerateAiPlan implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 2;

    public int $timeout = 600;

    /** A worker timeout calls failed() (ai_timeout) instead of re-running attempt 2. Needs pcntl (Linux) to fire; see the design doc. */
    public bool $failOnTimeout = true;

    /** Marker lifetime and slot window: every attempt (job timeout each) plus the retry backoff; started_at keeps the attempt-1 value. */
    public static function slotWindowSeconds(): int
    {
        return max(60, (int) config('ai.plan_jobs.timeout', 600)) * 2 + 30;
    }

    /** Cache key marking that a worker is inside the model call for this request (slot-holding after a cancel). */
    public static function runningKey(string $requestId): string
    {
        return 'ai:plan-running:'.$requestId;
    }

    public function __construct(public readonly string $requestId)
    {
        $this->timeout = max(60, (int) config('ai.plan_jobs.timeout', 600));
        $this->onConnection((string) config('ai.plan_jobs.connection', 'database-ai'));
        $this->onQueue('ai');
    }

    /** True when the job runs inside the dispatching request (queue driver `sync`): no worker, no retry. */
    private function runsInline(): bool
    {
        return config('queue.connections.'.($this->connection ?? config('queue.default')).'.driver') === 'sync';
    }

    public function backoff(): int
    {
        return 30;
    }

    public function handle(SpartanAssistant $assistant, ActivationService $activation, SubscriptionService $subscriptions): void
    {
        $request = AiPlanRequest::query()->find($this->requestId);

        if ($request === null || ! $request->isOpen()) {
            return;
        }

        $requestId = $request->id;

        // The marker is written BEFORE the status becomes `running`, so a cancel that lands right after the update can
        // never find the request without it (cancel keeps the user's slot while the marker lives). Always removed on exit.
        Cache::put(self::runningKey($requestId), 1, self::slotWindowSeconds());

        try {
            $this->run($request, $assistant, $activation, $subscriptions);
        } finally {
            Cache::forget(self::runningKey($requestId));
        }
    }

    private function run(AiPlanRequest $request, SpartanAssistant $assistant, ActivationService $activation, SubscriptionService $subscriptions): void
    {
        $marked = AiPlanRequest::query()->whereKey($request->id)->whereIn('status', AiPlanRequest::OPEN)->update([
            'status' => AiPlanRequest::STATUS_RUNNING,
            'attempts' => DB::raw('attempts + 1'),
            'started_at' => $request->started_at ?? now(),
            'updated_at' => now(),
        ]);

        if ($marked === 0) {
            return; // canceled between the read and the update (the caller removes the marker)
        }

        // Re-check the user at run time: the account may have been disabled or lapsed while the request was queued.
        $user = User::query()->find($request->user_id);

        if ($user === null || ! $user->is_active || ! $user->hasVerifiedEmail() || $activation->requiresActivation($user)) {
            $this->markFailed('ai_unavailable');

            return;
        }

        if (! $subscriptions->hasAccess($user, SubscriptionAccountType::TRAINEE)) {
            $this->markFailed('subscription_inactive');

            return;
        }

        $conversation = AiConversation::query()->ownedBy($request->user_id)->find($request->conversation_id);

        if ($conversation === null) {
            $this->markFailed('ai_conversation_unavailable');

            return;
        }

        $requestId = $request->id;

        try {
            $assistant->generatePlan(
                $conversation,
                $request->content,
                (array) ($request->context ?? []),
                $request->intent,
                max(30, $this->timeout - 30),
                fn (AiMessage $message, int $tokens): bool => AiPlanRequest::query()
                    ->whereKey($requestId)
                    ->where('status', AiPlanRequest::STATUS_RUNNING)
                    ->update([
                        'status' => AiPlanRequest::STATUS_SUCCEEDED,
                        'result_message_id' => $message->id,
                        'tokens' => $tokens,
                        'error_code' => null,
                        'finished_at' => now(),
                        'updated_at' => now(),
                    ]) === 1,
                fn (): bool => AiPlanRequest::query()->whereKey($requestId)->where('status', AiPlanRequest::STATUS_RUNNING)->exists(),
            );
        } catch (AiPlanCanceledException) {
            return; // canceled while the model worked: the save was rolled back and no result is attached
        } catch (Throwable $e) {
            $code = self::errorCodeFor($e);

            // Inline (sync) run: one attempt only. Re-queueing would leave the row open with no worker to ever pick it up.
            if (! $this->runsInline() && self::isRetryable($e) && $this->attempts() < $this->tries) {
                AiPlanRequest::query()->whereKey($requestId)->where('status', AiPlanRequest::STATUS_RUNNING)
                    ->update(['status' => AiPlanRequest::STATUS_QUEUED, 'updated_at' => now()]);

                throw $e;
            }

            if ($code === 'ai_internal_error') {
                report($e);
            }

            $this->markFailed($code, $e instanceof AiInvalidOutputException ? $e->reason : null);
        }
    }

    /** Worker killed (timeout) or retries exhausted outside handle(). */
    public function failed(Throwable $e): void
    {
        $this->markFailed(
            $e instanceof TimeoutExceededException || $e instanceof MaxAttemptsExceededException ? 'ai_timeout' : self::errorCodeFor($e),
            $e instanceof AiInvalidOutputException ? $e->reason : null,
        );
    }

    /** Maps an exception to the stored error code. Never includes provider detail. */
    public static function errorCodeFor(Throwable $e): string
    {
        return match (true) {
            $e instanceof AiConnectionFailedException => $e->timedOut ? 'ai_timeout' : 'ai_unavailable',
            $e instanceof AiTimeoutException => 'ai_timeout',
            $e instanceof AiProviderException => $e->getStatusCode() === 504 ? 'ai_timeout' : 'ai_unavailable',
            $e instanceof AiUnavailableException, $e instanceof AiBusyException => 'ai_unavailable',
            $e instanceof AiInvalidOutputException => 'ai_invalid_output',
            $e instanceof ApiException && $e->errorCode === 'ai_quota_exhausted' => 'ai_budget_exhausted',
            $e instanceof ValidationException => 'ai_conversation_full',
            default => 'ai_internal_error',
        };
    }

    /** Only provider-unavailable and connection errors (not timeouts) are worth a second attempt. */
    /**
     * Provider unavailable / connection errors, and (D28) an invalid model answer: the small local model's output
     * varies run to run, so one fresh generation is attempted before failing. Nothing is ever substituted for the
     * model's answer; timeouts stay terminal.
     */
    public static function isRetryable(Throwable $e): bool
    {
        return self::errorCodeFor($e) === 'ai_unavailable' || $e instanceof AiInvalidOutputException;
    }

    /** `$reason` is the content-free diagnostic of an invalid model answer (never user text); logged only. */
    private function markFailed(string $errorCode, ?string $reason = null): void
    {
        $updated = AiPlanRequest::query()->whereKey($this->requestId)->whereIn('status', AiPlanRequest::OPEN)->update([
            'status' => AiPlanRequest::STATUS_FAILED,
            'error_code' => $errorCode,
            'finished_at' => now(),
            'updated_at' => now(),
        ]);

        if ($updated > 0) {
            Log::warning('AI plan request failed.', array_filter(['request' => $this->requestId, 'error_code' => $errorCode, 'reason' => $reason]));
        }
    }
}
