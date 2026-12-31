<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\ActivitySession;
use App\Models\Announcement;
use App\Models\AttendanceArea;
use App\Models\Journal;
use App\Models\LeaveRequest;
use App\Models\PrayerWindow;
use App\Models\Schedule;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\Substitution;
use App\Models\Teacher;
use App\Models\User;
use App\Support\AnnouncementFeed;
use App\Support\ClassAccess;
use App\Support\SchoolCalendar;
use App\Support\StudentAddress;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Halaman aplikasi siswa, guru, dan pegawai (PU-03 sampai PU-13). Hanya membaca data. */
class AppPageController extends Controller
{
    public function home(Request $request): Response
    {
        $user = $this->attendee($request);
        $student = $user->student;

        return Inertia::render('user/home', [
            'card' => $this->card($user),
            'studentCard' => $student ? $this->studentCard($student, $user) : null,
            'teaching' => $user->teacher ? $this->teachingToday($user->teacher) : [],
            'isHomeroom' => ClassAccess::homeroomClass($user) !== null,
            'today' => $this->today($user),
            'prayers' => $student ? $this->prayerToday($student) : [],
            'announcement' => AnnouncementFeed::for($user)->first(['id', 'title', 'created_at']),
        ]);
    }

    public function attendance(Request $request): Response
    {
        $user = $this->attendee($request);
        $student = $user->student;
        $nextPrayer = $student ? collect($this->prayerToday($student))->first(fn ($p) => $p['status'] === null && $p['state'] !== 'lewat') : null;

        return Inertia::render('user/attendance', [
            'today' => $this->today($user),
            'area' => AttendanceArea::forMap(),
            'nextPrayer' => $nextPrayer,
            'activityToday' => $student ? $this->sessionsToday($student)->first() : null,
            'isStudent' => $student !== null,
        ]);
    }

    public function prayers(Request $request): Response
    {
        $student = $this->attendee($request)->student;
        abort_unless($student?->prays() ?? false, 403, 'Presensi sholat hanya untuk siswa beragama Islam.');

        return Inertia::render('user/prayers', [
            'prayers' => $this->prayerToday($student),
            'gender' => $student->gender,
            'isSchoolDay' => SchoolCalendar::schoolDay(now()) !== null,
            'area' => AttendanceArea::forMap(),
        ]);
    }

    public function activities(Request $request): Response
    {
        $student = $this->attendee($request)->student ?? abort(403, 'Kelas kegiatan hanya untuk siswa.');
        $today = now()->toDateString();

        $activities = $student->activities()->orderBy('name')->get()->map(function (Activity $activity) use ($student, $today) {
            /** @var ActivitySession|null $session */
            $session = $activity->sessions()->where('date', '>=', $today)->orderBy('date')->orderBy('starts_at')->first();

            return [
                'id' => $activity->id,
                'name' => $activity->name,
                'type' => $activity->type,
                'session' => $session ? $this->session($session, $student) : null,
            ];
        });

        return Inertia::render('user/activities', [
            'activities' => $activities,
            'area' => AttendanceArea::forMap(),
        ]);
    }

    public function history(Request $request): Response
    {
        $user = $this->attendee($request);
        $data = $request->validate(['bulan' => ['nullable', 'date_format:Y-m']]);
        $month = CarbonImmutable::parse(($data['bulan'] ?? now()->format('Y-m')).'-01');
        $end = $month->endOfMonth()->min(now());

        $statuses = $user->dailyStatuses()->whereBetween('date', [$month->toDateString(), $end->toDateString()])->orderByDesc('date')->get();
        $times = $user->attendances()->whereBetween('date', [$month->toDateString(), $end->toDateString()])->get()
            ->groupBy(fn ($a) => $a->date->toDateString());

        return Inertia::render('user/history', [
            'month' => $month->format('Y-m'),
            'summary' => [
                'hadir' => $statuses->whereIn('status', ['hadir', 'terlambat', 'cepat_pulang'])->count(),
                'terlambat' => $statuses->whereNotNull('late_minutes')->count(),
                'izin_sakit' => $statuses->whereIn('status', ['izin', 'sakit', 'dinas_luar'])->count(),
                'alpa' => $statuses->where('status', 'alpa')->count(),
            ],
            'days' => $statuses->map(fn ($s) => [
                'date' => $s->date->toDateString(),
                'status' => $s->status,
                'late_minutes' => $s->late_minutes,
                ...collect(['masuk', 'pulang'])->mapWithKeys(fn (string $type) => [$type => ($record = $times->get($s->date->toDateString())?->firstWhere('type', $type))
                    ? ['time' => $record->recorded_at->format('H:i'), 'method' => $record->method] : null])->all(),
            ])->values(),
        ]);
    }

