<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create()->assignRole(Role::Admin->value);
    }

    private function teacher(Role ...$roles): int
    {
        $user = User::factory()->create()->assignRole(Role::Guru->value, ...array_map(fn ($r) => $r->value, $roles));

        return $user->teacher()->create(['nip' => fake()->unique()->numerify('19##########')])->id;
    }

    public function test_only_one_academic_year_is_active()
    {
        $this->actingAs($this->admin)->post(route('panel.years.store'), ['name' => '2026/2027 Ganjil', 'starts_on' => '2026-07-13', 'ends_on' => '2026-12-31']);
        $this->actingAs($this->admin)->post(route('panel.years.store'), ['name' => '2026/2027 Genap', 'starts_on' => '2027-01-04', 'ends_on' => '2027-06-30']);
        [$odd, $even] = AcademicYear::orderBy('id')->get()->all();

        $this->actingAs($this->admin)->put(route('panel.years.activate', $odd));
        $this->actingAs($this->admin)->put(route('panel.years.activate', $even));

        $this->assertSame([$even->id], AcademicYear::where('is_active', true)->pluck('id')->all());
    }

    public function test_class_needs_an_active_year_and_choosing_a_homeroom_teacher_gives_the_role()
    {
        $this->actingAs($this->admin)->post(route('panel.classes.store'), ['name' => 'X-1', 'grade' => 10])->assertSessionHasErrors('name');

        AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $plain = $this->teacher();
        $homeroom = $this->teacher(Role::WaliKelas);

        $this->actingAs($this->admin)->post(route('panel.classes.store'), ['name' => 'X-1', 'grade' => 10, 'homeroom_teacher_id' => $plain])->assertSessionHasNoErrors();
        $this->assertTrue(Teacher::find($plain)?->user?->hasRole(Role::WaliKelas->value));
        $this->actingAs($this->admin)->post(route('panel.classes.store'), ['name' => 'X-2', 'grade' => 10, 'homeroom_teacher_id' => $plain])->assertSessionHasErrors('homeroom_teacher_id');

        // Wali kelas diganti: guru lama tidak lagi wali kelas mana pun, jadi perannya dilepas.
        $class = SchoolClass::firstOrFail();
        $this->actingAs($this->admin)->put(route('panel.classes.update', $class), ['name' => 'X-1', 'grade' => 10, 'homeroom_teacher_id' => $homeroom])->assertSessionHasNoErrors();
        $this->assertFalse(Teacher::find($plain)?->user?->fresh()?->hasRole(Role::WaliKelas->value));
        $this->assertTrue(Teacher::find($homeroom)?->user?->hasRole(Role::WaliKelas->value));

        // Tahun ajaran baru belum punya kelas, jadi peran wali kelas tahun lalu ikut dilepas dan kembali saat tahun lama diaktifkan.
        $next = AcademicYear::create(['name' => '2027/2028', 'starts_on' => '2027-07-12', 'ends_on' => '2028-06-30', 'is_active' => false]);
        $this->actingAs($this->admin)->put(route('panel.years.activate', $next));
        $this->assertFalse(Teacher::find($homeroom)?->user?->hasRole(Role::WaliKelas->value));
        $this->actingAs($this->admin)->put(route('panel.years.activate', $class->academic_year_id));
        $this->assertTrue(Teacher::find($homeroom)?->user?->hasRole(Role::WaliKelas->value));
    }

    public function test_schedule_slot_is_unique_per_class_and_day()
    {
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'XI-2', 'grade' => 11]);
        $this->actingAs($this->admin)->post(route('panel.subjects.store'), ['name' => 'Matematika'])->assertSessionHasNoErrors();
        $slot = ['teacher_id' => $this->teacher(), 'subject_id' => Subject::firstOrFail()->id, 'day' => 1, 'period' => 1, 'starts_at' => '07:30', 'ends_at' => '08:15'];

        $this->actingAs($this->admin)->post(route('panel.schedules.store', $class), $slot)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('panel.schedules.store', $class), $slot)->assertSessionHasErrors(['period' => 'Jam ke-1 hari Senin sudah terisi di kelas ini.']);
        $this->actingAs($this->admin)->post(route('panel.schedules.store', $class), [...$slot, 'day' => 2])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->get(route('panel.schedules.index'))
            ->assertInertia(fn ($page) => $page->component('panel/schedules')
                ->where('classId', $class->id)
                ->has('schedules', 2)
                ->where('schedules.0.starts_at', '07:30')
                ->where('schedules.0.subject', 'Matematika'));
    }

    public function test_admin_prepares_next_years_classes_and_removes_unused_data()
    {
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $next = AcademicYear::create(['name' => '2027/2028', 'starts_on' => '2027-07-12', 'ends_on' => '2028-06-30', 'is_active' => false]);
        $teacher = Teacher::findOrFail($this->teacher());
        $class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10]);
        $class->setHomeroom($teacher);
        $subject = Subject::create(['name' => 'Matemtika']);
        $schedule = $class->schedules()->create(['teacher_id' => $teacher->id, 'subject_id' => $subject->id, 'day' => 1, 'period' => 1]);

        // Salin kelas ke tahun depan tanpa mengaktifkannya; diulang pun tidak menggandakan kelas.
        foreach (range(1, 2) as $i) {
            $this->actingAs($this->admin)->post(route('panel.years.copy-classes', $next))->assertSessionHasNoErrors();
        }
        $this->assertSame([['name' => 'X-1', 'grade' => 10, 'homeroom_teacher_id' => null]], $next->classes()->get(['name', 'grade', 'homeroom_teacher_id'])->toArray());
        $this->assertTrue($year->fresh()?->is_active);

        $this->actingAs($this->admin)->put(route('panel.subjects.update', $subject), ['name' => 'Matematika'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->put(route('panel.schedules.update', $schedule), ['teacher_id' => $teacher->id, 'subject_id' => $subject->id, 'day' => 1, 'period' => 1, 'starts_at' => '07:30', 'ends_at' => '08:15'])->assertSessionHasNoErrors();
        $this->assertSame('07:30', substr((string) $schedule->fresh()?->starts_at, 0, 5));
        $this->actingAs($this->admin)->delete(route('panel.subjects.destroy', $subject))->assertSessionHas('inertia.flash_data.toast.type', 'error');

        // Kelas yang sudah punya siswa tetap ada; kelas kosong terhapus bersama jadwal dan tugas wali kelasnya.
        $student = User::factory()->create()->assignRole(Role::Siswa->value)->student()->create(['nisn' => '0099887766', 'gender' => 'L', 'school_class_id' => $class->id]);
        $this->actingAs($this->admin)->delete(route('panel.classes.destroy', $class))->assertSessionHas('inertia.flash_data.toast.type', 'error');
        $student->update(['school_class_id' => null]);
        $this->actingAs($this->admin)->delete(route('panel.classes.destroy', $class))->assertSessionHas('inertia.flash_data.toast.type', 'success');
        $this->assertFalse($teacher->user?->fresh()?->hasRole(Role::WaliKelas->value));
        $this->actingAs($this->admin)->delete(route('panel.subjects.destroy', $subject))->assertSessionHas('inertia.flash_data.toast.type', 'success');
        $this->assertModelMissing($subject);
    }

    public function test_only_admin_manages_classes()
    {
        $guru = User::factory()->create()->assignRole(Role::Guru->value);
        $this->actingAs($guru)->post(route('panel.subjects.store'), ['name' => 'Biologi'])->assertForbidden();
        $this->actingAs($guru)->get(route('panel.schedules.index'))->assertForbidden();
    }

    public function test_used_year_can_be_corrected_but_its_start_not_moved_to_the_future()
    {
        $this->travelTo('2027-01-04 08:00');
        $admin = User::factory()->create()->assignRole(Role::Admin->value);
        $year = AcademicYear::where('is_active', true)->first() ?? AcademicYear::create(['name' => 'Aktif', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $next = AcademicYear::create(['name' => 'Berikut', 'starts_on' => '2027-07-12', 'ends_on' => '2028-06-30']);
        $edit = fn (AcademicYear $target, array $data) => $this->actingAs($admin)->put(route('panel.years.update', $target), ['name' => $target->name, 'starts_on' => '2026-07-20', 'ends_on' => '2027-06-26', ...$data]);

        $edit($year, ['name' => 'Berikut'])->assertSessionHasErrors('name');
        $edit($year, ['ends_on' => '2026-07-01'])->assertSessionHasErrors('ends_on');
        $edit($year, ['starts_on' => '2027-02-01'])->assertSessionHasErrors('starts_on');
        $edit($year, [])->assertSessionHasNoErrors();
        $this->assertSame(['2026-07-20', '2027-06-26', true], [$year->refresh()->starts_on->toDateString(), $year->ends_on->toDateString(), $year->is_active]);
        $edit($next, ['starts_on' => '2027-07-19', 'ends_on' => '2028-06-24'])->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->create()->assignRole(Role::KepalaSekolah->value))->put(route('panel.years.update', $year), [])->assertForbidden();
    }
}
