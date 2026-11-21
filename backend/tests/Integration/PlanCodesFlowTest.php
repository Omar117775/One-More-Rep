<?php

namespace Tests\Integration;

use App\Models\ActivationCode;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Plan-based activation codes on PostgreSQL (migrations 2026_11_15_100001..100004): the real flow plus every new
 * CHECK, FK and unique index, including the NULL cases (a CHECK that merely compares a NULL column passes silently).
 */
class PlanCodesFlowTest extends FlowTestCase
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

    /** @return array{0: User, 1: SubscriptionPlan} */
    private function adminAndPlan(array $overrides = []): array
    {
        $admin = $this->createSuperAdmin();
        $plan = $this->pgPlan($admin->id, array_merge(['duration_unit' => 'days', 'duration_value' => 30], $overrides));

        return [$admin, $plan];
    }

    private function batchRow(SubscriptionPlan $plan, User $admin, array $o = []): int
    {
        return $this->ins('activation_code_batches', array_merge([
            'plan_id' => $plan->id, 'quantity' => 5, 'created_by' => $admin->id,
            'duration_unit' => 'days', 'duration_value' => 30, 'includes_workout' => true, 'includes_nutrition' => true, 'price_minor' => 100, 'currency' => 'EGP',
        ], $o));
    }

    /** A valid unused batch code row. */
    private function codeRow(SubscriptionPlan $plan, User $admin, int $batchId, array $o = []): int
    {
        return $this->ins('activation_codes', array_merge([
            'source' => 'batch', 'plan_id' => $plan->id, 'batch_id' => $batchId, 'issued_by' => $admin->id,
            'code_hash' => hash('sha256', Str::random(24)), 'prefix' => 'ABCD', 'expires_at' => now()->addDay(),
            'code_encrypted' => Crypt::encryptString('OMR-X'),
        ], $o));
    }

    // ------------------------------------------------------------------ flow

    public function test_full_flow_create_plan_generate_redeem_and_second_account_fails(): void
    {
        $admin = $this->createSuperAdmin();
        $a = $this->createTrainee(['activated_at' => null, 'activation_source' => null]);
        $b = $this->createTrainee(['activated_at' => null, 'activation_source' => null]);

        $planId = $this->as($admin)->postJson('/api/v1/admin/subscription-plans', [
            'name' => 'PG plan', 'account_type' => 'trainee', 'duration_unit' => 'days', 'duration_value' => 30, 'price_minor' => 1000,
            'includes_workout' => true, 'includes_nutrition' => false, 'payment_instructions' => 'Pay then message us.',
        ])->assertCreated()->json('data.id');

        $batchId = $this->as($admin)->postJson('/api/v1/admin/activation-batches', ['plan_id' => $planId, 'quantity' => 1200, 'expires_in_days' => 30])
            ->assertCreated()->assertJsonPath('data.counts.unused', 1200)->json('data.id');
        $this->assertSame(1200, ActivationCode::query()->where('batch_id', $batchId)->whereNull('user_id')->count());

        $plain = Crypt::decryptString(ActivationCode::query()->where('batch_id', $batchId)->orderBy('id')->firstOrFail()->code_encrypted);

        $this->as($a)->postJson('/api/v1/activation-codes/redeem', ['code' => $plain, 'plan_id' => $planId + 1])->assertStatus(422)->assertJsonPath('code', 'code_plan_mismatch');
        $this->assertNull(ActivationCode::query()->orderBy('id')->firstOrFail()->redeemed_at);

        $this->as($a)->postJson('/api/v1/activation-codes/redeem', ['code' => $plain, 'plan_id' => $planId])->assertCreated()
            ->assertJsonPath('data.type', 'plan_code')
            ->assertJsonPath('data.plan.includes_nutrition', false)
            ->assertJsonPath('data.subscription.features.workout', true)
            ->assertJsonPath('data.subscription.features.nutrition', false);

        $row = ActivationCode::query()->orderBy('id')->firstOrFail();
        $this->assertSame($a->id, $row->user_id);
        $this->assertNull($row->code_encrypted);
        $this->assertNotNull($row->redeemed_subscription_id);
        $this->assertTrue(CarbonImmutable::parse(Subscription::query()->firstOrFail()->ends_at)->equalTo(CarbonImmutable::now()->addDays(30)));

        $this->as($b)->postJson('/api/v1/activation-codes/redeem', ['code' => $plain])->assertStatus(422);
        $this->assertSame(1, Subscription::query()->count());
        $this->assertFalse($b->fresh()->isActivated());

        // Workout write passes, nutrition write is blocked by the feature snapshot.
        $this->as($a->fresh())->postJson('/api/v1/trainee/exercises/custom', ['name' => 'Sled push'])->assertCreated();
        $this->as($a->fresh())->postJson('/api/v1/trainee/nutrition-plans', ['title' => 'x', 'days' => []])->assertForbidden()->assertJsonPath('code', 'subscription_feature_required');
    }

    public function test_revoke_bulk_revoke_expiry_sweep_reveal_and_export_pass_the_database_checks(): void
    {
        [$admin, $plan] = $this->adminAndPlan();
        $batchId = $this->as($admin)->postJson('/api/v1/admin/activation-batches', ['plan_id' => $plan->id, 'quantity' => 6, 'expires_in_days' => 5])->assertCreated()->json('data.id');
        $rows = ActivationCode::query()->where('batch_id', $batchId)->orderBy('id')->get();

        $this->as($admin)->postJson("/api/v1/admin/activation-codes/{$rows[0]->id}/reveal")->assertOk();
        $this->as($admin)->postJson("/api/v1/admin/activation-codes/{$rows[0]->id}/revoke", ['reason' => 'Lost copy'])->assertOk();
        $this->assertNull($rows[0]->fresh()->code_encrypted);
        $this->as($admin)->postJson("/api/v1/admin/activation-codes/{$rows[0]->id}/reveal")->assertStatus(409);

        $this->as($admin)->postJson('/api/v1/admin/activation-codes/bulk-revoke', ['ids' => [$rows[1]->id, $rows[2]->id], 'reason' => 'Recall'])->assertOk()->assertJsonPath('data.revoked', 2);
        $csv = $this->as($admin)->get("/api/v1/admin/activation-codes/export?batch_id={$batchId}")->assertOk()->streamedContent();
        $this->assertSame(4, count(array_filter(explode("\n", trim($csv)))), 'header plus the three unused codes');

        $this->travelTo(CarbonImmutable::now()->addDays(6));
        Artisan::call('activation-codes:sweep-expired');
        $this->assertSame(0, ActivationCode::query()->whereNotNull('code_encrypted')->count());
        $this->assertSame(0, Artisan::call('activation-codes:sweep-expired'));
    }

    public function test_first_redemption_wins_through_the_conditional_update(): void
    {
        [$admin, $plan] = $this->adminAndPlan();
        $a = $this->createTrainee();
        $b = $this->createTrainee();
        $codeId = $this->codeRow($plan, $admin, $this->batchRow($plan, $admin));

        // The exact claim statement of ActivationCodeService::redeemPlanCode(): the second contender changes no row.
        $claim = fn (User $user) => DB::table('activation_codes')
            ->where('id', $codeId)->where('source', 'batch')->whereNull('user_id')->whereNull('redeemed_at')->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->update(['user_id' => $user->id, 'redeemed_at' => now(), 'code_encrypted' => null]);

        $this->assertSame(1, $claim($a));
        $this->assertSame(0, $claim($b));
        $this->assertSame($a->id, DB::table('activation_codes')->where('id', $codeId)->value('user_id'));
    }

    // ------------------------------------------------------------------ constraints

    public function test_batch_and_plan_checks(): void
    {
        [$admin, $plan] = $this->adminAndPlan();

        $this->assertAccepted(fn () => $this->batchRow($plan, $admin, ['quantity' => 1]));
        $this->assertAccepted(fn () => $this->batchRow($plan, $admin, ['quantity' => 5000, 'expires_at' => null]));
        $this->assertRejected(fn () => $this->batchRow($plan, $admin, ['quantity' => 0]), 'quantity 0');
        $this->assertRejected(fn () => $this->batchRow($plan, $admin, ['quantity' => 5001]), 'quantity 5001');
        $this->assertRejected(fn () => $this->batchRow($plan, $admin, ['note' => str_repeat('x', 501)]), 'note too long');
        $this->assertRejected(fn () => $this->batchRow($plan, $admin, ['plan_id' => 999999]), 'unknown plan');
        $this->assertRejected(fn () => $this->batchRow($plan, $admin, ['duration_unit' => 'weeks']), 'unknown unit');
        $this->assertRejected(fn () => $this->batchRow($plan, $admin, ['duration_value' => 0]), 'zero duration');
        $this->assertRejected(fn () => $this->batchRow($plan, $admin, ['includes_workout' => false, 'includes_nutrition' => false]), 'no feature');
        $this->assertRejected(fn () => $this->batchRow($plan, $admin, ['duration_unit' => null]), 'NULL snapshot');
        $this->assertRejected(fn () => $this->batchRow($plan, $admin, ['currency' => 'egp']), 'currency format');
    }

    public function test_plan_feature_and_instruction_checks_are_null_safe_and_scoped_to_platform_trainee_plans(): void
    {
        [$admin, $plan] = $this->adminAndPlan();
        $set = fn (array $v) => fn () => DB::table('subscription_plans')->where('id', $plan->id)->update($v);

        $this->assertAccepted($set(['includes_workout' => true, 'includes_nutrition' => false]));
        $this->assertAccepted($set(['includes_workout' => false, 'includes_nutrition' => true]));
        $this->assertRejected($set(['includes_workout' => false, 'includes_nutrition' => false]), 'platform plan without a feature');
        $this->assertRejected($set(['includes_workout' => null]), 'NULL feature (NOT NULL)');
        $this->assertAccepted($set(['payment_instructions' => str_repeat('x', 4000)]));
        $this->assertRejected($set(['payment_instructions' => str_repeat('x', 4001)]), 'instructions too long');
        $this->assertAccepted($set(['payment_instructions' => null]));

        // A coach plan and a coaching-service plan are not feature-gated.
        $coach = $this->makePlan('coach', ['created_by' => $admin->id]);
        $this->assertAccepted(fn () => DB::table('subscription_plans')->where('id', $coach->id)->update(['includes_workout' => false, 'includes_nutrition' => false]));
        $service = $this->servicePlan($admin->id, 'workout');
        $this->assertAccepted(fn () => DB::table('subscription_plans')->where('id', $service->id)->update(['includes_workout' => false, 'includes_nutrition' => false]));
    }

    public function test_code_shape_check_for_each_source_including_null_cases(): void
    {
        [$admin, $plan] = $this->adminAndPlan();
        $user = $this->createTrainee();
        $batch = $this->batchRow($plan, $admin);

        $this->assertAccepted(fn () => $this->codeRow($plan, $admin, $batch));
        $this->assertAccepted(fn () => $this->codeRow($plan, $admin, $batch, ['expires_at' => null]));
        $this->assertRejected(fn () => $this->codeRow($plan, $admin, $batch, ['plan_id' => null]), 'batch code without plan');
        $this->assertRejected(fn () => $this->codeRow($plan, $admin, $batch, ['batch_id' => null]), 'batch code without batch');
        $this->assertRejected(fn () => $this->codeRow($plan, $admin, 999999), 'unknown batch (FK)');
        $this->assertRejected(fn () => $this->codeRow($plan, $admin, $batch, ['user_id' => $user->id]), 'owned but not redeemed');
        $this->assertRejected(fn () => $this->codeRow($plan, $admin, $batch, ['redeemed_at' => now(), 'code_encrypted' => null]), 'redeemed without owner');
        $this->assertRejected(fn () => $this->codeRow($plan, $admin, $batch, ['source' => 'magic']), 'unknown source');
        $this->assertRejected(fn () => $this->codeRow($plan, $admin, $batch, ['source' => null]), 'NULL source');

        // The two older sources still require an owner and an expiry (only `batch` may be unowned / unexpiring).
        $adminIssue = ['source' => 'admin_issue', 'note' => 'n', 'plan_id' => null, 'batch_id' => null, 'code_encrypted' => null];
        $this->assertAccepted(fn () => $this->codeRow($plan, $admin, $batch, $adminIssue + ['user_id' => $user->id]));
        $this->assertRejected(fn () => $this->codeRow($plan, $admin, $batch, $adminIssue + ['user_id' => null]), 'admin_issue without user');
        $this->assertRejected(fn () => $this->codeRow($plan, $admin, $batch, $adminIssue + ['user_id' => $user->id, 'expires_at' => null]), 'admin_issue without expiry');
        $this->assertRejected(fn () => $this->codeRow($plan, $admin, $batch, array_merge($adminIssue, ['user_id' => $user->id, 'batch_id' => $batch])), 'admin_issue with batch');
        $payment = ['source' => 'payment', 'user_id' => null, 'code_encrypted' => null, 'batch_id' => null];
        $this->assertRejected(fn () => $this->codeRow($plan, $admin, $batch, $payment), 'payment code without user/payment');
    }

    public function test_encrypted_copy_exists_only_on_unused_batch_codes(): void
    {
        [$admin, $plan] = $this->adminAndPlan();
        $user = $this->createTrainee();
        $batch = $this->batchRow($plan, $admin);
        $id = $this->codeRow($plan, $admin, $batch);
        $copy = Crypt::encryptString('OMR-Y');

        $this->assertRejected(fn () => DB::table('activation_codes')->where('id', $id)->update(['revoked_at' => now(), 'revoked_by' => $admin->id, 'revoke_reason' => 'x']), 'revoked but copy kept');
        $this->assertAccepted(fn () => DB::table('activation_codes')->where('id', $id)->update(['revoked_at' => now(), 'revoked_by' => $admin->id, 'revoke_reason' => 'x', 'code_encrypted' => null]));
        $this->assertRejected(fn () => DB::table('activation_codes')->where('id', $id)->update(['code_encrypted' => $copy]), 'copy on a revoked code');

        $other = $this->codeRow($plan, $admin, $batch);
        $this->assertRejected(fn () => DB::table('activation_codes')->where('id', $other)->update(['user_id' => $user->id, 'redeemed_at' => now()]), 'redeemed but copy kept');
        $this->assertAccepted(fn () => DB::table('activation_codes')->where('id', $other)->update(['user_id' => $user->id, 'redeemed_at' => now(), 'code_encrypted' => null]));

        $payment = $this->ins('activation_codes', [
            'source' => 'admin_issue', 'note' => 'n', 'user_id' => $user->id, 'issued_by' => $admin->id,
            'code_hash' => hash('sha256', Str::random(20)), 'prefix' => 'ABCD', 'expires_at' => now()->addDay(),
        ]);
        $this->assertRejected(fn () => DB::table('activation_codes')->where('id', $payment)->update(['code_encrypted' => $copy]), 'copy on a non-batch code');
    }

    public function test_redeemed_target_check_and_uniques_for_batch_codes(): void
    {
        [$admin, $plan] = $this->adminAndPlan();
        $user = $this->createTrainee();
        $batch = $this->batchRow($plan, $admin);
        $hash = hash('sha256', 'dup');
        $this->codeRow($plan, $admin, $batch, ['code_hash' => $hash]);

        $this->assertRejected(fn () => $this->codeRow($plan, $admin, $batch, ['code_hash' => $hash]), 'duplicate hash');
        $this->assertRejected(fn () => $this->codeRow($plan, $admin, $batch, ['code_hash' => 'not-a-sha256']), 'malformed hash');

        // A subscription link without redemption is impossible; a claim may precede the link (same transaction).
        $subscription = $this->giveSubscription($user, 'active', null, 30)->id;
        $unused = $this->codeRow($plan, $admin, $batch);
        $this->assertRejected(fn () => DB::table('activation_codes')->where('id', $unused)->update(['redeemed_subscription_id' => $subscription]), 'link without redemption');

        $claimed = $this->codeRow($plan, $admin, $batch);
        $this->assertAccepted(function () use ($claimed, $user, $subscription): void {
            DB::table('activation_codes')->where('id', $claimed)->update(['user_id' => $user->id, 'redeemed_at' => now(), 'code_encrypted' => null]);
            DB::table('activation_codes')->where('id', $claimed)->update(['redeemed_subscription_id' => $subscription]);
        });

        $second = $this->codeRow($plan, $admin, $batch);
        $this->assertRejected(function () use ($second, $user, $subscription): void {
            DB::table('activation_codes')->where('id', $second)->update(['user_id' => $user->id, 'redeemed_at' => now(), 'code_encrypted' => null, 'redeemed_subscription_id' => $subscription]);
        }, 'one subscription per redeemed code');
    }
}