    public function schedule(Request $request): Response
    {
        $user = $this->attendee($request);
        $classId = $user->student?->school_class_id;
        $teacherId = $user->teacher?->id;

        $schedules = Schedule::query()
            ->when($classId, fn ($q) => $q->where('school_class_id', $classId), fn ($q) => $q->where('teacher_id', $teacherId ?? 0)->inActiveYear())
            ->with(['subject:id,name', 'teacher.user:id,name', 'schoolClass:id,name'])
            ->orderBy('day')->orderBy('period')->get()
            ->map(fn (Schedule $s) => [
                'id' => $s->id,
                'day' => $s->day,
                'period' => $s->period,
                ...$s->hours(),
                'subject' => $s->subject->name ?? '',
                'teacher' => $s->teacher->user->name ?? '',
                'class' => $s->schoolClass->name ?? '',
                'class_id' => $s->school_class_id,
            ]);

        return Inertia::render('user/schedule', ['schedules' => $schedules, 'today' => now()->isoWeekday(), 'forTeacher' => $user->student === null]);
    }

    public function announcements(Request $request): Response
    {
        $user = $this->attendee($request);

        return Inertia::render('user/announcements', [
            'canCreate' => $user->can('announce'),
            'announcements' => AnnouncementFeed::for($user)->with('author.roles')->limit(50)->get()->map(fn (Announcement $a) => [
                'id' => $a->id,
                'title' => $a->title,
                'body' => $a->body,
                'image' => $a->image,
                'sender' => $a->sender(),
                'target_type' => $a->target_type,
                'created_at' => $a->created_at?->toIso8601String(),
                'edited' => $a->updated_at?->gt($a->created_at) ?? false,
            ]),
        ]);
    }

