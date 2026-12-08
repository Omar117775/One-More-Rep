<?php

namespace Tests\Feature;

use App\Models\ActivationCode;
use App\Models\ActivationCodeBatch;
use App\Models\AuditLog;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Payments\ActivationCodeService;
use Carbon\CarbonImmutable;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/**
 * Plan-based activation codes (docs/architecture/PLAN_CODES.md): plan management, batch generation, code admin,
 * first-redemption-wins redemption, feature snapshots and enforcement, expiry sweep.
 */
class PlanCodesTest extends FeatureTestCase
{
    use CreatesActivationData;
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

    // ------------------------------------------------------------------ helpers

    /** @return array<string, mixed> */
    private function planPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Starter 30',
            'description' => 'Thirty days.',
            'account_type' => 'trainee',
            'duration_unit' => 'days',
            'duration_value' => 30,
            'price_minor' => 50000,
            'payment_instructions' => "Pay 500 EGP by Vodafone Cash to 010...\nSend the reference to the admin.",
            'includes_workout' => true,
            'includes_nutrition' => true,
        ], $overrides);
    }

    private function createPlan(array $overrides = []): SubscriptionPlan
    {
        Sanctum::actingAs($this->admin);
        $id = $this->postJson('/api/v1/admin/subscription-plans', $this->planPayload($overrides))->assertCreated()->json('data.id');

        return SubscriptionPlan::query()->findOrFail($id);
    }

    private function generate(SubscriptionPlan $plan, int $quantity = 3, ?int $expiresInDays = 30, ?string $note = null)
    {
        Sanctum::actingAs($this->admin);

        return $this->postJson('/api/v1/admin/activation-batches', array_filter([
            'plan_id' => $plan->id,
            'quantity' => $quantity,
            'expires_in_days' => $expiresInDays,
            'note' => $note,
        ], fn ($v) => $v !== null));
    }

    /** @return list<string> plaintext codes of a batch (decrypted straight from the stored copy) */
    private function plaintexts(int $batchId): array
    {
        return ActivationCode::query()->where('batch_id', $batchId)->orderBy('id')->get()
            ->map(fn (ActivationCode $c) => Crypt::decryptString($c->code_encrypted))->all();
    }

    /** @return array{0: SubscriptionPlan, 1: int, 2: list<string>} */
    private function planWithCodes(int $quantity = 3, array $planOverrides = [], ?int $expiresInDays = 30): array
    {
        $plan = $this->createPlan($planOverrides);
        $batchId = (int) $this->generate($plan, $quantity, $expiresInDays)->assertCreated()->json('data.id');

        return [$plan, $batchId, $this->plaintexts($batchId)];
    }

    private function redeem(User $user, string $code, ?int $planId = null)
    {
        Sanctum::actingAs($user);

        return $this->postJson('/api/v1/activation-codes/redeem', array_filter(['code' => $code, 'plan_id' => $planId], fn ($v) => $v !== null));
    }

    // ------------------------------------------------------------------ plan management

    public function test_admin_creates_edits_and_deactivates_a_platform_plan(): void
    {
        Sanctum::actingAs($this->admin);

        $id = $this->postJson('/api/v1/admin/subscription-plans', $this->planPayload(['includes_nutrition' => false]))
            ->assertCreated()
            ->assertJsonPath('data.duration_unit', 'days')
            ->assertJsonPath('data.duration_days', 30)
            ->assertJsonPath('data.includes_workout', true)
            ->assertJsonPath('data.includes_nutrition', false)
            ->assertJsonPath('data.is_active', true)
            ->json('data.id');

        $this->patchJson("/api/v1/admin/subscription-plans/{$id}", ['includes_nutrition' => true, 'includes_workout' => false, 'payment_instructions' => 'New text', 'price_minor' => 60000])
            ->assertOk()
            ->assertJsonPath('data.includes_workout', false)
            ->assertJsonPath('data.includes_nutrition', true)
            ->assertJsonPath('data.payment_instructions', 'New text')
            ->assertJsonPath('data.price_minor', 60000);

        $this->postJson("/api/v1/admin/subscription-plans/{$id}/deactivate")->assertOk()->assertJsonPath('data.is_active', false);

        $log = AuditLog::query()->where('action', 'subscription_plan.updated')->firstOrFail();
        $this->assertContains('includes_workout', $log->metadata['changed_fields']);
        $this->assertArrayNotHasKey('payment_instructions', $log->metadata);
    }

    public function test_platform_plan_rules_days_bound_features_and_instruction_length(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/subscription-plans', $this->planPayload(['duration_value' => 731]))->assertStatus(422)->assertJsonValidationErrors('duration_value');
        $this->postJson('/api/v1/admin/subscription-plans', $this->planPayload(['duration_value' => 0]))->assertStatus(422);
        $this->postJson('/api/v1/admin/subscription-plans', $this->planPayload(['includes_workout' => false, 'includes_nutrition' => false]))->assertStatus(422)->assertJsonValidationErrors('includes_workout');
        $this->postJson('/api/v1/admin/subscription-plans', $this->planPayload(['payment_instructions' => str_repeat('x', 4001)]))->assertStatus(422)->assertJsonValidationErrors('payment_instructions');
        $this->postJson('/api/v1/admin/subscription-plans', $this->planPayload(['duration_value' => 730, 'payment_instructions' => str_repeat('x', 4000)]))->assertCreated();

        $id = $this->createPlan(['name' => 'Another'])->id;
        $this->patchJson("/api/v1/admin/subscription-plans/{$id}", ['includes_workout' => false, 'includes_nutrition' => false])->assertStatus(422);
        $this->patchJson("/api/v1/admin/subscription-plans/{$id}", ['duration_value' => 731])->assertStatus(422);
    }

    public function test_omitted_features_default_to_both_and_coach_plans_are_not_feature_gated(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/subscription-plans', [
            'name' => 'Legacy style', 'account_type' => 'trainee', 'duration_unit' => 'months', 'duration_value' => 1, 'price_minor' => 100,
        ])->assertCreated()->assertJsonPath('data.includes_workout', true)->assertJsonPath('data.includes_nutrition', true)->assertJsonPath('data.duration_days', null);

        $coach = $this->postJson('/api/v1/admin/subscription-plans', [
            'name' => 'Coach plan', 'account_type' => 'coach', 'duration_unit' => 'months', 'duration_value' => 1, 'price_minor' => 100,
            'includes_workout' => false, 'includes_nutrition' => false, 'payment_instructions' => 'ignored',
        ])->assertCreated();
        $coach->assertJsonPath('data.includes_workout', true)->assertJsonPath('data.payment_instructions', null);
    }

    public function test_plan_detail_shows_summary_batches_redemptions_and_subscription_history(): void
    {
        [$plan, $batchId, $codes] = $this->planWithCodes(3);
        $trainee = $this->unactivatedTrainee();
        $this->redeem($trainee, $codes[0])->assertCreated();

        Sanctum::actingAs($this->admin);
        $this->getJson("/api/v1/admin/subscription-plans/{$plan->id}")->assertOk()
            ->assertJsonPath('codes_summary.total', 3)
            ->assertJsonPath('codes_summary.unused', 2)
            ->assertJsonPath('codes_summary.redeemed', 1);
        $this->getJson("/api/v1/admin/subscription-plans/{$plan->id}/batches")->assertOk()
            ->assertJsonPath('data.0.id', $batchId)
            ->assertJsonPath('data.0.counts.redeemed', 1)
            ->assertJsonPath('meta.total', 1);
        $this->getJson("/api/v1/admin/subscription-plans/{$plan->id}/redemptions")->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.user_id', $trainee->id);
        $this->getJson("/api/v1/admin/subscription-plans/{$plan->id}/subscriptions")->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.plan_id', $plan->id);
    }

    // ------------------------------------------------------------------ generation

    public function test_generating_a_batch_creates_unowned_unique_encrypted_codes_and_audits_without_plaintext(): void
    {
        $plan = $this->createPlan();
        $logged = [];
        Log::listen(function (MessageLogged $e) use (&$logged): void {
            $logged[] = $e->message.json_encode($e->context);
        });

        $response = $this->generate($plan, 25, 90, 'Gym handout')->assertCreated()
            ->assertJsonPath('data.quantity', 25)
            ->assertJsonPath('data.plan.id', $plan->id)
            ->assertJsonPath('data.counts.unused', 25)
            ->assertJsonPath('data.note', 'Gym handout');
        $batchId = $response->json('data.id');
        $this->assertStringNotContainsString('OMR-', $response->getContent());

        $codes = ActivationCode::query()->where('batch_id', $batchId)->get();
        $this->assertCount(25, $codes);
        $this->assertSame(25, $codes->pluck('code_hash')->unique()->count());
        $this->assertTrue($codes->every(fn ($c) => $c->user_id === null && $c->payment_id === null && $c->plan_id === $plan->id && $c->source->value === 'batch' && $c->code_encrypted !== null && $c->redeemed_at === null));
        $this->assertTrue($codes->every(fn ($c) => $c->expires_at->equalTo(CarbonImmutable::now()->addDays(90))));

        $plain = $this->plaintexts($batchId);
        $this->assertSame(25, count(array_unique($plain)));
        foreach ($plain as $code) {
            $this->assertMatchesRegularExpression('/^OMR-[0-9A-Z]{4}(-[0-9A-Z]{4}){5}-[0-9A-Z]{2}$/', $code);
        }

        $log = AuditLog::query()->where('action', 'activation_batch.generated')->firstOrFail();
        $this->assertSame($this->admin->id, $log->actor_user_id);
        $this->assertSame(25, $log->metadata['quantity']);
        $payload = json_encode($log->metadata).implode('', $logged);
        foreach ($plain as $code) {
            $this->assertStringNotContainsString($code, $payload);
            $this->assertStringNotContainsString(str_replace('-', '', $code), $payload);
        }
    }

    public function test_generation_supports_no_expiry_and_validates_quantity_expiry_and_plan(): void
    {
        $plan = $this->createPlan();

        $batchId = $this->generate($plan, 2, null)->assertCreated()->assertJsonPath('data.expires_at', null)->json('data.id');
        $this->assertSame(2, ActivationCode::query()->where('batch_id', $batchId)->whereNull('expires_at')->count());

        foreach ([['quantity' => 0], ['quantity' => 5001], ['expires_in_days' => 0], ['expires_in_days' => 731], ['plan_id' => 99999]] as $bad) {
            Sanctum::actingAs($this->admin);
            $this->postJson('/api/v1/admin/activation-batches', array_merge(['plan_id' => $plan->id, 'quantity' => 1, 'expires_in_days' => 5], $bad))->assertStatus(422);
        }

        $inactive = $this->createPlan(['name' => 'Inactive']);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/subscription-plans/{$inactive->id}/deactivate")->assertOk();
        $this->generate($inactive)->assertStatus(422)->assertJsonValidationErrors('plan_id');

        $coachPlan = $this->makePlan('coach', ['created_by' => $this->admin->id]);
        $this->generate($coachPlan)->assertStatus(422);
        $servicePlan = $this->servicePlan('workout');
        $this->generate($servicePlan)->assertStatus(422);

        $this->assertSame(1, ActivationCodeBatch::query()->count(), 'rejected requests create nothing');
    }

    public function test_chunked_generation_of_a_large_batch_is_all_or_nothing(): void
    {
        $plan = $this->createPlan();
        $this->generate($plan, 1200, 10)->assertCreated()->assertJsonPath('data.counts.unused', 1200);
        $this->assertSame(1200, ActivationCode::query()->count());
    }

    // ------------------------------------------------------------------ authorization

    public function test_only_super_admin_manages_plans_and_codes_via_api_and_web(): void
    {
        [$plan, $batchId, $codes] = $this->planWithCodes(2);
        $code = ActivationCode::query()->firstOrFail();

        foreach ([$this->createCoach(), $this->createTrainee()] as $user) {
            Sanctum::actingAs($user);
            $this->postJson('/api/v1/admin/subscription-plans', $this->planPayload(['name' => 'X']))->assertForbidden();
            $this->postJson('/api/v1/admin/activation-batches', ['plan_id' => $plan->id, 'quantity' => 1])->assertForbidden();
            $this->getJson('/api/v1/admin/activation-batches')->assertForbidden();
            $this->getJson('/api/v1/admin/activation-codes')->assertForbidden();
            $this->getJson("/api/v1/admin/activation-codes/export?batch_id={$batchId}")->assertForbidden();
            $this->postJson("/api/v1/admin/activation-codes/{$code->id}/reveal")->assertForbidden();
            $this->postJson('/api/v1/admin/activation-codes/bulk-revoke', ['batch_id' => $batchId, 'reason' => 'nope'])->assertForbidden();
            $this->getJson("/api/v1/admin/subscription-plans/{$plan->id}/redemptions")->assertForbidden();

            $this->actingAs($user);
            $this->get('/admin/activation-batches')->assertForbidden();
            $this->post('/admin/activation-batches', ['plan_id' => $plan->id, 'quantity' => 1])->assertForbidden();
            $this->post('/admin/activation-codes/export', ['batch_id' => $batchId])->assertForbidden();
            $this->post("/admin/activation-codes/{$code->id}/reveal")->assertForbidden();
            $this->post('/admin/activation-codes/bulk-revoke', ['batch_id' => $batchId, 'reason' => 'nope'])->assertForbidden();
            $this->get("/admin/subscription-plans/{$plan->id}")->assertForbidden();
        }

        $this->assertSame(2, ActivationCode::query()->whereNotNull('code_encrypted')->count());
    }

    // ------------------------------------------------------------------ redemption

    public function test_first_redeemer_wins_and_the_second_account_fails_generically(): void
    {
        [$plan, , $codes] = $this->planWithCodes(1);
        $a = $this->unactivatedTrainee();
        $b = $this->unactivatedTrainee();

        $first = $this->redeem($a, $codes[0])->assertCreated()
            ->assertJsonPath('data.type', 'plan_code')
            ->assertJsonPath('data.plan.id', $plan->id)
            ->assertJsonPath('data.plan.name', 'Starter 30')
            ->assertJsonPath('data.plan.duration_unit', 'days')
            ->assertJsonPath('data.plan.duration_value', 30)
            ->assertJsonPath('data.plan.includes_workout', true)
            ->assertJsonPath('data.plan.includes_nutrition', true)
            ->assertJsonPath('data.subscription.features.workout', true)
            ->assertJsonPath('data.subscription.status', 'active')
            ->assertJsonPath('activation.status', 'active');
        $this->assertSame(CarbonImmutable::now()->toIso8601String(), $first->json('data.subscription.starts_at'));

        $row = ActivationCode::query()->firstOrFail();
        $this->assertSame($a->id, $row->user_id);
        $this->assertNotNull($row->redeemed_at);
        $this->assertNull($row->code_encrypted, 'the plaintext copy is wiped on redemption');
        $this->assertSame($first->json('data.subscription.id'), $row->redeemed_subscription_id);
        $this->assertTrue($a->fresh()->isActivated());
        $this->assertSame('code', $a->fresh()->activation_source->value);

        $second = $this->redeem($b, $codes[0])->assertStatus(422);
        $this->assertSame(ActivationCodeService::INVALID_MESSAGE, $second->json('errors.code.0'));
        $this->assertSame('validation_failed', $second->json('code'));
        $this->assertFalse($b->fresh()->isActivated());
        $this->assertSame(0, Subscription::query()->where('user_id', $b->id)->count());

        $again = $this->redeem($a, $codes[0])->assertStatus(422);
        $this->assertSame($second->json('errors'), $again->json('errors'));
        $this->assertSame(1, Subscription::query()->count());
    }

    public function test_a_wrong_plan_id_is_rejected_without_consuming_the_code(): void
    {
        [$plan, , $codes] = $this->planWithCodes(1);
        $other = $this->createPlan(['name' => 'Other plan']);
        $user = $this->unactivatedTrainee();

        $this->redeem($user, $codes[0], $other->id)->assertStatus(422)
            ->assertJsonPath('code', 'code_plan_mismatch');

        $row = ActivationCode::query()->firstOrFail();
        $this->assertNull($row->redeemed_at);
        $this->assertNull($row->user_id);
        $this->assertNotNull($row->code_encrypted);
        $this->assertSame(0, Subscription::query()->count());
        $this->assertFalse($user->fresh()->isActivated());

        $this->redeem($user, $codes[0], $plan->id)->assertCreated()->assertJsonPath('data.plan.id', $plan->id);
    }

    public function test_the_backend_uses_the_codes_own_plan_even_if_the_client_names_none(): void
    {
        [$plan, , $codes] = $this->planWithCodes(1, ['duration_value' => 10]);
        $this->createPlan(['name' => 'Longer', 'duration_value' => 400]);

        $this->redeem($this->unactivatedTrainee(), $codes[0])->assertCreated()->assertJsonPath('data.subscription.duration_value', 10);
        $this->assertSame($plan->id, Subscription::query()->firstOrFail()->plan_id);
    }

    public function test_expired_revoked_and_reused_codes_are_rejected(): void
    {
        [, $batchId, $codes] = $this->planWithCodes(4, [], 5);
        $rows = ActivationCode::query()->where('batch_id', $batchId)->orderBy('id')->get();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/activation-codes/{$rows[1]->id}/revoke", ['reason' => 'Printed twice'])->assertOk();
        $this->assertNull($rows[1]->fresh()->code_encrypted, 'revoking wipes the plaintext copy');

        $this->redeem($this->unactivatedTrainee(), $codes[1])->assertStatus(422);
        $this->redeem($this->unactivatedTrainee(), $codes[0])->assertCreated();
        $this->redeem($this->unactivatedTrainee(), $codes[0])->assertStatus(422);

        $this->travelTo(CarbonImmutable::now()->addDays(6));
        $this->redeem($this->unactivatedTrainee(), $codes[2])->assertStatus(422);
        $this->assertSame(1, Subscription::query()->count(), 'only the one valid redemption created a subscription');
    }

    public function test_a_code_without_expiry_never_expires(): void
    {
        [, , $codes] = $this->planWithCodes(1, [], null);

        $this->travelTo(CarbonImmutable::now()->addYears(3));
        $this->redeem($this->unactivatedTrainee(), $codes[0])->assertCreated();
    }

    public function test_the_subscription_starts_at_redemption_and_ends_after_the_plan_days(): void
    {
        [, , $codes] = $this->planWithCodes(1, ['duration_value' => 7], 60);

        $this->travelTo(CarbonImmutable::parse('2026-11-20 09:30:00', 'UTC'));
        $response = $this->redeem($this->unactivatedTrainee(), $codes[0])->assertCreated();

        $subscription = Subscription::query()->findOrFail($response->json('data.subscription.id'));
        $this->assertTrue($subscription->starts_at->equalTo(CarbonImmutable::parse('2026-11-20 09:30:00', 'UTC')));
        $this->assertTrue($subscription->ends_at->equalTo(CarbonImmutable::parse('2026-11-27 09:30:00', 'UTC')), 'ends 7 days later');
        $this->assertSame('active', $response->json('data.subscription.status'));
    }

    public function test_redeeming_while_a_subscription_is_active_stacks_after_it(): void
    {
        [, , $codes] = $this->planWithCodes(1, ['duration_value' => 10]);
        $trainee = $this->unactivatedTrainee();
        $existing = $this->giveSubscription($trainee, 'active', CarbonImmutable::now()->subDay(), 20);

        $response = $this->redeem($trainee, $codes[0])->assertCreated()->assertJsonPath('data.subscription.status', 'scheduled');

        $new = Subscription::query()->findOrFail($response->json('data.subscription.id'));
        $this->assertTrue($new->starts_at->equalTo($existing->ends_at));
        $this->assertTrue($new->ends_at->equalTo($existing->ends_at->addDays(10)));
    }

    public function test_a_pending_activation_request_is_fulfilled_by_a_plan_code(): void
    {
        [, , $codes] = $this->planWithCodes(1);
        $trainee = $this->unactivatedTrainee();
        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/activation/requests', [])->assertStatus(201);

        $this->redeem($trainee, $codes[0])->assertCreated();

        $this->assertDatabaseHas('activation_requests', ['user_id' => $trainee->id, 'status' => 'fulfilled']);
    }

    public function test_redemption_keeps_the_lockout_verified_email_and_role_rules(): void
    {
        [, , $codes] = $this->planWithCodes(1);

        $unverified = $this->unactivatedTrainee(['email_verified_at' => null]);
        $this->redeem($unverified, $codes[0])->assertStatus(403);

        $this->redeem($this->createCoach(), $codes[0])->assertStatus(422);

        $this->withoutMiddleware(ThrottleRequests::class);
        $guesser = $this->unactivatedTrainee();
        for ($i = 0; $i < 10; $i++) {
            $this->redeem($guesser, 'OMR-0000-0000-0000-0000-0000-0000-00')->assertStatus(422);
        }
        $this->redeem($guesser, $codes[0])->assertStatus(429);
        $this->assertNull(ActivationCode::query()->firstOrFail()->redeemed_at);
    }

    public function test_no_plaintext_is_logged_or_audited_on_redeem_reveal_and_export(): void
    {
        [, $batchId, $codes] = $this->planWithCodes(2);
        $logged = [];
        Log::listen(function (MessageLogged $e) use (&$logged): void {
            $logged[] = $e->message.json_encode($e->context);
        });

        $this->redeem($this->unactivatedTrainee(), $codes[0])->assertCreated();
        $this->redeem($this->unactivatedTrainee(), 'OMR-0000-0000-0000-0000-0000-0000-00')->assertStatus(422);
        $second = ActivationCode::query()->orderBy('id')->get()[1];
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/activation-codes/{$second->id}/reveal")->assertOk();
        $this->get("/api/v1/admin/activation-codes/export?batch_id={$batchId}")->assertOk();

        $haystack = AuditLog::query()->get()->map(fn ($l) => json_encode($l->metadata))->implode('')."\n".implode('', $logged);
        foreach ($codes as $code) {
            $this->assertStringNotContainsString($code, $haystack);
            $this->assertStringNotContainsString(str_replace('-', '', $code), $haystack);
        }
    }

    // ------------------------------------------------------------------ feature enforcement

    private function nutritionPayload(): array
    {
        return ['title' => 'Plan', 'days' => [['day_of_week' => null, 'meals' => [[
            'name' => 'Breakfast', 'meal_time' => '08:00', 'sort_order' => 0,
            'items' => [['food_name' => 'Oats', 'quantity' => 80, 'unit' => 'g', 'kcal' => 300, 'protein_g' => 10, 'carbs_g' => 50, 'fat_g' => 5]],
        ]]]]];
    }

    public function test_a_workout_only_plan_allows_workout_writes_and_blocks_nutrition_writes(): void
    {
        [, , $codes] = $this->planWithCodes(1, ['includes_workout' => true, 'includes_nutrition' => false]);
        $trainee = $this->unactivatedTrainee();
        $this->redeem($trainee, $codes[0])->assertCreated()
            ->assertJsonPath('data.subscription.features.workout', true)
            ->assertJsonPath('data.subscription.features.nutrition', false);

        Sanctum::actingAs($trainee->fresh());
        $this->postJson('/api/v1/trainee/exercises/custom', ['name' => 'Tire Flip'])->assertCreated();
        $this->postJson('/api/v1/trainee/nutrition-plans', $this->nutritionPayload())->assertForbidden()
            ->assertJsonPath('code', 'subscription_feature_required')
            ->assertJsonPath('feature', 'nutrition');
        $this->getJson('/api/v1/trainee/nutrition-plans')->assertOk();
        $this->getJson('/api/v1/subscription')->assertOk()
            ->assertJsonPath('data.features.workout', true)
            ->assertJsonPath('data.features.nutrition', false)
            ->assertJsonPath('data.current.features.nutrition', false);
    }

    public function test_a_nutrition_only_plan_allows_nutrition_writes_and_blocks_workout_writes(): void
    {
        [, , $codes] = $this->planWithCodes(1, ['includes_workout' => false, 'includes_nutrition' => true]);
        $trainee = $this->unactivatedTrainee();
        $this->redeem($trainee, $codes[0])->assertCreated();

        Sanctum::actingAs($trainee->fresh());
        $this->postJson('/api/v1/trainee/nutrition-plans', $this->nutritionPayload())->assertCreated();
        foreach ([
            ['POST', '/api/v1/trainee/exercises/custom', ['name' => 'Tire Flip']],
            ['POST', '/api/v1/trainee/programs', []],
            ['POST', '/api/v1/trainee/schedule/generate', []],
        ] as [$method, $uri, $body]) {
            $this->json($method, $uri, $body)->assertForbidden()
                ->assertJsonPath('code', 'subscription_feature_required')->assertJsonPath('feature', 'workout');
        }

        // Measurements (and cardio/sessions on assigned programs) only need an active subscription.
        $this->postJson('/api/v1/trainee/progress', ['measured_on' => '2026-11-04', 'weight_kg' => 80])->assertStatus(201);
    }

    public function test_adopting_an_ai_plan_needs_the_matching_feature(): void
    {
        [, , $codes] = $this->planWithCodes(1, ['includes_workout' => true, 'includes_nutrition' => false]);
        $trainee = $this->unactivatedTrainee();
        $this->redeem($trainee, $codes[0])->assertCreated();

        Sanctum::actingAs($trainee->fresh());
        $this->postJson('/api/v1/ai/messages/1/adopt-nutrition', [])->assertForbidden()->assertJsonPath('code', 'subscription_feature_required')->assertJsonPath('feature', 'nutrition');
    }

    public function test_the_feature_middleware_is_applied_to_exactly_the_documented_routes(): void
    {
        $expected = [
            'POST api/v1/trainee/exercises/custom' => 'workout',
            'PATCH api/v1/trainee/exercises/custom/{id}' => 'workout',
            'POST api/v1/trainee/programs' => 'workout',
            'PATCH api/v1/trainee/programs/{program}' => 'workout',
            'POST api/v1/trainee/schedule/generate' => 'workout',
            'POST api/v1/trainee/schedule/{entry}/cancel' => 'workout',
            'POST api/v1/ai/messages/{message}/adopt-workout' => 'workout',
            'POST api/v1/trainee/nutrition-plans' => 'nutrition',
            'PATCH api/v1/trainee/nutrition-plans/{plan}' => 'nutrition',
            'POST api/v1/ai/messages/{message}/adopt-nutrition' => 'nutrition',
            'POST api/v1/trainee/food-log' => 'nutrition',
            'PATCH api/v1/trainee/food-log/{entry}' => 'nutrition',
            'POST api/v1/trainee/food-log/parse' => 'nutrition',
            'POST api/v1/trainee/food-log/confirm' => 'nutrition',
            // Day tracker writes (undo of a meal status stays open, like deletes).
            'PUT api/v1/trainee/nutrition/meals/{meal}/status' => 'nutrition',
            'POST api/v1/trainee/water' => 'nutrition',
            'PATCH api/v1/trainee/water/goal' => 'nutrition',
        ];
        $actual = [];

        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && str_starts_with($middleware, 'subscription.feature:')) {
                    $actual[$route->methods()[0].' '.$route->uri()] = substr($middleware, strlen('subscription.feature:'));
                    $this->assertContains('subscription.active:trainee', $route->gatherMiddleware(), 'the feature check always follows the subscription check');
                }
            }
        }

        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }

    public function test_feature_check_runs_after_the_subscription_check(): void
    {
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);

        $this->postJson('/api/v1/trainee/nutrition-plans', $this->nutritionPayload())->assertForbidden()->assertJsonPath('code', 'subscription_expired');
    }

    public function test_existing_subscribers_keep_full_access(): void
    {
        $trainee = $this->createTrainee();
        $this->giveSubscription($trainee, 'active', null, 30);

        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/trainee/nutrition-plans', $this->nutritionPayload())->assertCreated();
        $this->postJson('/api/v1/trainee/exercises/custom', ['name' => 'Tire Flip'])->assertCreated();
        $this->getJson('/api/v1/subscription')->assertOk()
            ->assertJsonPath('data.features.workout', true)->assertJsonPath('data.features.nutrition', true);

        $this->assertTrue(SubscriptionPlan::query()->get()->every(fn ($p) => $p->includes_workout && $p->includes_nutrition));
    }

    public function test_a_plan_edited_after_redemption_does_not_change_the_subscription_snapshot(): void
    {
        [$plan, , $codes] = $this->planWithCodes(1);
        $trainee = $this->unactivatedTrainee();
        $this->redeem($trainee, $codes[0])->assertCreated();

        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/v1/admin/subscription-plans/{$plan->id}", ['includes_nutrition' => false])->assertOk();

        Sanctum::actingAs($trainee->fresh());
        $this->getJson('/api/v1/subscription')->assertJsonPath('data.features.nutrition', true);
    }

    // ------------------------------------------------------------------ pre-activation plan list

    public function test_activation_plans_are_listed_for_an_unactivated_trainee_only(): void
    {
        $plan = $this->createPlan(['includes_nutrition' => false]);
        $inactive = $this->createPlan(['name' => 'Hidden']);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/subscription-plans/{$inactive->id}/deactivate")->assertOk();
        $this->makePlan('coach', ['created_by' => $this->admin->id]);
        $this->servicePlan('nutrition');

        Sanctum::actingAs($this->unactivatedTrainee());
        $this->getJson('/api/v1/activation/plans')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0', [
                'id' => $plan->id,
                'name' => 'Starter 30',
                'description' => 'Thirty days.',
                'duration_unit' => 'days',
                'duration_value' => 30,
                'duration_days' => 30,
                'price_minor' => 50000,
                'currency' => 'EGP',
                'price_display' => '500.00 EGP',
                'includes_workout' => true,
                'includes_nutrition' => false,
                'payment_instructions' => $plan->payment_instructions,
            ]);

        Sanctum::actingAs($this->createCoach());
        $this->getJson('/api/v1/activation/plans')->assertForbidden();
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/activation/plans')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withHeaders([])->getJson('/api/v1/activation/plans')->assertUnauthorized();
    }

    // ------------------------------------------------------------------ listing, reveal, export, revoke

    public function test_code_listing_filters_and_paginates(): void
    {
        [$planA, $batchA, $codesA] = $this->planWithCodes(3);
        [$planB, $batchB] = $this->planWithCodes(2, ['name' => 'Plan B']);
        $this->redeem($this->unactivatedTrainee(), $codesA[0])->assertCreated();
        $revokeId = ActivationCode::query()->where('batch_id', $batchB)->orderBy('id')->value('id');

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/activation-codes/{$revokeId}/revoke", ['reason' => 'Test'])->assertOk();

        $this->getJson('/api/v1/admin/activation-codes?source=batch')->assertOk()->assertJsonPath('meta.total', 5);
        $this->getJson("/api/v1/admin/activation-codes?plan_id={$planA->id}")->assertJsonPath('meta.total', 3);
        $this->getJson("/api/v1/admin/activation-codes?batch_id={$batchB}")->assertJsonPath('meta.total', 2);
        $this->getJson("/api/v1/admin/activation-codes?batch_id={$batchA}&status=redeemed")->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.state', 'redeemed');
        $this->getJson("/api/v1/admin/activation-codes?batch_id={$batchA}&status=unused")->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.viewable', true);
        $this->getJson("/api/v1/admin/activation-codes?batch_id={$batchB}&status=revoked")->assertJsonPath('meta.total', 1);
        $this->getJson("/api/v1/admin/activation-codes?plan_id={$planB->id}&per_page=1")->assertJsonCount(1, 'data')->assertJsonPath('meta.last_page', 2);

        $prefix = ActivationCode::query()->where('batch_id', $batchA)->orderBy('id')->value('prefix');
        $this->getJson('/api/v1/admin/activation-codes?q='.strtolower($prefix))->assertOk()->assertJsonPath('data.0.prefix', $prefix);
        $this->getJson('/api/v1/admin/activation-codes?status=nonsense')->assertStatus(422);

        $now = $this->getJson("/api/v1/admin/activation-codes?batch_id={$batchA}")->json('data.0');
        $this->assertArrayNotHasKey('code', $now);
        $this->assertArrayNotHasKey('code_encrypted', $now);
        $this->assertArrayNotHasKey('code_hash', $now);
    }

    public function test_reveal_returns_the_plaintext_of_an_unused_code_only_and_is_audited(): void
    {
        [, $batchId, $codes] = $this->planWithCodes(3, [], 5);
        $rows = ActivationCode::query()->where('batch_id', $batchId)->orderBy('id')->get();
        $this->redeem($this->unactivatedTrainee(), $codes[1])->assertCreated();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/activation-codes/{$rows[0]->id}/reveal")->assertOk()
            ->assertJsonPath('data.code', $codes[0])
            ->assertHeader('Cache-Control', 'no-store, private');
        $log = AuditLog::query()->where('action', 'activation_code.viewed')->firstOrFail();
        $this->assertSame($rows[0]->id, $log->metadata['activation_code_id']);
        $this->assertStringNotContainsString($codes[0], json_encode($log->metadata));

        $this->postJson("/api/v1/admin/activation-codes/{$rows[1]->id}/reveal")->assertStatus(409)->assertJsonPath('code', 'code_not_viewable');
        $this->postJson("/api/v1/admin/activation-codes/{$rows[0]->id}/revoke", ['reason' => 'x y z'])->assertOk();
        $this->postJson("/api/v1/admin/activation-codes/{$rows[0]->id}/reveal")->assertStatus(409);

        $this->travelTo(CarbonImmutable::now()->addDays(6));
        $this->postJson("/api/v1/admin/activation-codes/{$rows[2]->id}/reveal")->assertStatus(409)->assertJsonPath('code', 'code_not_viewable');
        $this->assertSame(1, AuditLog::query()->where('action', 'activation_code.viewed')->count());
    }

    public function test_csv_export_streams_only_unused_codes_and_is_audited(): void
    {
        [$plan, $batchId, $codes] = $this->planWithCodes(4);
        $this->redeem($this->unactivatedTrainee(), $codes[0])->assertCreated();
        $revoke = ActivationCode::query()->where('batch_id', $batchId)->orderBy('id')->skip(1)->first();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/activation-codes/{$revoke->id}/revoke", ['reason' => 'Lost'])->assertOk();

        $response = $this->get("/api/v1/admin/activation-codes/export?batch_id={$batchId}")->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $csv = $response->streamedContent();
        $lines = array_values(array_filter(explode("\n", trim($csv))));

        $this->assertSame('code,plan,batch_id,expires_at_utc', trim($lines[0]));
        $this->assertCount(3, $lines, 'header plus the two unused codes');
        $this->assertStringContainsString($codes[2], $csv);
        $this->assertStringContainsString($codes[3], $csv);
        $this->assertStringNotContainsString($codes[0], $csv, 'redeemed');
        $this->assertStringNotContainsString($codes[1], $csv, 'revoked');

        $log = AuditLog::query()->where('action', 'activation_code.exported')->firstOrFail();
        $this->assertSame(2, $log->metadata['code_count']);
        $this->assertSame($batchId, $log->metadata['batch_id']);
        $this->assertStringNotContainsString($codes[2], json_encode($log->metadata));

        $this->get("/api/v1/admin/activation-codes/export?plan_id={$plan->id}")->assertOk();
        $this->getJson('/api/v1/admin/activation-codes/export')->assertStatus(422);
        $this->getJson('/api/v1/admin/activation-codes/export?batch_id=9999')->assertStatus(422);
        $this->assertSame(2, AuditLog::query()->where('action', 'activation_code.exported')->count());
    }

    public function test_bulk_revoke_by_ids_and_by_batch_wipes_copies_and_skips_redeemed(): void
    {
        [, $batchId, $codes] = $this->planWithCodes(5);
        $rows = ActivationCode::query()->where('batch_id', $batchId)->orderBy('id')->get();
        $this->redeem($this->unactivatedTrainee(), $codes[0])->assertCreated();

        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/admin/activation-codes/bulk-revoke', ['ids' => [$rows[0]->id, $rows[1]->id], 'reason' => 'Misprint'])
            ->assertOk()->assertJsonPath('data.revoked', 1);
        $this->assertNotNull($rows[1]->fresh()->revoked_at);
        $this->assertNull($rows[1]->fresh()->code_encrypted);
        $this->assertNull($rows[0]->fresh()->revoked_at, 'a redeemed code is untouched');

        $this->postJson('/api/v1/admin/activation-codes/bulk-revoke', ['batch_id' => $batchId, 'reason' => 'Recalled'])
            ->assertOk()->assertJsonPath('data.revoked', 3);
        $this->assertSame(0, ActivationCode::query()->where('batch_id', $batchId)->whereNotNull('code_encrypted')->count());
        $this->postJson('/api/v1/admin/activation-codes/bulk-revoke', ['batch_id' => $batchId, 'reason' => 'Again'])->assertStatus(422);

        $this->postJson('/api/v1/admin/activation-codes/bulk-revoke', ['reason' => 'No target'])->assertStatus(422);
        $this->postJson('/api/v1/admin/activation-codes/bulk-revoke', ['ids' => [1], 'batch_id' => $batchId, 'reason' => 'Both'])->assertStatus(422);
        $this->postJson('/api/v1/admin/activation-codes/bulk-revoke', ['ids' => [1]])->assertStatus(422);
        $this->postJson('/api/v1/admin/activation-codes/bulk-revoke', ['ids' => range(1, 501), 'reason' => 'Too many'])->assertStatus(422);

        $this->redeem($this->unactivatedTrainee(), $codes[3])->assertStatus(422);
        $audit = AuditLog::query()->where('action', 'activation_code.bulk_revoked')->orderBy('id')->get();
        $this->assertCount(2, $audit);
        $this->assertSame(3, $audit[1]->metadata['revoked_count']);
    }

    public function test_the_expiry_sweep_wipes_expired_copies_and_is_idempotent(): void
    {
        [, $batchId] = $this->planWithCodes(3, [], 5);
        $this->generate(ActivationCode::query()->first()->plan, 2, null)->assertCreated();

        $this->assertSame(0, Artisan::call('activation-codes:sweep-expired'));
        $this->assertSame(5, ActivationCode::query()->whereNotNull('code_encrypted')->count(), 'nothing expired yet');

        $this->travelTo(CarbonImmutable::now()->addDays(6));
        Artisan::call('activation-codes:sweep-expired');
        $this->assertSame(0, ActivationCode::query()->where('batch_id', $batchId)->whereNotNull('code_encrypted')->count());
        $this->assertSame(2, ActivationCode::query()->whereNotNull('code_encrypted')->count(), 'codes without expiry keep their copy');
        $this->assertSame(1, AuditLog::query()->where('action', 'activation_code.copies_wiped')->count());

        Artisan::call('activation-codes:sweep-expired');
        $this->assertSame(1, AuditLog::query()->where('action', 'activation_code.copies_wiped')->count(), 'second run changes nothing');
    }

    // ------------------------------------------------------------------ web

    public function test_web_dashboard_pages_generate_view_export_and_bulk_revoke(): void
    {
        $plan = $this->createPlan();
        $this->actingAs($this->admin);

        $this->get('/admin/activation-batches')->assertOk()->assertSee('Starter 30');
        $this->post('/admin/activation-batches', ['plan_id' => $plan->id, 'quantity' => 3, 'expires_in_days' => 30, 'note' => 'web'])->assertRedirect()->assertSessionHas('success');
        $batch = ActivationCodeBatch::query()->firstOrFail();
        $this->get("/admin/activation-batches/{$batch->id}")->assertOk()->assertSee('Batch #'.$batch->id);

        $this->get("/admin/subscription-plans/{$plan->id}")->assertOk()->assertSee('Plan codes')->assertSee('Subscription history');
        $this->get('/admin/subscription-plans/create')->assertOk()->assertSee('payment_instructions', false);
        $this->get("/admin/activation-codes?batch_id={$batch->id}&status=unused")->assertOk()->assertSee('View code');

        $code = ActivationCode::query()->where('batch_id', $batch->id)->orderBy('id')->firstOrFail();
        $plain = Crypt::decryptString($code->code_encrypted);
        $this->post("/admin/activation-codes/{$code->id}/reveal")->assertOk()->assertSee($plain)->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->get("/admin/activation-codes?batch_id={$batch->id}")->assertOk()->assertDontSee($plain);

        $csv = $this->post('/admin/activation-codes/export', ['batch_id' => $batch->id])->assertOk()->streamedContent();
        $this->assertStringContainsString($plain, $csv);

        $this->post('/admin/activation-codes/bulk-revoke', ['batch_id' => $batch->id, 'reason' => 'web test'])->assertRedirect();
        $this->assertSame(3, ActivationCode::query()->where('batch_id', $batch->id)->whereNotNull('revoked_at')->count());
        $this->post("/admin/activation-codes/{$code->id}/reveal")->assertRedirect('/admin/activation-codes');

    }

    public function test_web_plan_form_creates_a_platform_plan_with_features_and_instructions(): void
    {
        $this->actingAs($this->admin);

        $this->post('/admin/subscription-plans', [
            'name' => 'Web plan', 'account_type' => 'trainee', 'duration_unit' => 'days', 'duration_value' => 14, 'price' => '120.50',
            'includes_workout' => '0', 'includes_nutrition' => '1', 'payment_instructions' => '<b>Pay</b> here',
        ])->assertRedirect('/admin/subscription-plans');

        $plan = SubscriptionPlan::query()->where('name', 'Web plan')->firstOrFail();
        $this->assertFalse($plan->includes_workout);
        $this->assertTrue($plan->includes_nutrition);
        $this->assertSame(12050, $plan->price_minor);

        $this->get("/admin/subscription-plans/{$plan->id}")->assertOk()->assertSee('&lt;b&gt;Pay&lt;/b&gt; here', false);
        $this->post('/admin/subscription-plans', [
            'name' => 'Bad', 'account_type' => 'trainee', 'duration_unit' => 'days', 'duration_value' => 14, 'price' => '1',
            'includes_workout' => '0', 'includes_nutrition' => '0',
        ])->assertSessionHasErrors('includes_workout');
    }

    // ------------------------------------------------------------------ regression of the other code sources

    public function test_admin_issued_codes_still_redeem_next_to_plan_codes(): void
    {
        $this->planWithCodes(2);
        $trainee = $this->unactivatedTrainee();
        $plan = $this->makePlan('trainee', ['created_by' => $this->admin->id, 'name' => 'Legacy 1 month']);

        $this->issueAdminCode($this->admin, $trainee, [['type' => 'platform', 'plan_id' => $plan->id]])->assertCreated();
        $plain = $this->issueAdminCode($this->admin, $trainee, [['type' => 'platform', 'plan_id' => $plan->id]])->json('data.code');

        $this->redeemCode($trainee, $plain)->assertCreated()->assertJsonPath('data.type', 'admin_code');
        $this->assertTrue(Subscription::query()->where('user_id', $trainee->id)->where('features_workout', true)->where('features_nutrition', true)->exists());

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/admin/activation-codes?source=admin_issue')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/admin/activation-codes?status=active')->assertOk();
    }
}
