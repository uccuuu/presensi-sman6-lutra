<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestAccountsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_roles_get_one_test_account_and_existing_ones_are_listed()
    {
        $this->seed(RoleSeeder::class);
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10]);
        $guru = User::factory()->create(['name' => 'Bu Rina', 'username' => '198001012010012001'])->assignRole(Role::Guru->value);
        $guru->forceFill(['initial_password' => 'buri12'])->save();

        $path = tempnam(sys_get_temp_dir(), 'akun').'.xlsx';
        $this->artisan('simanem:akun-uji', ['--excel' => $path])
            ->expectsOutputToContain('Guru (2 akun)')
            ->expectsOutputToContain('buri12')
            ->expectsOutputToContain('0099990001')
            ->expectsOutputToContain('Wali Kelas Uji (baru)')
            ->assertSuccessful();

        $this->assertSame(2, User::role(Role::Guru->value)->count()); // guru lama + akun uji wali kelas (wali kelas juga guru)
        foreach (['admin', 'kepala_sekolah', 'pembina', 'pegawai', 'siswa'] as $role) {
            $this->assertSame(1, User::role($role)->count(), $role);
        }
        $wali = User::role(Role::WaliKelas->value)->sole();
        $this->assertSame($wali->teacher?->id, $class->fresh()?->homeroom_teacher_id);
        $this->assertSame($class->id, User::where('username', '0099990001')->sole()->student?->school_class_id);
        $this->assertFileExists($path);

        $this->artisan('simanem:akun-uji', ['--excel' => '/folder-tidak-ada/akun.xlsx'])->assertFailed();

        // Dijalankan lagi: tidak ada akun ganda.
        $this->artisan('simanem:akun-uji')->assertSuccessful();
        $this->assertSame(1, User::role(Role::Siswa->value)->count());
    }
}
