<?php

namespace Tests\Feature;

use App\Models\ActivationCode;
use App\Models\AuditLog;
use App\Models\CardioSession;
use App\Models\Role;
use App\Models\ScheduleEntry;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\WorkoutDayCardioItem;
use App\Models\WorkoutProgram;
use App\Models\WorkoutSession;
use Carbon\CarbonImmutable;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** Security-review follow-ups for plan codes (docs/architecture/PLAN_CODES.md). */
class PlanCodesReviewTest extends FeatureTestCase
{
    use CreatesActivationData;
    use CreatesPayments;
    use CreatesTrainingData;
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->createSuperAdmin();
        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));
    }

    private function createPlan(array $overrides = []): SubscriptionPlan
    {
        Sanctum::actingAs($this->admin);
        $id = $this->postJson('/api/v1/admin/subscription-plans', array_merge([
            'name' => 'Starter 30', 'account_type' => 'trainee', 'duration_unit' => 'days', 'duration_value' => 30, 'price_minor' => 50000,
            'includes_workout' => true, 'includes_nutrition' => true,
        ], $overrides))->assertCreated()->json('data.id');

        return SubscriptionPlan::query()->findOrFail($id);
    }

    /** @return array{0: SubscriptionPlan, 1: int, 2: list<string>} */
    private function planWithCodes(int $quantity = 2, array $planOverrides = [], ?int $expires = 30): array
    {
        $plan = $this->createPlan($planOverrides);
        Sanctum::actingAs($this->admin);
        $batch = (int) $this->postJson('/api/v1/admin/activation-batches', array_filter(['plan_id' => $plan->id, 'quantity' => $quantity, 'expires_in_days' => $expires]))->assertCreated()->json('data.id');
        $codes = ActivationCode::query()->where('batch_id', $batch)->orderBy('id')->get()->map(fn ($c) => Crypt::decryptString($c->code_encrypted))->all();

        return [$plan, $batch, $codes];
    }

    private function redeem(User $user, string $code, ?int $planId = null)
    {
        Sanctum::actingAs($user);

        return $this->postJson('/api/v1/activation-codes/redeem', array_filter(['code' => $code, 'plan_id' => $planId]));
    }

    /** A trainee with a full subscription whose workout feature is then switched off (a nutrition-only plan). */
    private function nutritionOnlyTrainee(): User
    {
        $trainee = $this->createTrainee();
        $this->giveSubscription($trainee, 'active', null, 60);
        Subscription::query()->where('user_id', $trainee->id)->update(['features_workout' => false]);

        return $trainee->fresh();
    }

    private function ownProgram(User $trainee)
    {
        $program = $this->makeProgram($this->createCoach());
        DB::table('workout_programs')->where('id', $program->id)->update(['owner_type' => WorkoutProgram::OWNER_TRAINEE, 'coach_id' => null, 'trainee_owner_id' => $trainee->id]);

        return [$program->fresh()->load('days.exercises.exercise'), $this->makeAssignment($trainee, $trainee, $program)];
    }

    /** @return array<string, mixed> */
    private function sessionPayload(int $assignmentId, int $exerciseId): array
    {
        return [
            'assignment_id' => $assignmentId,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => [['exercise_id' => $exerciseId, 'set_number' => 1, 'weight_kg' => 60, 'reps' => 10, 'is_completed' => true]],
        ];
    }

    // ------------------------------------------------------------------ 1. session and cardio feature gate

    public function test_a_nutrition_only_trainee_cannot_log_or_edit_sessions_on_an_own_program_but_can_on_a_coach_program(): void
    {
        $trainee = $this->nutritionOnlyTrainee();
        [$own, $ownAssignment] = $this->ownProgram($trainee);
        $ownExercise = $own->days->first()->exercises->first()->exercise_id;

        $coach = $this->createCoach();
        $this->linkCoach($coach, $trainee);
        $coachProgram = $this->makeProgram($coach);
        $coachAssignment = $this->makeAssignment($coach, $trainee, $coachProgram);
        $coachExercise = $coachProgram->days->first()->exercises->first()->exercise_id;

        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/trainee/sessions', $this->sessionPayload($ownAssignment->id, $ownExercise))
            ->assertForbidden()->assertJsonPath('code', 'subscription_feature_required')->assertJsonPath('feature', 'workout');
        $this->assertSame(0, WorkoutSession::query()->count());

        $existing = $this->makeSession($trainee, $ownAssignment);
        $this->patchJson("/api/v1/trainee/sessions/{$existing->id}", ['notes' => 'edit'])
            ->assertForbidden()->assertJsonPath('code', 'subscription_feature_required');

        $created = $this->postJson('/api/v1/trainee/sessions', $this->sessionPayload($coachAssignment->id, $coachExercise))->assertCreated()->json('data.id');
        $this->patchJson("/api/v1/trainee/sessions/{$created}", ['notes' => 'ok'])->assertOk();
    }

    public function test_standalone_cardio_needs_the_workout_feature_and_cardio_linked_to_a_coach_program_does_not(): void
    {
        $trainee = $this->nutritionOnlyTrainee();
        $cardio = ['activity_type' => 'running', 'duration_seconds' => 600, 'performed_at' => now()->subHour()->toIso8601String()];

        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/trainee/cardio', $cardio)->assertForbidden()->assertJsonPath('code', 'subscription_feature_required')->assertJsonPath('feature', 'workout');

        $standalone = $this->makeCardio($trainee);
        $this->patchJson("/api/v1/trainee/cardio/{$standalone->id}", ['duration_seconds' => 900])->assertForbidden()->assertJsonPath('code', 'subscription_feature_required');

        // Cardio planned on a COACH program stays allowed with only an active subscription.
        $coach = $this->createCoach();
        $this->linkCoach($coach, $trainee);
        $program = $this->makeProgram($coach);
        $assignment = $this->makeAssignment($coach, $trainee, $program);
        $item = WorkoutDayCardioItem::create(['workout_program_day_id' => $program->days->first()->id, 'sort_order' => 9, 'activity_type' => 'running', 'target_duration_seconds' => 600]);
        $entry = ScheduleEntry::create([
            'trainee_id' => $trainee->id, 'workout_assignment_id' => $assignment->id, 'workout_program_day_id' => $program->days->first()->id,
            'scheduled_date' => now()->toDateString(), 'status' => 'scheduled',
        ]);

        $id = $this->postJson('/api/v1/trainee/cardio', $cardio + ['workout_day_cardio_item_id' => $item->id, 'schedule_entry_id' => $entry->id])->assertCreated()->json('data.id');
        $this->patchJson("/api/v1/trainee/cardio/{$id}", ['duration_seconds' => 700])->assertOk();
        $this->assertSame(2, CardioSession::query()->count());
    }

    public function test_a_workout_trainee_still_logs_on_an_own_program(): void
    {
        $trainee = $this->createTrainee();
        $this->giveSubscription($trainee, 'active', null, 60);
        [$own, $assignment] = $this->ownProgram($trainee);

        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/trainee/sessions', $this->sessionPayload($assignment->id, $own->days->first()->exercises->first()->exercise_id))->assertCreated();
        $this->postJson('/api/v1/trainee/cardio', ['activity_type' => 'running', 'duration_seconds' => 600, 'performed_at' => now()->subHour()->toIso8601String()])->assertCreated();
    }

    // ------------------------------------------------------------------ 2. batch snapshot and deactivation

    public function test_codes_grant_the_duration_and_features_the_plan_had_at_generation(): void
    {
        [$plan, , $codes] = $this->planWithCodes(1, ['duration_value' => 30]);

        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/v1/admin/subscription-plans/{$plan->id}", ['duration_value' => 5, 'includes_workout' => false, 'price_minor' => 1])->assertOk();

        $this->redeem($this->unactivatedTrainee(), $codes[0])->assertCreated()
            ->assertJsonPath('data.plan.duration_value', 30)
            ->assertJsonPath('data.plan.includes_workout', true)
            ->assertJsonPath('data.subscription.duration_value', 30)
            ->assertJsonPath('data.subscription.price_minor', 50000)
            ->assertJsonPath('data.subscription.features.workout', true);

        $subscription = Subscription::query()->firstOrFail();
        $this->assertTrue($subscription->ends_at->equalTo($subscription->starts_at->addDays(30)));
    }

    public function test_deactivating_a_plan_keeps_its_codes_redeemable_unless_revoke_unused_codes_is_set(): void
    {
        [$plan, $batchId, $codes] = $this->planWithCodes(3);

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/subscription-plans/{$plan->id}/deactivate")->assertOk()->assertJsonPath('data.is_active', false);
        $this->redeem($this->unactivatedTrainee(), $codes[0])->assertCreated();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/subscription-plans/{$plan->id}/deactivate", ['revoke_unused_codes' => true])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/admin/subscription-plans/{$plan->id}/deactivate", ['revoke_unused_codes' => true, 'reason' => 'Plan withdrawn'])->assertOk();

        $this->assertSame(2, ActivationCode::query()->where('batch_id', $batchId)->whereNotNull('revoked_at')->whereNull('code_encrypted')->count());
        $this->redeem($this->unactivatedTrainee(), $codes[1])->assertStatus(422);
        $this->assertSame(1, Subscription::query()->count());
    }

    public function test_deactivation_with_revoke_unused_codes_works_on_the_web_too(): void
    {
        [$plan, $batchId] = $this->planWithCodes(2);

        $this->actingAs($this->admin);
        $this->post("/admin/subscription-plans/{$plan->id}/deactivate", ['revoke_unused_codes' => '1', 'reason' => 'Withdrawn'])->assertRedirect();

        $this->assertFalse($plan->fresh()->is_active);
        $this->assertSame(2, ActivationCode::query()->where('batch_id', $batchId)->whereNotNull('revoked_at')->count());
    }

    public function test_a_plan_with_codes_cannot_change_its_service(): void
    {
        [$plan] = $this->planWithCodes(1);

        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/v1/admin/subscription-plans/{$plan->id}", ['service' => 'workout'])->assertStatus(422)->assertJsonValidationErrors('service');
    }

    // ------------------------------------------------------------------ 3. mismatched plan on an unusable code

    public function test_a_mismatched_plan_id_on_an_unusable_code_gets_the_generic_error(): void
    {
        [$plan, $batchId, $codes] = $this->planWithCodes(3, [], 5);
        $other = $this->createPlan(['name' => 'Other']);
        $rows = ActivationCode::query()->where('batch_id', $batchId)->orderBy('id')->get();

        $this->redeem($this->unactivatedTrainee(), $codes[0])->assertCreated();
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/activation-codes/{$rows[1]->id}/revoke", ['reason' => 'Revoked'])->assertOk();

        foreach ([0, 1] as $i) {
            $this->redeem($this->unactivatedTrainee(), $codes[$i], $other->id)->assertStatus(422)->assertJsonPath('code', 'validation_failed');
        }

        $this->travelTo(CarbonImmutable::now()->addDays(6));
        $this->redeem($this->unactivatedTrainee(), $codes[2], $other->id)->assertStatus(422)->assertJsonPath('code', 'validation_failed');
    }

    // ------------------------------------------------------------------ 4. reissue / revoke redeemed

    public function test_reissuing_a_plan_code_and_revoking_a_redeemed_one_are_refused(): void
    {
        [, $batchId, $codes] = $this->planWithCodes(2);
        $rows = ActivationCode::query()->where('batch_id', $batchId)->orderBy('id')->get();
        $this->redeem($this->unactivatedTrainee(), $codes[0])->assertCreated();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/activation-codes/{$rows[1]->id}/reissue", ['reason' => 'Lost'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson("/api/v1/admin/activation-codes/{$rows[0]->id}/reissue", ['reason' => 'Lost'])->assertStatus(422);
        $this->postJson("/api/v1/admin/activation-codes/{$rows[0]->id}/revoke", ['reason' => 'Too late'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->assertNull($rows[1]->fresh()->revoked_at);
        $this->assertNull($rows[0]->fresh()->revoked_at);
    }

    // ------------------------------------------------------------------ 5. export

    public function test_export_counts_undecryptable_rows_and_neutralises_spreadsheet_formulas(): void
    {
        [, $batchId, $codes] = $this->planWithCodes(3, ['name' => '=HYPERLINK("http://x")']);
        $rows = ActivationCode::query()->where('batch_id', $batchId)->orderBy('id')->get();
        DB::table('activation_codes')->where('id', $rows[0]->id)->update(['code_encrypted' => 'not-decryptable']);
        $logged = [];
        Log::listen(function (MessageLogged $e) use (&$logged): void {
            $logged[] = $e->message.json_encode($e->context);
        });

        Sanctum::actingAs($this->admin);
        $csv = $this->get("/api/v1/admin/activation-codes/export?batch_id={$batchId}")->assertOk()->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $csv, 'formula neutralised');
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
        $this->assertStringContainsString($codes[1], $csv);
        $log = AuditLog::query()->where('action', 'activation_code.exported')->firstOrFail();
        $this->assertSame(2, $log->metadata['code_count']);
        $this->assertSame(1, $log->metadata['undecryptable_count']);
        $this->assertStringContainsString('undecryptable_count', implode('', $logged));
        foreach ($codes as $code) {
            $this->assertStringNotContainsString($code, implode('', $logged).json_encode($log->metadata));
        }
    }

    public function test_web_export_is_post_only(): void
    {
        [, $batchId] = $this->planWithCodes(1);

        $this->actingAs($this->admin);
        $this->get("/admin/activation-codes/export?batch_id={$batchId}")->assertStatus(405);
        $this->post('/admin/activation-codes/export', ['batch_id' => $batchId])->assertOk();
    }

    // ------------------------------------------------------------------ 7. features display = enforcement

    public function test_the_displayed_features_are_the_union_of_covering_subscriptions_like_enforcement(): void
    {
        $trainee = $this->createTrainee();
        $first = $this->giveSubscription($trainee, 'active', CarbonImmutable::now()->subDay(), 30);
        // A stale 'scheduled' label that already covers now (the status sync has not run): access is by timestamps.
        $second = $this->giveSubscription($trainee, 'scheduled', CarbonImmutable::now()->subHours(2), 30);
        DB::table('subscriptions')->where('id', $first->id)->update(['features_workout' => true, 'features_nutrition' => false]);
        DB::table('subscriptions')->where('id', $second->id)->update(['features_workout' => false, 'features_nutrition' => true]);

        Sanctum::actingAs($trainee);
        $this->getJson('/api/v1/subscription')->assertOk()
            ->assertJsonPath('data.features.workout', true)
            ->assertJsonPath('data.features.nutrition', true);
        $this->postJson('/api/v1/trainee/exercises/custom', ['name' => 'Union lift'])->assertCreated();
    }

    // ------------------------------------------------------------------ 9. authorization and isolation

    public function test_a_super_admin_who_is_also_a_trainee_cannot_redeem_a_plan_code(): void
    {
        [, , $codes] = $this->planWithCodes(1);
        $both = $this->createSuperAdmin(['activated_at' => null, 'activation_source' => null]);
        $both->roles()->syncWithoutDetaching([Role::firstOrCreate(['name' => 'trainee'])->id]);

        $this->redeem($both->fresh(), $codes[0])->assertStatus(422)->assertJsonPath('code', 'validation_failed');
        $this->assertNull(ActivationCode::query()->firstOrFail()->redeemed_at);
        $this->assertSame(0, Subscription::query()->count());
    }

    public function test_a_coach_cannot_use_any_plan_code_admin_endpoint_api_or_web(): void
    {
        [$plan, $batchId] = $this->planWithCodes(1);
        $code = ActivationCode::query()->firstOrFail();
        $coach = $this->createCoach();

        Sanctum::actingAs($coach);
        $this->postJson("/api/v1/admin/activation-codes/{$code->id}/reveal")->assertForbidden();
        $this->getJson("/api/v1/admin/activation-codes/export?batch_id={$batchId}")->assertForbidden();
        $this->postJson('/api/v1/admin/activation-codes/bulk-revoke', ['batch_id' => $batchId, 'reason' => 'x y z'])->assertForbidden();
        $this->getJson('/api/v1/admin/activation-batches')->assertForbidden();
        $this->postJson('/api/v1/admin/activation-batches', ['plan_id' => $plan->id, 'quantity' => 1])->assertForbidden();
        $this->getJson("/api/v1/admin/activation-batches/{$batchId}")->assertForbidden();

        $this->actingAs($coach);
        $this->post("/admin/activation-codes/{$code->id}/reveal")->assertForbidden();
        $this->post('/admin/activation-codes/export', ['batch_id' => $batchId])->assertForbidden();
        $this->post('/admin/activation-codes/bulk-revoke', ['batch_id' => $batchId, 'reason' => 'x y z'])->assertForbidden();
        $this->get('/admin/activation-batches')->assertForbidden();
        $this->get("/admin/activation-batches/{$batchId}")->assertForbidden();
        $this->assertNotNull($code->fresh()->code_encrypted);
    }

    public function test_bulk_revoke_never_touches_payment_or_admin_issued_codes(): void
    {
        [, $batchId] = $this->planWithCodes(1);
        $batchCode = ActivationCode::query()->where('batch_id', $batchId)->firstOrFail();

        $legacyPlan = $this->makePlan('trainee', ['created_by' => $this->admin->id, 'name' => 'Legacy']);
        $payer = $this->createTrainee();
        $this->submitAndApprove($this->admin, $payer, $legacyPlan)->assertOk();
        $paymentCode = ActivationCode::query()->where('source', 'payment')->firstOrFail();

        $target = $this->unactivatedTrainee();
        $this->issueAdminCode($this->admin, $target, [['type' => 'platform', 'plan_id' => $legacyPlan->id]])->assertCreated();
        $adminCode = ActivationCode::query()->where('source', 'admin_issue')->firstOrFail();

        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/admin/activation-codes/bulk-revoke', ['ids' => [$paymentCode->id, $adminCode->id, $batchCode->id], 'reason' => 'Cleanup'])
            ->assertOk()->assertJsonPath('data.revoked', 1);

        $this->assertNull($paymentCode->fresh()->revoked_at);
        $this->assertNull($adminCode->fresh()->revoked_at);
        $this->assertNotNull($batchCode->fresh()->revoked_at);

        $this->postJson('/api/v1/admin/activation-codes/bulk-revoke', ['ids' => [$paymentCode->id, $adminCode->id], 'reason' => 'Cleanup'])->assertStatus(422);
        $this->assertNull($paymentCode->fresh()->revoked_at);
    }
}
