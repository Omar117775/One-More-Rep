<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\PopulatesUserData;

/**
 * Account deletion against real PostgreSQL constraints: RESTRICT foreign keys, the append-only revisions trigger,
 * soft-delete tables and CHECKs. A fully populated trainee is deleted through the real endpoint.
 */
class AccountDeletionFlowTest extends FlowTestCase
{
    use CreatesFoods;
    use PopulatesUserData;

    private function deleteOwnAccount(User $user)
    {
        return $this->as($user)->postJson('/api/v1/auth/account/delete', ['password' => 'Password123', 'confirm' => true]);
    }

    public function test_fully_populated_trainee_is_deleted_in_fk_safe_order(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $data = $this->populateTrainee($trainee, $coach);
        $this->submitAndApprove($admin, $trainee, $this->pgPlan($admin->id))->assertOk();

        $financial = fn () => [
            DB::table('payments')->where('user_id', $trainee->id)->count(),
            DB::table('subscriptions')->where('user_id', $trainee->id)->count(),
            DB::table('receipts')->where('user_id', $trainee->id)->count(),
            DB::table('receipt_lines')->count(),
        ];
        $before = $financial();
        $this->assertGreaterThan(0, $before[0]);

        $this->deleteOwnAccount($trainee)->assertOk()->assertJson(['code' => 'account_deleted']);

        $this->assertPersonalDataErased($trainee, $data);
        $this->assertSame($before, $financial());
        $this->assertSame(1, DB::table('workout_set_revisions')->where('trainee_id', $trainee->id)->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'account.deleted')->where('entity_id', $trainee->id)->count());
        $this->assertNotNull(DB::table('users')->where('id', $trainee->id)->value('account_deleted_at'));
        $this->assertSame(1, DB::table('workout_programs')->where('id', $data['programA']->id)->count());
    }

    public function test_pinned_trainee_owned_program_becomes_a_stub_and_deleted_email_stays_unique(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $data = $this->populateTrainee($trainee, $coach);

        // An assigned trainee-owned program whose session is pinned by the immutable revisions journal.
        $owned = $this->makeProgram($coach, $data['exercise'], ['owner_type' => 'trainee', 'coach_id' => null, 'trainee_owner_id' => $trainee->id, 'name' => 'Pinned own']);
        $assignment = $this->makeAssignment($coach, $trainee, $owned);
        $session = $this->makeSession($trainee, $assignment);
        DB::table('workout_set_revisions')->insert([
            'original_set_id' => $session->sets->first()->id, 'workout_session_id' => $session->id, 'trainee_id' => $trainee->id,
            'exercise_id' => $data['exercise']->id, 'edit_batch_id' => (string) Str::uuid(), 'change_type' => 'added', 'before' => null,
            'after' => json_encode(['reps' => 5]), 'reason' => null, 'changed_by' => $trainee->id, 'changed_at' => now(),
        ]);

        $this->deleteOwnAccount($trainee)->assertOk();

        $stub = DB::table('workout_programs')->where('id', $owned->id)->first();
        $this->assertSame('Deleted program', $stub->name);
        $this->assertNull($stub->description);
        $this->assertFalse((bool) $stub->is_active);
        $this->assertSame(0, DB::table('workout_program_days')->where('workout_program_id', $owned->id)->count());
        $this->assertSame(0, DB::table('workout_sets')->where('workout_session_id', $session->id)->count());
        $this->assertSame(2, DB::table('workout_set_revisions')->where('trainee_id', $trainee->id)->count());
    }

    public function test_coach_with_authored_content_is_deleted_and_content_is_retained(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $data = $this->populateTrainee($trainee, $coach);
        $coachExercise = $this->makeExercise(['name' => 'Coach private '.Str::random(5), 'is_public' => false], $coach);

        $this->deleteOwnAccount($coach)->assertOk();

        $this->assertSame(1, DB::table('workout_programs')->where('id', $data['programA']->id)->where('coach_id', $coach->id)->count());
        $this->assertSame(1, DB::table('nutrition_plans')->where('id', $data['coachPlan'])->where('coach_id', $coach->id)->count());
        $this->assertSame(1, DB::table('coach_trainee_relationships')->where('id', $data['relationship']->id)->count());
        $this->assertSame('Deleted coach', DB::table('coach_profiles')->where('user_id', $coach->id)->value('display_name'));
        $this->assertSame(0, DB::table('exercises')->where('id', $coachExercise->id)->count());
    }

    public function test_deleted_user_row_still_cannot_be_hard_deleted_and_old_email_is_free(): void
    {
        $trainee = $this->createTrainee(['email' => 'pg-reuse@example.com']);
        $this->deleteOwnAccount($trainee)->assertOk();

        $this->assertSame(0, DB::table('users')->whereRaw('LOWER(email) = ?', ['pg-reuse@example.com'])->count());
        $this->assertSame(1, DB::table('users')->where('id', $trainee->id)->count());
    }
}
