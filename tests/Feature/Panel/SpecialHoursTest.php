<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\CalendarEvent;
use App\Models\DailyStatus;
use App\Models\Journal;
use App\Models\PrayerAttendance;
use App\Models\PrayerWindow;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Support\SchoolCalendar;
use App\Support\TeachingReport;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SchoolDaySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Jam khusus per tanggal: Senin 4 Januari 2027 biasanya 07:30 sampai 16:15. */
class SpecialHoursTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private SchoolClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, SchoolDaySeeder::class]);
        $this->travelTo(Carbon::parse('2027-01-04 11:30'));
        $this->admin = User::factory()->create()->assignRole(Role::Admin->value);
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $this->class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10]);
        foreach (['dzuhur' => ['12:00', '12:45'], 'ashar' => ['15:15', '15:45']] as $type => [$start, $end]) {
            PrayerWindow::updateOrCreate(['type' => $type], ['starts_at' => $start, 'ends_at' => $end]);
        }
    }

    private function set(array $data = [])
    {
        return $this->actingAs($this->admin)->post(route('panel.calendar.store'), [
            'date' => '2027-01-04', 'type' => 'jam_khusus', 'description' => 'Rapat guru', 'check_in_at' => '07:30', 'check_out_at' => '13:00', ...$data,
        ]);
    }

    private function student(): User
    {
        $user = User::factory()->create(['created_at' => '2026-12-01'])->assignRole(Role::Siswa->value);
        $user->student()->create(['nisn' => fake()->unique()->numerify('00########'), 'gender' => 'L', 'religion' => 'Islam', 'school_class_id' => $this->class->id]);

        return $user;
    }

    private function check(User $user, string $type, string $time): void
    {
        Attendance::forceCreate(['user_id' => $user->id, 'date' => '2027-01-04', 'type' => $type, 'recorded_at' => "2027-01-04 {$time}",
            'lat' => -2.5, 'lng' => 120.3, 'accuracy_m' => 10, 'distance_to_edge_m' => -5]);
    }

    public function test_hours_apply_to_that_date_only_and_skip_days_off()
    {
        $this->set(['check_out_at' => '07:00'])->assertSessionHasErrors('check_out_at');
        $this->set(['check_out_at' => null])->assertSessionHasErrors('check_out_at');
        $this->set(['date' => '2027-01-10'])->assertSessionHasErrors('type'); // Minggu
        $this->set(['date' => '2026-12-20'])->assertSessionHasErrors('date');

        CalendarEvent::create(['date' => '2027-01-06', 'type' => 'libur', 'description' => 'Libur']);
        $this->set(['ends_on' => '2027-01-10'])->assertSessionHasNoErrors();
        $this->assertSame(5, CalendarEvent::where('type', 'jam_khusus')->count(), 'Senin s.d. Sabtu tanpa Rabu libur dan Minggu');
        $this->assertNull(SchoolCalendar::schoolDay(Carbon::parse('2027-01-06')));
        $this->assertStringStartsWith('13:00', (string) SchoolCalendar::schoolDay(Carbon::parse('2027-01-05'))?->check_out_at);
        $this->assertStringStartsWith('16:15', (string) SchoolCalendar::schoolDay(Carbon::parse('2027-01-11'))?->check_out_at);

        // Diisi lagi untuk tanggal yang sama = diganti.
        $this->set(['check_out_at' => '11:00'])->assertSessionHasNoErrors();
        $this->assertSame(5, CalendarEvent::where('type', 'jam_khusus')->count());
        $this->actingAs($this->admin)->get(route('panel.calendar.index', ['bulan' => '2027-01']))
            ->assertInertia(fn ($page) => $page->where('events.0.hours', ['07:30', '11:00'])->where('hours.1', ['07:30', '16:15']));
    }

    public function test_statuses_and_prayers_of_the_day_are_recalculated()
    {
        [$late, $home, $sick] = [$this->student(), $this->student(), $this->student()];
        $this->check($late, 'masuk', '07:50:00');
        $late->dailyStatuses()->create(['date' => '2027-01-04', 'status' => 'terlambat', 'late_minutes' => 20]);
        $this->check($home, 'masuk', '07:20:00');
        $this->check($home, 'pulang', '13:05:00');
        $home->dailyStatuses()->create(['date' => '2027-01-04', 'status' => 'cepat_pulang']);
        $this->check($sick, 'masuk', '07:20:00');
        $sick->dailyStatuses()->create(['date' => '2027-01-04', 'status' => 'sakit']);
        $home->student?->prayerAttendances()->create(['date' => '2027-01-04', 'type' => 'ashar', 'status' => 'tidak_sholat']);

        $this->travelTo(Carbon::parse('2027-01-05 08:00')); // baru diisi keesokan harinya
        $this->set(['check_in_at' => '08:00'])->assertSessionHasNoErrors();
        $status = fn (User $user) => DailyStatus::where('user_id', $user->id)->value('status');
        $this->assertSame(['hadir', 'hadir', 'sakit'], [$status($late), $status($home), $status($sick)]);
        $this->assertSame(0, PrayerAttendance::where('type', 'ashar')->count(), 'Ashar sesudah jam pulang tidak ditagih');
        $this->assertSame(3, PrayerAttendance::where('type', 'dzuhur')->count(), 'Dzuhur masih di jam sekolah');

        // Dihapus: kembali ke jam biasa.
        $this->actingAs($this->admin)->delete(route('panel.calendar.destroy', CalendarEvent::firstOrFail()))->assertSessionHasNoErrors();
        $this->assertSame(['terlambat', 'cepat_pulang', 'sakit'], [$status($late), $status($home), $status($sick)]);
        $this->assertSame(3, PrayerAttendance::where('type', 'ashar')->count());
    }

    public function test_students_do_not_see_prayers_after_dismissal()
    {
        $student = $this->student();
        $this->set()->assertSessionHasNoErrors();
        $this->actingAs($student)->get(route('beranda'))->assertInertia(fn ($page) => $page
            ->where('today.schoolDay.check_out', '13:00')->has('prayers', 1)->where('prayers.0.type', 'dzuhur'));
    }

    public function test_lessons_outside_special_hours_are_not_charged_to_the_teacher()
    {
        $teacher = Teacher::create(['user_id' => User::factory()->create()->assignRole(Role::Guru->value)->id]);
        $subject = Subject::create(['name' => 'Kimia']);
        foreach ([2 => ['08:10', '08:50'], 7 => ['12:40', '13:20'], 8 => ['13:20', '14:00'], 9 => ['14:00', '14:40']] as $period => [$start, $end]) {
            Schedule::create(['school_class_id' => $this->class->id, 'teacher_id' => $teacher->id, 'subject_id' => $subject->id, 'day' => 1, 'period' => $period, 'starts_at' => $start, 'ends_at' => $end]);
        }
        foreach ([7, 9] as $period) {
            Journal::forceCreate(['teacher_id' => $teacher->id, 'school_class_id' => $this->class->id, 'subject_id' => $subject->id, 'date' => '2027-01-04', 'period' => $period, 'material' => 'Asam basa']);
        }
        $this->check($teacher->user, 'pulang', '13:00:00');
        $this->travelTo(Carbon::parse('2027-01-04 18:00'));
        $counts = fn () => TeachingReport::counts(Teacher::with('user')->get(), today(), today())[$teacher->id];

        $this->assertSame(['jam_kbm' => 4, 'terlambat' => 2, 'sakit' => 0, 'izin_dinas' => 0, 'alpa' => 2], $counts());
        $this->set()->assertSessionHasNoErrors();
        // Jam 8 sesudah pulang tidak ditagih; jam 9 tetap dihitung karena jurnalnya diisi; pulang 13:00 bukan pulang cepat.
        $this->assertSame(['jam_kbm' => 3, 'terlambat' => 0, 'sakit' => 0, 'izin_dinas' => 0, 'alpa' => 1], $counts());
    }
}
