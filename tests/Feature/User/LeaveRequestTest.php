<?php

namespace Tests\Feature\User;

use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\CalendarEvent;
use App\Models\LeaveRequest;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\LeaveRequestUpdate;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SchoolDaySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LeaveRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $homeroom;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, SchoolDaySeeder::class]);
        Storage::fake('local');
        Notification::fake();
        Carbon::setTestNow('2027-01-06 09:00:00'); // Rabu

        $this->homeroom = User::factory()->create()->assignRole(Role::WaliKelas->value);
        $teacher = Teacher::create(['user_id' => $this->homeroom->id]);
        $year = AcademicYear::create(['name' => '2026/2027', 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30', 'is_active' => true]);
        $class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => 'X-1', 'grade' => 10, 'homeroom_teacher_id' => $teacher->id]);

        $this->student = User::factory()->create()->assignRole(Role::Siswa->value);
        $this->student->student()->create(['nisn' => '0012345678', 'gender' => 'P', 'school_class_id' => $class->id]);
    }

    private function submit(User $user, array $overrides = [])
    {
        return $this->actingAs($user)->post(route('leave-requests.store'), array_merge([
            'type' => 'sakit',
            'starts_on' => '2027-01-04',
            'ends_on' => '2027-01-06',
            'reason' => 'Demam',
            'attachment' => UploadedFile::fake()->image('surat.jpg'),
        ], $overrides));
    }

    public function test_student_request_goes_to_homeroom_teacher()
    {
        $this->submit($this->student)->assertSessionHasNoErrors();

        $leave = LeaveRequest::firstOrFail();
        $this->assertSame('menunggu', $leave->status);
        Storage::disk('local')->assertExists($leave->attachment_path);
        $this->assertStringEndsWith('.webp', $leave->attachment_path);
        Notification::assertSentTo($this->homeroom, LeaveRequestUpdate::class,
            fn (LeaveRequestUpdate $notification) => $notification->toArray($this->homeroom)['url'] === '/kelas/pengajuan'
                && $notification->toArray($this->student)['url'] === '/pengajuan');
    }

    public function test_student_must_attach_a_letter_for_sick_leave()
    {
        $this->submit($this->student, ['attachment' => null])->assertSessionHasErrors('attachment');
    }

    public function test_students_cannot_request_official_duty()
    {
        $this->submit($this->student, ['type' => 'dinas_luar'])->assertSessionHasErrors('type');
    }

    public function test_approval_updates_daily_statuses_of_past_school_days()
    {
        CalendarEvent::create(['date' => '2027-01-05', 'type' => 'libur', 'description' => 'Isra Mikraj']);
        $this->submit($this->student);
        $leave = LeaveRequest::firstOrFail();
        $this->student->dailyStatuses()->create(['date' => '2027-01-04', 'status' => 'alpa']);

        $this->actingAs($this->homeroom)->put(route('leave-requests.approve', $leave))->assertSessionHasNoErrors();

        $this->assertSame('disetujui', $leave->refresh()->status);
        $this->assertSame(['2027-01-04' => 'sakit', '2027-01-06' => 'sakit'], $this->student->dailyStatuses()
            ->orderBy('date')->get()->mapWithKeys(fn ($status) => [$status->date->toDateString() => $status->status])->all(),
            '5 Januari libur Isra Mikraj tidak diberi status');
        Notification::assertSentTo($this->student, LeaveRequestUpdate::class);
    }

    public function test_other_teachers_and_admins_cannot_decide_a_student_request()
    {
        $this->submit($this->student);
        $leave = LeaveRequest::firstOrFail();

        $otherTeacher = User::factory()->create()->assignRole(Role::WaliKelas->value);
        $admin = User::factory()->create()->assignRole(Role::Admin->value);

        $this->actingAs($otherTeacher)->put(route('leave-requests.approve', $leave))->assertForbidden();
        $this->actingAs($admin)->put(route('leave-requests.approve', $leave))->assertForbidden();
        $this->actingAs($this->student)->put(route('leave-requests.approve', $leave))->assertForbidden();
    }

    public function test_rejection_requires_a_reason()
    {
        $this->submit($this->student);
        $leave = LeaveRequest::firstOrFail();

        $this->actingAs($this->homeroom)->put(route('leave-requests.reject', $leave))->assertSessionHasErrors('rejection_reason');
        $this->actingAs($this->homeroom)->put(route('leave-requests.reject', $leave), ['rejection_reason' => 'Surat tidak jelas'])
            ->assertSessionHasNoErrors();

        $this->assertSame('ditolak', $leave->refresh()->status);
        $this->actingAs($this->homeroom)->put(route('leave-requests.approve', $leave))->assertStatus(409);
    }

    public function test_teacher_request_is_decided_by_admin()
    {
        $teacher = User::factory()->create()->assignRole(Role::Guru->value);
        $admin = User::factory()->create()->assignRole(Role::Admin->value);

        $this->submit($teacher, ['type' => 'dinas_luar', 'attachment' => null])->assertSessionHasNoErrors();
        $leave = LeaveRequest::firstOrFail();
        Notification::assertSentTo($admin, LeaveRequestUpdate::class);

        $this->actingAs($this->homeroom)->put(route('leave-requests.approve', $leave))->assertForbidden();
        $this->actingAs($admin)->put(route('leave-requests.approve', $leave))->assertSessionHasNoErrors();
    }

    public function test_early_leave_is_always_for_today()
    {
        $this->submit($this->student, ['type' => 'cepat_pulang', 'starts_on' => '2027-01-08', 'ends_on' => '2027-01-09'])
            ->assertSessionHasNoErrors();

        $leave = LeaveRequest::firstOrFail();
        $this->assertSame('2027-01-06', $leave->starts_on->toDateString());
        $this->assertSame('2027-01-06', $leave->ends_on->toDateString());
    }

    public function test_attachment_is_only_visible_to_owner_and_approver()
    {
        $this->submit($this->student);
        $leave = LeaveRequest::firstOrFail();
        $stranger = User::factory()->create()->assignRole(Role::Siswa->value);

        $this->actingAs($this->student)->get(route('leave-requests.attachment', $leave))->assertOk();
        $this->actingAs($this->homeroom)->get(route('leave-requests.attachment', $leave))->assertOk();
        $this->actingAs($stranger)->get(route('leave-requests.attachment', $leave))->assertForbidden();
    }

    public function test_admin_decides_when_the_class_has_no_homeroom_teacher()
    {
        SchoolClass::query()->update(['homeroom_teacher_id' => null]);
        $admin = User::factory()->create()->assignRole(Role::Admin->value);

        $this->submit($this->student)->assertSessionHasNoErrors();
        $leave = LeaveRequest::firstOrFail();
        Notification::assertSentTo($admin, LeaveRequestUpdate::class);

        $this->actingAs($admin)->get(route('panel.approvals.index'))->assertInertia(fn ($page) => $page
            ->has('requests', 1)->where('requests.0.role', 'Siswa'));
        $this->actingAs($this->homeroom)->put(route('leave-requests.approve', $leave))->assertForbidden();
        $this->actingAs($admin)->put(route('leave-requests.approve', $leave))->assertSessionHasNoErrors();
    }
}
