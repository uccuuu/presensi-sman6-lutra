<?php

namespace Tests\Feature\Settings;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('profile.edit'));

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated()
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create()->assignRole(Role::Admin->value);

        $response = $this
            ->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
    }

    public function test_only_admins_can_change_their_name()
    {
        $this->seed(RoleSeeder::class);

        foreach ([Role::Siswa, Role::Guru, Role::KepalaSekolah, Role::Pembina] as $role) {
            $user = User::factory()->create(['name' => 'Nama Asli'])->assignRole($role->value);
            $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Nama Palsu', 'email' => "{$role->value}@example.com"])
                ->assertSessionHasNoErrors();
            $user->refresh();
            $this->assertSame('Nama Asli', $user->name, $role->value);
            $this->assertSame("{$role->value}@example.com", $user->email);
        }
    }

    public function test_email_is_stored_in_lowercase()
    {
        $user = User::factory()->create();

        $this
            ->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'Test@Example.com',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('test@example.com', $user->refresh()->email);
    }

    public function test_email_is_optional()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('profile.update'), ['name' => 'Test User', 'email' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull($user->refresh()->email);
    }

    public function test_email_must_be_unique_regardless_of_case()
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'Taken@Example.com',
            ]);

        $response
            ->assertSessionHasErrors('email')
            ->assertRedirect(route('profile.edit'));
    }
}
