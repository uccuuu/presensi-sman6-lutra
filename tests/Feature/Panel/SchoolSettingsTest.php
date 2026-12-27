<?php

namespace Tests\Feature\Panel;

use App\Enums\Role;
use App\Models\CalendarEvent;
use App\Models\PrayerWindow;
use App\Models\SchoolDay;
use App\Models\SchoolProfile;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create()->assignRole(Role::Admin->value);
    }

    public function test_admin_sets_school_days_and_hours()
    {
        $days = collect(range(1, 7))->map(fn ($day) => [
            'day' => $day, 'is_active' => $day <= 5, 'check_in_at' => '07:15', 'check_out_at' => $day === 5 ? '11:30' : '14:00',
        ])->all();

        $this->actingAs($this->admin)->put(route('panel.settings.school-days'), ['days' => $days])->assertSessionHasNoErrors();

        $this->assertSame(5, SchoolDay::where('is_active', true)->count());
        $this->assertSame('11:30', SchoolDay::where('day', 5)->value('check_out_at'));
        $this->assertDatabaseHas('activity_log', ['log_name' => 'pengaturan']);
    }

    public function test_check_out_must_be_after_check_in()
    {
        $days = collect(range(1, 7))->map(fn ($day) => ['day' => $day, 'is_active' => true, 'check_in_at' => '10:00', 'check_out_at' => '09:00'])->all();

        $this->actingAs($this->admin)->put(route('panel.settings.school-days'), ['days' => $days])->assertSessionHasErrors();
    }

    public function test_admin_sets_prayer_windows()
    {
        $windows = [
            ['type' => 'dhuha', 'starts_at' => '07:00', 'ends_at' => '07:30'],
            ['type' => 'dzuhur', 'starts_at' => '12:10', 'ends_at' => '12:50'],
            ['type' => 'jumat', 'starts_at' => '11:50', 'ends_at' => '12:50'],
            ['type' => 'ashar', 'starts_at' => '15:30', 'ends_at' => '16:00'],
        ];

        $this->actingAs($this->admin)->put(route('panel.settings.prayer-windows'), ['windows' => $windows])->assertSessionHasNoErrors();

        $this->assertSame(4, PrayerWindow::count());
    }

    public function test_admin_manages_the_academic_calendar()
    {
        $event = ['date' => '2027-01-05', 'type' => 'libur', 'description' => 'Isra Mikraj'];

        $this->actingAs($this->admin)->post(route('panel.calendar.store'), $event)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('panel.calendar.store'), $event)->assertSessionHasErrors('type');

        $this->actingAs($this->admin)->delete(route('panel.calendar.destroy', CalendarEvent::firstOrFail()))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('calendar_events', 0);
    }

    public function test_only_admin_changes_settings()
    {
        foreach ([Role::KepalaSekolah, Role::Guru, Role::SuperAdmin] as $role) {
            $user = User::factory()->create()->assignRole($role->value);
            $this->actingAs($user)->post(route('panel.calendar.store'), ['date' => '2027-01-05', 'type' => 'libur', 'description' => 'x'])->assertForbidden();
        }
    }

    public function test_settings_page_fills_defaults_and_is_admin_only()
    {
        $this->actingAs($this->admin)->get(route('panel.settings.index'))
            ->assertInertia(fn ($page) => $page->component('panel/settings')
                ->has('days', 7)->has('windows', 4)
                ->where('days.6.is_active', false)
                ->where('windows.0.type', 'dhuha'));

        $kepsek = User::factory()->create()->assignRole(Role::KepalaSekolah->value);
        $this->actingAs($kepsek)->get(route('panel.settings.index'))->assertForbidden();
    }

    public function test_calendar_page_lists_events_of_the_month()
    {
        CalendarEvent::create(['date' => '2027-01-15', 'type' => 'kokurikuler', 'description' => 'Kokurikuler']);
        CalendarEvent::create(['date' => '2027-02-01', 'type' => 'libur', 'description' => 'Libur']);

        $this->actingAs($this->admin)->get(route('panel.calendar.index', ['bulan' => '2027-01']))
            ->assertInertia(fn ($page) => $page->component('panel/calendar')
                ->where('month', '2027-01')
                ->has('events', 1)
                ->where('events.0.date', '2027-01-15'));
    }

    public function test_admin_sets_late_tolerance_with_school_days()
    {
        $days = collect(range(1, 7))->map(fn ($day) => ['day' => $day, 'is_active' => $day <= 5, 'check_in_at' => '07:30', 'check_out_at' => '16:15'])->all();

        $this->actingAs($this->admin)->put(route('panel.settings.school-days'), ['days' => $days, 'late_tolerance_minutes' => 15])->assertSessionHasNoErrors();
        $this->assertSame(15, SchoolProfile::current()->late_tolerance_minutes);
        $this->actingAs($this->admin)->get(route('panel.settings.index'))->assertInertia(fn ($page) => $page->where('lateTolerance', 15));

        $this->actingAs($this->admin)->put(route('panel.settings.school-days'), ['days' => $days, 'late_tolerance_minutes' => 999])->assertSessionHasErrors('late_tolerance_minutes');
        $this->actingAs($this->admin)->put(route('panel.settings.school-days'), ['days' => $days, 'late_tolerance_minutes' => null])->assertSessionHasNoErrors();
        $this->assertNull(SchoolProfile::current()->late_tolerance_minutes);
    }

    public function test_admin_fills_the_student_card_and_empty_missions_are_dropped()
    {
        $this->actingAs($this->admin)->put(route('panel.settings.card'), [
            'vision' => 'Unggul dalam prestasi', 'missions' => ['Misi satu', '  ', 'Misi dua'],
            'principal' => 'Drs. Muhammad Arif, M.Pd.', 'principal_nip' => '196805121994031007', 'card_date' => '2024-07-09',
        ])->assertSessionHasNoErrors();

        $profile = SchoolProfile::current();
        $this->assertSame(['Misi satu', 'Misi dua'], $profile->missions);
        $this->assertSame('196805121994031007', $profile->principal_nip);
        $this->assertDatabaseHas('activity_log', ['description' => 'Isi kartu pelajar diperbarui']);

        $this->actingAs($this->admin)->put(route('panel.settings.card'), ['missions' => [], 'principal_nip' => 'abc'])->assertSessionHasErrors('principal_nip');

        $kepsek = User::factory()->create()->assignRole(Role::KepalaSekolah->value);
        $this->actingAs($kepsek)->put(route('panel.settings.card'), ['missions' => []])->assertForbidden();
    }
}
