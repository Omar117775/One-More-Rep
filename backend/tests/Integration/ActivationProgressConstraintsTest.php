<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PostgreSQL-only checks for migrations 2026_11_14_100001..100007 and the deferred M8: every new CHECK, unique
 * index and trigger, including the NULL cases (a CHECK that merely compares a NULL column passes silently).
 */
class ActivationProgressConstraintsTest extends FlowTestCase
{
    private function ins(string $table, array $values): int
    {
        return DB::table($table)->insertGetId(array_merge(['created_at' => now(), 'updated_at' => now()], $values));
    }

    private function assertRejected(callable $callback, string $message = ''): void
    {
        try {
            DB::transaction(fn () => $callback());
            $this->fail('Expected a database constraint violation. '.$message);
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    private function assertAccepted(callable $callback): void
    {
        DB::transaction(fn () => $callback());
        $this->assertTrue(true);
    }

    private function unactivatedTrainee(): User
    {
        return $this->createTrainee(['activated_at' => null, 'activation_source' => null]);
    }

    private function admin(): User
    {
        return $this->createSuperAdmin();
    }

    // ---------------------------------------------------------------- M1 users

    public function test_users_activation_pair_and_source_checks(): void
    {
        $user = $this->createTrainee();
        $set = fn (array $v) => fn () => DB::table('users')->where('id', $user->id)->update($v);

        $this->assertAccepted($set(['activated_at' => now(), 'activation_source' => 'code']));
        $this->assertAccepted($set(['activated_at' => null, 'activation_source' => null]));
        $this->assertRejected($set(['activated_at' => now(), 'activation_source' => null]), 'timestamp without source');
        $this->assertRejected($set(['activated_at' => null, 'activation_source' => 'code']), 'source without timestamp');
        $this->assertRejected($set(['activated_at' => now(), 'activation_source' => 'magic']), 'unknown source');
        foreach (['grandfathered', 'code', 'admin_grant'] as $source) {
            $this->assertAccepted($set(['activated_at' => now(), 'activation_source' => $source]));
        }
    }

    // ----------------------------------------------------- M2 activation_requests

    private function request(User $user, array $o = []): int
    {
        return $this->ins('activation_requests', array_merge(['user_id' => $user->id, 'reference' => 'AR-'.strtoupper(Str::random(6)), 'status' => 'pending'], $o));
    }

    private function liveCode(User $admin, User $user): int
    {
        return $this->ins('activation_codes', [
            'source' => 'admin_issue', 'note' => 'n', 'user_id' => $user->id, 'issued_by' => $admin->id,
            'code_hash' => hash('sha256', Str::random(20)), 'prefix' => 'ABCD', 'expires_at' => now()->addDay(),
        ]);
    }

    public function test_activation_request_checks(): void
    {
        $admin = $this->admin();
        $user = $this->unactivatedTrainee();
        $code = $this->liveCode($admin, $user);

        $this->assertAccepted(fn () => $this->request($user));
        // One pending request per user ...
        $this->assertRejected(fn () => $this->request($user), 'second pending');
        // ... but history rows are fine.
        $this->assertAccepted(fn () => $this->request($user, ['status' => 'canceled', 'handled_at' => now(), 'handled_by' => $admin->id, 'resolution_note' => 'dup']));
        $this->assertAccepted(fn () => $this->request($user, ['status' => 'fulfilled', 'handled_at' => now(), 'handled_by' => $admin->id, 'fulfilled_code_id' => $code]));

        $other = $this->unactivatedTrainee();
        $this->assertRejected(fn () => $this->request($other, ['status' => 'weird']));
        $this->assertRejected(fn () => $this->request($other, ['status' => null]), 'NULL status');
        $this->assertRejected(fn () => $this->request($other, ['reference' => 'AR-abc']), 'bad reference');
        $this->assertRejected(fn () => $this->request($other, ['reference' => 'XX-ABC123']), 'bad reference prefix');
        $this->assertRejected(fn () => $this->request($other, ['handled_at' => now()]), 'pending with handled_at');
        $this->assertRejected(fn () => $this->request($other, ['status' => 'canceled', 'handled_by' => $admin->id, 'resolution_note' => 'x']), 'resolved without handled_at');
        $this->assertRejected(fn () => $this->request($other, ['status' => 'fulfilled', 'handled_at' => now()]), 'fulfilled without code');
        $this->assertRejected(fn () => $this->request($other, ['fulfilled_code_id' => $code]), 'pending with a code');
        $this->assertRejected(fn () => $this->request($other, ['status' => 'canceled', 'handled_at' => now(), 'handled_by' => $admin->id]), 'canceled without a note');
        $this->assertRejected(fn () => $this->request($other, ['status' => 'canceled', 'handled_at' => now(), 'resolution_note' => 'x']), 'canceled without handler');
        $this->assertRejected(fn () => $this->request($other, ['note' => str_repeat('x', 501)]), 'long note');

        $ref = 'AR-ABCDEF';
        $this->assertAccepted(fn () => $this->request($other, ['reference' => $ref]));
        $third = $this->unactivatedTrainee();
        $this->assertRejected(fn () => $this->request($third, ['reference' => $ref]), 'duplicate reference');
    }

    // ------------------------------------------------------------ M3 activation_codes

    public function test_activation_code_shape_and_redeemed_target_checks(): void
    {
        $admin = $this->admin();
        $user = $this->unactivatedTrainee();
        $plan = $this->pgPlan($admin->id);
        $base = fn (array $o = []) => array_merge([
            'user_id' => $user->id, 'issued_by' => $admin->id, 'code_hash' => hash('sha256', Str::random(30)), 'prefix' => 'ABCD', 'expires_at' => now()->addDay(),
        ], $o);

        $this->assertAccepted(fn () => $this->ins('activation_codes', $base(['source' => 'admin_issue', 'note' => 'ok'])));
        $this->assertRejected(fn () => $this->ins('activation_codes', $base(['source' => 'admin_issue', 'note' => null])), 'admin_issue needs a note');
        $this->assertRejected(fn () => $this->ins('activation_codes', $base(['source' => 'admin_issue', 'note' => 'ok', 'plan_id' => $plan->id])), 'admin_issue has no plan');
        $this->assertRejected(fn () => $this->ins('activation_codes', $base(['source' => 'payment'])), 'payment needs payment and plan');
        $this->assertRejected(fn () => $this->ins('activation_codes', $base(['source' => 'payment', 'plan_id' => $plan->id])), 'payment needs a payment');
        $this->assertRejected(fn () => $this->ins('activation_codes', $base(['source' => 'other', 'note' => 'ok'])), 'unknown source');
        $this->assertRejected(fn () => $this->ins('activation_codes', $base(['source' => null, 'note' => 'ok'])), 'NULL source');
        $this->assertRejected(fn () => $this->ins('activation_codes', $base(['source' => 'admin_issue', 'note' => str_repeat('x', 501)])), 'long note');

        // redeemed_at on an admin code needs NO header target (targets live on the items) ...
        $this->assertAccepted(fn () => $this->ins('activation_codes', $base(['source' => 'admin_issue', 'note' => 'ok', 'redeemed_at' => now()])));

        // ... and a header target on an admin code is refused.
        $payer = $this->createTrainee();
        $subscription = $this->giveSubscription($payer, 'active', null, 30);
        $this->assertRejected(fn () => $this->ins('activation_codes', $base(['source' => 'admin_issue', 'note' => 'ok', 'redeemed_at' => now(), 'redeemed_subscription_id' => $subscription->id])), 'admin code with a header target');

        // The payment branch is unchanged: redeemed_at iff a target (checked through a real approved payment).
        $trainee = $this->createTrainee();
        $paid = $this->pgPlan($admin->id, ['price_minor' => 1000]);
        $this->submitAndApprove($admin, $trainee, $paid)->assertOk();
        $codeId = (int) DB::table('activation_codes')->where('source', 'payment')->value('id');
        $this->assertGreaterThan(0, $codeId);
        $this->assertRejected(fn () => DB::table('activation_codes')->where('id', $codeId)->update(['redeemed_at' => now()]), 'payment code redeemed without a target');
    }

    public function test_one_live_code_per_request(): void
    {
        $admin = $this->admin();
        $user = $this->unactivatedTrainee();
        $request = $this->request($user);
        $code = fn (array $o = []) => $this->ins('activation_codes', array_merge([
            'source' => 'admin_issue', 'note' => 'n', 'user_id' => $user->id, 'issued_by' => $admin->id, 'activation_request_id' => $request,
            'code_hash' => hash('sha256', Str::random(30)), 'prefix' => 'ABCD', 'expires_at' => now()->addDay(),
        ], $o));

        $this->assertAccepted($code);
        $this->assertRejected($code, 'second live code for the same request');
        $this->assertAccepted(fn () => $code(['revoked_at' => now(), 'revoked_by' => $admin->id, 'revoke_reason' => 'x']));
    }

    // -------------------------------------------------------- M4 activation_code_items

    public function test_activation_code_item_checks(): void
    {
        $admin = $this->admin();
        $coach = $this->createCoach();
        $user = $this->unactivatedTrainee();
        $relationship = $this->linkCoach($coach, $user, 'active', 'primary', []);
        $plan = $this->pgPlan($admin->id);
        $svc = $this->servicePlan($admin->id);
        $code = $this->liveCode($admin, $user);
        $item = fn (array $o = []) => $this->ins('activation_code_items', array_merge([
            'activation_code_id' => $code, 'kind' => 'platform', 'plan_id' => $plan->id, 'plan_name' => 'P', 'duration_unit' => 'months',
            'duration_value' => 1, 'price_minor' => 100, 'currency' => 'EGP',
        ], $o));
        $service = fn (array $o = []) => $item(array_merge(['kind' => 'service', 'plan_id' => $svc->id, 'relationship_id' => $relationship->id, 'service' => 'workout'], $o));

        $this->assertAccepted($item);
        $this->assertRejected($item, 'second platform item');
        $this->assertAccepted($service);
        $this->assertRejected($service, 'same (code, relationship, service)');
        $this->assertAccepted(fn () => $service(['service' => 'nutrition']));

        $other = $this->liveCode($admin, $user);
        $this->assertRejected(fn () => $item(['activation_code_id' => $other, 'kind' => 'other']), 'unknown kind');
        $this->assertRejected(fn () => $item(['activation_code_id' => $other, 'relationship_id' => $relationship->id]), 'platform with a relationship');
        $this->assertRejected(fn () => $item(['activation_code_id' => $other, 'service' => 'workout']), 'platform with a service');
        $this->assertRejected(fn () => $service(['activation_code_id' => $other, 'relationship_id' => null]), 'service without relationship (NULL)');
        $this->assertRejected(fn () => $service(['activation_code_id' => $other, 'service' => null]), 'service without service (NULL)');
        $this->assertRejected(fn () => $service(['activation_code_id' => $other, 'service' => 'yoga']), 'unknown service');
        $this->assertRejected(fn () => $item(['activation_code_id' => $other, 'duration_value' => 0]), 'zero duration');
        $this->assertRejected(fn () => $item(['activation_code_id' => $other, 'duration_unit' => 'weeks']), 'bad unit');
        $this->assertRejected(fn () => $item(['activation_code_id' => $other, 'price_minor' => -1]), 'negative price');
        $this->assertRejected(fn () => $item(['activation_code_id' => $other, 'currency' => 'egp']), 'currency format');
        $this->assertRejected(fn () => $item(['activation_code_id' => $other, 'redeemed_at' => now()]), 'redeemed without a target');

        $payer = $this->createTrainee();
        $subscription = $this->giveSubscription($payer, 'active', null, 30);
        $this->assertAccepted(fn () => $item(['activation_code_id' => $other, 'redeemed_at' => now(), 'redeemed_subscription_id' => $subscription->id]));
        $this->assertRejected(fn () => $item(['activation_code_id' => $this->liveCode($admin, $user), 'redeemed_at' => now(), 'redeemed_subscription_id' => $subscription->id]), 'a subscription is the target of one item only');
        $this->assertRejected(fn () => $item(['activation_code_id' => $this->liveCode($admin, $user), 'redeemed_subscription_id' => $subscription->id]), 'target without redeemed_at');
    }

    // -------------------------------------------------------- M5 coach_plan_prices

    public function test_coach_plan_price_checks(): void
    {
        $admin = $this->admin();
        $coach = $this->createCoach();
        $other = $this->createCoach();
        $plan = $this->servicePlan($admin->id);
        $row = fn (array $o = []) => $this->ins('coach_plan_prices', array_merge([
            'plan_id' => $plan->id, 'coach_id' => $coach->id, 'price_minor' => 100, 'is_available' => true, 'created_by' => $admin->id,
        ], $o));

        $this->assertAccepted($row);
        $this->assertRejected($row, 'two active rows for the same (plan, coach)');
        $this->assertAccepted(fn () => $row(['coach_id' => $other->id]));
        $this->assertAccepted(fn () => $row(['price_minor' => 0, 'deactivated_at' => now(), 'deactivated_by' => $admin->id]));
        $this->assertAccepted(fn () => $row(['price_minor' => 5, 'deactivated_at' => now(), 'deactivated_by' => $admin->id]));
        $this->assertRejected(fn () => $row(['coach_id' => $this->createCoach()->id, 'price_minor' => -1]), 'negative price');
        $this->assertRejected(fn () => $row(['coach_id' => $this->createCoach()->id, 'price_minor' => null]), 'NULL price');
        $this->assertRejected(fn () => $row(['coach_id' => $this->createCoach()->id, 'is_available' => null]), 'NULL availability');
        $this->assertRejected(fn () => $row(['coach_id' => $this->createCoach()->id, 'deactivated_at' => now()]), 'deactivated_at without deactivated_by');
        $this->assertRejected(fn () => $row(['coach_id' => $this->createCoach()->id, 'deactivated_by' => $admin->id]), 'deactivated_by without deactivated_at');
        $this->assertRejected(fn () => $row(['coach_id' => $this->createCoach()->id, 'reason' => str_repeat('x', 501)]), 'long reason');
    }

    // ------------------------------------------------- M6 workout_sets / sessions

    private function loggedSession(): array
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $exercise = $this->makeExercise();
        $program = $this->makeProgram($coach, $exercise);
        $assignment = $this->makeAssignment($coach, $trainee, $program);
        $session = $this->makeSession($trainee, $assignment, [], [['exercise_id' => $exercise->id, 'set_number' => 1, 'weight_kg' => 40, 'reps' => 8]]);

        return [$trainee, $session, $exercise];
    }

    public function test_snapshot_checks_on_sets_and_sessions(): void
    {
        [, $session] = $this->loggedSession();
        $set = $session->sets->first();
        $update = fn (array $v) => fn () => DB::table('workout_sets')->where('id', $set->id)->update($v);

        // The model hook filled the snapshots.
        $this->assertNotNull($set->trainee_id);
        $this->assertNotNull($set->exercise_name_snapshot);
        $this->assertNotNull($session->fresh()->program_name_snapshot);

        $this->assertAccepted($update(['notes' => str_repeat('n', 500), 'revision_count' => 3]));
        $this->assertRejected($update(['notes' => str_repeat('n', 501)]), 'long notes');
        $this->assertRejected($update(['revision_count' => null]), 'NULL revision_count');
        $this->assertRejected($update(['exercise_name_snapshot' => '   ']), 'blank name snapshot');
        // Until M8 a NULL snapshot is still allowed (old rows / not yet backfilled).
        $this->assertAccepted($update(['exercise_name_snapshot' => null, 'trainee_id' => null, 'performed_at' => null]));
        $this->assertRejected(fn () => DB::table('workout_sessions')->where('id', $session->id)->update(['program_name_snapshot' => '']), 'blank program snapshot');
        $this->assertAccepted(fn () => DB::table('workout_sessions')->where('id', $session->id)->update(['program_name_snapshot' => null]));
    }

    public function test_deferred_m8_enforces_the_snapshots_not_null_and_can_be_reverted(): void
    {
        [, $session, $exercise] = $this->loggedSession();
        $migration = require database_path('deferred_migrations/2026_11_14_100008_enforce_performance_snapshots_not_null.php');
        $insertSet = fn (array $o) => fn () => DB::table('workout_sets')->insert(array_merge([
            'workout_session_id' => $session->id, 'exercise_id' => $exercise->id, 'set_number' => 9, 'metric_type' => 'weight_reps', 'weight_kg' => 10, 'reps' => 5,
            'is_completed' => true, 'trainee_id' => $session->trainee_id, 'exercise_name_snapshot' => 'X', 'performed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ], $o));

        $migration->up();

        try {
            $this->assertRejected($insertSet(['trainee_id' => null]), 'NULL trainee after M8');
            $this->assertRejected($insertSet(['exercise_name_snapshot' => null]), 'NULL name after M8');
            $this->assertRejected($insertSet(['performed_at' => null]), 'NULL performed_at after M8');
            $this->assertRejected(fn () => DB::table('workout_sessions')->where('id', $session->id)->update(['program_name_snapshot' => null]), 'NULL program snapshot after M8');
            $this->assertAccepted($insertSet([]));
            // Idempotent: running it again does not fail.
            $migration->up();
        } finally {
            $migration->down();
        }

        $this->assertAccepted($insertSet(['set_number' => 10, 'trainee_id' => null]));
    }

    // ------------------------------------------------- M7 workout_set_revisions

    public function test_revision_checks_and_immutability_trigger(): void
    {
        [$trainee, $session, $exercise] = $this->loggedSession();
        $insert = fn (array $o = []) => DB::table('workout_set_revisions')->insertGetId(array_merge([
            'original_set_id' => 1, 'workout_session_id' => $session->id, 'trainee_id' => $trainee->id, 'exercise_id' => $exercise->id,
            'edit_batch_id' => (string) Str::uuid(), 'change_type' => 'updated', 'before' => '{"reps":8}', 'after' => '{"reps":9}', 'changed_by' => $trainee->id, 'changed_at' => now(),
        ], $o));

        $this->assertAccepted($insert);
        $this->assertAccepted(fn () => $insert(['change_type' => 'added', 'before' => null]));
        $this->assertAccepted(fn () => $insert(['change_type' => 'removed', 'after' => null]));
        $this->assertRejected(fn () => $insert(['change_type' => 'renamed']), 'unknown type');
        $this->assertRejected(fn () => $insert(['change_type' => 'added']), 'added with a before');
        $this->assertRejected(fn () => $insert(['change_type' => 'added', 'before' => null, 'after' => null]), 'added without an after');
        $this->assertRejected(fn () => $insert(['change_type' => 'updated', 'before' => null]), 'updated without a before');
        $this->assertRejected(fn () => $insert(['change_type' => 'updated', 'after' => null]), 'updated without an after');
        $this->assertRejected(fn () => $insert(['change_type' => 'removed']), 'removed with an after');
        $this->assertRejected(fn () => $insert(['change_type' => 'removed', 'before' => null, 'after' => null]), 'removed without a before');
        $this->assertRejected(fn () => $insert(['reason' => str_repeat('x', 501)]), 'long reason');

        $id = (int) DB::table('workout_set_revisions')->value('id');
        $this->assertRejected(fn () => DB::table('workout_set_revisions')->where('id', $id)->update(['reason' => 'tamper']), 'UPDATE must be blocked by the trigger');
        $this->assertRejected(fn () => DB::table('workout_set_revisions')->where('id', $id)->delete(), 'DELETE must be blocked by the trigger');
    }

    // ------------------------------------------------------ flows on PostgreSQL

    public function test_admin_code_redemption_and_set_edit_flow_on_postgres(): void
    {
        $admin = $this->admin();
        $coach = $this->createCoach();
        $trainee = $this->unactivatedTrainee();
        $relationship = $this->linkCoach($coach, $trainee, 'active', 'primary', []);
        $platform = $this->pgPlan($admin->id, ['name' => 'PG month']);
        $service = $this->servicePlan($admin->id);

        $plain = $this->as($admin)->postJson('/api/v1/admin/activation-codes', [
            'user_id' => $trainee->id, 'expires_in_days' => 7, 'note' => 'pg flow',
            'items' => [['type' => 'platform', 'plan_id' => $platform->id], ['type' => 'service', 'plan_id' => $service->id, 'relationship_id' => $relationship->id]],
        ])->assertCreated()->json('data.code');

        $this->as($trainee)->postJson('/api/v1/activation-codes/redeem', ['code' => $plain])->assertCreated()->assertJsonPath('activation.status', 'active');
        $this->postJson('/api/v1/activation-codes/redeem', ['code' => $plain])->assertStatus(422);
        $this->assertSame(2, DB::table('activation_code_items')->whereNotNull('redeemed_at')->count());
        $this->assertSame('code', DB::table('users')->where('id', $trainee->id)->value('activation_source'));

        // Sets: log, edit in place, progress with LAG on PostgreSQL.
        $exercise = $this->makeExercise();
        $program = $this->makeProgram($coach, $exercise);
        $assignment = $this->makeAssignment($coach, $trainee, $program);
        $log = fn (int $reps, string $when) => $this->as($trainee->fresh())->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $assignment->id, 'started_at' => now()->modify($when)->toIso8601String(), 'completed_at' => now()->modify($when)->addHour()->toIso8601String(),
            'sets' => [['exercise_id' => $exercise->id, 'set_number' => 1, 'weight_kg' => 40, 'reps' => $reps]],
        ])->assertCreated()->json('data.id');

        $first = $log(8, '-3 days');
        $second = $log(9, '-1 day');
        $progress = $this->getJson("/api/v1/trainee/performance/exercises/{$exercise->id}/progress")->assertOk()->json('data.sessions');
        $this->assertCount(2, $progress);
        $this->assertSame(1, $progress[1]['configurations'][0]['reps_delta']);

        $this->patchJson("/api/v1/trainee/sessions/{$second}", ['reason' => 'typo', 'sets' => [['exercise_id' => $exercise->id, 'set_number' => 1, 'weight_kg' => 40, 'reps' => 10]]])->assertOk();
        $this->assertSame(1, DB::table('workout_set_revisions')->where('workout_session_id', $second)->where('change_type', 'updated')->count());
        $this->assertSame(2, $this->getJson("/api/v1/trainee/performance/exercises/{$exercise->id}/progress")->json('data.sessions.1.configurations.0.reps_delta'));
        $this->assertSame(2, $this->getJson('/api/v1/trainee/performance/summary?period=week')->json('data.sessions'));
        $page = $this->getJson("/api/v1/trainee/performance/exercises/{$exercise->id}/history?per_page=1")->assertOk()->json();
        $this->assertCount(1, $page['data']);
        $this->assertNotNull($page['meta']['next_cursor']);
        $this->assertNotSame($first, $second);
    }
}
