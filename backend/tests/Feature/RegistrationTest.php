<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\VerificationCodeNotification;
use App\Services\Auth\RegistrationService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;

/** Owner decision G: public trainee registration and the public signed email-verify route. */
class RegistrationTest extends FeatureTestCase
{
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'New Trainee',
            'email' => 'New.Trainee@Example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'locale' => 'ar',
            'timezone' => 'Africa/Cairo',
            'accept_terms' => true,
        ], $overrides);
    }

    public function test_registration_creates_an_unactivated_unverified_trainee_and_issues_a_token(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/v1/auth/register', $this->payload())->assertCreated()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.email', 'new.trainee@example.com')
            ->assertJsonPath('data.user.roles', ['trainee'])
            ->assertJsonPath('data.user.email_verified_at', null)
            ->assertJsonPath('data.user.locale', 'ar')
            ->assertJsonPath('data.activation.status', 'none');

        $user = User::query()->where('email', 'new.trainee@example.com')->firstOrFail();
        $this->assertNull($user->activated_at);
        $this->assertNull($user->activation_source);
        $this->assertTrue($user->is_active);
        $this->assertNotNull($user->traineeProfile);
        $this->assertTrue(AuditLog::query()->where('action', 'user.registered')->where('entity_id', $user->id)->exists());
        $this->assertStringNotContainsString('Password123', json_encode(AuditLog::query()->get()->toArray()));
        Notification::assertSentTo($user, VerificationCodeNotification::class);

        // The token works, and the gate answers activation_required (not a 401).
        $this->withHeader('Authorization', 'Bearer '.$response->json('data.token'))->getJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('data.activation.status', 'none');
    }

    /** QA D3 (2026-11-11): the trainee profile zone (schedule day boundaries) must equal the account zone. */
    public function test_trainee_profile_gets_the_registered_timezone(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/register', $this->payload(['timezone' => 'Europe/London']))->assertCreated();
        $user = User::query()->where('email', 'new.trainee@example.com')->firstOrFail();
        $this->assertSame('Europe/London', $user->timezone);
        $this->assertSame('Europe/London', $user->traineeProfile->timezone);

        $payload = $this->payload(['email' => 'no.zone@example.com']);
        unset($payload['timezone']);
        $this->postJson('/api/v1/auth/register', $payload)->assertCreated();
        $other = User::query()->where('email', 'no.zone@example.com')->firstOrFail();
        $this->assertSame($other->timezone, $other->traineeProfile->timezone);
    }

    public function test_privileged_fields_are_rejected(): void
    {
        config(['activation.register.per_ip_per_hour' => 999, 'activation.register.per_email_per_day' => 999]);
        foreach (['role' => 'super_admin', 'roles' => ['coach'], 'is_active' => true, 'activated_at' => now()->toIso8601String(), 'activation_source' => 'code',
            'email_verified_at' => now()->toIso8601String(), 'coach_id' => 1, 'user_id' => 1] as $field => $value) {
            $this->postJson('/api/v1/auth/register', $this->payload([$field => $value]))
                ->assertStatus(422)->assertJsonValidationErrors($field);
        }

        $this->assertSame(0, User::query()->count());
    }

    public function test_validation_rules(): void
    {
        config(['activation.register.per_ip_per_hour' => 999, 'activation.register.per_email_per_day' => 999]);
        $this->postJson('/api/v1/auth/register', $this->payload(['accept_terms' => false]))->assertStatus(422)->assertJsonValidationErrors('accept_terms');
        $this->postJson('/api/v1/auth/register', $this->payload(['password' => 'short1', 'password_confirmation' => 'short1']))->assertStatus(422)->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/auth/register', $this->payload(['password_confirmation' => 'Different123!']))->assertStatus(422)->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/auth/register', $this->payload(['locale' => 'fr']))->assertStatus(422)->assertJsonValidationErrors('locale');
        $this->postJson('/api/v1/auth/register', $this->payload(['timezone' => 'Mars/Base']))->assertStatus(422)->assertJsonValidationErrors('timezone');
        $this->postJson('/api/v1/auth/register', $this->payload(['email' => 'not-an-email']))->assertStatus(422)->assertJsonValidationErrors('email');

        $this->postJson('/api/v1/auth/register', $this->payload())->assertCreated();
        $this->postJson('/api/v1/auth/register', $this->payload(['email' => 'NEW.TRAINEE@example.com']))->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_per_ip_limit(): void
    {
        config(['activation.register.per_ip_per_hour' => 2, 'activation.register.per_email_per_day' => 99]);

        $this->postJson('/api/v1/auth/register', $this->payload(['email' => 'a1@example.com']))->assertCreated();
        $this->postJson('/api/v1/auth/register', $this->payload(['email' => 'a2@example.com']))->assertCreated();
        $this->postJson('/api/v1/auth/register', $this->payload(['email' => 'a3@example.com']))->assertStatus(429);
    }

    public function test_per_email_budget_is_checked_before_creating_the_account(): void
    {
        config(['activation.register.per_ip_per_hour' => 99, 'activation.register.per_email_per_day' => 1]);
        RateLimiter::hit(RegistrationService::emailLimitKey('new.trainee@example.com'), 86400);

        $this->postJson('/api/v1/auth/register', $this->payload())->assertStatus(429);
        $this->assertSame(0, User::query()->count());
        $this->postJson('/api/v1/auth/register', $this->payload(['email' => 'other@example.com']))->assertCreated();
    }

    public function test_global_breaker(): void
    {
        config(['activation.register.per_ip_per_hour' => 99, 'activation.register.per_email_per_day' => 99, 'activation.register.global_per_minute' => 1]);

        $this->postJson('/api/v1/auth/register', $this->payload(['email' => 'g1@example.com']))->assertCreated();
        $this->postJson('/api/v1/auth/register', $this->payload(['email' => 'g2@example.com']))->assertStatus(429);
    }

    public function test_public_signed_link_verifies_without_a_bearer(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'verify.me@example.com']);
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1($user->email)]);

        $this->getJson($url)->assertOk();
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertTrue(AuditLog::query()->where('action', 'user.email_verified')->where('entity_id', $user->id)->exists());

        // Already verified: still 200, no second audit row.
        $this->getJson($url)->assertOk()->assertJsonPath('message', 'Email already verified.');
        $this->assertSame(1, AuditLog::query()->where('action', 'user.email_verified')->count());
    }

    public function test_public_link_rejects_bad_signature_wrong_hash_and_unknown_user_alike(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'v2@example.com']);

        $this->getJson("/api/v1/auth/email/verify/{$user->id}/".sha1($user->email))->assertForbidden();

        $wrongHash = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1('x@example.com')]);
        $this->getJson($wrongHash)->assertForbidden();

        $unknown = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => 999999, 'hash' => sha1('v2@example.com')]);
        $this->getJson($unknown)->assertForbidden();

        $expired = URL::temporarySignedRoute('verification.verify', now()->subMinute(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->getJson($expired)->assertForbidden();

        $this->assertNull($user->fresh()->email_verified_at);
    }
}
