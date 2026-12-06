<?php

namespace Tests\Feature;

use App\Enums\Enums\AuthCodePurpose;
use App\Models\AuditLog;
use App\Models\AuthCode;
use App\Models\Role;
use App\Models\User;
use App\Notifications\PasswordResetCodeNotification;
use App\Notifications\VerificationCodeNotification;
use App\Services\Auth\AuthCodeService;
use App\Services\Auth\AuthCodeVerification;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Mail\MailManager;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/** Six-digit email codes: verification, password reset, limits, mail layout and the signed-link result page. */
class AuthCodeFlowTest extends FeatureTestCase
{
    public static string $mailBody = '';

    private function trainee(array $attrs = []): User
    {
        $user = User::factory()->create(array_merge(['email_verified_at' => null, 'is_active' => true], $attrs));
        $user->roles()->attach(Role::where('name', 'trainee')->first()->id);

        return $user;
    }

    /** Issues a code through the service and returns the plaintext (what the mail would carry). */
    private function code(User $user, AuthCodePurpose $purpose = AuthCodePurpose::EMAIL_VERIFICATION): string
    {
        $result = app(AuthCodeService::class)->issue($user, $purpose);
        $this->assertTrue($result->wasIssued());

        return (string) $result->code;
    }

    private function wrong(string $right): string
    {
        return $right === '000000' ? '111111' : '000000';
    }

    private function resetPayload(string $email, string $code, string $password = 'BrandNewPass99'): array
    {
        return ['email' => $email, 'code' => $code, 'password' => $password, 'password_confirmation' => $password];
    }

    private function registerPayload(string $password, string $email = 'pw@example.com'): array
    {
        return ['name' => 'New Trainee', 'email' => $email, 'password' => $password, 'password_confirmation' => $password, 'accept_terms' => true];
    }

    // ---- registration and resend ---------------------------------------------------------------------

    public function test_register_issues_a_code_and_mails_it_synchronously(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/register', $this->registerPayload('Password1234', 'code.reg@example.com'))->assertCreated();

        $user = User::where('email', 'code.reg@example.com')->firstOrFail();
        Notification::assertSentTo($user, VerificationCodeNotification::class, fn ($n) => preg_match('/^\d{6}$/', $n->code) === 1);
        $this->assertSame(1, AuthCode::where('user_id', $user->id)->where('purpose', 'email_verification')->count());
    }

