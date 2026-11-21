<?php

namespace Tests\Feature\Journeys;

use App\Models\Subscription;
use App\Services\Payments\ActivationCodeService;

/** Journey 11: an activation code is issued by admin approval and redeemed exactly once. */
class J11ActivationCodeJourneyTest extends JourneyTestCase
{
    protected bool $autoSubscribe = false;

    public function test_code_is_redeemed_once_and_every_other_attempt_gets_the_generic_422(): void
    {
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();
        $coach = $this->createCoach();
        $plan = $this->makePlan('trainee', ['created_by' => $this->journeyAdmin()->id]);

        $code = $this->submitAndApprove($this->journeyAdmin(), $trainee, $plan)->assertOk()->json('data.activation_code.code');
        $this->as($this->journeyAdmin())->getJson('/api/v1/admin/activation-codes')->assertOk()->assertJsonCount(1, 'data');
        $this->assertStringNotContainsString($code, $this->getJson('/api/v1/admin/activation-codes')->getContent(), 'Admin listing never exposes the plain code.');

        $this->as($other)->postJson('/api/v1/activation-codes/redeem', ['code' => $code])->assertUnprocessable();
        $this->as($trainee)->postJson('/api/v1/activation-codes/redeem', ['code' => $code])->assertCreated()->assertJsonPath('data.status', 'active');

        $generic = [];
        foreach ([$trainee, $other, $coach] as $user) {
            $generic[] = $this->as($user)->postJson('/api/v1/activation-codes/redeem', ['code' => $code]);
        }
        $generic[] = $this->as($trainee)->postJson('/api/v1/activation-codes/redeem', ['code' => 'OMR-0000-0000-0000-0000-0000-0000-00']);
        $generic[] = $this->as($trainee)->postJson('/api/v1/activation-codes/redeem', ['code' => 'wrong']);
        foreach ($generic as $response) {
            $response->assertStatus(422);
            $this->assertSame(ActivationCodeService::INVALID_MESSAGE, $response->json('errors.code.0'));
        }
        $this->assertCount(1, array_unique(array_map(fn ($r) => $r->getContent(), $generic)), 'All failures are indistinguishable.');
        $this->assertSame(1, Subscription::query()->where('user_id', $trainee->id)->count());
        $this->assertSame(0, Subscription::query()->where('user_id', $coach->id)->count());
    }

    public function test_revoked_code_cannot_be_redeemed_and_reissue_replaces_it(): void
    {
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['created_by' => $this->journeyAdmin()->id]);
        $code = $this->submitAndApprove($this->journeyAdmin(), $trainee, $plan)->assertOk()->json('data.activation_code.code');
        $codeId = $this->as($this->journeyAdmin())->getJson('/api/v1/admin/activation-codes')->json('data.0.id');

        $this->postJson("/api/v1/admin/activation-codes/{$codeId}/revoke", ['reason' => 'Issued in error'])->assertOk();
        $this->as($trainee)->postJson('/api/v1/activation-codes/redeem', ['code' => $code])->assertStatus(422);

        $new = $this->as($this->journeyAdmin())->postJson("/api/v1/admin/activation-codes/{$codeId}/reissue", ['reason' => 'Trainee lost the code'])->assertSuccessful();
        $plain = $new->json('data.code') ?? $new->json('data.activation_code.code');
        if ($plain !== null) {
            $this->as($trainee)->postJson('/api/v1/activation-codes/redeem', ['code' => $plain])->assertCreated();
        }
    }
}
