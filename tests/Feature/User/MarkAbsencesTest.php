<?php

namespace Tests\Feature\User;

use App\Enums\Role;
use App\Models\CalendarEvent;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SchoolDaySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MarkAbsencesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, SchoolDaySeeder::class]);
    }

    public function test_marks_absent_and_approved_leave_after_check_out_time()
    {
        $absent = User::factory()->create()->assignRole(Role::Siswa->value);
        $sick = User::factory()->create()->assignRole(Role::Guru->value);
        $present = User::factory()->create()->assignRole(Role::Siswa->value);
        $admin = User::factory()->create()->assignRole(Role::Admin->value);
        $inactive = User::factory()->create(['is_active' => false])->assignRole(Role::Siswa->value);

        $leave = $sick->leaveRequests()->create(['type' => 'sakit', 'starts_on' => '2027-01-04', 'ends_on' => '2027-01-05', 'reason' => 'Demam']);
        $leave->forceFill(['status' => 'disetujui'])->save();
        $present->dailyStatuses()->create(['date' => '2027-01-04', 'status' => 'hadir']);

        Carbon::setTestNow('2027-01-04 16:00:00');
        $this->artisan('presensi:tandai-alpa')->assertSuccessful();
        $this->assertDatabaseCount('daily_statuses', 1);

        Carbon::setTestNow('2027-01-04 16:15:00');
        $this->artisan('presensi:tandai-alpa')->assertSuccessful();
        $this->artisan('presensi:tandai-alpa')->assertSuccessful();

        $this->assertSame('alpa', $absent->dailyStatuses()->value('status'));
        $this->assertSame('sakit', $sick->dailyStatuses()->value('status'));
        $this->assertSame('hadir', $present->dailyStatuses()->value('status'));
        $this->assertSame(0, $admin->dailyStatuses()->count());
        $this->assertSame(0, $inactive->dailyStatuses()->count());
        $this->assertDatabaseCount('daily_statuses', 3);
    }

    public function test_does_nothing_on_sunday()
    {
        User::factory()->create()->assignRole(Role::Siswa->value);
        Carbon::setTestNow('2027-01-10 17:00:00');

        $this->artisan('presensi:tandai-alpa')->assertSuccessful();

        $this->assertDatabaseCount('daily_statuses', 0);
    }

    public function test_a_holiday_marked_afterwards_clears_automatic_absences_and_removing_it_restores_them()
    {
        Carbon::setTestNow('2027-01-04 17:00:00');
        $admin = User::factory()->create()->assignRole(Role::Admin->value);
        $student = User::factory()->create()->assignRole(Role::Siswa->value);
        $corrected = User::factory()->create()->assignRole(Role::Siswa->value);
        $corrected->dailyStatuses()->create(['date' => '2027-01-04', 'status' => 'alpa', 'source' => 'koreksi']);
        $this->artisan('presensi:tandai-alpa');
        $this->assertSame('alpa', $student->dailyStatuses()->value('status'));

        Carbon::setTestNow('2027-01-05 08:00:00');
        $this->actingAs($admin)->post(route('panel.calendar.store'), ['date' => '2027-01-04', 'type' => 'libur', 'description' => 'Banjir'])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $student->dailyStatuses()->count());
        $this->assertSame(1, $corrected->dailyStatuses()->count());

        $this->actingAs($admin)->delete(route('panel.calendar.destroy', CalendarEvent::firstOrFail()));
        $this->assertSame(['2027-01-04' => 'alpa'], $student->dailyStatuses()->get()
            ->mapWithKeys(fn ($status) => [$status->date->toDateString() => $status->status])->all());
    }
}
