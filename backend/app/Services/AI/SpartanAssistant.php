<?php

namespace App\Services\AI;

use App\Exceptions\AI\AiPlanCanceledException;
use App\Exceptions\AI\AiProviderException;
use App\Exceptions\AI\AiSafetyViolationException;
use App\Exceptions\AI\AiUnavailableException;
use App\Exceptions\ApiException;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Services\AI\Contracts\AiProvider;
use App\Services\AI\Grounding\ExerciseGrounding;
use App\Services\AI\Grounding\LibraryContext;
use App\Services\AI\Grounding\NutritionGrounding;
use App\Services\AI\Grounding\PlanGrounding;
use App\Services\AI\Guard\DomainGuard;
use App\Services\AI\Guard\GuardVerdict;
use App\Services\AI\Guard\OutputGuard;
use App\Services\AI\Guard\Refusals;
use App\Services\AI\Guard\TextNormalizer;
use App\Services\AI\Parsers\NutritionPlanParser;
use App\Services\AI\Parsers\Schemas;
use App\Services\AI\Parsers\WorkoutPlanParser;
use App\Services\AI\Plans\NutritionPlanResolver;
use App\Services\AI\Prompts\ClientContext;
use App\Services\AI\Prompts\PromptManager;
use App\Services\AI\Providers\FallbackProvider;
use App\Services\AI\Providers\NullProvider;
use App\Services\Knowledge\GroundedContext;
use App\Services\Knowledge\KnowledgeGrounding;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * One turn of a Spartan AI conversation:
 *   provider check -> history -> DomainGuard (deterministic, then model) -> answer -> output validation -> save.
 * Provider calls happen outside any database transaction and nothing is saved until the answer is accepted, so a
 * failure (502/503) leaves no partial rows. Refusals ARE saved (kind `refusal`) and counted, never logged with text.
 */
class SpartanAssistant
{
    public const INTENT_CHAT = 'chat';

    public const INTENT_WORKOUT = 'workout_plan';

    public const INTENT_NUTRITION = 'nutrition_plan';

    /** Classifier categories that are nutrition questions: only these consult the Nutrition Knowledge Base. */
    private const KNOWLEDGE_CATEGORIES = ['nutrition_question', 'calories_macros', 'meal_structure', 'nutrition_planning'];

    /** Monotonic wall-clock deadline of the current turn (seconds since epoch, float). */
    private float $deadlineAt = 0.0;

    /** Set only while generatePlan() runs in a queue worker: the per-call timeout cap (seconds) replacing the HTTP-turn caps. */
    private ?int $planCallCap = null;

    /** Tokens already consumed by the classifier / the answer call of the current turn (for failed-turn accounting). */
    private int $classifierTokens = 0;

    private int $answerTokens = 0;

    public function __construct(
        private readonly AiProviderFactory $providers,
        private readonly DomainGuard $guard,
        private readonly OutputGuard $outputGuard,
        private readonly PromptManager $prompts,
        private readonly WorkoutPlanParser $workoutParser,
        private readonly NutritionPlanParser $nutritionParser,
        private readonly NutritionPlanResolver $nutritionResolver,
        private readonly KnowledgeGrounding $grounding,
        private readonly ExerciseGrounding $exerciseGrounding,
        private readonly NutritionGrounding $nutritionGrounding,
        private readonly PlanGrounding $planGrounding,
    ) {}

    /**
     * One HTTP turn. Tokens a FAILED turn already consumed (classifier call, an answer the parser or deadline then
     * rejected) are added to the daily budget through a per-day counter (no row, no user content is stored again).
     *
     * @param  mixed  $context  raw client context (sanitized here)
     * @return array{user: AiMessage, assistant: AiMessage}
     */
    public function reply(AiConversation $conversation, string $content, mixed $context, string $intent): array
    {
        return $this->countingFailedUsage(fn () => $this->doReply($conversation, $content, $context, $intent));
    }

