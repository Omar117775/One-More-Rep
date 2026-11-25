<?php

namespace App\Services\AI;

use App\Enums\Enums\AuditAction;
use App\Models\AiConversation;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Conversations are private to their owner; lookups elsewhere always go through AiConversation::ownedBy(). */
class ConversationService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function create(User $user, ?string $title): AiConversation
    {
        return DB::transaction(function () use ($user, $title) {
            // Trainee row lock keeps the cap race-free.
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);

            if (AiConversation::query()->ownedBy($locked->id)->count() >= (int) config('ai.max_conversations_per_user')) {
                throw ValidationException::withMessages([
                    'conversation' => __('You have reached the maximum number of conversations. Delete one first.'),
                ]);
            }

            $conversation = new AiConversation;
            $conversation->forceFill(['user_id' => $locked->id, 'title' => $title])->save();

            // Ids only: never the title or any message text.
            $this->auditLogger->log($locked, AuditAction::AI_CONVERSATION_CREATED->value, $conversation, ['user_id' => $locked->id]);

            return $conversation;
        }, 3);
    }

    public function delete(User $user, int $conversationId): void
    {
        $conversation = AiConversation::query()->ownedBy($user->id)->findOrFail($conversationId);
        $conversation->delete();
    }
}
