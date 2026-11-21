<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** FK RESTRICT on users: accounts with history cannot be hard-deleted; clean accounts can. */
class UserDeletionRestrictFlowTest extends FlowTestCase
{
    protected bool $autoSubscribe = true;

    private function assertRestricted(int $userId): void
    {
        try {
            DB::transaction(fn () => DB::table('users')->where('id', $userId)->delete());
            $this->fail('Deleting a user with history must be refused.');
        } catch (QueryException $e) {
            $this->assertSame('23001', (string) $e->getCode(), $e->getMessage());
        }

        $this->assertNotNull(DB::table('users')->where('id', $userId)->first(), 'The user row must survive.');
    }

    public function test_user_with_payment_history_cannot_be_deleted(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $this->submitPayment($trainee, $this->pgPlan($admin->id))->assertCreated();

        $this->assertRestricted($trainee->id);
    }

    public function test_user_with_subscription_history_cannot_be_deleted(): void
    {
        $trainee = $this->createTrainee();

        $this->assertSame(1, DB::table('subscriptions')->where('user_id', $trainee->id)->count());
        $this->assertRestricted($trainee->id);
    }

    public function test_user_with_training_history_cannot_be_deleted(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $assignment = $this->makeAssignment($coach, $trainee, $this->makeProgram($coach));
        $this->makeSession($trainee, $assignment);

        $this->assertRestricted($trainee->id);
        $this->assertRestricted($coach->id);
    }

    public function test_admin_who_created_a_plan_cannot_be_deleted(): void
    {
        $admin = $this->createSuperAdmin();
        $this->pgPlan($admin->id);

        $this->assertRestricted($admin->id);
    }

    public function test_account_without_history_is_deleted_and_roles_and_profiles_cascade(): void
    {
        $this->autoSubscribe = false;
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();

        $this->assertSame(1, DB::table('user_roles')->where('user_id', $trainee->id)->count());
        $this->assertSame(1, DB::table('trainee_profiles')->where('user_id', $trainee->id)->count());

        DB::table('users')->where('id', $trainee->id)->delete();

        $this->assertNull(User::query()->find($trainee->id));
        $this->assertSame(0, DB::table('user_roles')->where('user_id', $trainee->id)->count());
        $this->assertSame(0, DB::table('trainee_profiles')->where('user_id', $trainee->id)->count());

        DB::table('users')->where('id', $coach->id)->delete();
        $this->assertSame(0, DB::table('coach_profiles')->where('user_id', $coach->id)->count());
    }
}
