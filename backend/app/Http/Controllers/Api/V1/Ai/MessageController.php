<?php

namespace App\Http\Controllers\Api\V1\Ai;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\StoreMessageRequest;
use App\Http\Resources\AiMessageResource;
use App\Models\AiConversation;
use App\Services\AI\SpartanAssistant;
use Illuminate\Http\JsonResponse;

/**
 * Sends one user turn to Spartan AI. The conversation must belong to the caller (404 otherwise, before any validation
 * detail or provider call). Rate limits and the subscription gate are route middleware.
 */
class MessageController extends Controller
{
    public function __construct(private readonly SpartanAssistant $assistant) {}

    public function store(StoreMessageRequest $request, int $conversation): JsonResponse
    {
        $owned = AiConversation::query()->ownedBy($request->user()->id)->findOrFail($conversation);

        $intent = (string) ($request->validated('intent') ?? SpartanAssistant::INTENT_CHAT);

        $turn = $this->assistant->reply(
            $owned,
            (string) $request->validated('content'),
            $request->validated('context'),
            $intent,
        );

        $response = (new AiMessageResource($turn['assistant']))
            ->additional(['meta' => ['user_message_id' => $turn['user']->id] + $this->knowledgeMeta($turn['assistant']->knowledge)])
            ->response()
            ->setStatusCode(201);

        // G44: synchronous plan generation is kept for older clients but deprecated (it cannot finish within the HTTP
        // deadline on CPU hosting); the current app uses POST /ai/plan-requests (asynchronous).
        if (in_array($intent, [SpartanAssistant::INTENT_WORKOUT, SpartanAssistant::INTENT_NUTRITION], true)) {
            $response->headers->set('Deprecation', 'true');
            $response->headers->set('Link', '</api/v1/ai/plan-requests>; rel="successor-version"');
        }

        return $response;
    }

    /** @return array{knowledge?: array{used: bool, reason: ?string}} present only when the knowledge base was consulted */
    private function knowledgeMeta(?array $knowledge): array
    {
        return ($knowledge === null || ! array_key_exists('used', $knowledge)) ? [] : ['knowledge' => ['used' => (bool) $knowledge['used'], 'reason' => $knowledge['reason'] ?? null]];
    }
}
