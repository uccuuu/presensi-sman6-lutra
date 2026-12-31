<?php

namespace Tests\Feature\User;

use App\Actions\BindDevice;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\AttendanceArea;
use App\Models\CalendarEvent;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SchoolDaySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    // Titik tengah persegi area dan titik sekitar 22 m di luar batas timur.
    private const INSIDE = ['lat' => -2.0005, 'lng' => 120.0005];

    private const OUTSIDE = ['lat' => -2.0005, 'lng' => 120.0012];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, SchoolDaySeeder::class]);
        Storage::fake('local');

        AttendanceArea::create([
            'base_geojson' => ['type' => 'Polygon', 'coordinates' => [[[120, -2], [120.001, -2], [120.001, -2.001], [120, -2.001], [120, -2]]]],
            'accuracy_limit_m' => 50,
        ]);

        $this->student = User::factory()->create()->assignRole(Role::Siswa->value);
        $this->student->devices()->create(['token_hash' => hash('sha256', 'hp-siswa')]);

        Carbon::setTestNow('2027-01-04 07:20:00'); // Senin
    }

    private function attend(array $overrides = [], string $device = 'hp-siswa')
    {
        return $this->actingAs($this->student)
            ->withCookie(BindDevice::COOKIE, $device)
            ->post(route('attendance.store'), array_merge([
                'type' => 'masuk',
                ...self::INSIDE,
                'accuracy' => 12,
                'photo' => UploadedFile::fake()->image('swafoto.jpg', 640, 480),
            ], $overrides));
    }

    public function test_on_time_check_in_is_recorded_as_present()
    {
        $this->attend()->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.attendance.status', 'hadir');

        $attendance = $this->student->attendances()->firstOrFail();
        $this->assertSame('2027-01-04 07:20:00', $attendance->recorded_at->format('Y-m-d H:i:s'));
        $this->assertLessThan(0, (float) $attendance->distance_to_edge_m);
        Storage::disk('local')->assertExists($attendance->photo_path);
        $this->assertStringEndsWith('.webp', $attendance->photo_path);
    }

    public function test_printed_qr_code_works_only_inside_the_area_while_the_school_keeps_it_on()
    {
        $qr = fn (string $code, array $place = self::INSIDE) => $this->attend(['photo' => null, 'qr_code' => $code, ...$place]);
        $this->attend(['photo' => null])->assertSessionHasErrors('photo');
        $qr('SIMANEM:apa-saja')->assertSessionHasErrors(['attendance' => 'Absen dengan kode QR belum dinyalakan sekolah. Pakai swafoto.']);

        SchoolProfile::current()->forceFill(['qr_token' => 'rahasia-sekolah'])->save();
        $qr('SIMANEM:tebakan')->assertSessionHasErrors('attendance');
        $qr('SIMANEM:rahasia-sekolah', self::OUTSIDE)->assertSessionHasErrors('attendance');
        $this->assertSame(0, $this->student->attendances()->count());

        $qr('SIMANEM:rahasia-sekolah')->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.attendance.status', 'hadir');
        $attendance = $this->student->attendances()->firstOrFail();
        $this->assertSame(['qr', null], [$attendance->method, $attendance->photo_path]);
        $this->assertSame([], Storage::disk('local')->allFiles());

        // Hasilnya terlihat di riwayat siswa dan di rekap admin.
        $this->actingAs($this->student)->get(route('history'))
            ->assertInertia(fn ($page) => $page->where('days.0.masuk', ['time' => '07:20', 'method' => 'qr']));
        $admin = User::factory()->create()->assignRole(Role::Admin->value);
        $class = SchoolClass::create(['academic_year_id' => AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-13', 'ends_on' => '2027-06-30', 'is_active' => true])->id, 'name' => 'X-1', 'grade' => 10]);
        $this->student->student()->create(['nisn' => '0011223344', 'gender' => 'L', 'school_class_id' => $class->id]);
        $this->actingAs($admin)->get(route('panel.reports.index', ['group' => 'kelas', 'school_class_id' => $class->id, 'from' => '2027-01-04', 'to' => '2027-01-04']))
            ->assertInertia(fn ($page) => $page->where('headings.11', 'Absen masuk pakai QR')->where('rows.0.11', 1));

        // Admin mengganti kode bila fotonya tersebar: kode lama langsung ditolak.
        $this->actingAs($admin)->put(route('panel.settings.qr-code.update'))->assertSessionHasNoErrors();
        $this->assertNotSame('rahasia-sekolah', SchoolProfile::current()->qr_token);
        $this->actingAs($admin)->get(route('panel.settings.index'))
            ->assertInertia(fn ($page) => $page->where('qrCode', 'SIMANEM:'.SchoolProfile::current()->qr_token));
        $this->actingAs($admin)->delete(route('panel.settings.qr-code.destroy'));
        $this->assertNull(SchoolProfile::current()->qr_token);
        $this->actingAs($this->student)->put(route('panel.settings.qr-code.update'))->assertForbidden();
    }

    public function test_late_check_in_records_late_minutes()
    {
        Carbon::setTestNow('2027-01-04 07:42:10');

        $this->attend()->assertSessionHasNoErrors();

        $status = $this->student->dailyStatuses()->firstOrFail();
        $this->assertSame('terlambat', $status->status);
        $this->assertSame(13, $status->late_minutes);
    }

    public function test_check_in_closes_after_the_late_tolerance()
    {
        SchoolProfile::create(['late_tolerance_minutes' => 15]); // jam masuk 07:30, ditutup 07:45

        Carbon::setTestNow('2027-01-04 07:44:00');
        $this->actingAs($this->student)->get(route('attendance.index'))
            ->assertInertia(fn ($page) => $page->where('today.schoolDay.check_in_until', '07:45'));
        $this->attend()->assertSessionHasNoErrors();
        $this->assertSame(14, $this->student->dailyStatuses()->value('late_minutes'));

        $this->student->attendances()->delete();
        $this->student->dailyStatuses()->delete();
        Carbon::setTestNow('2027-01-04 07:45:00');
        $this->attend()->assertSessionHasErrors(['attendance' => 'Absen masuk sudah ditutup pukul 07:45. Ajukan izin bila ada keperluan.']);
        $this->assertSame(0, $this->student->attendances()->count());
    }

    public function test_without_tolerance_check_in_stays_open_until_check_out()
    {
        Carbon::setTestNow('2027-01-04 13:00:00');
        $this->actingAs($this->student)->get(route('attendance.index'))
            ->assertInertia(fn ($page) => $page->where('today.schoolDay.check_in_until', '16:15'));
        $this->attend()->assertSessionHasNoErrors();
    }

    public function test_check_in_outside_the_area_is_rejected()
    {
        $this->attend(self::OUTSIDE)->assertSessionHasErrors('attendance');

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_principal_expansion_lets_nearby_points_in()
    {
        AttendanceArea::query()->update(['expansion_m' => 25]);

        $this->attend(self::OUTSIDE)->assertSessionHasNoErrors();
    }

    public function test_poor_gps_accuracy_is_rejected()
    {
        $this->attend(['accuracy' => 80])->assertSessionHasErrors('attendance');
    }

    public function test_unregistered_device_is_rejected()
    {
        $this->attend([], 'hp-teman')->assertSessionHasErrors('attendance');
    }

    public function test_photo_is_required()
    {
        $this->attend(['photo' => null])->assertSessionHasErrors('photo');
    }

    public function test_cannot_check_in_twice()
    {
        $this->attend();
        $this->attend()->assertSessionHasErrors('attendance');

        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_no_attendance_on_holidays_and_sundays()
    {
        CalendarEvent::create(['date' => '2027-01-04', 'type' => 'libur', 'description' => 'Libur sekolah']);
        $this->attend()->assertSessionHasErrors('attendance');

        Carbon::setTestNow('2027-01-10 08:00:00'); // Minggu
        $this->attend()->assertSessionHasErrors('attendance');
    }

    public function test_early_check_out_needs_an_approved_request()
    {
        Carbon::setTestNow('2027-01-04 13:00:00');
        $this->attend(['type' => 'pulang'])->assertSessionHasErrors('attendance');

        $request = $this->student->leaveRequests()->create([
            'type' => 'cepat_pulang', 'starts_on' => '2027-01-04', 'ends_on' => '2027-01-04', 'reason' => 'Sakit',
        ]);
        $request->forceFill(['status' => 'disetujui'])->save();

        $this->attend(['type' => 'pulang'])->assertSessionHasNoErrors();
        $this->assertSame('cepat_pulang', $this->student->dailyStatuses()->firstOrFail()->status);
    }

    public function test_check_out_without_check_in_is_late_without_minutes()
    {
        Carbon::setTestNow('2027-01-04 16:20:00');

        $this->attend(['type' => 'pulang'])->assertSessionHasNoErrors();

        $status = $this->student->dailyStatuses()->firstOrFail();
        $this->assertSame('terlambat', $status->status);
        $this->assertNull($status->late_minutes);
        $this->assertTrue($status->missing_check_in);
    }

    public function test_admins_do_not_take_attendance()
    {
        $admin = User::factory()->create()->assignRole(Role::Admin->value);

        $this->actingAs($admin)->post(route('attendance.store'), [])->assertForbidden();
    }
}
