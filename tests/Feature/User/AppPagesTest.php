<?php

namespace Tests\Feature\User;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\Announcement;
use App\Models\PrayerWindow;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Subject;
use App\Models\User;
use App\Notifications\Reminder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SchoolDaySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AppPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private SchoolClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, SchoolDaySeeder::class]);
        $this->travelTo('2027-01-08 12:10'); // Jumat
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $this->class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10]);
        $this->user = User::factory()->create(['name' => 'Andi Saputra', 'username' => '0071234567'])->assignRole(Role::Siswa->value);
        $this->user->student()->create(['nisn' => '0071234567', 'gender' => 'L', 'school_class_id' => $this->class->id]);
    }

    public function test_attendees_land_on_home_with_their_card_and_today()
    {
        $this->actingAs($this->user)->get(route('dashboard'))->assertRedirect(route('beranda'));

        $this->actingAs($this->user)->get(route('beranda'))->assertInertia(fn (Assert $page) => $page
            ->component('user/home')
            ->where('card.class', 'X-1')
            ->where('studentCard.nisn', '0071234567')
            ->where('card.academic_year', '2026/2027')
            ->where('today.schoolDay.check_in', '07:30')
            ->where('today.masuk', null));
    }

    public function test_boys_see_jumat_and_girls_see_dzuhur_on_friday()
    {
        PrayerWindow::create(['type' => 'dzuhur', 'starts_at' => '12:00', 'ends_at' => '12:45']);
        PrayerWindow::create(['type' => 'jumat', 'starts_at' => '11:45', 'ends_at' => '12:45']);

        $this->actingAs($this->user)->get(route('prayers.index'))->assertInertia(fn (Assert $page) => $page
            ->has('prayers', 1)
            ->where('prayers.0.type', 'jumat')
            ->where('prayers.0.state', 'dibuka'));
    }

    public function test_announcements_only_show_those_targeted_at_the_user()
    {
        $author = User::factory()->create();
        $make = fn (string $type, ?int $target, string $title) => Announcement::forceCreate(['author_id' => $author->id, 'target_type' => $type, 'target_id' => $target, 'title' => $title, 'body' => '-']);
        $make('semua', null, 'Untuk semua');
        $make('kelas', $this->class->id, 'Untuk X-1');
        $make('jenjang', 12, 'Untuk kelas 12');
        $activity = Activity::create(['name' => 'Pramuka', 'type' => 'ekstrakurikuler']);
        $make('kegiatan', $activity->id, 'Untuk Pramuka');

        $this->actingAs($this->user)->get(route('announcements.index'))->assertInertia(fn (Assert $page) => $page
            ->has('announcements', 2));

        $activity->members()->attach($this->user->student?->id);
        $this->actingAs($this->user)->get(route('announcements.index'))->assertInertia(fn (Assert $page) => $page
            ->has('announcements', 3));
    }

    public function test_schedule_history_leave_and_profile_pages_render()
    {
        $teacher = User::factory()->create(['name' => 'Bu Rina'])->assignRole(Role::Guru->value);
        $this->class->schedules()->create(['teacher_id' => $teacher->teacher()->create(['nip' => '1'])->id, 'subject_id' => Subject::create(['name' => 'Matematika'])->id, 'day' => 5, 'period' => 1, 'starts_at' => '07:30', 'ends_at' => '08:15']);
        $this->user->dailyStatuses()->create(['date' => '2027-01-07', 'status' => 'terlambat', 'late_minutes' => 4]);

        $this->actingAs($this->user)->get(route('schedule'))->assertInertia(fn (Assert $page) => $page
            ->where('schedules.0.subject', 'Matematika')->where('schedules.0.teacher', 'Bu Rina')->where('forTeacher', false));
        $this->actingAs($this->user)->get(route('history', ['bulan' => '2027-01']))->assertInertia(fn (Assert $page) => $page
            ->where('summary.hadir', 1)->where('summary.terlambat', 1)->has('days', 1));
        $this->actingAs($this->user)->get(route('history', ['bulan' => 'bukan-bulan']))->assertSessionHasErrors('bulan');
        $this->actingAs($this->user)->get(route('leave-requests.index'))->assertOk();
        $this->actingAs($this->user)->get(route('leave-requests.create'))->assertInertia(fn (Assert $page) => $page->where('isStudent', true));
        $this->actingAs($this->user)->get(route('profil'))->assertOk();
        $this->actingAs($this->user)->get(route('attendance.index'))->assertInertia(fn (Assert $page) => $page->where('isStudent', true));
        $this->actingAs($this->user)->get(route('activities.index'))->assertOk();
    }

    public function test_student_home_shows_the_printed_card_and_teachers_do_not()
    {
        $this->user->student?->update(['nis' => '5170', 'birth_place' => 'Amassangan 1', 'birth_date' => '2008-05-23', 'religion' => 'Islam']);
        SchoolProfile::create(['missions' => ['Misi satu'], 'card_date' => '2024-07-09']);
        config(['school.district' => 'Malangke Barat', 'school.address' => 'Jl. Poros Beton Km 2 Amassangan, Kecamatan Malangke Barat, Kabupaten Luwu Utara']);

        $this->actingAs($this->user)->get(route('beranda'))->assertInertia(fn (Assert $page) => $page
            ->where('studentCard.nis', '5170')
            ->where('studentCard.birth', 'Amassangan 1, 23-05-2008')
            ->where('studentCard.address', null)
            ->where('studentCard.school.principal', null)
            ->where('studentCard.school.missions', ['Misi satu'])
            ->where('studentCard.school.date', '09 Juli 2024')
            ->where('studentCard.school.address', 'Jl. Poros Beton Km 2 Amassangan, Kecamatan Malangke Barat'));

        // Data alamat sampai provinsi, kartu hanya sampai kecamatan.
        $this->user->student?->update(['address' => 'Dusun Amassangan, Desa Baloli, Kec. Malangke Barat, Kab. Luwu Utara, Sulawesi Selatan']);
        $this->actingAs($this->user)->get(route('beranda'))->assertInertia(fn (Assert $page) => $page
            ->where('studentCard.address', 'Dusun Amassangan, Desa Baloli, Kec. Malangke Barat'));

        $teacher = User::factory()->create()->assignRole(Role::Guru->value);
        $teacher->teacher()->create(['nip' => '2']);
        $this->actingAs($teacher)->get(route('beranda'))->assertInertia(fn (Assert $page) => $page->where('studentCard', null));
    }

    public function test_notifications_page_marks_them_read()
    {
        $this->user->notify(new Reminder('Halo', 'Isi'));
        $this->assertSame(1, $this->user->unreadNotifications()->count());

        $this->actingAs($this->user)->get(route('notifications.index'))->assertInertia(fn (Assert $page) => $page->where('notifications.0.read', false));
        $this->assertSame(0, $this->user->unreadNotifications()->count());
    }

    public function test_admins_cannot_open_attendee_pages()
    {
        $admin = User::factory()->create()->assignRole(Role::Admin->value);
        $this->actingAs($admin)->get(route('beranda'))->assertForbidden();
    }
}
