<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_roles_and_super_admin_from_env()
    {
        config(['app.seed_super_admin' => ['username' => 'SuperAdmin', 'password' => 'rahasia-awal-123']]);

        $this->seed(DatabaseSeeder::class);

        $admin = User::where('username', 'superadmin')->firstOrFail();
        $this->assertTrue($admin->hasRole(Role::SuperAdmin->value));
        $this->assertTrue($admin->must_change_password);
        $this->assertDatabaseCount('roles', count(Role::cases()));
    }

    public function test_seeder_skips_super_admin_without_env()
    {
        config(['app.seed_super_admin' => ['username' => null, 'password' => null]]);

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 0);
    }
}
