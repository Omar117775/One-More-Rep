<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\DevTestAccountSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DevTestAccountSeederTest extends FeatureTestCase
{
    private function passwords(): array
    {
        return [
            'admin' => Str::password(24),
            'coach' => Str::password(24),
            'trainee' => Str::password(24),
        ];
    }

    public function test_it_does_not_create_accounts_outside_the_local_environment(): void
    {
        $this->app['env'] = 'staging';
        config(['dev.passwords' => $this->passwords()]);

        $this->seed(DevTestAccountSeeder::class);

        $this->assertDatabaseMissing('users', ['email' => 'admin@onemorerep.fit']);
        $this->assertDatabaseMissing('users', ['email' => 'coach@onemorerep.fit']);
        $this->assertDatabaseMissing('users', ['email' => 'test@gmail.com']);
        $this->assertSame(0, User::count());
    }

    public function test_it_does_not_create_accounts_without_local_passwords(): void
    {
        $this->app['env'] = 'local';
        config(['dev.passwords' => ['admin' => null, 'coach' => null, 'trainee' => null]]);

        $this->seed(DevTestAccountSeeder::class);

        $this->assertSame(0, User::count());
    }

    public function test_it_creates_local_accounts_with_configured_passwords(): void
    {
        $passwords = $this->passwords();

        $this->app['env'] = 'local';
        config(['dev.passwords' => $passwords]);

        $this->seed(DevTestAccountSeeder::class);

        $admin = User::where('email', 'admin@onemorerep.fit')->firstOrFail();
        $coach = User::where('email', 'coach@onemorerep.fit')->firstOrFail();
        $trainee = User::where('email', 'test@gmail.com')->firstOrFail();

        $this->assertTrue(Hash::check($passwords['admin'], $admin->password));
        $this->assertTrue(Hash::check($passwords['coach'], $coach->password));
        $this->assertTrue(Hash::check($passwords['trainee'], $trainee->password));

        $this->assertTrue($admin->hasRole('super_admin'));
        $this->assertTrue($coach->hasRole('coach'));
        $this->assertTrue($trainee->hasRole('trainee'));
    }

    public function test_it_does_not_modify_an_existing_account(): void
    {
        $originalPassword = Str::password(24);

        $existing = User::factory()->create([
            'name' => 'Existing Admin',
            'email' => 'admin@onemorerep.fit',
            'password' => Hash::make($originalPassword),
            'is_active' => true,
        ]);

        $this->app['env'] = 'local';
        config(['dev.passwords' => $this->passwords()]);

        $this->seed(DevTestAccountSeeder::class);

        $existing->refresh();

        $this->assertSame('Existing Admin', $existing->name);
        $this->assertTrue(Hash::check($originalPassword, $existing->password));
        $this->assertFalse($existing->hasRole('super_admin'));
        $this->assertSame(0, Role::where('name', 'super_admin')->firstOrFail()->users()->whereKey($existing->id)->count());
    }
}
