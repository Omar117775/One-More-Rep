<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsers;

class AccountInvitationSecurityTest extends FeatureTestCase
{
    use CreatesUsers;

    private const NEW_PASS = 'BrandNewPass123!';

    private function payload(array $overrides = []): array
    {
        $data = array_merge(['name' => 'Invitee', 'email' => 'x@example.com', 'role' => 'trainee'], $overrides);

        return array_merge(['email_confirmation' => $data['email']], $data);
    }

    /** Create an account through the admin API and return [user, token, admin]. */
    private function invite(string $email = 'x@example.com'): array
    {
        Notification::fake();
        $admin = $this->createSuperAdmin();
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/users', $this->payload(['email' => $email]))->assertStatus(201);
        $user = User::where('email', $email)->firstOrFail();

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });
        $this->app['auth']->forgetGuards();

        return [$user, $token, $admin];
    }

    private function apiReset(string $token, string $email, string $password = self::NEW_PASS)
    {
        return $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token, 'email' => $email, 'password' => $password, 'password_confirmation' => $password,
        ]);
    }

    public function test_email_confirmation_mismatch_or_missing_is_rejected_on_api(): void
    {
        Notification::fake();
        Sanctum::actingAs($this->createSuperAdmin());

        $this->postJson('/api/v1/admin/users', $this->payload(['email_confirmation' => 'y@example.com']))
            ->assertStatus(422)->assertJsonValidationErrors('email');

        $missing = $this->payload();
        unset($missing['email_confirmation']);
        $this->postJson('/api/v1/admin/users', $missing)->assertStatus(422)->assertJsonValidationErrors('email_confirmation');

        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
        Notification::assertNothingSent();
    }

    public function test_email_confirmation_mismatch_or_missing_is_rejected_on_web(): void
    {
        Notification::fake();
        $admin = $this->createSuperAdmin(['email_verified_at' => now()]);

        $this->actingAs($admin)->from(route('admin.users.create'))
            ->post(route('admin.users.store'), $this->payload(['email_confirmation' => 'y@example.com']))
            ->assertSessionHasErrors('email');

        $missing = $this->payload();
        unset($missing['email_confirmation']);
        $this->actingAs($admin)->from(route('admin.users.create'))
            ->post(route('admin.users.store'), $missing)
            ->assertSessionHasErrors('email_confirmation');

        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
        Notification::assertNothingSent();

        $this->actingAs($admin)->get(route('admin.users.create'))->assertOk()->assertSee('name="email_confirmation"', false);
    }

    public function test_confirmation_comparison_ignores_case_and_whitespace(): void
    {
        Notification::fake();
        Sanctum::actingAs($this->createSuperAdmin());

        $this->postJson('/api/v1/admin/users', $this->payload(['email' => ' X@Example.com ', 'email_confirmation' => 'x@EXAMPLE.com']))
            ->assertStatus(201);
        $this->assertDatabaseHas('users', ['email' => 'x@example.com']);
    }

    public function test_only_the_invited_email_token_works_and_mistyped_email_is_not_usable(): void
    {
        [$userX, $tokenX] = $this->invite('x@example.com');
        $other = $this->createTrainee(['email' => 'typo@example.com']);
        $otherHash = $other->password;

        $this->apiReset($tokenX, 'typo@example.com')->assertStatus(422);
        $this->assertSame($otherHash, $other->fresh()->password);
        $this->assertSame('typo@example.com', $other->fresh()->email);

        $this->apiReset($tokenX, 'x@example.com')->assertStatus(200);
        $this->assertSame('x@example.com', $userX->fresh()->email);
    }

    public function test_reset_with_different_email_changes_nothing_for_either_user(): void
    {
        [$userA, $tokenA] = $this->invite('a@example.com');
        $userB = $this->createTrainee(['email' => 'b@example.com']);
        $aBefore = $userA->fresh()->only(['email', 'password', 'email_verified_at']);
        $bBefore = $userB->fresh()->only(['email', 'password', 'email_verified_at']);

        $this->apiReset($tokenA, 'b@example.com')->assertStatus(422);

        $this->assertEquals($aBefore, $userA->fresh()->only(['email', 'password', 'email_verified_at']));
        $this->assertEquals($bBefore, $userB->fresh()->only(['email', 'password', 'email_verified_at']));
        $this->assertSame(0, AuditLog::whereIn('action', ['user.first_password_set', 'auth.password_reset'])->count());

        $this->post(route('password.update'), $this->payloadWeb($tokenA, 'b@example.com'))->assertRedirect();
        $this->assertEquals($bBefore, $userB->fresh()->only(['email', 'password', 'email_verified_at']));
        $this->assertSame('a@example.com', $userA->fresh()->email);
    }

    private function payloadWeb(string $token, string $email): array
    {
        return ['token' => $token, 'email' => $email, 'password' => self::NEW_PASS, 'password_confirmation' => self::NEW_PASS];
    }

    public function test_expired_invitation_token_fails(): void
    {
        [$user, $token] = $this->invite();

        $this->travel(config('auth.passwords.users.expire') + 1)->minutes();

        $this->apiReset($token, 'x@example.com')->assertStatus(422);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertSame(0, AuditLog::where('action', 'user.first_password_set')->count());
    }

    public function test_reused_token_fails(): void
    {
        [, $token] = $this->invite();

        $this->apiReset($token, 'x@example.com')->assertStatus(200);
        $this->apiReset($token, 'x@example.com', 'AnotherPass456!')->assertStatus(422);
    }

    public function test_first_password_set_is_audited_separately_from_later_resets(): void
    {
        [$user, $token, $admin] = $this->invite();
        $created = AuditLog::where('action', 'user.created')->where('entity_id', $user->id)->firstOrFail();
        $this->assertSame($admin->id, $created->metadata['created_by_user_id']);
        $this->assertSame($user->id, $created->metadata['target_user_id']);
        $this->assertSame('trainee', $created->metadata['role']);
        $this->assertStringNotContainsString('x@example.com', json_encode($created->metadata));

        $this->apiReset($token, 'x@example.com')->assertStatus(200);

        $first = AuditLog::where('action', 'user.first_password_set')->where('entity_id', $user->id)->get();
        $this->assertCount(1, $first);
        $audit = $first->first();
        $this->assertSame($user->id, $audit->actor_user_id);
        $this->assertSame($user->id, $audit->metadata['target_user_id']);
        $this->assertSame($admin->id, $audit->metadata['created_by_user_id']);
        $this->assertSame($admin->id, $audit->metadata['invited_by']);
        $this->assertSame('api', $audit->metadata['channel']);
        $this->assertNotNull($audit->metadata['account_created_at']);
        $this->assertNotNull($audit->metadata['set_at']);
        $this->assertSame(0, AuditLog::where('action', 'auth.password_reset')->count());

        $token2 = Password::broker()->createToken($user->fresh());
        $this->post(route('password.update'), $this->payloadWeb($token2, 'x@example.com'))->assertRedirect(route('login'));

        $this->assertSame(1, AuditLog::where('action', 'user.first_password_set')->count());
        $this->assertSame(1, AuditLog::where('action', 'auth.password_reset')->where('entity_id', $user->id)->count());
    }

    public function test_legacy_account_without_created_audit_logs_ordinary_reset(): void
    {
        $user = $this->createTrainee(['email' => 'legacy@example.com']);
        $token = Password::broker()->createToken($user);

        $this->post(route('password.update'), $this->payloadWeb($token, 'legacy@example.com'))->assertRedirect(route('login'));

        $this->assertSame(0, AuditLog::where('action', 'user.first_password_set')->count());
        $this->assertSame(1, AuditLog::where('action', 'auth.password_reset')->where('entity_id', $user->id)->count());
    }

    public function test_authenticated_users_are_redirected_from_guest_reset_routes(): void
    {
        $user = $this->createTrainee(['email_verified_at' => now()]);

        $this->actingAs($user)->get(route('password.reset', ['token' => 'abc']))->assertRedirect();
        $this->actingAs($user)->post(route('password.update'), $this->payloadWeb('abc', 'x@example.com'))->assertRedirect();
    }

    public function test_coach_and_trainee_cannot_create_accounts(): void
    {
        foreach ([$this->createCoach(), $this->createTrainee()] as $actor) {
            Sanctum::actingAs($actor);
            $this->postJson('/api/v1/admin/users', $this->payload())->assertStatus(403);
        }
        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
    }

    public function test_reset_form_email_is_readonly_when_prefilled(): void
    {
        $this->get(route('password.reset', ['token' => 'abc', 'email' => 'x@example.com']))
            ->assertOk()->assertSee('readonly', false);
        $this->get(route('password.reset', ['token' => 'abc']))
            ->assertOk()->assertDontSee('readonly', false);
    }

    public function test_no_token_or_password_leaks_into_flash_old_input_or_audit_metadata(): void
    {
        [, $token] = $this->invite();

        $this->post(route('password.update'), [
            'token' => $token, 'email' => 'x@example.com', 'password' => self::NEW_PASS, 'password_confirmation' => 'Different789!',
        ])->assertSessionHasErrors();
        $session = json_encode(session()->all());
        $this->assertStringNotContainsString($token, $session);
        $this->assertStringNotContainsString(self::NEW_PASS, $session);
        $this->assertStringNotContainsString('Different789!', $session);
        $this->assertNull(session()->getOldInput('password'));
        $this->assertNull(session()->getOldInput('token'));

        $this->post(route('password.update'), $this->payloadWeb($token, 'nobody@example.com'));
        $session = json_encode(session()->all());
        $this->assertStringNotContainsString($token, $session);
        $this->assertStringNotContainsString(self::NEW_PASS, $session);

        $this->apiReset($token, 'x@example.com')->assertStatus(200);

        foreach (AuditLog::all() as $log) {
            $json = json_encode($log->metadata);
            $this->assertStringNotContainsString($token, $json);
            $this->assertStringNotContainsString(self::NEW_PASS, $json);
            $this->assertStringNotContainsString('x@example.com', $json);
        }
    }
}
