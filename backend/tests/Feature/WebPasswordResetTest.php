<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordResetCodeNotification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsers;

class WebPasswordResetTest extends FeatureTestCase
{
    use CreatesUsers;

    private function resetPayload(string $token, string $email, string $password = 'BrandNewPass123!', ?string $confirmation = null): array
    {
        return [
            'token' => $token,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $confirmation ?? $password,
        ];
    }

    /**
     * Render the reset URL while a forged-Host request is bound to the URL
     * generator, as happens when the mail is built inside a real request.
     */
    private function renderUrlUnderForgedHost(ResetPassword $notification, User $user): string
    {
        $url = $this->app['url'];
        $original = $this->app['request'];
        $url->setRequest(Request::create('http://evil.test/forgot-password', 'POST'));

        try {
            return $notification->toMail($user)->actionUrl;
        } finally {
            $url->setRequest($original);
        }
    }

    private function capturedToken(User $user): string
    {
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        return (string) $token;
    }

    public function test_forgot_form_renders_and_login_links_to_it(): void
    {
        $this->get(route('password.request'))->assertOk()->assertSee('Send Reset Link');
        $this->get(route('login'))->assertOk()->assertSee(route('password.request'), false);
    }

    public function test_forgot_response_is_identical_for_existing_and_unknown_emails(): void
    {
        Notification::fake();
        $user = $this->createTrainee(['email' => 'known@example.com']);

        $known = $this->from('/forgot-password')->post(route('password.email'), ['email' => 'known@example.com']);
        $unknown = $this->from('/forgot-password')->post(route('password.email'), ['email' => 'nobody@example.com']);

        $known->assertRedirect('/forgot-password')->assertSessionHas('status');
        $unknown->assertRedirect('/forgot-password')->assertSessionHas('status');
        $this->assertSame(session('status'), $known->getSession()->get('status'));
        $this->assertSame($known->getSession()->get('status'), $unknown->getSession()->get('status'));
        $known->assertSessionHasNoErrors();
        $unknown->assertSessionHasNoErrors();

        Notification::assertSentToTimes($user, ResetPassword::class, 1);
        Notification::assertCount(1);
    }

    public function test_reset_form_prefills_email_and_carries_token(): void
    {
        $this->get('/reset-password/abc123?email=prefill@example.com')
            ->assertOk()
            ->assertSee('value="prefill@example.com"', false)
            ->assertSee('name="token" value="abc123"', false);
    }

    public function test_valid_token_resets_password_verifies_email_and_revokes_api_tokens(): void
    {
        $user = $this->createTrainee(['email' => 'web@example.com', 'email_verified_at' => null]);
        $user->createToken('mobile');
        $user->createToken('tablet');
        $token = Password::broker()->createToken($user);

        $this->post(route('password.update'), $this->resetPayload($token, 'WEB@example.com'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status')
            ->assertSessionHasNoErrors();

        $this->assertStringContainsString('mobile app', session('status'));

        $user->refresh();
        $this->assertTrue(Hash::check('BrandNewPass123!', $user->password));
        $this->assertNotNull($user->email_verified_at);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $user->id,
            'action' => 'auth.password_reset',
            'entity_id' => $user->id,
        ]);
    }

