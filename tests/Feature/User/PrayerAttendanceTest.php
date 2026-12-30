<?php

namespace Tests\Feature\User;

use App\Actions\BindDevice;
use App\Enums\Role;
use App\Models\AttendanceArea;
use App\Models\PrayerWindow;
use App\Models\SchoolProfile;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SchoolDaySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrayerAttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, SchoolDaySeeder::class]);
        Storage::fake('local');

        AttendanceArea::create([
            'base_geojson' => ['type' => 'Polygon', 'coordinates' => [[[120, -2], [120.001, -2], [120.001, -2.001], [120, -2.001], [120, -2]]]],
            'accuracy_limit_m' => 50,
        ]);
        foreach (['dzuhur' => ['12:00', '13:00'], 'jumat' => ['11:45', '13:00'], 'ashar' => ['15:15', '16:00']] as $type => [$start, $end]) {
            PrayerWindow::create(['type' => $type, 'starts_at' => $start, 'ends_at' => $end]);
        }
        Carbon::setTestNow('2027-01-04 12:10:00'); // Senin
    }

    private function student(string $gender): User
    {
        $user = User::factory()->create()->assignRole(Role::Siswa->value);
        $user->student()->create(['nisn' => fake()->unique()->numerify('00########'), 'gender' => $gender]);
        $user->devices()->create(['token_hash' => hash('sha256', 'hp-'.$user->id)]);

        return $user;
    }

    private function pray(User $user, array $overrides = [])
    {
        return $this->actingAs($user)->withCookie(BindDevice::COOKIE, 'hp-'.$user->id)
            ->post(route('prayer-attendance.store'), array_merge([
                'type' => 'dzuhur', 'status' => 'hadir', 'lat' => -2.0005, 'lng' => 120.0005, 'accuracy' => 10,
                'photo' => UploadedFile::fake()->image('swafoto.jpg'),
            ], $overrides));
    }

    public function test_student_prays_within_the_window()
    {
        $student = $this->student('L');

        $this->pray($student)->assertSessionHasNoErrors();

        $record = $student->student->prayerAttendances()->firstOrFail();
        $this->assertSame('hadir', $record->status);
        Storage::disk('local')->assertExists($record->photo_path);
    }

    public function test_student_prays_with_the_printed_qr_code()
    {
        SchoolProfile::current()->forceFill(['qr_token' => 'rahasia-sekolah'])->save();
        $student = $this->student('L');

        $this->pray($student, ['photo' => null, 'qr_code' => 'SIMANEM:rahasia-sekolah'])->assertSessionHasNoErrors();
        $this->assertSame('qr', $student->student->prayerAttendances()->value('method'));
    }

    public function test_outside_the_window_is_rejected()
    {
        Carbon::setTestNow('2027-01-04 13:05:00');

        $this->pray($this->student('L'))->assertSessionHasErrors('attendance');
    }

    public function test_boys_attend_jumat_instead_of_dzuhur_on_friday()
    {
        Carbon::setTestNow('2027-01-08 12:10:00'); // Jumat
        $boy = $this->student('L');
        $girl = $this->student('P');

        $this->pray($boy)->assertSessionHasErrors('attendance');
        $this->pray($boy, ['type' => 'jumat'])->assertSessionHasNoErrors();
        $this->pray($girl, ['type' => 'jumat'])->assertSessionHasErrors('attendance');
        $this->pray($girl)->assertSessionHasNoErrors();
    }

    public function test_only_girls_can_choose_berhalangan_without_location_or_photo()
    {
        $this->pray($this->student('L'), ['status' => 'berhalangan', 'photo' => null])->assertSessionHasErrors('attendance');

        $girl = $this->student('P');
        $this->actingAs($girl)->withCookie(BindDevice::COOKIE, 'hp-'.$girl->id)
            ->post(route('prayer-attendance.store'), ['type' => 'dzuhur', 'status' => 'berhalangan'])
            ->assertSessionHasNoErrors();

        $this->assertSame('berhalangan', $girl->student->prayerAttendances()->value('status'));
    }

    public function test_cannot_pray_twice_and_teachers_are_not_allowed()
    {
        $student = $this->student('L');
        $this->pray($student);
        $this->pray($student)->assertSessionHasErrors('attendance');

        $teacher = User::factory()->create()->assignRole(Role::Guru->value);
        $this->actingAs($teacher)->post(route('prayer-attendance.store'), [])->assertForbidden();
    }

    public function test_boys_who_missed_a_window_are_marked_tidak_sholat()
    {
        $prayed = $this->student('L');
        $missed = $this->student('L');
        $girl = $this->student('P');
        $this->pray($prayed);

        Carbon::setTestNow('2027-01-04 13:05:00');
        $this->artisan('presensi:tandai-tidak-sholat')->assertSuccessful();
        $this->artisan('presensi:tandai-tidak-sholat')->assertSuccessful();

        $this->assertSame(['dzuhur' => 'tidak_sholat'], $missed->student->prayerAttendances()->orderBy('type')->pluck('status', 'type')->all());
        $this->assertSame(['dzuhur' => 'hadir'], $prayed->student->prayerAttendances()->orderBy('type')->pluck('status', 'type')->all());
        $this->assertSame(0, $girl->student->prayerAttendances()->count());
    }

    public function test_non_muslim_students_and_students_on_leave_are_not_marked_or_reminded()
    {
        $christian = $this->student('L');
        $christian->student->update(['religion' => 'Kristen']);
        $sick = $this->student('L');
        $sick->leaveRequests()->create(['type' => 'sakit', 'starts_on' => '2027-01-04', 'ends_on' => '2027-01-04', 'reason' => 'Demam'])
            ->forceFill(['status' => 'disetujui'])->save();
        $missed = $this->student('L');

        Carbon::setTestNow('2027-01-04 13:05:00');
        $this->artisan('presensi:tandai-tidak-sholat')->assertSuccessful();

        $this->assertSame(0, $christian->student->prayerAttendances()->count());
        $this->assertSame(0, $sick->student->prayerAttendances()->count());
        $this->assertSame(['dzuhur'], $missed->student->prayerAttendances()->orderBy('type')->pluck('type')->all());

        $this->actingAs($christian)->get(route('prayers.index'))->assertForbidden();
        $this->actingAs($christian)->get(route('beranda'))->assertInertia(fn ($page) => $page->where('auth.prays', false)->has('prayers', 0));
        $this->pray($christian)->assertForbidden();
    }
}
