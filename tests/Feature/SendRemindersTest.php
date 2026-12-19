<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\DailyStatus;
use App\Models\PrayerWindow;
use App\Models\SchoolClass;
use App\Models\User;
use App\Notifications\Reminder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SchoolDaySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SendRemindersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, SchoolDaySeeder::class]);
        Notification::fake();
    }

    private function student(string $gender, ?SchoolClass $class = null): User
    {
        $user = User::factory()->create()->assignRole(Role::Siswa->value);
        $user->student()->create(['nisn' => fake()->unique()->numerify('00########'), 'gender' => $gender, 'school_class_id' => $class?->id]);

        return $user;
    }

    public function test_check_in_reminder_is_sent_once_and_skips_who_already_checked_in()
    {
        $this->travelTo('2027-01-04 07:20'); // Senin
        $waiting = User::factory()->create()->assignRole(Role::Guru->value);
        $done = User::factory()->create()->assignRole(Role::Guru->value);
        $done->attendances()->forceCreate(['user_id' => $done->id, 'date' => '2027-01-04', 'type' => 'masuk', 'recorded_at' => now(), 'lat' => 0, 'lng' => 0, 'accuracy_m' => 5, 'distance_to_edge_m' => 0]);

        $this->artisan('presensi:kirim-pengingat')->assertSuccessful();
        $this->artisan('presensi:kirim-pengingat')->assertSuccessful();

        Notification::assertSentToTimes($waiting, Reminder::class, 1);
        Notification::assertNotSentTo($done, Reminder::class);
    }

    public function test_friday_prayer_goes_to_boys_and_dzuhur_to_girls()
    {
        $this->travelTo('2027-01-08 12:05'); // Jumat
        PrayerWindow::create(['type' => 'jumat', 'starts_at' => '11:45', 'ends_at' => '12:45']);
        PrayerWindow::create(['type' => 'dzuhur', 'starts_at' => '12:00', 'ends_at' => '12:45']);
        $boy = $this->student('L');
        $girl = $this->student('P');

        $this->artisan('presensi:kirim-pengingat');

        Notification::assertSentTo($boy, Reminder::class, fn (Reminder $n) => $n->title === 'Sholat Jumat dibuka');
        Notification::assertNotSentTo($boy, Reminder::class, fn (Reminder $n) => $n->title === 'Sholat Dzuhur dibuka');
        Notification::assertSentTo($girl, Reminder::class, fn (Reminder $n) => $n->title === 'Sholat Dzuhur dibuka');
    }

    public function test_homeroom_teacher_gets_a_daily_digest_of_absences()
    {
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $wali = User::factory()->create()->assignRole(Role::Guru->value, Role::WaliKelas->value);
        $class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10, 'homeroom_teacher_id' => $wali->teacher()->create(['nip' => '1'])->id]);
        $absent = $this->student('L', $class);
        $absent->update(['name' => 'Rudi']);
        DailyStatus::create(['user_id' => $absent->id, 'date' => '2027-01-04', 'status' => 'alpa']);

        $this->travelTo('2027-01-04 16:50');
        $this->artisan('presensi:kirim-pengingat');

        Notification::assertSentTo($wali, Reminder::class, fn (Reminder $n) => str_contains($n->body, 'Alpa: Rudi'));
    }
}
