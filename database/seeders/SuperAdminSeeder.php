<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Akun Super Admin pertama. Kredensial diambil dari .env, tidak pernah ditulis di kode. */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $username = config('app.seed_super_admin.username');
        $password = config('app.seed_super_admin.password');

        if (! $username || ! $password) {
            $this->command?->warn('SEED_SUPER_ADMIN_USERNAME/PASSWORD kosong, Super Admin tidak dibuat.');

            return;
        }

        $user = User::firstOrNew(['username' => strtolower($username)]);
        if (! $user->exists) {
            $user->forceFill([
                'name' => 'Super Admin',
                'password' => $password,
                'must_change_password' => true,
            ])->save();
        }

        $user->assignRole(Role::SuperAdmin->value);
    }
}
