<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\SchoolClass;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class PeopleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create()->assignRole(Role::Admin->value);
    }

    public function test_admin_creates_a_student_with_a_one_time_password()
    {
        $response = $this->actingAs($this->admin)->post(route('panel.people.store', 'siswa'), [
            'name' => 'Andi Saputra', 'identifier' => '0071234567', 'gender' => 'L',
        ]);

        $response->assertSessionHasNoErrors();
        $user = User::where('username', '0071234567')->firstOrFail();
        $this->assertTrue($user->hasRole(Role::Siswa->value));
        $this->assertMatchesRegularExpression('/^saputr\d{2}$/', (string) $user->initial_password);
        $this->assertTrue(Hash::check((string) $user->initial_password, $user->password));
        $this->assertSame('0071234567', $user->student?->nisn);

        $this->assertDatabaseHas('activity_log', ['log_name' => 'akun']);
    }

    public function test_identifier_must_be_unique()
    {
        $data = ['name' => 'Budi', 'identifier' => '19800101', 'gender' => 'L', 'position' => 'Guru mata pelajaran'];
        $this->actingAs($this->admin)->post(route('panel.people.store', 'guru'), $data)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('panel.people.store', 'guru'), $data)->assertSessionHasErrors('identifier');
    }

    public function test_teacher_needs_gender_and_position()
    {
        $this->actingAs($this->admin)->post(route('panel.people.store', 'guru'), ['name' => 'Rina', 'identifier' => '19800102'])
            ->assertSessionHasErrors(['gender', 'position']);

        $this->actingAs($this->admin)->post(route('panel.people.store', 'guru'), ['name' => 'Rina', 'identifier' => '19800102', 'gender' => 'P', 'position' => 'Wakasek kurikulum'])
            ->assertSessionHasNoErrors();
        $user = User::where('username', '19800102')->firstOrFail();
        $this->assertSame('Wakasek kurikulum', $user->teacher?->position);

        $this->actingAs($this->admin)->put(route('panel.people.update', $user), ['name' => 'Rina', 'gender' => 'P', 'position' => ''])
            ->assertSessionHasErrors('position');
        $this->assertSame('Wakasek kurikulum', $user->teacher?->fresh()?->position);
    }

    public function test_teacher_code_is_optional_and_unique()
    {
        $this->actingAs($this->admin)->post(route('panel.people.store', 'guru'), ['name' => 'Rina', 'identifier' => '19800102', 'gender' => 'P', 'position' => 'Guru mata pelajaran', 'code' => '12'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('panel.people.store', 'guru'), ['name' => 'Budi', 'identifier' => '19800103', 'gender' => 'L', 'position' => 'Guru mata pelajaran', 'code' => '12'])
            ->assertSessionHasErrors('code');
        $this->actingAs($this->admin)->post(route('panel.people.store', 'guru'), ['name' => 'Budi', 'identifier' => '19800103', 'gender' => 'L', 'position' => 'Guru mata pelajaran'])
            ->assertSessionHasNoErrors();

        $rina = User::where('username', '19800102')->firstOrFail();
        $this->assertSame(12, $rina->teacher?->code);
        $this->actingAs($this->admin)->put(route('panel.people.update', $rina), ['name' => 'Rina', 'gender' => 'P', 'position' => 'Guru mata pelajaran', 'code' => '12'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->put(route('panel.people.update', $rina), ['name' => 'Rina', 'gender' => 'P', 'position' => 'Guru mata pelajaran', 'code' => ''])
            ->assertSessionHasNoErrors();
        $this->assertNull($rina->teacher?->fresh()?->code);
    }

    public function test_admin_edits_a_student_and_archives_on_graduation()
    {
        $this->actingAs($this->admin)->post(route('panel.people.store', 'siswa'), ['name' => 'Cici', 'identifier' => '0070000001', 'gender' => 'P']);
        $user = User::where('username', '0070000001')->firstOrFail();
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X IPA 1', 'grade' => 10]);

        $this->actingAs($this->admin)->put(route('panel.people.update', $user), ['name' => 'Cici Amelia', 'identifier' => '0070000001', 'gender' => 'P', 'school_class_id' => $class->id])->assertSessionHasNoErrors();
        $this->assertSame($class->id, $user->student()->value('school_class_id'));

        $this->actingAs($this->admin)->put(route('panel.accounts.update', $user), ['student_status' => 'lulus'])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()?->is_active);
        $this->assertSame('lulus', $user->student()->value('status'));
    }

    public function test_admin_resets_password_and_devices()
    {
        $user = User::factory()->create()->assignRole(Role::Guru->value);
        $user->devices()->create(['token_hash' => hash('sha256', 'x'), 'last_used_at' => now()]);
        $oldHash = $user->password;

        $this->actingAs($this->admin)->put(route('panel.accounts.reset-password', $user))->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertNotSame($oldHash, $user->password);
        $this->assertNotNull($user->initial_password);

        $this->actingAs($this->admin)->delete(route('panel.accounts.reset-devices', $user));
        $this->assertSame(0, $user->devices()->count());
    }

    public function test_admin_removes_one_device_of_that_account_only()
    {
        $user = User::factory()->create()->assignRole(Role::Guru->value);
        $other = User::factory()->create()->assignRole(Role::Guru->value);
        $keep = $user->devices()->create(['token_hash' => hash('sha256', 'a'), 'last_used_at' => now()]);
        $drop = $user->devices()->create(['token_hash' => hash('sha256', 'b'), 'last_used_at' => now()]);
        $foreign = $other->devices()->create(['token_hash' => hash('sha256', 'c'), 'last_used_at' => now()]);

        $this->actingAs($this->admin)->delete(route('panel.accounts.destroy-device', [$user, $drop->id]))->assertRedirect();
        $this->assertSame([$keep->id], $user->devices()->pluck('id')->all());

        $this->actingAs($this->admin)->delete(route('panel.accounts.destroy-device', [$user, $foreign->id]))->assertNotFound();
        $this->assertSame(1, $other->devices()->count());

        $guru = User::factory()->create()->assignRole(Role::Guru->value);
        $this->actingAs($guru)->delete(route('panel.accounts.destroy-device', [$user, $keep->id]))->assertForbidden();
    }

    public function test_admin_sees_initial_password_until_user_changes_it()
    {
        $user = User::factory()->create()->assignRole(Role::Guru->value);
        $user->forceFill(['initial_password' => 'rina47', 'password' => 'rina47'])->save();
        $user->teacher()->create(['nip' => '198501102010012001']);

        $this->actingAs($this->admin)->get(route('panel.staff.index'))
            ->assertInertia(fn ($page) => $page->where('people.data.0.has_initial_password', true)->etc());

        $this->actingAs($this->admin)->post(route('panel.accounts.show-password', $user))
            ->assertSessionHas('inertia.flash_data.credentials.password', 'rina47');
        $this->assertDatabaseHas('activity_log', ['description' => "Sandi awal {$user->name} dilihat"]);

        $this->actingAs($user)->put(route('user-password.update'), [
            'current_password' => 'rina47', 'password' => 'guruku2027', 'password_confirmation' => 'guruku2027',
        ])->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()?->initial_password);

        $this->actingAs($this->admin)->post(route('panel.accounts.show-password', $user))->assertSessionHas('inertia.flash_data.toast.type', 'error');

        // Sandi kepala sekolah acak dan tidak disimpan, jadi tidak bisa dilihat lagi.
        $kepsek = User::factory()->create()->assignRole(Role::KepalaSekolah->value);
        $this->actingAs($this->admin)->put(route('panel.accounts.reset-password', $kepsek));
        $this->assertNull($kepsek->fresh()?->getRawOriginal('initial_password'));
        $this->actingAs($this->admin)->post(route('panel.accounts.show-password', $kepsek))->assertSessionHas('inertia.flash_data.toast.type', 'error');
    }

    public function test_admin_corrects_nisn_and_username_follows()
    {
        $this->actingAs($this->admin)->post(route('panel.people.store', 'siswa'), ['name' => 'Cici', 'identifier' => '0070000001', 'gender' => 'P']);
        $this->actingAs($this->admin)->post(route('panel.people.store', 'siswa'), ['name' => 'Dedi', 'identifier' => '0070000002', 'gender' => 'L']);
        $cici = User::where('username', '0070000001')->firstOrFail();

        $this->actingAs($this->admin)->put(route('panel.people.update', $cici), ['name' => 'Cici', 'identifier' => '0070000009', 'gender' => 'P'])
            ->assertSessionHasNoErrors();
        $this->assertSame('0070000009', $cici->fresh()?->username);
        $this->assertSame('0070000009', $cici->student?->fresh()?->nisn);

        $this->actingAs($this->admin)->put(route('panel.people.update', $cici), ['name' => 'Cici', 'identifier' => '0070000002', 'gender' => 'P'])
            ->assertSessionHasErrors('identifier');
    }

    public function test_admin_deletes_an_account_without_history_only()
    {
        $this->actingAs($this->admin)->post(route('panel.people.store', 'siswa'), ['name' => 'Cici', 'identifier' => '0070000001', 'gender' => 'P']);
        $cici = User::where('username', '0070000001')->firstOrFail();
        $cici->devices()->create(['token_hash' => hash('sha256', 'a'), 'last_used_at' => now()]);

        $this->actingAs($this->admin)->delete(route('panel.accounts.destroy', $cici))->assertRedirect();
        $this->assertModelMissing($cici);
        $this->assertDatabaseMissing('students', ['nisn' => '0070000001']);

        $this->actingAs($this->admin)->post(route('panel.people.store', 'siswa'), ['name' => 'Dedi', 'identifier' => '0070000002', 'gender' => 'L']);
        $dedi = User::where('username', '0070000002')->firstOrFail();
        $dedi->leaveRequests()->create(['type' => 'sakit', 'starts_on' => '2027-01-07', 'ends_on' => '2027-01-07', 'reason' => 'Demam', 'status' => 'menunggu']);

        $this->actingAs($this->admin)->delete(route('panel.accounts.destroy', $dedi))->assertSessionHas('inertia.flash_data.toast.type', 'error');
        $this->assertModelExists($dedi);

        $otherAdmin = User::factory()->create()->assignRole(Role::Admin->value);
        $this->actingAs($this->admin)->delete(route('panel.accounts.destroy', $otherAdmin))->assertForbidden();
    }

    public function test_homeroom_teacher_cannot_be_deleted()
    {
        $this->actingAs($this->admin)->post(route('panel.people.store', 'guru'), ['name' => 'Rina', 'identifier' => '19800102', 'gender' => 'P', 'position' => 'Guru mata pelajaran']);
        $rina = User::where('username', '19800102')->firstOrFail();
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10, 'homeroom_teacher_id' => $rina->teacher?->id]);

        $this->actingAs($this->admin)->delete(route('panel.accounts.destroy', $rina))->assertSessionHas('inertia.flash_data.toast.type', 'error');
        $this->assertModelExists($rina);

        $this->actingAs($this->admin)->post(route('panel.people.store', 'guru'), ['name' => 'Budi', 'identifier' => '19800103', 'gender' => 'L', 'position' => 'Guru mata pelajaran']);
        $budi = User::where('username', '19800103')->firstOrFail();
        $this->actingAs($this->admin)->delete(route('panel.accounts.destroy', $budi))->assertSessionHas('inertia.flash_data.toast.type', 'success');
        $this->assertModelMissing($budi);
    }

    public function test_admin_sets_homeroom_and_coach_duties_when_adding_and_editing_a_teacher()
    {
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        [$first, $second] = array_map(fn (string $name) => SchoolClass::create(['academic_year_id' => $year->id, 'name' => $name, 'grade' => 10]), ['X-1', 'X-2']);
        $data = ['name' => 'Rina', 'gender' => 'P', 'position' => 'Guru mata pelajaran'];

        $this->actingAs($this->admin)->post(route('panel.people.store', 'guru'), [...$data, 'identifier' => '19800102', 'homeroom_class_id' => $first->id, 'is_coach' => '1'])->assertSessionHasNoErrors();
        $rina = User::where('username', '19800102')->firstOrFail();
        $this->assertSame($rina->teacher?->id, $first->fresh()?->homeroom_teacher_id);
        $this->assertTrue($rina->hasAllRoles(['guru', 'wali_kelas', 'pembina']));

        // Kelas yang sudah punya wali tidak bisa direbut, dan wali kelas tidak bisa dinonaktifkan begitu saja.
        $this->actingAs($this->admin)->post(route('panel.people.store', 'guru'), [...$data, 'identifier' => '19800103', 'homeroom_class_id' => $first->id])->assertSessionHasErrors('homeroom_class_id');
        $this->actingAs($this->admin)->put(route('panel.accounts.update', $rina), ['is_active' => false])->assertSessionHasErrors('is_active');

        // Pindah kelas melepas kelas lama; dikosongkan berarti bukan wali kelas lagi dan perannya ikut lepas.
        $this->actingAs($this->admin)->put(route('panel.people.update', $rina), [...$data, 'homeroom_class_id' => $second->id])->assertSessionHasNoErrors();
        $this->assertSame([null, $rina->teacher?->id], [$first->fresh()?->homeroom_teacher_id, $second->fresh()?->homeroom_teacher_id]);
        $this->actingAs($this->admin)->put(route('panel.people.update', $rina), [...$data, 'homeroom_class_id' => '', 'is_coach' => '0'])->assertSessionHasNoErrors();
        $this->assertSame(['guru'], $rina->fresh()?->getRoleNames()->all());
    }

    public function test_admin_marks_a_student_as_osis_from_the_edit_form_only()
    {
        $data = ['name' => 'Andi Saputra', 'identifier' => '0071234567', 'gender' => 'L'];
        $this->actingAs($this->admin)->post(route('panel.people.store', 'siswa'), [...$data, 'is_osis' => '1'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('panel.people.store', 'siswa'), ['name' => 'Siti', 'identifier' => '0071234568', 'gender' => 'P']);
        $andi = User::where('username', '0071234567')->firstOrFail();
        $this->assertFalse($andi->hasRole(Role::Osis->value));

        $this->actingAs($this->admin)->put(route('panel.people.update', $andi), [...$data, 'is_osis' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue($andi->fresh()?->hasAllRoles(['siswa', 'osis']));
        $this->assertDatabaseHas('activity_log', ['description' => 'Andi Saputra dijadikan pengurus OSIS']);
        $this->actingAs($this->admin)->get(route('panel.students.index', ['kelas' => 'osis']))
            ->assertInertia(fn ($page) => $page->where('students.total', 1)->where('students.data.0.is_osis', true)->where('filters.kelas', 'osis'));
        $this->actingAs($this->admin)->get(route('panel.students.index', ['kelas' => 'x']))->assertSessionHasErrors('kelas');

        // Siswa yang lulus atau pindah tidak lagi tercatat sebagai pengurus.
        $this->actingAs($this->admin)->put(route('panel.accounts.update', $andi), ['student_status' => 'pindah'])->assertSessionHasNoErrors();
        $this->assertFalse($andi->fresh()?->hasRole(Role::Osis->value));
    }

    public function test_admin_manages_coaches_from_outside_the_school()
    {
        $this->actingAs($this->admin)->post(route('panel.people.store', 'pembina'), ['name' => 'Pelatih Karate', 'identifier' => 'pelatih.karate'])->assertSessionHasErrors('identifier');
        $this->actingAs($this->admin)->post(route('panel.people.store', 'pembina'), ['name' => 'Pelatih Karate', 'identifier' => 'pelatih-karate'])->assertSessionHasNoErrors();
        $coach = User::where('username', 'pelatih-karate')->firstOrFail();
        $this->assertSame(['pembina'], $coach->getRoleNames()->all());

        $this->actingAs($this->admin)->put(route('panel.people.update', $coach), ['name' => 'Sensei Budi'])->assertSessionHasNoErrors();
        $activity = Activity::create(['name' => 'Karate', 'type' => 'ekstrakurikuler', 'coach_id' => $coach->id]);
        $this->actingAs($this->admin)->get(route('panel.staff.index', ['jenis' => 'pembina']))
            ->assertInertia(fn ($page) => $page->where('people.total', 1)->where('people.data.0.name', 'Sensei Budi')->where('people.data.0.activities', ['Karate']));

        $this->actingAs($this->admin)->delete(route('panel.accounts.destroy', $coach))->assertSessionHas('inertia.flash_data.toast.type', 'error');
        $activity->delete();
        $this->actingAs($this->admin)->delete(route('panel.accounts.destroy', $coach))->assertSessionHas('inertia.flash_data.toast.type', 'success');
    }

    public function test_choosing_a_teacher_as_coach_gives_the_role_and_it_stays_while_coaching()
    {
        $guru = User::factory()->create(['name' => 'Rina'])->assignRole(Role::Guru->value);
        $guru->teacher()->create(['nip' => '19800102']);
        $student = User::factory()->create()->assignRole(Role::Siswa->value);

        $this->actingAs($this->admin)->post(route('panel.activities.store'), ['name' => 'Pramuka', 'type' => 'ekstrakurikuler', 'coach_id' => $student->id])->assertSessionHasErrors('coach_id');
        $this->actingAs($this->admin)->post(route('panel.activities.store'), ['name' => 'Pramuka', 'type' => 'ekstrakurikuler', 'coach_id' => $guru->id])->assertSessionHasNoErrors();
        $this->assertTrue($guru->fresh()?->hasRole(Role::Pembina->value));

        $this->actingAs($this->admin)->put(route('panel.people.update', $guru), ['name' => 'Rina', 'gender' => 'P', 'position' => 'Guru', 'is_coach' => '0'])->assertSessionHasErrors('is_coach');
        $this->actingAs($guru->fresh() ?? $guru)->get(route('dashboard'))->assertRedirect(route('beranda'));
    }

    public function test_admin_cannot_touch_super_admin_or_grant_admin()
    {
        $super = User::factory()->create()->assignRole(Role::SuperAdmin->value);
        $guru = User::factory()->create()->assignRole(Role::Guru->value);

        $this->actingAs($this->admin)->put(route('panel.accounts.reset-password', $super))->assertForbidden();
        $this->actingAs($this->admin)->put(route('panel.accounts.update', $super), ['is_active' => false])->assertForbidden();

        // Peran pimpinan tidak bisa diselipkan lewat permintaan ubah akun.
        $this->actingAs($this->admin)->put(route('panel.accounts.update', $guru), ['roles' => ['admin']]);
        $this->assertSame(['guru'], $guru->fresh()?->getRoleNames()->all());
    }

    public function test_admin_manages_the_principal_but_not_other_admins()
    {
        $kepsek = User::factory()->create(['name' => 'Kepsek'])->assignRole(Role::KepalaSekolah->value, Role::Guru->value);
        $kepsek->teacher()->create(['nip' => '197001011995011001']);
        $otherAdmin = User::factory()->create()->assignRole(Role::Admin->value);

        $this->actingAs($this->admin)->put(route('panel.accounts.reset-password', $otherAdmin))->assertForbidden();
        $this->actingAs($this->admin)->delete(route('panel.accounts.reset-devices', $otherAdmin))->assertForbidden();
        $this->actingAs($this->admin)->put(route('panel.accounts.update', $otherAdmin), ['is_active' => false])->assertForbidden();
        $this->assertTrue($otherAdmin->fresh()?->is_active);

        // Kepala sekolah: sandinya acak dan tidak disimpan, dan perannya tidak hilang saat peran guru diubah.
        $this->actingAs($this->admin)->put(route('panel.accounts.reset-password', $kepsek))->assertSessionHas('inertia.flash_data.credentials.once', true);
        $this->assertNull($kepsek->fresh()?->initial_password);
        $this->actingAs($this->admin)->put(route('panel.people.update', $kepsek), ['name' => 'Kepsek', 'gender' => 'L', 'position' => 'Guru', 'is_coach' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue($kepsek->fresh()?->hasAllRoles(['kepala_sekolah', 'guru', 'pembina']));
        $this->assertDatabaseHas('activity_log', ['description' => 'Sandi Kepsek direset']);

        $this->actingAs($this->admin)->get(route('panel.staff.index', ['q' => 'Kepsek']))
            ->assertInertia(fn ($page) => $page->where('people.data.0.editable', true));
    }

    public function test_only_admins_manage_accounts()
    {
        $kepsek = User::factory()->create()->assignRole(Role::KepalaSekolah->value);
        $this->actingAs($kepsek)->post(route('panel.people.store', 'guru'), ['name' => 'X', 'identifier' => '1'])->assertForbidden();
    }

    public function test_student_list_searches_and_filters()
    {
        foreach ([['Andi Saputra', '0071234567'], ['Siti Aisyah', '0071234568']] as [$name, $nisn]) {
            $this->actingAs($this->admin)->post(route('panel.people.store', 'siswa'), ['name' => $name, 'identifier' => $nisn, 'gender' => 'L']);
        }

        $this->actingAs($this->admin)->get(route('panel.students.index', ['q' => 'siti']))
            ->assertInertia(fn ($page) => $page->component('panel/students')
                ->where('students.total', 1)
                ->where('students.data.0.nisn', '0071234568')
                ->where('canManageClasses', true));

        $kepsek = User::factory()->create()->assignRole(Role::KepalaSekolah->value);
        $this->actingAs($kepsek)->get(route('panel.students.index'))->assertForbidden();
    }

    public function test_student_and_staff_lists_carry_devices_for_the_edit_dialog()
    {
        $student = User::factory()->create(['name' => 'Andi Saputra'])->assignRole(Role::Siswa->value);
        $student->student()->create(['nisn' => '0071234567', 'gender' => 'L']);
        $student->devices()->create(['token_hash' => hash('sha256', 'a'), 'label' => 'Android · Chrome', 'last_used_at' => now()]);
        $guru = User::factory()->create(['name' => 'Bu Rina', 'device_limit' => 2])->assignRole(Role::Guru->value);
        $guru->teacher()->create(['nip' => '198001012005012003']);

        $this->actingAs($this->admin)->get(route('panel.students.index'))
            ->assertInertia(fn ($page) => $page->where('students.data.0.device_limit', 1)
                ->where('students.data.0.devices.0.label', 'Android · Chrome'));
        $this->actingAs($this->admin)->get(route('panel.staff.index'))
            ->assertInertia(fn ($page) => $page->where('people.data.0.device_limit', 2)->has('people.data.0.devices', 0));

        $this->actingAs($this->admin)->put(route('panel.accounts.update', $student), ['device_limit' => 2])->assertSessionHasNoErrors();
        $this->assertSame(2, $student->fresh()?->device_limit);
        $this->assertFalse(Route::has('panel.accounts.index'));
    }

    public function test_staff_page_lists_teachers_with_homeroom_and_staff_with_position()
    {
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $guru = User::factory()->create(['name' => 'Rina Sari'])->assignRole(Role::Guru->value);
        $teacher = $guru->teacher()->create(['nip' => '198403122010011014', 'gender' => 'P']);
        SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10, 'homeroom_teacher_id' => $teacher->id]);
        $pegawai = User::factory()->create(['name' => 'Rosmiati'])->assignRole(Role::Pegawai->value);
        $pegawai->staff()->create(['nip' => '198506142012011002', 'position' => 'Tata usaha']);

        $this->actingAs($this->admin)->get(route('panel.staff.index'))
            ->assertInertia(fn ($page) => $page->component('panel/staff')
                ->where('filters.jenis', 'guru')
                ->where('people.total', 1)
                ->where('people.data.0.homeroom.name', 'X-1')
                ->where('classes.0.homeroom', 'Rina Sari')
                ->where('people.data.0.editable', true));

        $this->actingAs($this->admin)->get(route('panel.staff.index', ['jenis' => 'pegawai', 'q' => 'Ros']))
            ->assertInertia(fn ($page) => $page->where('people.total', 1)
                ->where('people.data.0.position', 'Tata usaha'));

        $this->actingAs($guru)->get(route('panel.staff.index'))->assertForbidden();
    }

    public function test_only_admin_downloads_initial_passwords_and_it_is_logged()
    {
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30', 'is_active' => true]);
        foreach ([['X-1', 10], ['XI-1', 11]] as [$name, $grade]) {
            $class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => $name, 'grade' => $grade]);
            foreach (['Andi' => 'andi47', 'Budi' => null] as $student => $password) {
                $user = User::factory()->create(['name' => $student])->assignRole(Role::Siswa->value);
                $user->forceFill(['initial_password' => $password])->save();
                $user->student()->create(['nisn' => fake()->unique()->numerify('00########'), 'gender' => 'L', 'school_class_id' => $class->id]);
            }
        }
        $url = fn (string $scope) => route('panel.students.accounts', ['cakupan' => $scope]);
        foreach ([Role::KepalaSekolah, Role::SuperAdmin, Role::WaliKelas, Role::Siswa] as $role) {
            $this->actingAs(User::factory()->create()->assignRole($role->value))->get($url('semua'))->assertForbidden();
        }
        $this->actingAs($this->admin)->get($url('kelas-x'))->assertSessionHasErrors('cakupan');
        $this->actingAs($this->admin)->get($url('jenjang-12'))->assertRedirect();
        $this->assertDatabaseMissing('activity_log', ['description' => 'Daftar sandi awal siswa diunduh: Kelas XII']);

        $response = $this->actingAs($this->admin)->get($url('semua'))->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $reader = new Reader;
        $reader->open($response->baseResponse->getFile()->getPathname());
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $sheets[$sheet->getName()] = array_column(array_slice(array_map(fn ($row) => $row->toArray(), iterator_to_array($sheet->getRowIterator())), 3), 3, 1);
        }
        $reader->close();
        $this->assertSame(['X-1' => ['Andi' => 'andi47', 'Budi' => 'Sudah diganti'], 'XI-1' => ['Andi' => 'andi47', 'Budi' => 'Sudah diganti']], $sheets);

        $this->actingAs($this->admin)->get($url((string) SchoolClass::where('name', 'XI-1')->value('id')))->assertDownload('akun-siswa-kelas-xi-1.xlsx');
        $this->assertDatabaseHas('activity_log', ['log_name' => 'akun', 'description' => 'Daftar sandi awal siswa diunduh: Kelas XI-1']);
    }

    public function test_admin_corrects_the_nip_of_teachers_and_staff()
    {
        foreach (['guru' => ['gender' => 'L', 'position' => 'Guru'], 'pegawai' => ['position' => 'Tata usaha']] as $kind => $data) {
            $this->actingAs($this->admin)->post(route('panel.people.store', $kind), ['name' => 'Budi', 'identifier' => "honorer{$kind}", ...$data])->assertSessionHasNoErrors();
            $user = User::where('username', "honorer{$kind}")->firstOrFail();
            $edit = fn (array $more) => $this->actingAs($this->admin)->put(route('panel.people.update', $user), ['name' => 'Budi', ...$data, ...$more]);

            $edit(['identifier' => $this->admin->username])->assertSessionHasErrors('identifier');
            $edit(['identifier' => ''])->assertSessionHasErrors('identifier');
            $nip = $kind === 'guru' ? '198001012026011001' : '198001012026011002';
            $edit(['identifier' => $nip])->assertSessionHasNoErrors();
            $this->assertSame([$nip, $nip], [$user->refresh()->username, ($user->teacher ?? $user->staff)?->nip]);
            $edit([])->assertSessionHasNoErrors(); // tanpa NIP: tidak berubah
            $this->assertSame($nip, $user->refresh()->username);
        }
    }
}
