<?php

namespace Tests\Feature;

use App\Models\ScheduleEntry;
use App\Models\TraineeProfile;
use App\Models\User;
use App\Services\Training\ScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

class ScheduleMarkMissedTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private function traineeIn(string $timezone): User
    {
        $trainee = $this->createTrainee();
        TraineeProfile::query()->where('user_id', $trainee->id)->update(['timezone' => $timezone]);

        return $trainee;
    }

    private function entry(User $trainee, string $date, string $status = 'scheduled'): ScheduleEntry
    {
        return ScheduleEntry::create([
            'trainee_id' => $trainee->id,
            'workout_assignment_id' => null,
            'workout_program_day_id' => null,
            'scheduled_date' => $date,
            'status' => $status,
        ]);
    }

    public function test_day_boundary_uses_each_trainees_timezone(): void
    {
        // 2026-11-10 22:30 UTC = 2026-11-11 00:30 Cairo (+2) = 2026-11-11 12:30 Kiritimati (+14)
        // = 2026-11-10 14:30 Los Angeles (-8).
        $this->travelTo(CarbonImmutable::parse('2026-11-10 22:30:00', 'UTC'));

        $cairo = $this->entry($this->traineeIn('Africa/Cairo'), '2026-11-10');
        $kiritimati = $this->entry($this->traineeIn('Pacific/Kiritimati'), '2026-11-10');
        $losAngeles = $this->entry($this->traineeIn('America/Los_Angeles'), '2026-11-10');
        $kiritimatiToday = $this->entry($this->traineeIn('Pacific/Kiritimati'), '2026-11-11');

        $this->artisan('schedule:mark-missed')->assertSuccessful();

        $this->assertSame('missed', $cairo->fresh()->status->value);
        $this->assertSame('missed', $kiritimati->fresh()->status->value);
        $this->assertSame('scheduled', $losAngeles->fresh()->status->value);
        $this->assertSame('scheduled', $kiritimatiToday->fresh()->status->value);

        // Later, once midnight passes in Los Angeles (2026-11-11 08:00 UTC), it becomes missed too.
        $this->travelTo(CarbonImmutable::parse('2026-11-11 08:00:00', 'UTC'));
        $this->artisan('schedule:mark-missed')->assertSuccessful();
        $this->assertSame('missed', $losAngeles->fresh()->status->value);
        $this->assertSame('scheduled', $kiritimatiToday->fresh()->status->value);
    }

    public function test_marking_is_idempotent_and_never_touches_other_statuses(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-10 12:00:00', 'UTC'));
        $trainee = $this->traineeIn('Africa/Cairo');
        $other = $this->traineeIn('Africa/Cairo');

        $scheduled = $this->entry($trainee, '2026-11-01');
        $rest = $this->entry($trainee, '2026-11-02', 'rest_day');
        $canceled = $this->entry($trainee, '2026-11-03', 'canceled');
        $completed = $this->entry($other, '2026-11-04', 'completed');
        $future = $this->entry($other, '2026-11-12');

        $service = app(ScheduleService::class);
        $this->assertSame(1, $service->markMissed());
        $stamp = $scheduled->fresh()->status_changed_at;
        $this->assertSame(0, $service->markMissed());
        $this->assertSame(0, $service->markMissed());

        $this->assertSame('missed', $scheduled->fresh()->status->value);
        $this->assertEquals($stamp, $scheduled->fresh()->status_changed_at);
        $this->assertSame('rest_day', $rest->fresh()->status->value);
        $this->assertSame('canceled', $canceled->fresh()->status->value);
        $this->assertSame('completed', $completed->fresh()->status->value);
        $this->assertSame('scheduled', $future->fresh()->status->value);
    }

    public function test_missing_profile_or_invalid_timezone_falls_back_to_the_default(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-10 22:30:00', 'UTC')); // 00:30 on the 11th in Cairo
        $noProfile = User::factory()->create();
        $badZone = $this->createTrainee();
        DB::table('trainee_profiles')->where('user_id', $badZone->id)->update(['timezone' => 'Not/AZone']);

        $a = $this->entry($noProfile, '2026-11-10');
        $b = $this->entry($badZone, '2026-11-10');

        $this->assertSame(2, app(ScheduleService::class)->markMissed());
        $this->assertSame('missed', $a->fresh()->status->value);
        $this->assertSame('missed', $b->fresh()->status->value);
    }

    public function test_processes_more_entries_than_one_chunk(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-10 12:00:00', 'UTC'));
        $trainee = $this->traineeIn('Africa/Cairo');
        $rows = [];
        for ($i = 0; $i < 620; $i++) {
            $rows[] = [
                'trainee_id' => $trainee->id,
                'scheduled_date' => CarbonImmutable::parse('2024-01-01')->addDays($i)->toDateString(),
                'status' => 'scheduled',
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('schedule_entries')->insert($rows);

        $this->assertSame(620, app(ScheduleService::class)->markMissed());
        $this->assertSame(0, ScheduleEntry::query()->where('status', 'scheduled')->count());
    }

    public function test_command_is_scheduled_hourly(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains($event->command, 'schedule:mark-missed'));

        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);
    }
}
