<?php

namespace App\Http\Controllers\Api\V1\Ai;

use App\Exceptions\AI\AiUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\StoreConversationRequest;
use App\Http\Resources\AiConversationResource;
use App\Models\AiConversation;
use App\Services\AI\AiProviderFactory;
use App\Services\AI\ConversationService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The caller's own Spartan AI conversations. Another user's id, a deleted one and a missing one are the same 404. */
class ConversationController extends Controller
{
    public function __construct(
        private readonly ConversationService $conversations,
        private readonly AiProviderFactory $providers,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        $page = AiConversation::query()
            ->ownedBy($request->user()->id)
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        return AiConversationResource::collection($page)->response();
    }

    public function store(StoreConversationRequest $request): JsonResponse
    {
        // No provider, no new chats: the app shows its "not connected" state instead of an empty conversation.
        if (! $this->providers->available()) {
            throw new AiUnavailableException;
        }

        $title = $request->validated('title');
        $conversation = $this->conversations->create($request->user(), is_string($title) && trim($title) !== '' ? trim($title) : null);

        return (new AiConversationResource($conversation))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $conversation): JsonResponse
    {
        $found = AiConversation::query()->ownedBy($request->user()->id)->with('messages')->findOrFail($conversation);

        return (new AiConversationResource($found))->response();
    }

    public function destroy(Request $request, int $conversation): JsonResponse
    {
        $this->conversations->delete($request->user(), $conversation);

        return response()->json(['data' => ['id' => $conversation, 'outcome' => 'deleted']]);
    }
}
