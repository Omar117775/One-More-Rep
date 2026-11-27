<?php

namespace App\Http\Controllers\Api\V1\Ai;

use App\Enums\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\AiMessage;
use App\Models\AuditLog;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * In-app reporting of an assistant reply (store AI-content policy). Only the owner of the live conversation may report,
 * and only assistant messages; anything else is the same 404. The report is an audit-log entry (ids, reason and the
 * optional note only: no AI content is copied) and is idempotent per user and message.
 */
class ReportController extends Controller
{
    public const REASONS = ['offensive', 'harmful', 'inaccurate', 'other'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function store(Request $request, int $message): JsonResponse
    {
        $user = $request->user();

        $found = AiMessage::query()
            ->ownedBy($user->id)
            ->where('role', AiMessage::ROLE_ASSISTANT)
            ->findOrFail($message);

        $input = $request->validate([
            'reason' => ['required', 'string', 'in:'.implode(',', self::REASONS)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $exists = AuditLog::query()
            ->where('action', AuditAction::AI_MESSAGE_REPORTED->value)
            ->where('actor_user_id', $user->id)
            ->where('entity_type', $found->getMorphClass())
            ->where('entity_id', $found->id)
            ->exists();

        if (! $exists) {
            $note = isset($input['note']) ? trim($input['note']) : '';
            $this->audit->log($user, AuditAction::AI_MESSAGE_REPORTED->value, $found, [
                'message_id' => $found->id,
                'conversation_id' => $found->ai_conversation_id,
                'reason' => $input['reason'],
                'note' => $note !== '' ? $note : null,
            ]);
        }

        return response()->json(['data' => ['reported' => true, 'message_id' => $found->id]]);
    }
}
