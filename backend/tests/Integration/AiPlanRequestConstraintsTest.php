<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** PostgreSQL-only checks for migration 2026_11_20_100001 (ai_plan_requests): partial unique index and CHECKs. */
class AiPlanRequestConstraintsTest extends IntegrationTestCase
{
    private function user(): User
    {
        return User::factory()->create(['email' => 'plan-pg-'.uniqid().'@example.com', 'email_verified_at' => now(), 'is_active' => true]);
    }

    private function conversation(User $user): int
    {
        return DB::table('ai_conversations')->insertGetId(['user_id' => $user->id, 'title' => 'Chat', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function request(User $user, int $conversation, string $status, string $intent = 'workout_plan'): void
    {
        DB::table('ai_plan_requests')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $user->id, 'conversation_id' => $conversation,
            'intent' => $intent, 'status' => $status, 'content' => 'plan', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function assertRejected(callable $callback): void
    {
        try {
            DB::transaction($callback);
            $this->fail('Expected a database constraint violation.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    public function test_only_one_open_request_per_user_but_any_number_of_finished_ones(): void
    {
        $user = $this->user();
        $other = $this->user();
        $c = $this->conversation($user);

        $this->request($user, $c, 'failed');
        $this->request($user, $c, 'succeeded');
        $this->request($user, $c, 'canceled');
        $this->request($user, $c, 'running');
        $this->request($other, $this->conversation($other), 'queued'); // another user is unaffected

        $this->assertRejected(fn () => $this->request($user, $c, 'queued'));
        $this->assertRejected(fn () => $this->request($user, $c, 'running'));

        DB::table('ai_plan_requests')->where('user_id', $user->id)->where('status', 'running')->update(['status' => 'failed']);
        $this->request($user, $c, 'queued');
        $this->assertSame(1, DB::table('ai_plan_requests')->where('user_id', $user->id)->where('status', 'queued')->count());
    }

    public function test_status_and_intent_checks_reject_unknown_values(): void
    {
        $user = $this->user();
        $c = $this->conversation($user);

        $this->assertRejected(fn () => $this->request($user, $c, 'paused'));
        $this->assertRejected(fn () => $this->request($user, $c, 'failed', 'chat'));
    }
}
