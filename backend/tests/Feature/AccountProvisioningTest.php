<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsers;

class AccountProvisioningTest extends FeatureTestCase
{
    use CreatesUsers;

    private function payload(array $overrides = []): array
    {
        $data = array_merge([
            'name' => 'New Person',
            'email' => 'new.person@example.com',
            'role' => 'coach',
        ], $overrides);

        return array_merge(['email_confirmation' => $data['email']], $data);
    }

    /** Owner decision G supersedes "public registration is disabled": trainees may register, coaches and admins may not. */
    public function test_public_registration_never_creates_a_coach_or_admin(): void
    {
        foreach (['coach', 'super_admin'] as $role) {
            $this->postJson('/api/v1/auth/register', [
                'name' => 'Test User',
                'email' => 'public@example.com',
                'password' => 'Password123!',
                'password_confirmation' => 'Password123!',
                'accept_terms' => true,
                'role' => $role,
            ])->assertStatus(422)->assertJsonValidationErrors('role');
        }

        $this->assertDatabaseMissing('users', ['email' => 'public@example.com']);
    }

    /** QA D3 (2026-11-11): an admin-created trainee's profile zone equals the account zone. */
    public function test_admin_created_trainee_profile_gets_the_account_timezone(): void
    {
        Notification::fake();
        Sanctum::actingAs($this->createSuperAdmin());

        $this->postJson('/api/v1/admin/users', $this->payload([
            'email' => 'zone.trainee@example.com',
            'role' => 'trainee',
            'timezone' => 'Asia/Dubai',
        ]))->assertStatus(201);

        $user = User::where('email', 'zone.trainee@example.com')->firstOrFail();
        $this->assertSame('Asia/Dubai', $user->timezone);
        $this->assertSame('Asia/Dubai', $user->traineeProfile->timezone);
    }

    public function test_admin_creates_coach_and_trainee_accounts(): void
    {
        Notification::fake();
        $admin = $this->createSuperAdmin();
        Sanctum::actingAs($admin);

        foreach (['coach' => 'coach@example.com', 'trainee' => 'trainee@example.com'] as $role => $email) {
            $response = $this->postJson('/api/v1/admin/users', $this->payload([
                'email' => '  '.strtoupper($email).' ',
                'role' => $role,
                'locale' => 'ar',
            ]))->assertStatus(201)
                ->assertJsonPath('data.email', $email)
                ->assertJsonPath('data.email_verified_at', null)
                ->assertJsonPath('data.is_active', true)
                ->assertJsonPath('data.locale', 'ar')
                ->assertJsonPath('data.roles', [$role])
                ->assertJsonPath('meta.reset_link_sent', true);

            $this->assertArrayNotHasKey('token', $response->json());

            $user = User::where('email', $email)->firstOrFail();
            $this->assertNull($user->email_verified_at);
            $this->assertDatabaseHas($role === 'coach' ? 'coach_profiles' : 'trainee_profiles', ['user_id' => $user->id]);
            $this->assertDatabaseMissing($role === 'coach' ? 'trainee_profiles' : 'coach_profiles', ['user_id' => $user->id]);
            $this->assertSame([$role], $user->roles->pluck('name')->all());
            Notification::assertSentTo($user, ResetPassword::class);

            $audit = AuditLog::where('action', 'user.created')->where('entity_id', $user->id)->firstOrFail();
            $this->assertSame($admin->id, $audit->actor_user_id);
            $this->assertSame($user->id, $audit->metadata['target_user_id']);
            $this->assertSame($role, $audit->metadata['role']);
            $this->assertStringNotContainsString($email, json_encode($audit->metadata));
        }
    }

    public function test_client_cannot_supply_password_or_privileged_fields(): void
    {
        Sanctum::actingAs($this->createSuperAdmin());

        foreach (['password' => 'Password123!', 'password_confirmation' => 'x', 'is_active' => false, 'email_verified_at' => now()->toDateTimeString(), 'roles' => ['super_admin'], 'user_id' => 1] as $field => $value) {
            $this->postJson('/api/v1/admin/users', $this->payload([$field => $value]))
                ->assertStatus(422)->assertJsonValidationErrors($field);
        }

        $this->assertDatabaseMissing('users', ['email' => 'new.person@example.com']);
    }

    public function test_non_admins_and_guests_cannot_create_accounts(): void
    {
        $this->postJson('/api/v1/admin/users', $this->payload())->assertStatus(401);

        foreach ([$this->createCoach(), $this->createTrainee()] as $actor) {
            Sanctum::actingAs($actor);
            $this->postJson('/api/v1/admin/users', $this->payload())->assertStatus(403);
        }

        $this->assertDatabaseMissing('users', ['email' => 'new.person@example.com']);
    }

    public function test_super_admin_role_and_duplicate_email_are_rejected(): void
    {
        $this->createCoach(['email' => 'taken@example.com']);
        Sanctum::actingAs($this->createSuperAdmin());

        $this->postJson('/api/v1/admin/users', $this->payload(['role' => 'super_admin']))
            ->assertStatus(422)->assertJsonValidationErrors('role');
        $this->postJson('/api/v1/admin/users', $this->payload(['email' => 'TAKEN@Example.com']))
            ->assertStatus(422)->assertJsonValidationErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'new.person@example.com']);
    }

    public function test_new_user_sets_password_via_reset_flow_is_verified_and_can_log_in(): void
    {
        Notification::fake();
        Sanctum::actingAs($this->createSuperAdmin());
        $this->postJson('/api/v1/admin/users', $this->payload(['role' => 'trainee']))->assertStatus(201);

        $user = User::where('email', 'new.person@example.com')->firstOrFail();
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $this->app['auth']->forgetGuards();

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => 'new.person@example.com',
            'password' => 'BrandNewPass123!',
            'password_confirmation' => 'BrandNewPass123!',
        ])->assertStatus(200);

        $user->refresh();
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('BrandNewPass123!', $user->password));

        $this->postJson('/api/v1/auth/login', [
            'email' => 'new.person@example.com',
            'password' => 'BrandNewPass123!',
            'device_name' => 'mobile',
        ])->assertStatus(200);
    }

    public function test_web_form_lets_admin_create_account_and_blocks_coach(): void
    {
        Notification::fake();
        $admin = $this->createSuperAdmin(['email_verified_at' => now()]);
        $coach = $this->createCoach(['email_verified_at' => now()]);

        $this->actingAs($admin)->get(route('admin.users.create'))->assertOk();
        $this->actingAs($admin)->post(route('admin.users.store'), $this->payload())
            ->assertRedirect(route('admin.users'))
            ->assertSessionHas('success');

        $user = User::where('email', 'new.person@example.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, ResetPassword::class);

        $this->actingAs($admin)->from(route('admin.users.create'))
            ->post(route('admin.users.store'), $this->payload(['role' => 'super_admin', 'email' => 'other@example.com']))
            ->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'other@example.com']);

        $this->actingAs($coach)->get(route('admin.users.create'))->assertForbidden();
        $this->actingAs($coach)->post(route('admin.users.store'), $this->payload(['email' => 'coachmade@example.com']))->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'coachmade@example.com']);
    }
}
