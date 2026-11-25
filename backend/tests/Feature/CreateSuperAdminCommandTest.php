<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;
use Laravel\Sanctum\Sanctum;

/**
 * Regression (2026-11-22): user:create-super-admin passed email_verified_at and is_active to User::create(), but
 * neither is mass assignable, so they were silently dropped and the new super admin was unverified: 403
 * email_not_verified on every admin API route and logged out of the web console.
 */
class CreateSuperAdminCommandTest extends FeatureTestCase
{
    // Obviously fake fixture value: never reuse a real account password in tests.
    private const PASSWORD = 'FixtureOnlyPass123';

    private function runCommand(string $email, string $password = self::PASSWORD, ?string $confirm = null): PendingCommand
    {
        return $this->artisan('user:create-super-admin', ['--name' => 'Staging Admin', '--email' => $email])
            ->expectsQuestion('Password (min 10 chars, letters and numbers)', $password)
            ->expectsQuestion('Confirm password', $confirm ?? $password);
    }

    public function test_creates_a_verified_active_super_admin_with_a_hashed_password(): void
    {
        $this->runCommand('  Admin@Staging.Test ')->expectsOutput('Super admin created successfully.')->assertSuccessful();

        $user = User::query()->where('email', 'admin@staging.test')->firstOrFail();
        $this->assertNotNull($user->email_verified_at, 'super admin must be created email-verified');
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue((bool) $user->is_active);
        $this->assertTrue($user->isSuperAdmin());
        $this->assertNotSame(self::PASSWORD, $user->getAuthPassword());
        $this->assertTrue(Hash::check(self::PASSWORD, $user->getAuthPassword()));

        $audit = AuditLog::query()->where('action', 'user.super_admin_created')->where('entity_id', $user->id)->firstOrFail();
        $this->assertSame('console', $audit->metadata['source']);
        $this->assertStringNotContainsString(self::PASSWORD, json_encode($audit->metadata));
    }

    public function test_created_super_admin_can_use_the_admin_api_and_web_console(): void
    {
        $this->runCommand('admin@staging.test')->assertSuccessful();
        $user = User::query()->where('email', 'admin@staging.test')->firstOrFail();

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/admin/users')->assertOk();

        $this->actingAs($user, 'web')->get('/admin/payments')->assertOk();
    }

    public function test_duplicate_email_is_rejected_without_changes(): void
    {
        $this->runCommand('admin@staging.test')->assertSuccessful();
        $this->runCommand('ADMIN@staging.test')->assertFailed();

        $this->assertSame(1, User::query()->whereRaw('lower(email) = ?', ['admin@staging.test'])->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'user.super_admin_created')->count());
    }

    public function test_mismatched_or_weak_passwords_create_nothing(): void
    {
        $this->runCommand('a@staging.test', self::PASSWORD, 'Different2026x')->expectsOutput('Passwords do not match.')->assertFailed();
        $this->runCommand('b@staging.test', 'short1')->assertFailed();
        $this->runCommand('c@staging.test', 'onlyletterslong')->assertFailed();

        $this->assertSame(0, User::query()->whereIn('email', ['a@staging.test', 'b@staging.test', 'c@staging.test'])->count());
    }
}
