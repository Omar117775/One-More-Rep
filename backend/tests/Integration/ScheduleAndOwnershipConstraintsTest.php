<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL-only checks for the M3b constraints: program ownership, planned cardio items,
 * schedule entries and planned-cardio links.
 */
class ScheduleAndOwnershipConstraintsTest extends IntegrationTestCase
{
    private function user(string $email): User
    {
        return User::factory()->create(['email' => $email, 'email_verified_at' => now(), 'is_active' => true]);
    }

    private function row(array $attributes = []): array
    {
        return array_merge(['created_at' => now(), 'updated_at' => now()], $attributes);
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

    /** @return array{coach: User, trainee: User, program: int, day: int, assignment: int} */
    private function context(string $suffix): array
    {
        $coach = $this->user("m3b-coach-{$suffix}@example.com");
        $trainee = $this->user("m3b-trainee-{$suffix}@example.com");
        $program = DB::table('workout_programs')->insertGetId($this->row([
            'owner_type' => 'coach', 'coach_id' => $coach->id, 'name' => 'Program', 'is_active' => true,
        ]));
        $day = DB::table('workout_program_days')->insertGetId($this->row([
            'workout_program_id' => $program, 'day_number' => 1, 'name' => 'Day',
        ]));
        $assignment = DB::table('workout_assignments')->insertGetId($this->row([
            'workout_program_id' => $program, 'trainee_id' => $trainee->id, 'assigned_by' => $coach->id,
            'starts_on' => '2026-11-01', 'status' => 'active',
        ]));

        return compact('coach', 'trainee', 'program', 'day', 'assignment');
    }

    private function entry(array $context, array $attributes = []): int
    {
        return DB::table('schedule_entries')->insertGetId($this->row(array_merge([
            'trainee_id' => $context['trainee']->id,
            'workout_assignment_id' => $context['assignment'],
            'workout_program_day_id' => $context['day'],
            'scheduled_date' => '2026-11-09',
            'status' => 'scheduled',
        ], $attributes)));
    }

    public function test_program_owner_check(): void
    {
        $coach = $this->user('m3b-owner-coach@example.com');
        $trainee = $this->user('m3b-owner-trainee@example.com');
        $base = $this->row(['name' => 'Program', 'is_active' => true]);

        DB::table('workout_programs')->insert($base + ['owner_type' => 'coach', 'coach_id' => $coach->id]);
        DB::table('workout_programs')->insert($base + ['owner_type' => 'trainee', 'trainee_owner_id' => $trainee->id]);

        // Coach type without coach, trainee type without owner, both set, or an unknown type.
        $this->assertRejected(fn () => DB::table('workout_programs')->insert($base + ['owner_type' => 'coach']));
        $this->assertRejected(fn () => DB::table('workout_programs')->insert($base + ['owner_type' => 'trainee']));
        $this->assertRejected(fn () => DB::table('workout_programs')->insert($base + ['owner_type' => 'coach', 'coach_id' => $coach->id, 'trainee_owner_id' => $trainee->id]));
        $this->assertRejected(fn () => DB::table('workout_programs')->insert($base + ['owner_type' => 'trainee', 'coach_id' => $coach->id, 'trainee_owner_id' => $trainee->id]));
        $this->assertRejected(fn () => DB::table('workout_programs')->insert($base + ['owner_type' => 'admin', 'coach_id' => $coach->id]));
    }

    public function test_cardio_item_checks_and_unique_sort_order(): void
    {
        $context = $this->context('cardio');
        $item = fn (array $attrs) => DB::table('workout_day_cardio_items')->insert($this->row(array_merge([
            'workout_program_day_id' => $context['day'], 'sort_order' => 0, 'activity_type' => 'running', 'target_duration_seconds' => 600,
        ], $attrs)));

        $item([]);
        $item(['sort_order' => 1, 'target_duration_seconds' => null, 'target_distance_km' => 5]);

        $this->assertRejected(fn () => $item(['sort_order' => 0]));                                          // unique(day, sort_order)
        $this->assertRejected(fn () => $item(['sort_order' => 2, 'activity_type' => 'flying']));
        $this->assertRejected(fn () => $item(['sort_order' => 2, 'target_duration_seconds' => null]));        // no target
        $this->assertRejected(fn () => $item(['sort_order' => 2, 'target_duration_seconds' => 0]));
        $this->assertRejected(fn () => $item(['sort_order' => 2, 'target_duration_seconds' => 86401]));
        $this->assertRejected(fn () => $item(['sort_order' => 2, 'target_distance_km' => 0]));
        $this->assertRejected(fn () => $item(['sort_order' => 2, 'target_distance_km' => 1000.01]));
        $this->assertRejected(fn () => $item(['sort_order' => 51]));
    }

    public function test_schedule_status_and_rest_day_and_session_checks(): void
    {
        $context = $this->context('checks');
        $session = DB::table('workout_sessions')->insertGetId($this->row([
            'workout_assignment_id' => $context['assignment'], 'trainee_id' => $context['trainee']->id,
            'started_at' => now(), 'completed_at' => now(),
        ]));

        $this->assertRejected(fn () => $this->entry($context, ['status' => 'done', 'scheduled_date' => '2026-11-10']));
        // rest_day must have neither a day nor a session.
        $this->assertRejected(fn () => $this->entry($context, ['status' => 'rest_day', 'scheduled_date' => '2026-11-11']));
        $this->assertRejected(fn () => $this->entry($context, ['status' => 'rest_day', 'workout_program_day_id' => null, 'workout_session_id' => $session, 'scheduled_date' => '2026-11-11']));
        // A session implies completed.
        $this->assertRejected(fn () => $this->entry($context, ['workout_session_id' => $session, 'scheduled_date' => '2026-11-12']));

        $this->entry($context, ['status' => 'completed', 'workout_session_id' => $session, 'scheduled_date' => '2026-11-12']);
        $this->entry($context, ['status' => 'rest_day', 'workout_program_day_id' => null, 'scheduled_date' => '2026-11-13']);
        $this->assertTrue(true);
    }

    public function test_schedule_partial_unique_indexes(): void
    {
        $context = $this->context('unique');
        $session = DB::table('workout_sessions')->insertGetId($this->row([
            'workout_assignment_id' => $context['assignment'], 'trainee_id' => $context['trainee']->id,
            'started_at' => now(), 'completed_at' => now(),
        ]));

        $first = $this->entry($context);
        // Same trainee/assignment/day/date is a duplicate unless the earlier row is canceled.
        $this->assertRejected(fn () => $this->entry($context));
        DB::table('schedule_entries')->where('id', $first)->update(['status' => 'canceled']);
        $this->entry($context);
        $this->entry($context, ['status' => 'canceled']);
        $this->entry($context, ['status' => 'canceled']);

        // One rest day per trainee, assignment and date; another assignment may have its own.
        $this->entry($context, ['status' => 'rest_day', 'workout_program_day_id' => null, 'scheduled_date' => '2026-11-14']);
        $this->assertRejected(fn () => $this->entry($context, ['status' => 'rest_day', 'workout_program_day_id' => null, 'scheduled_date' => '2026-11-14']));
        $otherAssignment = DB::table('workout_assignments')->insertGetId($this->row([
            'workout_program_id' => $context['program'], 'trainee_id' => $context['trainee']->id, 'assigned_by' => $context['coach']->id,
            'starts_on' => '2026-11-01', 'status' => 'ended', 'ends_on' => '2026-11-02',
        ]));
        $this->entry($context, ['status' => 'rest_day', 'workout_program_day_id' => null, 'workout_assignment_id' => $otherAssignment, 'scheduled_date' => '2026-11-14']);

        // A session can complete only one entry.
        $this->entry($context, ['status' => 'completed', 'workout_session_id' => $session, 'scheduled_date' => '2026-11-15']);
        $this->assertRejected(fn () => $this->entry($context, ['status' => 'completed', 'workout_session_id' => $session, 'scheduled_date' => '2026-11-16']));
    }

    public function test_cardio_session_planned_link_is_unique_among_live_rows(): void
    {
        $context = $this->context('planned');
        $item = DB::table('workout_day_cardio_items')->insertGetId($this->row([
            'workout_program_day_id' => $context['day'], 'sort_order' => 0, 'activity_type' => 'running', 'target_duration_seconds' => 600,
        ]));
        $entry = $this->entry($context);
        $cardio = fn (array $attrs = []) => DB::table('cardio_sessions')->insertGetId($this->row(array_merge([
            'trainee_id' => $context['trainee']->id, 'activity_type' => 'running', 'duration_seconds' => 600, 'performed_at' => now(),
            'workout_day_cardio_item_id' => $item, 'schedule_entry_id' => $entry,
        ], $attrs)));

        $first = $cardio();
        $this->assertRejected(fn () => $cardio());

        // Unlinked sessions and soft-deleted rows do not count.
        $cardio(['workout_day_cardio_item_id' => null, 'schedule_entry_id' => null]);
        $cardio(['workout_day_cardio_item_id' => null, 'schedule_entry_id' => null]);
        DB::table('cardio_sessions')->where('id', $first)->update(['deleted_at' => now(), 'deleted_by' => $context['trainee']->id]);
        $cardio();
    }

    public function test_deleting_an_item_or_entry_keeps_the_cardio_history(): void
    {
        $context = $this->context('history');
        $item = DB::table('workout_day_cardio_items')->insertGetId($this->row([
            'workout_program_day_id' => $context['day'], 'sort_order' => 0, 'activity_type' => 'running', 'target_duration_seconds' => 600,
        ]));
        $entry = $this->entry($context);
        $cardio = DB::table('cardio_sessions')->insertGetId($this->row([
            'trainee_id' => $context['trainee']->id, 'activity_type' => 'running', 'duration_seconds' => 600, 'performed_at' => now(),
            'workout_day_cardio_item_id' => $item, 'schedule_entry_id' => $entry,
        ]));

        DB::table('schedule_entries')->where('id', $entry)->delete();
        DB::table('workout_day_cardio_items')->where('id', $item)->delete();

        $row = DB::table('cardio_sessions')->where('id', $cardio)->first();
        $this->assertNotNull($row);
        $this->assertNull($row->workout_day_cardio_item_id);
        $this->assertNull($row->schedule_entry_id);
    }

    public function test_timezone_default_exists_for_trainee_profiles(): void
    {
        $trainee = $this->user('m3b-tz@example.com');
        DB::table('trainee_profiles')->insert($this->row(['user_id' => $trainee->id]));

        $this->assertSame(
            config('app.default_user_timezone', 'Africa/Cairo'),
            DB::table('trainee_profiles')->where('user_id', $trainee->id)->value('timezone'),
        );
    }
}