    public function test_token_is_single_use(): void
    {
        $user = $this->createTrainee(['email' => 'once@example.com']);
        $token = Password::broker()->createToken($user);

        $this->post(route('password.update'), $this->resetPayload($token, 'once@example.com'))
            ->assertRedirect(route('login'));

        $this->post(route('password.update'), $this->resetPayload($token, 'once@example.com', 'AnotherPass456!'))
            ->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('BrandNewPass123!', $user->fresh()->password));
    }

    public function test_expired_token_fails(): void
    {
        $user = $this->createTrainee(['email' => 'late@example.com']);
        $token = Password::broker()->createToken($user);

        $this->travel(config('auth.passwords.users.expire') + 1)->minutes();

        $this->post(route('password.update'), $this->resetPayload($token, 'late@example.com'))
            ->assertSessionHasErrors('email');

        $this->assertFalse(Hash::check('BrandNewPass123!', $user->fresh()->password));
    }

    public function test_invalid_token_and_unknown_email_give_the_same_generic_error(): void
    {
        $user = $this->createTrainee(['email' => 'real@example.com']);

        $badToken = $this->post(route('password.update'), $this->resetPayload('nope', 'real@example.com'));
        $unknown = $this->post(route('password.update'), $this->resetPayload('nope', 'ghost@example.com'));

        $badToken->assertSessionHasErrors('email');
        $unknown->assertSessionHasErrors('email');
        $this->assertSame(
            $badToken->getSession()->get('errors')->first('email'),
            $unknown->getSession()->get('errors')->first('email')
        );
        $this->assertFalse(Hash::check('BrandNewPass123!', $user->fresh()->password));
    }

    public function test_weak_password_and_mismatched_confirmation_return_session_errors_without_leaking_secrets(): void
    {
        $user = $this->createTrainee(['email' => 'weak@example.com']);
        $token = Password::broker()->createToken($user);
        $original = $user->password;

        $weak = $this->post(route('password.update'), $this->resetPayload($token, 'weak@example.com', 'short'));
        $weak->assertSessionHasErrors('password');
        $this->assertNull(session()->getOldInput('token'));
        $this->assertNull(session()->getOldInput('password'));

        $this->post(route('password.update'), $this->resetPayload($token, 'weak@example.com', 'BrandNewPass123!', 'Different123!'))
            ->assertSessionHasErrors('password');

        $this->assertSame($original, $user->fresh()->password);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'weak@example.com']);
    }

    public function test_admin_created_account_sets_first_password_on_web_then_logs_in_via_api(): void
    {
        Notification::fake();
        Sanctum::actingAs($this->createSuperAdmin());
        $this->postJson('/api/v1/admin/users', ['name' => 'Fresh Trainee', 'email' => 'fresh@example.com', 'email_confirmation' => 'fresh@example.com', 'role' => 'trainee'])
            ->assertStatus(201);

        $user = User::where('email', 'fresh@example.com')->firstOrFail();
        $token = $this->capturedToken($user);

        // Drop the admin's Sanctum identity: the new user visits the web page as a guest.
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        $this->post(route('password.update'), $this->resetPayload($token, 'fresh@example.com'))
            ->assertRedirect(route('login'));

        $this->assertNotNull($user->fresh()->email_verified_at);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', [
            'email' => 'fresh@example.com',
            'password' => 'BrandNewPass123!',
            'device_name' => 'mobile',
        ])->assertStatus(200);
    }

    public function test_reset_mail_url_builds_and_points_at_the_web_page(): void
    {
        Notification::fake();
        $user = $this->createTrainee(['email' => 'mail@example.com']);

        $this->post('/forgot-password', ['email' => 'mail@example.com'])->assertRedirect();

        $token = $this->capturedToken($user);
        $notification = new ResetPassword($token);
        $rendered = $notification->toMail($user);

        $expected = url('/reset-password/'.$token).'?email='.urlencode('mail@example.com');
        $this->assertSame($expected, $rendered->actionUrl);
        $this->assertStringContainsString('/reset-password/'.$token, (string) $rendered->render());

        $this->get($expected)->assertOk()->assertSee('name="token" value="'.$token.'"', false);
    }

    public function test_admin_provisioning_mail_url_renders(): void
    {
        Notification::fake();
        Sanctum::actingAs($this->createSuperAdmin());
        $this->postJson('/api/v1/admin/users', ['name' => 'Mail Coach', 'email' => 'coachmail@example.com', 'email_confirmation' => 'coachmail@example.com', 'role' => 'coach'])
            ->assertStatus(201);

        $user = User::where('email', 'coachmail@example.com')->firstOrFail();
        $token = $this->capturedToken($user);

        $this->assertSame(
            url('/reset-password/'.$token).'?email='.urlencode('coachmail@example.com'),
            (new ResetPassword($token))->toMail($user)->actionUrl
        );
    }

    public function test_forgot_password_post_is_throttled(): void
    {
        Notification::fake();
        $last = null;

        for ($i = 0; $i < 5; $i++) {
            $last = $this->post(route('password.email'), ['email' => 'spam@example.com'])->getStatusCode();
        }

        $this->assertSame(429, $last);
    }

    public function test_authenticated_users_are_redirected_away_from_guest_pages(): void
    {
        $user = $this->createCoach(['email_verified_at' => now()]);

        $this->actingAs($user)->get(route('password.request'))->assertRedirect();
        $this->actingAs($user)->get('/reset-password/sometoken')->assertRedirect();
        $this->actingAs($user)->post(route('password.email'), ['email' => 'x@example.com'])->assertRedirect();
        $this->actingAs($user)->post(route('password.update'), $this->resetPayload('t', 'x@example.com'))->assertRedirect();
    }

    public function test_reset_links_use_app_url_even_with_a_forged_host_header(): void
    {
        Notification::fake();
        $user = $this->createTrainee(['email' => 'host@example.com']);

        $this->withHeader('Host', 'evil.test')->post(route('password.email'), ['email' => 'host@example.com']);
        $this->withHeader('Host', 'evil.test')->postJson('/api/v1/auth/forgot-password', ['email' => 'host@example.com'])
            ->assertStatus(200);

        $urls = [];
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user, &$urls) {
            $urls[] = $this->renderUrlUnderForgedHost($notification, $user);

            return true;
        });

        $this->assertNotEmpty($urls);
        foreach ($urls as $url) {
            $this->assertStringStartsWith(rtrim(config('app.url'), '/').'/reset-password/', $url);
            $this->assertStringNotContainsString('evil.test', $url);
        }
    }

    public function test_admin_provisioning_mail_uses_app_url_with_a_forged_host_header(): void
    {
        Notification::fake();
        Sanctum::actingAs($this->createSuperAdmin());

        $this->withHeader('Host', 'evil.test')->postJson('/api/v1/admin/users', ['name' => 'Host Coach', 'email' => 'hostcoach@example.com', 'email_confirmation' => 'hostcoach@example.com', 'role' => 'coach'])
            ->assertStatus(201);

        $user = User::where('email', 'hostcoach@example.com')->firstOrFail();
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $url = $this->renderUrlUnderForgedHost($notification, $user);
            $this->assertStringStartsWith(rtrim(config('app.url'), '/').'/reset-password/', $url);
            $this->assertStringNotContainsString('evil.test', $url);

            return true;
        });
    }

    public function test_api_forgot_response_is_identical_for_known_and_unknown_emails(): void
    {
        Notification::fake();
        $user = $this->createTrainee(['email' => 'apiknown@example.com']);

        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'apiknown@example.com']);
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'apiunknown@example.com']);

        $this->assertSame($known->getStatusCode(), $unknown->getStatusCode());
        $this->assertSame($known->getContent(), $unknown->getContent());
        Notification::assertSentToTimes($user, PasswordResetCodeNotification::class, 1);
        Notification::assertCount(1);
    }

    public function test_successful_reset_deletes_the_users_database_sessions_only(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->createTrainee(['email' => 'sess@example.com']);
        $other = $this->createTrainee();

        foreach ([[$user->id, 'mine'], [$other->id, 'theirs']] as [$userId, $id]) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $userId, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => 'x', 'last_activity' => time()]);
        }

        $token = Password::broker()->createToken($user);
        $this->post(route('password.update'), $this->resetPayload($token, 'sess@example.com'))->assertRedirect(route('login'));

        $this->assertDatabaseMissing('sessions', ['id' => 'mine']);
        $this->assertDatabaseHas('sessions', ['id' => 'theirs']);
    }

    public function test_inactive_user_cannot_reset_and_nothing_changes(): void
    {
        $user = $this->createTrainee(['email' => 'inactive@example.com', 'is_active' => false]);
        $original = $user->password;
        $token = Password::broker()->createToken($user);

        $this->post(route('password.update'), $this->resetPayload($token, 'inactive@example.com'))
            ->assertSessionHasErrors('email');

        $this->postJson('/api/v1/auth/reset-password', $this->resetPayload($token, 'inactive@example.com'))
            ->assertStatus(422);

        $this->assertSame($original, $user->fresh()->password);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'inactive@example.com']);
    }

    public function test_guest_password_pages_send_a_no_referrer_policy(): void
    {
        $this->get(route('password.request'))->assertSee('<meta name="referrer" content="no-referrer">', false);
        $this->get('/reset-password/sometoken')->assertSee('<meta name="referrer" content="no-referrer">', false);
    }
}
