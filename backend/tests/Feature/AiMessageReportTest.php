<?php

namespace Tests\Feature;

use App\Enums\Enums\AuditAction;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AuditLog;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsers;

class AiMessageReportTest extends FeatureTestCase
{
    use CreatesUsers;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->createTrainee();
        Sanctum::actingAs($this->owner);
    }

    private function message(User $user, string $role = 'assistant'): AiMessage
    {
        $conversation = (new AiConversation)->forceFill(['user_id' => $user->id, 'title' => 't']);
        $conversation->save();

        return AiMessage::query()->forceCreate(['ai_conversation_id' => $conversation->id, 'role' => $role, 'content' => 'SECRET AI TEXT', 'kind' => 'text']);
    }

    public function test_owner_reports_an_assistant_message_without_copying_content(): void
    {
        $message = $this->message($this->owner);

        $this->postJson("/api/v1/ai/messages/{$message->id}/report", ['reason' => 'offensive', 'note' => '  rude  '])
            ->assertOk()->assertJsonPath('data.reported', true)->assertJsonPath('data.message_id', $message->id);

        $log = AuditLog::query()->where('action', AuditAction::AI_MESSAGE_REPORTED->value)->sole();
        $this->assertSame($this->owner->id, $log->actor_user_id);
        $this->assertSame($message->id, $log->entity_id);
        $this->assertSame(['message_id' => $message->id, 'conversation_id' => $message->ai_conversation_id, 'reason' => 'offensive', 'note' => 'rude'], $log->metadata);
        $this->assertStringNotContainsString('SECRET AI TEXT', json_encode($log->metadata));
    }

    public function test_duplicate_report_is_idempotent(): void
    {
        $message = $this->message($this->owner);

        $this->postJson("/api/v1/ai/messages/{$message->id}/report", ['reason' => 'harmful'])->assertOk();
        $this->postJson("/api/v1/ai/messages/{$message->id}/report", ['reason' => 'other'])->assertOk();

        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::AI_MESSAGE_REPORTED->value)->count());
    }

    public function test_another_users_message_and_user_role_message_are_404(): void
    {
        $other = $this->message($this->createTrainee());
        $mine = $this->message($this->owner, 'user');

        $this->postJson("/api/v1/ai/messages/{$other->id}/report", ['reason' => 'harmful'])->assertNotFound();
        $this->postJson("/api/v1/ai/messages/{$mine->id}/report", ['reason' => 'harmful'])->assertNotFound();
        $this->postJson('/api/v1/ai/messages/999999/report', ['reason' => 'harmful'])->assertNotFound();
        $this->assertSame(0, AuditLog::query()->where('action', AuditAction::AI_MESSAGE_REPORTED->value)->count());
    }

    public function test_invalid_reason_or_long_note_is_422(): void
    {
        $message = $this->message($this->owner);

        $this->postJson("/api/v1/ai/messages/{$message->id}/report", ['reason' => 'spam'])->assertStatus(422);
        $this->postJson("/api/v1/ai/messages/{$message->id}/report", [])->assertStatus(422);
        $this->postJson("/api/v1/ai/messages/{$message->id}/report", ['reason' => 'other', 'note' => str_repeat('a', 501)])->assertStatus(422);
    }

    public function test_unauthenticated_is_401(): void
    {
        $message = $this->message($this->owner);
        $this->app['auth']->forgetGuards();

        $this->withHeaders(['Authorization' => ''])->postJson("/api/v1/ai/messages/{$message->id}/report", ['reason' => 'harmful'])->assertUnauthorized();
    }
}
