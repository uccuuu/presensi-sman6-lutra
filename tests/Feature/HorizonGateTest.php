<?php

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

it('runs Horizon gate checks in a non-local environment', function () {
    expect(app()->environment('local'))->toBeFalse();
});

it('denies Horizon access to guests', function () {
    expect(Gate::allows('viewHorizon'))->toBeFalse();

    $this->get('/horizon')->assertForbidden();
});

it('denies Horizon access to roles other than super_admin', function (Role $role) {
    $factory = User::factory();

    if ($role === Role::Admin) {
        $factory = $factory->withTwoFactor();
    }

    $user = $factory->create()->assignRole($role->value);

    expect(Gate::forUser($user)->allows('viewHorizon'))->toBeFalse();

    $this->actingAs($user)->get('/horizon')->assertForbidden();
})->with([
    'admin' => [Role::Admin],
    'kepala_sekolah' => [Role::KepalaSekolah],
    'guru' => [Role::Guru],
    'wali_kelas' => [Role::WaliKelas],
    'pembina' => [Role::Pembina],
    'pegawai' => [Role::Pegawai],
    'siswa' => [Role::Siswa],
]);

it('allows Horizon access to super_admin even when email is null', function () {
    $superAdmin = User::factory()
        ->withTwoFactor()
        ->create(['email' => null])
        ->assignRole(Role::SuperAdmin->value);

    expect(Gate::forUser($superAdmin)->allows('viewHorizon'))->toBeTrue();

    $this->actingAs($superAdmin)->get('/horizon')->assertOk();
});
