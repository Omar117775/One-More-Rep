<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** PostgreSQL-only checks for migrations 2026_11_13_100001 (AI tables) and 100002 (workout_programs.origin). */
class AiConstraintsTest extends IntegrationTestCase
{
    private function user(): User
    {
        return User::factory()->create(['email' => 'ai-pg-'.uniqid().'@example.com', 'email_verified_at' => now(), 'is_active' => true]);
    }

    private function row(array $a = []): array
    {
        return array_merge(['created_at' => now(), 'updated_at' => now()], $a);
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

    private function conversation(User $user): int
    {
        return DB::table('ai_conversations')->insertGetId($this->row(['user_id' => $user->id, 'title' => 'Chat']));
    }

    private function message(int $conversation, array $o = []): int
    {
        return DB::table('ai_messages')->insertGetId(array_merge([
            'ai_conversation_id' => $conversation, 'role' => 'assistant', 'content' => 'hi', 'kind' => 'text', 'created_at' => now(),
        ], $o));
    }

    private function program(User $user, array $o = []): int
    {
        return DB::table('workout_programs')->insertGetId($this->row(array_merge([
            'owner_type' => 'trainee', 'trainee_owner_id' => $user->id, 'name' => 'Program', 'is_active' => true,
        ], $o)));
    }

    public function test_message_checks(): void
    {
        $c = $this->conversation($this->user());

        $this->message($c, ['role' => 'user', 'kind' => 'text']);
        $this->message($c, ['kind' => 'workout_plan', 'structured' => json_encode(['a' => 1])]);
        $this->message($c, ['kind' => 'refusal']);
        $this->assertSame(3, DB::table('ai_messages')->count());

        $this->assertRejected(fn () => $this->message($c, ['role' => 'system']));
        $this->assertRejected(fn () => $this->message($c, ['kind' => 'poem']));
        $this->assertRejected(fn () => $this->message($c, ['kind' => 'workout_plan']));
        $this->assertRejected(fn () => $this->message($c, ['kind' => 'text', 'structured' => json_encode(['a' => 1])]));
        $this->assertRejected(fn () => $this->message($c, ['role' => 'user', 'kind' => 'refusal']));
        $this->assertRejected(fn () => $this->message($c, ['language' => 'fr']));
        $this->assertRejected(fn () => $this->message($c, ['content' => '']));
        $this->assertRejected(fn () => $this->message($c, ['content' => null]));
        $this->assertRejected(fn () => $this->message($c, ['role' => null]));
        $this->assertRejected(fn () => $this->message($c, ['kind' => null]));
    }

    public function test_restrict_foreign_keys(): void
    {
        $user = $this->user();
        $c = $this->conversation($user);
        $this->message($c);

        $this->assertRejected(fn () => DB::table('ai_conversations')->where('id', $c)->delete());
        $this->assertRejected(fn () => DB::table('users')->where('id', $user->id)->delete());
        $this->assertSame(1, DB::table('ai_conversations')->count());
    }

    public function test_adoption_checks_and_uniqueness(): void
    {
        $user = $this->user();
        $m = $this->message($this->conversation($user), ['kind' => 'workout_plan', 'structured' => json_encode(['a' => 1])]);
        $program = $this->program($user);
        $plan = DB::table('nutrition_plans')->insertGetId($this->row([
            'trainee_id' => $user->id, 'source' => 'ai', 'title' => 'N', 'is_active' => true,
        ]));
        $base = ['ai_message_id' => $m, 'user_id' => $user->id, 'created_at' => now()];

        DB::table('ai_plan_adoptions')->insert($base + ['plan_type' => 'workout', 'workout_program_id' => $program]);
        DB::table('ai_plan_adoptions')->insert($base + ['plan_type' => 'nutrition', 'nutrition_plan_id' => $plan]);

        $this->assertRejected(fn () => DB::table('ai_plan_adoptions')->insert($base + ['plan_type' => 'workout', 'workout_program_id' => $this->program($user)]));

        $other = $this->message($this->conversation($user), ['kind' => 'workout_plan', 'structured' => json_encode(['a' => 1])]);
        $b = ['ai_message_id' => $other, 'user_id' => $user->id, 'created_at' => now()];
        $this->assertRejected(fn () => DB::table('ai_plan_adoptions')->insert($b + ['plan_type' => 'other', 'workout_program_id' => $program]));
        $this->assertRejected(fn () => DB::table('ai_plan_adoptions')->insert($b + ['plan_type' => 'workout']));
        $this->assertRejected(fn () => DB::table('ai_plan_adoptions')->insert($b + ['plan_type' => 'workout', 'workout_program_id' => $program, 'nutrition_plan_id' => $plan]));
        $this->assertRejected(fn () => DB::table('ai_plan_adoptions')->insert($b + ['plan_type' => 'workout', 'nutrition_plan_id' => $plan]));
        $this->assertRejected(fn () => DB::table('ai_plan_adoptions')->insert($b + ['plan_type' => null, 'workout_program_id' => $program]));
        $this->assertRejected(fn () => DB::table('workout_programs')->where('id', $program)->delete());
    }

    public function test_workout_program_origin_checks(): void
    {
        $user = $this->user();
        $coach = $this->user();

        $this->assertSame('manual', DB::table('workout_programs')->where('id', $this->program($user))->value('origin'));
        $this->program($user, ['origin' => 'ai']);

        $this->assertRejected(fn () => $this->program($user, ['origin' => 'robot']));
        $this->assertRejected(fn () => $this->program($user, ['origin' => null]));
        $this->assertRejected(fn () => $this->program($user, ['origin' => 'ai', 'owner_type' => 'coach', 'coach_id' => $coach->id, 'trainee_owner_id' => null]));
        $this->assertSame(2, DB::table('workout_programs')->count());
    }

    public function test_down_methods_refuse_to_drop_data(): void
    {
        $user = $this->user();
        $this->conversation($user);
        $this->program($user, ['origin' => 'ai']);

        foreach (['2026_11_13_100001_create_ai_tables', '2026_11_13_100002_add_origin_to_workout_programs'] as $file) {
            $migration = require base_path("database/migrations/{$file}.php");

            try {
                $migration->down();
                $this->fail('down() must refuse while rows exist.');
            } catch (RuntimeException) {
                $this->assertTrue(true);
            }
        }

        $this->assertTrue(Schema::hasTable('ai_conversations'));
        $this->assertTrue(Schema::hasColumn('workout_programs', 'origin'));
    }
}