    public function test_register_still_succeeds_when_the_mail_transport_throws(): void
    {
        $this->app->make(MailManager::class)->extend('exploding', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new RuntimeException('smtp down for victim@example.com');
            }

            public function __toString(): string
            {
                return 'exploding';
            }
        });
        config(['mail.default' => 'exploding', 'mail.mailers.exploding' => ['transport' => 'exploding']]);
        Log::spy();

        $this->postJson('/api/v1/auth/register', $this->registerPayload('Password1234', 'victim@example.com'))->assertCreated();

        $user = User::where('email', 'victim@example.com')->firstOrFail();
        $this->assertSame(1, AuthCode::where('user_id', $user->id)->count());
        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context = []): bool {
            return ($context['exception'] ?? null) === RuntimeException::class
                && ! str_contains(json_encode($context), 'victim@example.com');
        })->once();
    }

    public function test_resend_returns_cooldown_data_then_429_with_retry_after(): void
    {
        Notification::fake();
        $user = $this->trainee();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/email/verification-notification')
            ->assertOk()->assertJsonPath('data.resend_available_in', 60);
        Notification::assertSentTo($user, VerificationCodeNotification::class);

        $response = $this->postJson('/api/v1/auth/email/verification-notification')
            ->assertStatus(429)->assertJsonPath('code', 'code_resend_cooldown');
        $this->assertGreaterThan(0, $response->json('retry_after'));
        $this->assertLessThanOrEqual(60, $response->json('retry_after'));
        $this->assertSame((string) $response->json('retry_after'), $response->headers->get('Retry-After'));
        Notification::assertSentToTimes($user, VerificationCodeNotification::class, 1);
    }

    public function test_resend_invalidates_the_previous_code(): void
    {
        $user = $this->trainee();
        $first = $this->code($user);
        $this->travel(61)->seconds();
        $second = $this->code($user);
        Sanctum::actingAs($user);

        if ($first !== $second) {
            $this->postJson('/api/v1/auth/email/verify-code', ['code' => $first])->assertStatus(422);
        }
        $this->postJson('/api/v1/auth/email/verify-code', ['code' => $second])->assertOk();
    }

    public function test_resend_is_capped_at_five_per_hour(): void
    {
        $user = $this->trainee();
        Sanctum::actingAs($user);
        $this->withoutMiddleware(ThrottleRequests::class);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/email/verification-notification')->assertOk();
            $this->travel(61)->seconds();
        }

        $response = $this->postJson('/api/v1/auth/email/verification-notification')->assertStatus(429);
        $this->assertSame('code_resend_cooldown', $response->json('code'));
        $this->assertGreaterThan(60, $response->json('retry_after'));
        $this->assertSame(5, AuthCode::where('user_id', $user->id)->count());

        $this->travel(61)->minutes();
        $this->postJson('/api/v1/auth/email/verification-notification')->assertOk();
    }

    public function test_resend_when_already_verified_is_a_200_without_a_code(): void
    {
        Notification::fake();
        $user = $this->trainee(['email_verified_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/email/verification-notification')
            ->assertOk()->assertJsonPath('message', 'Email already verified.')->assertJsonPath('data.resend_available_in', 0);
        Notification::assertNothingSent();
        $this->assertSame(0, AuthCode::count());
    }

    // ---- verify-code ---------------------------------------------------------------------------------

    public function test_verify_code_requires_authentication(): void
    {
        $this->postJson('/api/v1/auth/email/verify-code', ['code' => '123456'])->assertStatus(401);
    }

    public function test_correct_code_verifies_and_audits_without_the_code(): void
    {
        $user = $this->trainee();
        $code = $this->code($user);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/email/verify-code', ['code' => $code])
            ->assertOk()->assertJsonPath('message', 'Email verified successfully.');

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertTrue(AuditLog::where('action', 'user.email_verified')->where('entity_id', $user->id)->exists());
        $this->assertStringNotContainsString($code, json_encode(AuditLog::all()->toArray()));
        $this->assertNotNull(AuthCode::where('user_id', $user->id)->latest('id')->first()->consumed_at);
    }

    public function test_wrong_code_is_a_422_on_the_code_field_and_counts_an_attempt(): void
    {
        $user = $this->trainee();
        $code = $this->code($user);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/email/verify-code', ['code' => $this->wrong($code)])
            ->assertStatus(422)->assertJsonValidationErrors('code')->assertJsonPath('errors.code.0', 'The code is invalid.');

        $this->assertSame(1, AuthCode::where('user_id', $user->id)->first()->attempts);
        $this->assertNull($user->fresh()->email_verified_at);
        $failure = AuditLog::where('action', 'auth.code_verification_failed')->firstOrFail();
        $this->assertSame(1, $failure->metadata['attempts']);
        $this->assertStringNotContainsString($code, json_encode(AuditLog::all()->toArray()));
    }

    public function test_malformed_code_is_invalid_and_does_not_burn_an_attempt(): void
    {
        $user = $this->trainee();
        $this->code($user);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/email/verify-code', ['code' => 'abc'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/auth/email/verify-code', [])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->assertSame(0, AuthCode::where('user_id', $user->id)->first()->attempts);
    }

    public function test_code_dies_after_five_wrong_attempts_even_if_then_correct(): void
    {
        $user = $this->trainee();
        $code = $this->code($user);
        Sanctum::actingAs($user);
        $this->withoutMiddleware(ThrottleRequests::class);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/email/verify-code', ['code' => $this->wrong($code)])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/email/verify-code', ['code' => $code])
            ->assertStatus(422)->assertJsonPath('errors.code.0', 'Too many attempts. Request a new code.');
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_expired_code_is_rejected_with_its_own_message(): void
    {
        $user = $this->trainee();
        $code = $this->code($user);
        $this->travel(16)->minutes();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/email/verify-code', ['code' => $code])
            ->assertStatus(422)->assertJsonPath('errors.code.0', 'This code has expired. Request a new one.');
    }

    public function test_error_messages_are_localized_in_arabic(): void
    {
        $user = $this->trainee();
        $code = $this->code($user);
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/auth/email/verify-code', ['code' => $this->wrong($code)], ['Accept-Language' => 'ar'])->assertStatus(422);
        $this->assertSame('الرمز غير صحيح.', $response->json('errors.code.0'));
    }

    public function test_a_used_code_cannot_be_reused(): void
    {
        $user = $this->trainee();
        $code = $this->code($user);
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/auth/email/verify-code', ['code' => $code])->assertOk();

        // Unverify again to prove the consumed row (not the verified flag) is what blocks the replay.
        $user->forceFill(['email_verified_at' => null])->save();
        $this->postJson('/api/v1/auth/email/verify-code', ['code' => $code])->assertStatus(422);
    }

    public function test_already_verified_user_gets_200(): void
    {
        $user = $this->trainee(['email_verified_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/email/verify-code', ['code' => '123456'])->assertOk()->assertJsonPath('message', 'Email already verified.');
    }

    public function test_a_code_of_user_a_cannot_verify_user_b(): void
    {
        $a = $this->trainee();
        $b = $this->trainee();
        $codeA = $this->code($a);
        $codeB = $this->code($b);

        Sanctum::actingAs($b);
        if ($codeA !== $codeB) {
            $this->postJson('/api/v1/auth/email/verify-code', ['code' => $codeA])->assertStatus(422);
        }
        $this->assertNull($b->fresh()->email_verified_at);
        $this->assertNull($a->fresh()->email_verified_at);
    }

    public function test_a_password_reset_code_cannot_verify_an_email(): void
    {
        $user = $this->trainee();
        $code = $this->code($user, AuthCodePurpose::PASSWORD_RESET);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/email/verify-code', ['code' => $code])->assertStatus(422);
    }

    public function test_a_second_verify_after_the_row_was_consumed_sees_no_live_code(): void
    {
        // The service verifies inside a transaction on the row (lockForUpdate on PostgreSQL), so two concurrent
        // verifies serialise and the second sees the consumed row.
        $user = $this->trainee();
        $code = $this->code($user);
        $service = app(AuthCodeService::class);

        $this->assertSame('valid', $service->verify($user, AuthCodePurpose::EMAIL_VERIFICATION, $code)->value);
        $this->assertSame('invalid', $service->verify($user, AuthCodePurpose::EMAIL_VERIFICATION, $code)->value);
    }

    public function test_the_stored_value_is_a_hash_not_the_code(): void
    {
        $user = $this->trainee();
        $code = $this->code($user);

        $row = AuthCode::where('user_id', $user->id)->firstOrFail();
        $this->assertNotSame($code, $row->code_hash);
        $this->assertSame(64, strlen($row->code_hash));
        $this->assertArrayNotHasKey('code_hash', $row->toArray());
    }

    public function test_old_rows_of_the_user_are_pruned_on_issue(): void
    {
        $user = $this->trainee();
        $this->code($user);
        $this->travel(25)->hours();
        $this->code($user);

        $this->assertSame(1, AuthCode::where('user_id', $user->id)->count());
    }

    // ---- forgot / reset ------------------------------------------------------------------------------

    public function test_forgot_password_mails_a_code_for_a_known_account_and_is_generic_for_an_unknown_email(): void
    {
        Notification::fake();
        $user = $this->trainee(['email' => 'known@example.com']);

        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'Known@Example.com'])->assertOk();
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])->assertOk();

        $this->assertSame($known->json(), $unknown->json());
        Notification::assertSentTo($user, PasswordResetCodeNotification::class);
        Notification::assertCount(1);
        $this->assertSame(1, AuthCode::count());
        $this->assertSame('password_reset', AuthCode::first()->purpose->value);
    }

    public function test_forgot_password_is_silent_on_cooldown_and_skips_inactive_accounts(): void
    {
        Notification::fake();
        $user = $this->trainee(['email' => 'known@example.com']);
        $inactive = $this->trainee(['email' => 'off@example.com', 'is_active' => false]);

        $first = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'known@example.com'])->assertOk();
        $second = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'known@example.com'])->assertOk();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'off@example.com'])->assertOk();

        $this->assertSame($first->json(), $second->json());
        Notification::assertSentToTimes($user, PasswordResetCodeNotification::class, 1);
        Notification::assertNothingSentTo($inactive);
    }

    public function test_forgot_password_honours_the_response_time_floor(): void
    {
        config(['auth_codes.forgot_password_min_response_ms' => 300]);

        $start = hrtime(true);
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])->assertOk();

        $this->assertGreaterThanOrEqual(290, (hrtime(true) - $start) / 1_000_000);
    }

    public function test_reset_with_a_code_changes_the_password_revokes_tokens_and_audits(): void
    {
        $user = $this->trainee(['email' => 'reset@example.com']);
        $user->createToken('device');
        $code = $this->code($user, AuthCodePurpose::PASSWORD_RESET);

        $this->postJson('/api/v1/auth/reset-password', $this->resetPayload('reset@example.com', $code))
            ->assertOk()->assertJsonPath('message', 'Password has been reset.');

        $user->refresh();
        $this->assertTrue(Hash::check('BrandNewPass99', $user->password));
        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(AuditLog::where('action', 'auth.password_reset_by_code')->where('entity_id', $user->id)->exists());
        $this->assertStringNotContainsString($code, json_encode(AuditLog::all()->toArray()));

        // Single use.
        $this->postJson('/api/v1/auth/reset-password', $this->resetPayload('reset@example.com', $code, 'AnotherPass1234'))
            ->assertStatus(422)->assertJsonValidationErrors('code');
    }

    public function test_reset_with_unknown_email_and_wrong_code_give_the_same_error(): void
    {
        $user = $this->trainee(['email' => 'reset@example.com']);
        $code = $this->code($user, AuthCodePurpose::PASSWORD_RESET);

        $unknown = $this->postJson('/api/v1/auth/reset-password', $this->resetPayload('ghost@example.com', '123456'))->assertStatus(422);
        $wrong = $this->postJson('/api/v1/auth/reset-password', $this->resetPayload('reset@example.com', $this->wrong($code)))->assertStatus(422);

        $this->assertSame($unknown->json(), $wrong->json());
        $this->assertFalse(Hash::check('BrandNewPass99', $user->fresh()->password));
    }

    public function test_reset_code_dies_after_five_wrong_attempts(): void
    {
        $user = $this->trainee(['email' => 'reset@example.com']);
        $code = $this->code($user, AuthCodePurpose::PASSWORD_RESET);
        $this->withoutMiddleware(ThrottleRequests::class);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/reset-password', $this->resetPayload('reset@example.com', $this->wrong($code)))->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/reset-password', $this->resetPayload('reset@example.com', $code))
            ->assertStatus(422)->assertJsonPath('errors.code.0', 'The code is invalid.');
        $this->assertFalse(Hash::check('BrandNewPass99', $user->fresh()->password));
    }

    public function test_reset_with_an_email_verification_code_is_rejected(): void
    {
        $user = $this->trainee(['email' => 'reset@example.com']);
        $code = $this->code($user, AuthCodePurpose::EMAIL_VERIFICATION);

        $this->postJson('/api/v1/auth/reset-password', $this->resetPayload('reset@example.com', $code))->assertStatus(422);
    }

    public function test_legacy_token_reset_still_works(): void
    {
        $user = $this->trainee(['email' => 'legacy@example.com']);
        $token = Password::createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'legacy@example.com', 'token' => $token, 'password' => 'BrandNewPass99', 'password_confirmation' => 'BrandNewPass99',
        ])->assertOk();

        $this->assertTrue(Hash::check('BrandNewPass99', $user->fresh()->password));
    }

    public function test_reset_requires_a_token_or_a_code(): void
    {
        $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'x@example.com', 'password' => 'BrandNewPass99', 'password_confirmation' => 'BrandNewPass99',
        ])->assertStatus(422)->assertJsonValidationErrors(['token', 'code']);
    }

    // ---- mail layout ----------------------------------------------------------------------------------

    private function renderMail(User $user, BaseNotification $notification): string
    {
        app()->setLocale($user->preferredLocale());
        $mail = $notification->toMail($user);
        $html = view($mail->view[0], $mail->viewData)->render();
        app()->setLocale('en');

        return $html;
    }

    public function test_arabic_code_mail_is_rtl_without_hardcoded_left_alignment(): void
    {
        $user = $this->trainee(['locale' => 'ar', 'name' => 'Ali']);
        $html = $this->renderMail($user, new VerificationCodeNotification('123456'));

        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertStringContainsString('lang="ar"', $html);
        $this->assertStringNotContainsString('text-align: left', $html);
        $this->assertStringContainsString('123456', $html);
    }

    public function test_english_code_mail_is_ltr_and_carries_the_code_and_expiry(): void
    {
        $user = $this->trainee(['locale' => 'en', 'name' => 'Ali']);
        $html = $this->renderMail($user, new PasswordResetCodeNotification('654321'));

        $this->assertStringContainsString('dir="ltr"', $html);
        $this->assertStringContainsString('654321', $html);
        $this->assertStringContainsString('15 minutes', $html);
        $this->assertStringNotContainsString('dir="rtl"', $html);
    }

    // ---- signed link page -------------------------------------------------------------------------------

    private function link(User $user, ?string $hash = null, int $minutes = 60): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes($minutes), ['id' => $user->id, 'hash' => $hash ?? sha1($user->email)]);
    }

    public function test_link_in_a_browser_renders_the_verified_page_in_both_languages(): void
    {
        $user = $this->trainee();

        $response = $this->get($this->link($user))->assertOk();
        $response->assertSee('Email verified', false)->assertSee('dir="rtl"', false)->assertSee('lang="ar"', false)
            ->assertSee('Open the One More Rep app', false);
        $this->assertStringContainsString('text/html', (string) $response->headers->get('Content-Type'));
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertTrue(AuditLog::where('action', 'user.email_verified')->where('entity_id', $user->id)->exists());
    }

    public function test_link_in_a_browser_when_already_verified(): void
    {
        $user = $this->trainee(['email_verified_at' => now()]);

        $this->get($this->link($user))->assertOk()->assertSee('Email already verified', false);
    }

    public function test_link_in_a_browser_with_a_wrong_hash_or_bad_signature_is_the_invalid_page(): void
    {
        $user = $this->trainee();

        $this->get($this->link($user, sha1('other@example.com')))->assertStatus(403)->assertSee('This link is not valid', false);
        $this->get("/api/v1/auth/email/verify/{$user->id}/".sha1($user->email))->assertStatus(403)->assertSee('This link is not valid', false);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_link_in_a_browser_with_an_expired_signature_is_the_expired_page(): void
    {
        $user = $this->trainee();
        $url = $this->link($user, null, 5);
        $this->travel(10)->minutes();

        $this->get($url)->assertStatus(410)->assertSee('This link has expired', false)->assertSee('request a new verification code', false);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_link_for_an_api_client_keeps_the_json_contract(): void
    {
        $user = $this->trainee();

        $this->getJson($this->link($user))->assertOk()->assertJsonPath('message', 'Email verified successfully.');
        $this->getJson($this->link($user))->assertOk()->assertJsonPath('message', 'Email already verified.');
        $this->getJson($this->link($user, sha1('x')))->assertStatus(403);
        $expired = $this->link($user, null, 1);
        $this->travel(5)->minutes();
        $this->getJson($expired)->assertStatus(403);
    }

    // ---- Password::uncompromised -------------------------------------------------------------------------

    public function test_a_pwned_password_is_rejected_in_english_and_arabic(): void
    {
        $password = 'Password1234';
        $this->fakePwnedPasswords(substr(strtoupper(sha1($password)), 5).":9999\r\n0000000000000000000000000000000000A:1");

        $this->postJson('/api/v1/auth/register', $this->registerPayload($password))
            ->assertStatus(422)->assertJsonPath('errors.password.0', 'The given password has appeared in a data leak. Please choose a different password.');

        $ar = $this->postJson('/api/v1/auth/register', $this->registerPayload($password), ['Accept-Language' => 'ar'])
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->assertStringContainsString('تسريب', (string) $ar->json('errors.password.0'));
        $this->assertSame(0, User::where('email', 'pw@example.com')->count());
    }

    public function test_pwned_password_is_rejected_on_both_reset_paths(): void
    {
        $password = 'Password1234';
        $user = $this->trainee(['email' => 'reset@example.com']);
        $code = $this->code($user, AuthCodePurpose::PASSWORD_RESET);
        $token = Password::createToken($user);
        $this->fakePwnedPasswords(substr(strtoupper(sha1($password)), 5).':50');

        $this->postJson('/api/v1/auth/reset-password', $this->resetPayload('reset@example.com', $code, $password))
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/auth/reset-password', ['email' => 'reset@example.com', 'token' => $token, 'password' => $password, 'password_confirmation' => $password])
            ->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_registration_passes_when_the_pwned_service_is_down(): void
    {
        foreach ([500, 503] as $i => $status) {
            $this->fakePwnedPasswords('boom', $status);
            $this->postJson('/api/v1/auth/register', $this->registerPayload('Password1234', "down{$i}@example.com"))->assertCreated();
        }

        Http::swap(new HttpFactory);
        Http::fake(['api.pwnedpasswords.com/*' => fn () => throw new ConnectionException('timeout')]);
        $this->postJson('/api/v1/auth/register', $this->registerPayload('Password1234', 'down9@example.com'))->assertCreated();
    }

    // ---- security review additions -----------------------------------------------------------------------

    public function test_reset_returns_the_generic_message_for_expired_codes_too(): void
    {
        $user = $this->trainee(['email' => 'reset@example.com']);
        $code = $this->code($user, AuthCodePurpose::PASSWORD_RESET);
        $this->travel(16)->minutes();

        $this->postJson('/api/v1/auth/reset-password', $this->resetPayload('reset@example.com', $code))
            ->assertStatus(422)->assertJsonPath('errors.code.0', 'The code is invalid.');
    }

    public function test_a_live_reset_code_of_a_deactivated_or_deleted_account_gets_the_generic_422(): void
    {
        $inactive = $this->trainee(['email' => 'off@example.com']);
        $deleted = $this->trainee(['email' => 'gone@example.com']);
        $codeOff = $this->code($inactive, AuthCodePurpose::PASSWORD_RESET);
        $codeGone = $this->code($deleted, AuthCodePurpose::PASSWORD_RESET);
        $inactive->forceFill(['is_active' => false])->save();
        $deleted->forceFill(['is_active' => false, 'account_deleted_at' => now()])->save();

        $unknown = $this->postJson('/api/v1/auth/reset-password', $this->resetPayload('ghost@example.com', '123456'))->assertStatus(422);
        $a = $this->postJson('/api/v1/auth/reset-password', $this->resetPayload('off@example.com', $codeOff))->assertStatus(422);
        $b = $this->postJson('/api/v1/auth/reset-password', $this->resetPayload('gone@example.com', $codeGone))->assertStatus(422);

        $this->assertSame($unknown->json(), $a->json());
        $this->assertSame($unknown->json(), $b->json());
        $this->assertFalse(Hash::check('BrandNewPass99', $inactive->fresh()->password));
    }

    public function test_user_a_code_with_user_b_email_fails_on_reset(): void
    {
        $a = $this->trainee(['email' => 'a@example.com']);
        $b = $this->trainee(['email' => 'b@example.com']);
        $codeA = $this->code($a, AuthCodePurpose::PASSWORD_RESET);
        $codeB = $this->code($b, AuthCodePurpose::PASSWORD_RESET);

        if ($codeA !== $codeB) {
            $this->postJson('/api/v1/auth/reset-password', $this->resetPayload('b@example.com', $codeA))->assertStatus(422);
        }
        $this->assertFalse(Hash::check('BrandNewPass99', $b->fresh()->password));
        $this->assertFalse(Hash::check('BrandNewPass99', $a->fresh()->password));
    }

    public function test_a_tampered_expires_on_the_verify_link_is_the_invalid_page(): void
    {
        $user = $this->trainee();
        $url = $this->link($user, null, 1);
        $this->travel(5)->minutes();
        $tampered = preg_replace('/expires=\d+/', 'expires='.now()->addDay()->timestamp, $url);
        $this->assertNotSame($url, $tampered);

        $this->get($tampered)->assertStatus(403)->assertSee('This link is not valid', false);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    /** @return array<string, array{AuthCodePurpose}> */
    public static function purposes(): array
    {
        return ['email verification' => [AuthCodePurpose::EMAIL_VERIFICATION], 'password reset' => [AuthCodePurpose::PASSWORD_RESET]];
    }

    #[DataProvider('purposes')]
    public function test_the_daily_failed_attempt_cap_blocks_verify_and_issue(AuthCodePurpose $purpose): void
    {
        $user = $this->trainee();
        $service = app(AuthCodeService::class);

        // Two codes with five wrong attempts each: ten failures in 24 h.
        for ($i = 0; $i < 2; $i++) {
            $code = $this->code($user, $purpose);
            for ($j = 0; $j < 5; $j++) {
                $this->assertSame(AuthCodeVerification::Invalid, $service->verify($user, $purpose, $this->wrong($code)));
            }
            $this->travel(61)->seconds();
        }

        $this->assertFalse($service->issue($user, $purpose)->wasIssued());
        $this->assertGreaterThan(0, $service->issue($user, $purpose)->retryAfter);
        $this->assertSame(AuthCodeVerification::TooManyAttempts, $service->verify($user, $purpose, '123456'));

        // After the window the account is usable again.
        $this->travel(25)->hours();
        $fresh = $this->code($user, $purpose);
        $this->assertSame(AuthCodeVerification::Valid, $service->verify($user, $purpose, $fresh));
    }

    #[DataProvider('purposes')]
    public function test_the_daily_issue_cap_blocks_issue(AuthCodePurpose $purpose): void
    {
        $user = $this->trainee();
        $service = app(AuthCodeService::class);

        for ($i = 0; $i < 10; $i++) {
            $this->assertTrue($service->issue($user, $purpose)->wasIssued());
            $this->travel(2)->hours();
        }

        $blocked = $service->issue($user, $purpose);
        $this->assertFalse($blocked->wasIssued());
        $this->assertGreaterThan(0, $blocked->retryAfter);
    }

    public function test_the_daily_issue_cap_gives_429_on_resend_and_stays_silent_on_forgot(): void
    {
        Notification::fake();
        $user = $this->trainee(['email' => 'cap@example.com']);
        Sanctum::actingAs($user);
        $this->withoutMiddleware(ThrottleRequests::class);
        $service = app(AuthCodeService::class);

        for ($i = 0; $i < 10; $i++) {
            $service->issue($user, AuthCodePurpose::EMAIL_VERIFICATION);
            $service->issue($user, AuthCodePurpose::PASSWORD_RESET);
            $this->travel(2)->hours();
        }

        $this->postJson('/api/v1/auth/email/verification-notification')
            ->assertStatus(429)->assertJsonPath('code', 'code_resend_cooldown')->assertHeader('Retry-After');
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'cap@example.com'])->assertOk();
        Notification::assertNothingSent();
    }

    public function test_on_mail_failure_neither_the_response_nor_the_log_contains_the_code(): void
    {
        $this->app->make(MailManager::class)->extend('capturing', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                AuthCodeFlowTest::$mailBody = $message->toString();

                throw new RuntimeException('smtp down');
            }

            public function __toString(): string
            {
                return 'capturing';
            }
        });
        config(['mail.default' => 'capturing', 'mail.mailers.capturing' => ['transport' => 'capturing']]);
        Log::spy();
        $user = $this->trainee(['email' => 'fail@example.com']);
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/auth/email/verification-notification')->assertOk();

        // The captured mail body proves the code existed; it must not appear anywhere the client or the log can see.
        $this->assertSame(1, preg_match('/>\s*(\d{6})\s*</', quoted_printable_decode(self::$mailBody), $m));
        $code = $m[1];
        $this->assertStringNotContainsString($code, $response->getContent());
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context = []) => ! str_contains($message.json_encode($context), $code))->once();
        $this->assertStringNotContainsString($code, json_encode(AuditLog::all()->toArray()));
    }
}
