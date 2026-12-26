<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\Journal;
use App\Models\SchoolClass;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JournalPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_principal_reads_journals_of_all_teachers_within_dates()
    {
        $this->seed(RoleSeeder::class);
        $kepsek = User::factory()->create()->assignRole(Role::KepalaSekolah->value);
        $guru = User::factory()->create(['name' => 'Rina'])->assignRole(Role::Guru->value);
        $teacher = $guru->teacher()->create(['nip' => '1985']);
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10]);
        foreach ([today(), today()->subDays(10)] as $date) {
            Journal::forceCreate(['teacher_id' => $teacher->id, 'school_class_id' => $class->id, 'date' => $date->toDateString(), 'period' => 1, 'material' => 'Bilangan']);
        }

        $this->actingAs($kepsek)->get(route('panel.journals.index'))
            ->assertInertia(fn ($page) => $page->component('panel/journals')
                ->where('journals.total', 1)
                ->where('journals.data.0.teacher', 'Rina'));

        $this->actingAs($guru)->get(route('panel.journals.index'))->assertForbidden();
    }
}