    public function notifications(Request $request): Response
    {
        $user = $request->user() ?? abort(403);
        $notifications = $user->notifications()->limit(50)->get();
        $user->unreadNotifications()->update(['read_at' => now()]);

        return Inertia::render('user/notifications', [
            'unreadNotifications' => 0,
            'notifications' => $notifications->map(fn ($n) => [
                'id' => $n->id,
                'title' => $n->data['title'] ?? '',
                'body' => $n->data['body'] ?? '',
                'url' => $n->data['url'] ?? null,
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function leaveRequests(Request $request): Response
    {
        $user = $this->attendee($request);

        return Inertia::render('user/leave-requests/index', [
            'requests' => $user->leaveRequests()->latest()->limit(50)->get()->map(fn (LeaveRequest $l) => [
                'id' => $l->id,
                'type' => $l->type,
                'starts_on' => $l->starts_on->toDateString(),
                'ends_on' => $l->ends_on->toDateString(),
                'reason' => $l->reason,
                'status' => $l->status,
                'rejection_reason' => $l->rejection_reason,
            ]),
        ]);
    }

    public function createLeaveRequest(Request $request): Response
    {
        $user = $this->attendee($request);

        return Inertia::render('user/leave-requests/create', [
            'leave' => null,
            ...$this->leaveForm($user),
        ]);
    }

    public function editLeaveRequest(Request $request, LeaveRequest $leave): Response|RedirectResponse
    {
        Gate::authorize('manage', $leave);
        if ($leave->status !== 'menunggu') {
            return $this->failure('Pengajuan ini sudah diputuskan, jadi tidak bisa diubah lagi.')->setTargetUrl(route('leave-requests.index'));
        }
        $form = $this->leaveForm($leave->user);

        return Inertia::render('user/leave-requests/create', [
            ...$form,
            'minDate' => min($form['minDate'], $leave->starts_on->toDateString()),
            'leave' => [
                'id' => $leave->id,
                'type' => $leave->type,
                'starts_on' => $leave->starts_on->toDateString(),
                'ends_on' => $leave->ends_on->toDateString(),
                'reason' => $leave->reason,
                'has_attachment' => $leave->attachment_path !== null,
                'substitutes' => $leave->substitutions->map(fn (Substitution $row) => ['date' => $row->date->toDateString(), 'school_class_id' => $row->school_class_id, 'teacher_id' => $row->teacher_id]),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function leaveForm(User $user): array
    {
        $maxDate = now()->addDays(30);
        $weekly = $user->teacher?->weeklyClasses() ?? collect();

        return [
            'isStudent' => $user->student !== null,
            'minDate' => now()->subDays(7)->toDateString(),
            'maxDate' => $maxDate->toDateString(),
            // Untuk memilih guru pengganti: kelas yang diajar tiap hari dan hari sekolah yang bisa diajukan.
            'weekly' => $weekly,
            'schoolDates' => $weekly->isEmpty() ? [] : array_map(fn (CarbonImmutable $date) => $date->toDateString(), SchoolCalendar::days(Journal::oldestEditable(), $maxDate)),
            'teachers' => $weekly->isEmpty() ? [] : Teacher::options()->where('id', '!=', $user->teacher?->id)->values(),
        ];
    }

    public function guide(Request $request): Response
    {
        $this->attendee($request);

        return Inertia::render('user/guide');
    }

    public function password(Request $request): Response
    {
        $this->attendee($request);

        return Inertia::render('user/password', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function profile(Request $request): Response
    {
        $user = $this->attendee($request);

        return Inertia::render('user/profile', ['card' => $this->card($user)]);
    }

    /**
     * Alamat di kop kartu: alamat sekolah sampai nama kecamatan, seperti kartu cetak.
     */
    private function cardAddress(): string
    {
        $address = (string) config('school.address');
        $district = (string) config('school.district');
        $at = $district === '' ? false : mb_stripos($address, $district);

        return $at === false ? $address : mb_substr($address, 0, $at + mb_strlen($district));
    }

    /**
     * Isi kartu pelajar fisik: depan (data siswa, kepala sekolah) dan belakang (visi misi).
     *
     * @return array<string, mixed>
     */
    private function studentCard(Student $student, User $user): array
    {
        $birth = array_filter([$student->birth_place, $student->birth_date?->format('d-m-Y')]);
        $profile = SchoolProfile::current();

        return [
            'nis' => $student->nis,
            'nisn' => $student->nisn,
            'name' => $user->name,
            'photo' => $user->avatar,
            'gender' => $student->gender,
            'birth' => $birth ? implode(', ', $birth) : null,
            'religion' => $student->religion,
            'address' => StudentAddress::upToDistrict($student->address),
            'school' => [
                'agency' => config('school.agency'),
                'title' => config('school.card_title'),
                'address' => $this->cardAddress(),
                ...$profile->signatureBlock(),
                'vision' => $profile->vision,
                'missions' => $profile->missions ?? [],
            ],
        ];
    }

    /**
     * Jadwal mengajar hari ini, termasuk kelas guru lain yang digantikan, beserta apakah jurnalnya sudah diisi (PU-03 guru).
     *
     * @return array<int, array<string, mixed>>
     */
    private function teachingToday(Teacher $teacher): array
    {
        $today = now();
        $filled = $teacher->journals()->where('date', $today->toDateString())->whereNull('replaces_teacher_id')->get(['school_class_id', 'period']);
        $replacing = Substitution::cards($teacher, $today, $today)->flatMap(fn (array $row) => array_map(fn (array $lesson) => [
            'id' => "ganti-{$row['id']}-{$lesson['period']}",
            'class_id' => $row['class_id'],
            'class' => $row['class'],
            'subject' => $row['subject'],
            ...$lesson,
            'replacing' => ['id' => $row['id'], 'name' => $row['absent']],
        ], $row['periods']));

        return $teacher->schedules()->inActiveYear()->where('day', $today->isoWeekday())->with(['schoolClass:id,name', 'subject:id,name'])
            ->orderBy('period')->get()
            ->map(fn (Schedule $s) => [
                'id' => $s->id,
                'class_id' => $s->school_class_id,
                'class' => $s->schoolClass->name ?? '',
                'subject' => $s->subject->name ?? '',
                'period' => $s->period,
                ...$s->hours(),
                'journal' => $filled->contains(fn ($j) => $j->school_class_id === $s->school_class_id && $j->period === $s->period),
                'replacing' => null,
            ])->toBase()->concat($replacing)->sortBy('period')->values()->all();
    }

    private function attendee(Request $request): User
    {
        Gate::authorize('attend');

        return $request->user() ?? abort(403);
    }

    /** @return array<string, mixed> */
    private function card(User $user): array
    {
        $student = $user->student;
        $class = $student?->schoolClass;

        return [
            'name' => $user->name,
            'identifier' => $user->username,
            'kind' => $student ? 'siswa' : ($user->teacher ? 'guru' : 'pegawai'),
            'class' => $class?->name,
            'gender' => $student->gender ?? $user->teacher?->gender,
            'academic_year' => ($class->academicYear ?? AcademicYear::active())?->name,
        ];
    }

    /** @return array<string, mixed> */
    private function today(User $user): array
    {
        $now = now();
        $schoolDay = SchoolCalendar::schoolDay($now);
        $records = $user->attendances()->where('date', $now->toDateString())->get()->keyBy('type');
        $status = $user->dailyStatuses()->where('date', $now->toDateString())->first();

        return [
            'date' => $now->toDateString(),
            'now' => $now->format('H:i'),
            'schoolDay' => $schoolDay ? [
                'check_in' => substr($schoolDay->check_in_at, 0, 5),
                'check_in_until' => SchoolProfile::current()
                    ->checkInClosesAt($now->setTimeFromTimeString($schoolDay->check_in_at), $now->setTimeFromTimeString($schoolDay->check_out_at))
                    ->format('H:i'),
                'check_out' => substr($schoolDay->check_out_at, 0, 5),
            ] : null,
            'masuk' => $records->get('masuk')?->recorded_at->format('H:i'),
            'pulang' => $records->get('pulang')?->recorded_at->format('H:i'),
            'status' => $status?->status,
            'lateMinutes' => $status?->late_minutes,
            'earlyLeave' => $user->leaveRequests()->approvedOn($now->toDateString())->where('type', 'cepat_pulang')->exists(),
        ];
    }

    /**
     * Sholat hari ini yang berlaku untuk siswa ini.
     *
     * @return array<int, array<string, mixed>>
     */
    private function prayerToday(Student $student): array
    {
        $now = now();
        $schoolDay = SchoolCalendar::schoolDay($now);
        if (! $schoolDay) {
            return [];
        }
        $records = $student->prayerAttendances()->where('date', $now->toDateString())->get()->keyBy('type');

        return PrayerWindow::whereIn('type', $student->prayersOn($now))->orderBy('starts_at')->get()
            ->filter(fn (PrayerWindow $w) => $schoolDay->holds($w))
            ->map(function (PrayerWindow $w) use ($now, $records) {
                $start = $now->setTimeFromTimeString($w->starts_at);
                $end = $now->setTimeFromTimeString($w->ends_at);
                $record = $records->get($w->type);

                return [
                    'type' => $w->type,
                    'label' => PrayerWindow::LABELS[$w->type],
                    'starts_at' => $start->format('H:i'),
                    'ends_at' => $end->format('H:i'),
                    'state' => $this->windowState($start, $end),
                    'status' => $record?->status,
                    'recorded_at' => $record?->recorded_at?->format('H:i'),
                ];
            })->values()->all();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function sessionsToday(Student $student): Collection
    {
        return ActivitySession::query()
            ->where('date', now()->toDateString())
            ->whereHas('activity.members', fn ($q) => $q->whereKey($student->id))
            ->with('activity:id,name,type')->orderBy('starts_at')->get()
            ->map(fn (ActivitySession $s) => $this->session($s, $student));
    }

    /** @return array<string, mixed> */
    private function session(ActivitySession $session, Student $student): array
    {
        $now = now();
        $start = $session->date->setTimeFromTimeString($session->starts_at);
        $end = $session->date->setTimeFromTimeString($session->ends_at);
        $record = $session->attendances()->where('student_id', $student->id)->first();

        return [
            'id' => $session->id,
            'activity' => $session->activity->name,
            'date' => $session->date->toDateString(),
            'starts_at' => $start->format('H:i'),
            'ends_at' => $end->format('H:i'),
            'state' => $this->windowState($start, $end),
            'status' => $record?->status,
        ];
    }

    private function windowState(CarbonInterface $start, CarbonInterface $end): string
    {
        return match (true) {
            now()->lt($start) => 'belum',
            now()->gt($end) => 'lewat',
            default => 'dibuka',
        };
    }
}