    /** Queue-worker plan generation; failed attempts count against the daily budget like failed HTTP turns (see reply()). */
    public function generatePlan(AiConversation $conversation, string $content, array $context, string $intent, int $budgetSeconds, ?\Closure $beforeCommit = null, ?\Closure $shouldContinue = null): array
    {
        return $this->countingFailedUsage(fn () => $this->doGeneratePlan($conversation, $content, $context, $intent, $budgetSeconds, $beforeCommit, $shouldContinue));
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $turn
     * @return T
     */
    private function countingFailedUsage(\Closure $turn): mixed
    {
        $this->classifierTokens = 0;
        $this->answerTokens = 0;

        try {
            return $turn();
        } catch (\Throwable $e) {
            $this->recordFailedUsage($this->classifierTokens + $this->answerTokens);

            throw $e;
        }
    }

    private function recordFailedUsage(int $tokens): void
    {
        if ($tokens <= 0) {
            return;
        }

        $key = self::failedTokensKey();
        Cache::add($key, 0, now()->addDays(2));
        Cache::increment($key, $tokens);
    }

    /** Cache key of the day's tokens consumed by failed turns (UTC day). */
    public static function failedTokensKey(?string $day = null): string
    {
        return 'ai:tokens-failed:'.($day ?? now('UTC')->toDateString());
    }

    /**
     * @param  mixed  $context  raw client context (sanitized here)
     * @return array{user: AiMessage, assistant: AiMessage}
     */
    private function doReply(AiConversation $conversation, string $content, mixed $context, string $intent): array
    {
        $provider = $this->providers->make();

        if ($provider instanceof NullProvider) {
            throw new AiUnavailableException;
        }

        $this->assertConversationHasRoom($conversation);
        $this->assertDailyTokenBudget();
        $this->deadlineAt = microtime(true) + max(0, (int) config('ai.turn_deadline'));
        $this->bindDeadline($provider);
        $this->allowPhpToOutliveTheTurn();

        $context = ClientContext::sanitize($context);
        $history = $this->history($conversation);
        $planIntent = $intent !== self::INTENT_CHAT;
        $language = TextNormalizer::language($content);

        $verdict = $this->guard->check($provider, $content, $this->lastAnswer($history), $planIntent, $this->callTimeout((int) config('ai.classifier_timeout')));
        $tokens = $verdict->tokens;
        $this->classifierTokens = $tokens;

        // category is set only when the classifier model was actually called.
        if ($verdict->category !== null) {
            $this->assertWithinDeadline();
        }

        if (! $verdict->allowed()) {
            return $this->save($conversation, $content, $language, $this->refusalFor($verdict), $verdict->tokens, $verdict->model);
        }

        // Nutrition questions only: retrieve approved-source context (never fails the turn; null = feature off).
        $grounded = ($intent === self::INTENT_CHAT && in_array($verdict->category, self::KNOWLEDGE_CATEGORIES, true))
            ? $this->grounding->prepare($content, $this->callTimeout((int) config('ai.knowledge.query_timeout', 8)))
            : null;

        // Exercise-library / food-database facts computed by the backend (chat only; at most one block per question).
        $library = $intent === self::INTENT_CHAT ? $this->libraryContext($content, $conversation, $context) : null;

        try {
            $answer = match ($intent) {
                self::INTENT_WORKOUT => $this->workoutPlan($provider, $content, $history, $context, $language),
                self::INTENT_NUTRITION => $this->nutritionPlan($provider, $content, $history, $context, $language),
                default => $this->chat($provider, $content, $history, $context, $language, $grounded, $library),
            };
        } catch (AiSafetyViolationException $e) {
            $this->countRefusal('output_'.$e->reason);

            return $this->save($conversation, $content, $language, $this->refusalPayload(Refusals::safety($language), $tokens + $this->answerTokens), $tokens + $this->answerTokens, $verdict->model);
        }

        $this->assertWithinDeadline();
        $answer['tokens'] += $tokens;

        return $this->save($conversation, $content, $language, $answer, $answer['tokens'], $answer['model'] ?? $verdict->model);
    }

    /**
     * Queue-worker entry point for plan intents (job GenerateAiPlan). Same checks as reply() (provider, room, token
     * budget, DomainGuard, parser validation, OutputGuard, refusals, save) with a deadline of `$budgetSeconds` and
     * per-call timeouts from `ai.plan_jobs.call_timeout`. Never fabricates a plan: every failure is thrown
     * (AiProviderException, AiConnectionFailedException, AiInvalidOutputException, AiUnavailableException, ApiException,
     * ValidationException) and nothing is saved. A refusal IS saved (kind `refusal`) and returned like a normal answer.
     *
     * `$shouldContinue()` is checked after the guard and before the plan call (false = canceled, throws AiPlanCanceledException).
     * `$beforeCommit(AiMessage $assistant, int $tokens)` runs inside the save transaction; returning false rolls the
     * save back and throws AiPlanCanceledException (cooperative cancel: no result is attached to a canceled request).
     *
     * @param  array<string, mixed>  $context  stored, already sanitized (sanitized again here)
     * @return array{user: AiMessage, assistant: AiMessage}
     */
    private function doGeneratePlan(AiConversation $conversation, string $content, array $context, string $intent, int $budgetSeconds, ?\Closure $beforeCommit = null, ?\Closure $shouldContinue = null): array
    {
        if (! in_array($intent, [self::INTENT_WORKOUT, self::INTENT_NUTRITION], true)) {
            throw new \InvalidArgumentException('Unsupported plan intent.');
        }

        $provider = $this->providers->make();

        if ($provider instanceof NullProvider) {
            throw new AiUnavailableException;
        }

        $this->assertConversationHasRoom($conversation);
        $this->assertDailyTokenBudget();
        $this->deadlineAt = microtime(true) + max(1, $budgetSeconds);
        $this->bindDeadline($provider);
        $this->planCallCap = max(1, (int) config('ai.plan_jobs.call_timeout', 540));

        try {
            $context = ClientContext::sanitize($context);
            $history = $this->history($conversation);
            $language = TextNormalizer::language($content);

            $verdict = $this->guard->check($provider, $content, $this->lastAnswer($history), true, $this->callTimeout(0), true);
            $tokens = $verdict->tokens;
            $this->classifierTokens = $tokens;

            if ($verdict->category !== null) {
                $this->assertWithinDeadline();
            }

            if (! $verdict->allowed()) {
                return $this->save($conversation, $content, $language, $this->refusalFor($verdict), $verdict->tokens, $verdict->model, $beforeCommit);
            }

            // Cooperative cancel: the guard call may have taken a long time; do not start the plan call for a canceled request.
            if ($shouldContinue !== null && $shouldContinue() === false) {
                throw new AiPlanCanceledException;
            }

            try {
                $answer = $intent === self::INTENT_WORKOUT
                    ? $this->workoutPlan($provider, $content, $history, $context, $language)
                    : $this->nutritionPlan($provider, $content, $history, $context, $language);
            } catch (AiSafetyViolationException $e) {
                $this->countRefusal('output_'.$e->reason);

                return $this->save($conversation, $content, $language, $this->refusalPayload(Refusals::safety($language), $tokens + $this->answerTokens), $tokens + $this->answerTokens, $verdict->model, $beforeCommit);
            }

            $this->assertWithinDeadline();
            $answer['tokens'] += $tokens;

            return $this->save($conversation, $content, $language, $answer, $answer['tokens'], $answer['model'] ?? $verdict->model, $beforeCommit);
        } finally {
            $this->planCallCap = null;
        }
    }

    /** @return array{kind: string, content: string, structured: ?array, tokens: int, model: ?string} */
    private function chat(AiProvider $provider, string $content, array $history, array $context, string $language, ?GroundedContext $grounded = null, ?LibraryContext $library = null): array
    {
        $libraryData = $library === null ? null : ['kind' => $library->kind, 'text' => $library->text, 'clarification' => $library->clarification];
        $result = $provider->chat($this->prompts->chat($content, $history, $context, $language, $grounded?->promptSources() ?? [], $libraryData), ['temperature' => 0.4, 'timeout' => $this->callTimeout((int) config('ai.timeout'))]);
        $this->answerTokens = $result->totalTokens();
        $text = self::stripEchoedWrappers($result->content);

        // The model followed the scope rule itself: store it as the same refusal the guard produces.
        if (TextNormalizer::normalize($text) === TextNormalizer::normalize(Refusals::OUT_OF_SCOPE_EN)) {
            $this->countRefusal('model_scope');

            return $this->refusalPayload(Refusals::outOfScope($language), $result->totalTokens(), $result->model);
        }

        $this->outputGuard->assertSafe([$text]);

        // Sources come from the database rows given to the model; invented citation markers are removed from the text.
        $knowledge = null;
        if ($grounded !== null) {
            $final = $grounded->finalize($text);
            $text = $final['content'];
            $knowledge = $final['knowledge'];
        }

        // Computed nutrition values: the backend's own numbers are always shown, whatever the model wrote; a food that is
        // not in the library gets a fixed (never model-written) estimate notice.
        foreach ([$library?->authoritativeLine($language), $library?->estimateNotice($language)] as $line) {
            if ($line !== null) {
                $text = mb_substr($text, 0, 8000 - mb_strlen($line) - 2).'

'.$line;
            }
        }

        // Grounding metadata comes from the database rows given to the model, never from the answer text.
        $grounding = $library?->grounding($language);
        if ($grounding !== null) {
            $knowledge = ($knowledge ?? []) + ['grounding' => $grounding];
        }

        return [
            'kind' => AiMessage::KIND_TEXT,
            'content' => mb_substr($text, 0, 8000),
            'structured' => null,
            'knowledge' => $knowledge,
            'tokens' => $result->totalTokens(),
            'model' => $result->model,
        ];
    }

    /**
     * Nutrition question with a food first (computed values or a clarification), otherwise an exercise question.
     * Never fails the turn: any retrieval problem simply means no library block. Only the question text, the user's
     * own id (for their custom exercises) and the sanitized equipment list are used.
     *
     * @param  array<string, mixed>  $context
     */
    private function libraryContext(string $content, AiConversation $conversation, array $context): ?LibraryContext
    {
        if (! config('ai.grounding.enabled', true)) {
            return null;
        }

        try {
            $userId = (int) $conversation->user_id;
            $trainee = $conversation->user;

            // The trainee's own plans first (only the conversation owner's rows), then foods, then the exercise library.
            return ($trainee === null ? null : $this->planGrounding->prepare($content, $trainee, $context))
                ?? $this->nutritionGrounding->prepare($content)
                ?? $this->exerciseGrounding->prepare($content, $userId, $context);
        } catch (\Throwable $e) {
            Log::warning('Spartan AI library grounding failed.', ['exception' => $e::class]);

            return null;
        }
    }

    private function workoutPlan(AiProvider $provider, string $content, array $history, array $context, string $language): array
    {
        $result = $provider->structured(
            $this->prompts->workoutPlan($content, $history, $context, $language),
            Schemas::workoutPlan(),
            ['schema_name' => 'workout_plan', 'temperature' => 0.4, 'timeout' => $this->callTimeout((int) config('ai.timeout'))] + $this->longTimeoutOption(),
        );
        $this->answerTokens = $result->totalTokens();
        $plan = $this->workoutParser->parse($result->data ?? []);
        $days = count($plan['days']);

        return [
            'kind' => AiMessage::KIND_WORKOUT_PLAN,
            'content' => ($language === 'ar' ? "خطة تمارين: {$plan['name']} ({$days} أيام)" : "Workout plan: {$plan['name']} ({$days} ".($days === 1 ? 'day' : 'days').')'),
            'structured' => $plan,
            'tokens' => $result->totalTokens(),
            'model' => $result->model,
        ];
    }

    private function nutritionPlan(AiProvider $provider, string $content, array $history, array $context, string $language): array
    {
        $result = $provider->structured(
            $this->prompts->nutritionPlan($content, $history, $context, $language),
            Schemas::nutritionPlan(),
            ['schema_name' => 'nutrition_plan', 'temperature' => 0.4, 'timeout' => $this->callTimeout((int) config('ai.timeout'))] + $this->longTimeoutOption(),
        );
        $this->answerTokens = $result->totalTokens();
        // The model only proposes foods and amounts; every number in the stored plan is computed from the food database.
        $plan = $this->nutritionResolver->resolve($this->nutritionParser->parse($result->data ?? []));
        $kcal = (int) round($plan['daily_kcal']);

        return [
            'kind' => AiMessage::KIND_NUTRITION_PLAN,
            'content' => ($language === 'ar' ? "خطة تغذية: {$plan['name']} ({$kcal} سعر حراري يوميا)" : "Nutrition plan: {$plan['name']} ({$kcal} kcal per day)"),
            'structured' => $plan,
            'tokens' => $result->totalTokens(),
            'model' => $result->model,
        ];
    }

    /** @return array{kind: string, content: string, structured: ?array, tokens: int, model: ?string} */
    private function refusalFor(GuardVerdict $verdict): array
    {
        $this->countRefusal($verdict->reason);

        return $this->refusalPayload($verdict->message(), $verdict->tokens, $verdict->model);
    }

    /** @return array{kind: string, content: string, structured: ?array, tokens: int, model: ?string} */
    private function refusalPayload(string $message, int $tokens = 0, ?string $model = null): array
    {
        return ['kind' => AiMessage::KIND_REFUSAL, 'content' => $message, 'structured' => null, 'tokens' => $tokens, 'model' => $model];
    }

    /** Counts only: the reason category, never the user's text. */
    private function countRefusal(string $reason): void
    {
        Log::info('Spartan AI refusal.', ['reason' => $reason]);
    }

    /**
     * @param  array{kind: string, content: string, structured: ?array, tokens: int, model: ?string}  $answer
     * @return array{user: AiMessage, assistant: AiMessage}
     */
    private function save(AiConversation $conversation, string $content, string $language, array $answer, int $tokens, ?string $model, ?\Closure $beforeCommit = null): array
    {
        return DB::transaction(function () use ($conversation, $content, $language, $answer, $tokens, $model, $beforeCommit) {
            $user = new AiMessage;
            $user->forceFill([
                'ai_conversation_id' => $conversation->id,
                'role' => AiMessage::ROLE_USER,
                'content' => $content,
                'kind' => AiMessage::KIND_TEXT,
                'structured' => null,
                'language' => $language,
                'model' => null,
                'tokens' => null,
            ])->save();

            $assistant = new AiMessage;
            $assistant->forceFill([
                'ai_conversation_id' => $conversation->id,
                'role' => AiMessage::ROLE_ASSISTANT,
                'content' => $answer['content'],
                'kind' => $answer['kind'],
                'structured' => $answer['structured'],
                'knowledge' => $answer['knowledge'] ?? null,
                'language' => $language,
                'model' => $model,
                'tokens' => $tokens,
            ])->save();

            if ($conversation->title === null) {
                $conversation->title = mb_substr(trim(preg_replace('/\s+/u', ' ', $content) ?? $content), 0, 60);
            }

            $conversation->touch();
            $conversation->save();

            if ($beforeCommit !== null && $beforeCommit($assistant, $tokens) === false) {
                throw new AiPlanCanceledException;
            }

            return ['user' => $user, 'assistant' => $assistant];
        });
    }

    /**
     * History is replayed to the model inside <assistant_message>/<user_message> quote tags (PromptManager); small
     * models sometimes echo them around the answer. They are prompt plumbing, never content (QA D12, 2026-11-11).
     */
    public static function stripEchoedWrappers(string $text): string
    {
        return trim((string) preg_replace('/<\s*\/?\s*(assistant_message|user_message)\s*>/iu', '', $text));
    }

    /**
     * PHP must outlive the turn deadline, or a fatal "Maximum execution time" error replaces the clean 504 that
     * assertWithinDeadline() returns (QA D10, 2026-11-11: classifier 10 s + answer 30 s > the default 30 s limit,
     * which counts wall-clock time on Windows). Same rule as FoodParseModel: only ever RAISES a finite limit;
     * 0 (unlimited: CLI, queue workers, tests) is left alone.
     */
    private function allowPhpToOutliveTheTurn(): void
    {
        $needed = max(0, (int) config('ai.turn_deadline')) + 15;
        $current = (int) ini_get('max_execution_time');

        if ($current > 0 && $current < $needed && function_exists('set_time_limit')) {
            @set_time_limit($needed);
        }
    }

    /** A fallback provider's second call must fit in what is left of the turn. */
    private function bindDeadline(AiProvider $provider): void
    {
        if ($provider instanceof FallbackProvider) {
            $provider->withDeadline($this->deadlineAt);
        }
    }

    /** The call timeout is the configured cap, shortened to what is left of the turn deadline (at least 1 second). */
    private function callTimeout(int $cap): int
    {
        $remaining = (int) ceil($this->deadlineAt - microtime(true));
        $cap = $this->planCallCap ?? $cap;

        return max(1, min($cap > 0 ? $cap : 30, $remaining));
    }

    /** @return array{long_timeout?: true} plan jobs only: lets the provider honour a timeout above its HTTP-turn cap */
    private function longTimeoutOption(): array
    {
        return $this->planCallCap !== null ? ['long_timeout' => true] : [];
    }

    /** A turn that overran its deadline saves nothing: 504 ai_provider_error. */
    private function assertWithinDeadline(): void
    {
        if (microtime(true) > $this->deadlineAt) {
            Log::warning('Spartan AI turn deadline exceeded.');

            throw new AiProviderException('Spartan AI took too long to answer. Please try again.', 504);
        }
    }

    /** Daily token budget over today's (UTC) stored message tokens plus tokens consumed by failed turns (counter); cached briefly so it is not a query per turn. */
    public function assertDailyTokenBudget(): void
    {
        $budget = (int) config('ai.limits.token_budget_per_day');

        if ($budget <= 0) {
            return;
        }

        $day = now('UTC')->toDateString();
        $used = (int) Cache::remember('ai:tokens:'.$day, 30, fn () => (int) AiMessage::query()->where('created_at', '>=', $day.' 00:00:00')->sum('tokens'))
            + (int) Cache::get(self::failedTokensKey($day), 0);

        if ($used >= $budget) {
            throw new ApiException(503, __('Spartan AI has reached its daily capacity. Please try again tomorrow.'), 'ai_quota_exhausted');
        }
    }

    /** Short summary of the previous assistant answer (already a fixed template for plans) for the classifier. */
    private function lastAnswer(array $history): ?string
    {
        for ($i = count($history) - 1; $i >= 0; $i--) {
            if ($history[$i]['role'] === AiMessage::ROLE_ASSISTANT) {
                return mb_substr($history[$i]['content'], 0, 300);
            }
        }

        return null;
    }

    /** Plans are replayed as fixed templates; the model-chosen name or text is never fed back as instructions. */
    private function replayText(AiMessage $row): string
    {
        if ($row->role === AiMessage::ROLE_ASSISTANT && $row->kind === AiMessage::KIND_WORKOUT_PLAN) {
            return '[Earlier answer: a workout plan with '.count((array) ($row->structured['days'] ?? [])).' training days]';
        }

        if ($row->role === AiMessage::ROLE_ASSISTANT && $row->kind === AiMessage::KIND_NUTRITION_PLAN) {
            return '[Earlier answer: a nutrition plan of about '.(int) round((float) ($row->structured['daily_kcal'] ?? 0)).' kcal per day]';
        }

        return (string) $row->content;
    }

    private function assertConversationHasRoom(AiConversation $conversation): void
    {
        if (AiMessage::query()->where('ai_conversation_id', $conversation->id)->count() >= (int) config('ai.max_messages_per_conversation')) {
            throw ValidationException::withMessages([
                'content' => __('This conversation is full. Start a new conversation.'),
            ]);
        }
    }

    /**
     * Newest turns first until the message or character budget is reached; plan messages are represented by their
     * one-line summary, never their full structure. Refusals are not replayed to the model.
     *
     * @return list<array{role: string, content: string}>
     */
    private function history(AiConversation $conversation): array
    {
        $maxMessages = (int) config('ai.history.max_messages');
        $maxChars = (int) config('ai.history.max_chars');
        $perMessage = (int) config('ai.history.max_chars_per_message');

        $rows = AiMessage::query()
            ->where('ai_conversation_id', $conversation->id)
            ->orderByDesc('id')
            ->limit($maxMessages * 2)
            ->get(['role', 'content', 'kind', 'structured']);

        $turns = [];
        $used = 0;
        $skipUser = false;

        foreach ($rows as $row) {
            // A refused user message is not conversation context: skip the user turn that precedes a refusal.
            if ($row->kind === AiMessage::KIND_REFUSAL) {
                $skipUser = true;

                continue;
            }

            if ($skipUser && $row->role === AiMessage::ROLE_USER) {
                $skipUser = false;

                continue;
            }

            $skipUser = false;
            $text = mb_substr($this->replayText($row), 0, $perMessage);
            $used += mb_strlen($text);

            if ($used > $maxChars && $turns !== []) {
                break;
            }

            $turns[] = ['role' => $row->role, 'content' => $text];

            if (count($turns) >= $maxMessages) {
                break;
            }
        }

        return array_reverse($turns);
    }
}
