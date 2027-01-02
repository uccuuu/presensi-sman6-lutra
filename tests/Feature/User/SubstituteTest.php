<?php

namespace Tests\Feature\User;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\Journal;
use App\Models\LeaveRequest;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Substitution;
use App\Models\User;
use App\Support\TeachingReport;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SchoolDaySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Guru pengganti: dipilih di pengajuan izin guru, berlaku setelah disetujui admin (FR-REQ-07, FR-JRN-04). */
class SubstituteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $budi;

    private User $ani;

    private User $citra;

    private SchoolClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, SchoolDaySeeder::class]);
        $this->travelTo(Carbon::parse('2027-01-04 07:00')); // Senin
        $this->admin = User::factory()->create()->assignRole(Role::Admin->value);
        [$this->budi, $this->ani, $this->citra] = array_map(function (string $name) {
            $user = User::factory()->create(['name' => $name])->assignRole(Role::Guru->value);
            $user->teacher()->create(['nip' => fake()->unique()->numerify('19##########')]);

            return $user;
        }, ['Pak Budi', 'Bu Ani', 'Bu Citra']);

        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $this->class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10]);
        $subject = Subject::create(['name' => 'Kimia']);
        foreach ([[1, 2, '08:10', '08:50'], [1, 3, '08:50', '09:30'], [2, 1, '07:30', '08:10']] as [$day, $period, $start, $end]) {
            $this->class->schedules()->create(['teacher_id' => $this->budi->teacher?->id, 'subject_id' => $subject->id, 'day' => $day, 'period' => $period, 'starts_at' => $start, 'ends_at' => $end]);
        }
    }

    /** @return array{date: string, school_class_id: int, teacher_id: int|null} */
    private function by(User $user, string $date = '2027-01-04'): array
    {
        return ['date' => $date, 'school_class_id' => $this->class->id, 'teacher_id' => $user->teacher?->id];
    }

    private function leave(array $substitutes, array $data = [])
    {
        return $this->actingAs($this->budi)->post(route('leave-requests.store'), [
            'type' => 'izin', 'starts_on' => '2027-01-04', 'ends_on' => '2027-01-05', 'reason' => 'Acara keluarga', 'substitutes' => $substitutes, ...$data,
        ]);
    }

    private function fill(User $user, array $data = [])
    {
        return $this->actingAs($user)->post(route('journals.store'), [
            'substitution_id' => Substitution::where('teacher_id', $user->teacher?->id)->value('id'), 'period' => 2, 'material' => 'Asam basa', 'confirmed' => '1', ...$data,
        ]);
    }

    public function test_only_other_teachers_for_lessons_really_left_can_be_chosen()
    {
        $this->actingAs($this->budi)->get(route('leave-requests.create'))->assertInertia(fn ($page) => $page
            ->has('weekly', 2)->where('weekly.0.periods', [2, 3])->where('schoolDates.0', '2027-01-01')->has('teachers', 2));
        $this->leave([$this->by($this->budi)])->assertSessionHasErrors('substitutes.0.teacher_id');
        $this->ani->forceFill(['is_active' => false])->save();
        $this->leave([$this->by($this->ani)])->assertSessionHasErrors('substitutes.0.teacher_id');
        $this->ani->forceFill(['is_active' => true])->save();

        // Rabu guru ini tidak mengajar, jadi pilihan untuk hari itu diabaikan.
        $this->leave([$this->by($this->ani), $this->by($this->ani, '2027-01-06')])->assertSessionHasNoErrors();
        $this->assertSame(['2027-01-04'], Substitution::all()->map(fn (Substitution $row) => $row->date->toDateString())->all());
    }

    public function test_substitute_is_told_confirms_and_writes_the_journal_after_approval()
    {
        $this->leave([$this->by($this->ani)]);
        $leave = LeaveRequest::firstOrFail();
        $this->fill($this->ani)->assertNotFound();
        $this->assertSame(0, $this->ani->notifications()->count());

        $this->actingAs($this->admin)->get(route('panel.approvals.index'))->assertInertia(fn ($page) => $page
            ->has('requests.0.classes', 2)->where('requests.0.classes.0.teacher_id', $this->ani->teacher?->id)->where('requests.0.classes.1.teacher_id', null));
        // Admin mengisi yang masih kosong sekaligus menyetujui.
        $this->actingAs($this->admin)->put(route('leave-requests.approve', $leave), ['substitutes' => [$this->by($this->ani), $this->by($this->citra, '2027-01-05')]])->assertSessionHasNoErrors();
        $notice = $this->ani->notifications()->firstOrFail()->data;
        $this->assertSame(['Anda menggantikan Pak Budi', 'Kelas X-1, Senin 4 Januari.', '/jurnal'], [$notice['title'], $notice['body'], $notice['url']]);

        $this->actingAs($this->ani)->get(route('beranda'))->assertInertia(fn ($page) => $page->has('teaching', 2)->where('teaching.0.replacing.name', 'Pak Budi'));
        $this->actingAs($this->ani)->get(route('classes.attendance', $this->class))->assertOk();
        $this->actingAs($this->citra)->get(route('classes.attendance', $this->class))->assertForbidden();

        $this->fill($this->citra, ['period' => 1])->assertSessionHasErrors('period'); // baru besok
        $this->fill($this->ani, ['confirmed' => null])->assertSessionHasErrors('confirmed');
        $this->fill($this->ani, ['period' => 1])->assertSessionHasErrors('period');
        $this->fill($this->ani)->assertSessionHasNoErrors();
        $this->fill($this->ani)->assertSessionHasErrors('period');
        $this->fill($this->budi, ['substitution_id' => Substitution::firstOrFail()->id])->assertNotFound();

        $journal = Journal::firstOrFail();
        $this->assertSame([$this->ani->teacher?->id, $this->budi->teacher?->id, '2027-01-04', 2, 'Kimia'],
            [$journal->teacher_id, $journal->replaces_teacher_id, $journal->date->toDateString(), $journal->period, $journal->subject?->name]);
        $this->actingAs($this->ani)->put(route('journals.update', $journal), ['material' => 'Larutan', 'date' => '2027-01-01', 'period' => 9])->assertSessionHasNoErrors();
        $this->assertSame(['Larutan', '2027-01-04', 2], [$journal->refresh()->material, $journal->date->toDateString(), $journal->period]);
        $this->actingAs($this->admin)->get(route('panel.journals.index'))->assertInertia(fn ($page) => $page->where('journals.data.0.replacing', 'Pak Budi'));

        // Rekap: guru yang izin tetap izin; jam penggantinya hanya tercatat, tidak menambah jam mengajarnya.
        $this->travelTo(Carbon::parse('2027-01-05 18:00'));
        $counts = TeachingReport::counts($this->budi->teacher()->get()->merge($this->ani->teacher()->get()), today()->subDay(), today());
        $this->budi->dailyStatuses()->create(['date' => '2027-01-05', 'status' => 'izin']);
        $this->assertSame(0, $counts[$this->ani->teacher?->id]['jam_kbm']);
        $this->assertSame(['jam_kbm' => 3, 'terlambat' => 0, 'sakit' => 0, 'izin_dinas' => 3, 'alpa' => 0], $counts[$this->budi->teacher?->id]);
    }

    public function test_admin_replaces_the_substitute_after_approval_and_both_are_told()
    {
        $this->leave([$this->by($this->ani)]);
        $leave = LeaveRequest::firstOrFail();
        $change = fn (User $by) => $this->actingAs($by)->put(route('leave-requests.substitute', $leave), ['substitutes' => [$this->by($this->citra)]]);
        $change($this->admin)->assertStatus(409);
        $this->actingAs($this->admin)->put(route('leave-requests.approve', $leave))->assertSessionHasNoErrors();
        $this->assertSame(1, Substitution::count(), 'tanpa pilihan baru, pilihan guru tetap');

        $change($this->budi)->assertForbidden();
        $change($this->admin)->assertSessionHasNoErrors();
        $this->assertSame($this->citra->teacher?->id, Substitution::sole()->teacher_id);
        $this->assertSame('Anda menggantikan Pak Budi', $this->citra->notifications()->sole()->data['title']);
        $this->assertSame(['Anda menggantikan Pak Budi', 'Tidak jadi menggantikan Pak Budi'], $this->ani->notifications()->get()->pluck('data.title')->sort()->values()->all());
        $change($this->admin);
        $this->assertSame(1, $this->citra->notifications()->count(), 'yang tidak berubah tidak dikabari lagi');
    }

    public function test_lessons_left_by_going_home_early_are_not_absent_when_substituted()
    {
        $this->leave([$this->by($this->ani)], ['type' => 'cepat_pulang'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->put(route('leave-requests.approve', LeaveRequest::firstOrFail()));
        $this->budi->dailyStatuses()->create(['date' => '2027-01-04', 'status' => 'cepat_pulang']);
        $this->travelTo(Carbon::parse('2027-01-04 18:00'));

        $this->assertSame(['jam_kbm' => 2, 'terlambat' => 0, 'sakit' => 0, 'izin_dinas' => 2, 'alpa' => 0],
            TeachingReport::counts($this->budi->teacher()->get(), today(), today())[$this->budi->teacher?->id]);
    }

    public function test_journals_close_three_days_after_the_lesson()
    {
        $entry = ['date' => '2027-01-04', 'school_class_id' => $this->class->id, 'period' => 2, 'material' => 'Asam basa'];
        $this->travelTo(Carbon::parse('2027-01-07 20:00'));
        $this->actingAs($this->budi)->post(route('journals.store'), $entry)->assertSessionHasNoErrors();
        $journal = Journal::firstOrFail();

        $this->travelTo(Carbon::parse('2027-01-08 07:00'));
        $this->actingAs($this->budi)->post(route('journals.store'), [...$entry, 'period' => 3])->assertSessionHasErrors('date');
        $this->actingAs($this->budi)->put(route('journals.update', $journal), [...$entry, 'date' => '2027-01-08', 'material' => 'Diubah']);
        $this->actingAs($this->budi)->delete(route('journals.destroy', $journal));
        $this->assertSame('Asam basa', $journal->refresh()->material);
        $this->actingAs($this->budi)->get(route('journals.index'))->assertInertia(fn ($page) => $page->where('journals.0.editable', false)->where('oldest', '2027-01-05'));
    }
}
