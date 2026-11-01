<?php

namespace Tests\Integration;

use App\Enums\Enums\ExerciseRequestStatus;
use App\Models\AuditLog;
use App\Models\Exercise;
use App\Models\ExerciseRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Training\ExerciseRequestService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ExerciseRequestApprovalTest extends IntegrationTestCase
{
    private function userWithRole(string $role, string $email): User
    {
        $user = User::factory()->create(['email' => $email, 'email_verified_at' => now(), 'is_active' => true]);
        $user->roles()->syncWithoutDetaching([Role::firstOrCreate(['name' => $role])->id]);

        return $user;
    }

    private function pendingRequest(User $coach): ExerciseRequest
    {
        return app(ExerciseRequestService::class)->submit($coach, [
            'name' => 'Landmine Press',
            'muscle_group' => 'shoulders',
            'equipment' => 'barbell',
        ]);
    }

    public function test_approval_locks_the_row_and_creates_exactly_one_exercise(): void
    {
        $coach = $this->userWithRole('coach', 'c1@example.test');
        $admin = $this->userWithRole('super_admin', 'a1@example.test');
        $request = $this->pendingRequest($coach);
        $service = app(ExerciseRequestService::class);

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });

        $service->approve($admin, $request);

        $this->assertTrue(
            collect($queries)->contains(fn ($sql) => str_contains($sql, 'from "exercise_requests"') && str_contains($sql, 'for update')),
            'approve() must lock the request row with FOR UPDATE'
        );

        // A second approval from a stale instance must fail without creating anything.
        try {
            $service->approve($admin, $request);
            $this->fail('Second approval should have been rejected.');
        } catch (ConflictHttpException) {
            // expected
        }

        $this->assertSame(1, Exercise::where('name', 'Landmine Press')->count());
        $this->assertSame(1, AuditLog::where('action', 'exercise_request.approved')->count());
        $this->assertSame(ExerciseRequestStatus::APPROVED, $request->fresh()->status);
    }

    public function test_failed_approval_rolls_back_the_exercise_and_leaves_request_pending(): void
    {
        $coach = $this->userWithRole('coach', 'c2@example.test');
        $admin = $this->userWithRole('super_admin', 'a2@example.test');
        $request = $this->pendingRequest($coach);

        // Force the audit insert (last step of the transaction) to fail.
        DB::statement('ALTER TABLE audit_logs ADD CONSTRAINT tmp_block_request_approval CHECK (action <> \'exercise_request.approved\') NOT VALID');

        try {
            app(ExerciseRequestService::class)->approve($admin, $request);
            $this->fail('Expected the audit insert to fail.');
        } catch (\Throwable) {
            // expected
        }

        $this->assertSame(0, Exercise::where('name', 'Landmine Press')->count());
        $fresh = $request->fresh();
        $this->assertSame(ExerciseRequestStatus::PENDING, $fresh->status);
        $this->assertNull($fresh->approved_exercise_id);
        $this->assertNull($fresh->reviewed_by);
    }

    public function test_approved_exercise_cannot_be_deleted_while_request_references_it(): void
    {
        $coach = $this->userWithRole('coach', 'c3@example.test');
        $admin = $this->userWithRole('super_admin', 'a3@example.test');
        $approved = app(ExerciseRequestService::class)->approve($admin, $this->pendingRequest($coach));

        $this->expectException(QueryException::class);
        Exercise::query()->whereKey($approved->approved_exercise_id)->delete();
    }
}
