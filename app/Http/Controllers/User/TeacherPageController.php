<?php

namespace App\Http\Controllers\User;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Panel\PromotionController;
use App\Http\Controllers\User\AttendanceController as AttendanceActions;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\DailyStatus;
use App\Models\Journal;
use App\Models\LeaveRequest;
use App\Models\PrayerAttendance;
use App\Models\PrayerWindow;
use App\Models\PromotionPeriod;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Substitution;
use App\Models\Teacher;
use App\Models\User;
use App\Support\AnnouncementFeed;
use App\Support\AttendanceReport;
use App\Support\ClassAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Halaman guru (PU-10 sampai PU-12) dan wali kelas (hub kelas, PU-17 sampai PU-21). Hanya membaca data. */
class TeacherPageController extends Controller
{
    public function journals(Request $request): Response
    {
        $teacher = $this->teacher($request);
        $oldest = Journal::oldestEditable();

        return Inertia::render('teacher/journals', [
            'classes' => $this->taughtClasses($teacher),
            'lessons' => $teacher->schedules()->inActiveYear()->get(['school_class_id', 'day', 'period']),
            'substitutions' => Substitution::cards($teacher, $oldest, today()->addDays(30)),
            'journals' => $teacher->journals()->with(['schoolClass:id,name', 'subject:id,name', 'replaces.user:id,name'])
                ->where('date', '>=', $oldest->min(today()->startOfWeek())->toDateString())->orderByDesc('date')->orderByDesc('period')->get()
                ->map(fn (Journal $j) => [
                    'id' => $j->id,
                    'date' => $j->date->toDateString(),
                    'period' => $j->period,
                    'school_class_id' => $j->school_class_id,
                    'class' => $j->schoolClass->name ?? '',
                    'subject' => $j->subject?->name,
                    'material' => $j->material,
                    'notes' => $j->notes,
                    'replacing' => $j->replaces?->user?->name,
                    'editable' => $j->isEditable(),
                ]),
            'prefill' => [
                'school_class_id' => $request->integer('kelas') ?: null,
                'period' => $request->integer('jam') ?: null,
                'substitution' => $request->integer('ganti') ?: null,
            ],
            'oldest' => $oldest->toDateString(),
            'today' => now()->toDateString(),
        ]);
    }

    public function classAttendance(Request $request, SchoolClass $class): Response
    {
        $user = $request->user() ?? abort(403);
        abort_unless(ClassAccess::canCorrect($user, $class->id, now()), 403);
        $today = now()->toDateString();

        $students = $this->students($class);
        $statuses = DailyStatus::whereIn('user_id', $students->pluck('user_id'))->where('date', $today)->get()->keyBy('user_id');
        $checkIns = Attendance::whereIn('user_id', $students->pluck('user_id'))->where('date', $today)->where('type', 'masuk')->get()->keyBy('user_id');

        return Inertia::render('teacher/class-attendance', [
            'class' => ['id' => $class->id, 'name' => $class->name],
            'period' => $request->integer('jam') ?: null,
            'date' => $today,
            'students' => $students->map(fn ($s) => [
                'user_id' => $s['user_id'],
                'name' => $s['name'],
                'avatar' => $s['avatar'],
                'status' => $statuses->get($s['user_id'])?->status,
                'late_minutes' => $statuses->get($s['user_id'])?->late_minutes,
                'masuk' => $checkIns->get($s['user_id'])?->recorded_at->format('H:i'),
                'method' => $checkIns->get($s['user_id'])?->method,
            ])->values(),
        ]);
    }

    public function homeroom(Request $request): Response|RedirectResponse
    {
        if ($request->user()?->hasRole(Role::WaliKelas->value) && ! ClassAccess::homeroomClass($request->user())) {
            return $this->failure('Anda belum dipilih sebagai wali kelas mana pun. Hubungi admin sekolah.');
        }
        $class = $this->homeroomClass($request);
        $students = $this->students($class);
        $today = now()->toDateString();
        $statuses = DailyStatus::whereIn('user_id', $students->pluck('user_id'))->where('date', $today)->pluck('status');

        return Inertia::render('teacher/homeroom', [
            'class' => ['id' => $class->id, 'name' => $class->name, 'students' => $students->count()],
            'date' => $today,
            'summary' => [
                'hadir' => $statuses->filter(fn ($s) => in_array($s, ['hadir', 'cepat_pulang'], true))->count(),
                'terlambat' => $statuses->filter(fn ($s) => $s === 'terlambat')->count(),
                'keterangan' => $statuses->filter(fn ($s) => in_array($s, ['izin', 'sakit', 'dinas_luar'], true))->count(),
                'alpa' => $statuses->filter(fn ($s) => $s === 'alpa')->count(),
                'tidak_sholat' => PrayerAttendance::whereIn('student_id', $students->pluck('student_id'))->where('date', $today)->where('status', 'tidak_sholat')->count(),
            ],
            'pending' => LeaveRequest::whereIn('user_id', $students->pluck('user_id'))->where('status', 'menunggu')->count(),
            'promotion' => ($row = PromotionPeriod::open()?->classes()->where('school_class_id', $class->id)->first())
                ? ['submitted' => $row->submitted_at !== null] : null,
        ]);
    }

    public function approvals(Request $request): Response
    {
        $class = $this->homeroomClass($request);
        $status = in_array($request->query('status'), ['disetujui', 'ditolak'], true) ? $request->query('status') : 'menunggu';

        return Inertia::render('teacher/approvals', [
            'status' => $status,
            'requests' => LeaveRequest::whereIn('user_id', $this->students($class)->pluck('user_id'))
                ->where('status', $status)->with('user:id,name,avatar_path')->latest()->limit(100)->get()
                ->map(fn (LeaveRequest $leave) => $leave->card()),
        ]);
    }

    public function selfies(Request $request): Response
    {
        $class = $this->homeroomClass($request);
        $data = $request->validate([
            'tanggal' => ['nullable', 'date', 'before_or_equal:today'],
            'jenis' => ['nullable', Rule::in(['masuk', 'pulang', ...array_keys(PrayerWindow::LABELS)])],
        ]);
        $date = $data['tanggal'] ?? now()->toDateString();
        $type = $data['jenis'] ?? 'masuk';
        $students = $this->students($class)->keyBy('user_id');

        $items = in_array($type, ['masuk', 'pulang'], true)
            ? Attendance::whereIn('user_id', $students->keys())->where('date', $date)->where('type', $type)->orderBy('recorded_at')->get()
                ->map(fn (Attendance $a) => [
                    'id' => $a->id,
                    'user_id' => $a->user_id,
                    'name' => $students[$a->user_id]['name'],
                    'time' => $a->recorded_at->format('H:i'),
                    'distance' => (int) round(max(0, $a->distance_to_edge_m)),
                    'method' => $a->method,
                    'photo' => AttendanceActions::photoUrl($a),
                ])
            : PrayerAttendance::whereIn('student_id', $students->pluck('student_id'))->where('date', $date)->where('type', $type)->where('status', 'hadir')
                ->orderBy('recorded_at')->get()
                ->map(fn (PrayerAttendance $p) => [
                    'id' => $p->id,
                    'user_id' => $students->firstWhere('student_id', $p->student_id)['user_id'] ?? null,
                    'name' => $students->firstWhere('student_id', $p->student_id)['name'] ?? '',
                    'time' => $p->recorded_at?->format('H:i'),
                    'distance' => null,
                    'method' => $p->method,
                    'photo' => PrayerAttendanceController::photoUrl($p),
                ]);

        return Inertia::render('teacher/selfies', ['date' => $date, 'type' => $type, 'items' => $items->values()]);
    }

    public function recap(Request $request): Response
    {
        $class = $this->homeroomClass($request);
        $period = in_array($request->query('periode'), ['bulan-lalu', 'tahun'], true) ? $request->query('periode') : 'bulan';
        $year = $class->academicYear ?? AcademicYear::active();
        [$from, $to] = match ($period) {
            'bulan-lalu' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            'tahun' => [CarbonImmutable::parse($year->starts_on ?? now()->startOfYear()), now()],
            default => [now()->startOfMonth(), now()],
        };

        $students = $this->students($class);
        $users = User::whereIn('id', $students->pluck('user_id'))->with('student')->orderBy('name')->get();
        $daily = collect(AttendanceReport::rows($users, $from, $to, 'nisn'))->keyBy('nisn');
        $prayers = collect(AttendanceReport::prayerRows($users, $from, $to))->keyBy('nisn');

        return Inertia::render('teacher/recap', [
            'class' => ['id' => $class->id, 'name' => $class->name],
            'period' => $period,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'yearName' => $year?->name,
            'rows' => $users->map(fn (User $u) => [
                'name' => $u->name,
                'hadir' => $daily[$u->username]['hadir'] ?? 0,
                'terlambat' => $daily[$u->username]['terlambat'] ?? 0,
                'izin' => $daily[$u->username]['izin'] ?? 0,
                'sakit' => $daily[$u->username]['sakit'] ?? 0,
                'alpa' => $daily[$u->username]['alpa'] ?? 0,
                'tidak_sholat' => $prayers[$u->username]['tidak_sholat'] ?? 0,
                'berhalangan' => $prayers[$u->username]['berhalangan'] ?? 0,
            ])->values(),
        ]);
    }

    public function correction(Request $request): Response
    {
        $class = $this->homeroomClass($request);

        $data = $request->validate(['tanggal' => ['nullable', 'date'], 'jenis' => ['nullable', 'string', 'max:20']]);

        return Inertia::render('teacher/correction', [
            'students' => $this->students($class)->values(),
            'today' => now()->toDateString(),
            'prefill' => [
                'user_id' => $request->integer('siswa') ?: null,
                'date' => $data['tanggal'] ?? null,
                'kind' => $data['jenis'] ?? null,
            ],
        ]);
    }

    public function classAnnouncement(Request $request): Response
    {
        $class = $this->homeroomClass($request);

        return Inertia::render('teacher/class-announcement', [
            'class' => ['id' => $class->id, 'name' => $class->name],
            'sent' => AnnouncementFeed::sentBy($request->user() ?? abort(403)),
        ]);
    }

    /** Konfirmasi kenaikan kelas oleh wali kelas (FR-DATA-03). */
    public function promotion(Request $request): Response
    {
        $class = $this->homeroomClass($request);
        $promotionClass = PromotionPeriod::open()?->classes()->where('school_class_id', $class->id)->first();

        return Inertia::render('teacher/promotion', $promotionClass
            ? PromotionController::decisionProps($promotionClass)
            : ['promotion' => null, 'students' => [], 'className' => $class->name]);
    }

    private function teacher(Request $request): Teacher
    {
        return $request->user()->teacher ?? abort(403, 'Halaman ini untuk guru.');
    }

    private function homeroomClass(Request $request): SchoolClass
    {
        return ClassAccess::homeroomClass($request->user() ?? abort(403)) ?? abort(403, 'Halaman ini untuk wali kelas.');
    }

    /** @return Collection<int, array{user_id: int, student_id: int, name: string, avatar: string|null, gender: string}> */
    private function students(SchoolClass $class): Collection
    {
        return $class->students()->where('status', 'aktif')->with('user:id,name,avatar_path')->get()
            ->map(fn (Student $s) => ['user_id' => $s->user_id, 'student_id' => $s->id, 'name' => $s->user->name ?? '', 'avatar' => $s->user?->avatar, 'gender' => $s->gender])
            ->sortBy('name')->values();
    }

    /** @return Collection<int, array{id: int, name: string}> */
    private function taughtClasses(Teacher $teacher): Collection
    {
        return SchoolClass::whereIn('id', $teacher->schedules()->select('school_class_id'))
            ->inActiveYear()
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn (SchoolClass $c) => ['id' => $c->id, 'name' => $c->name]);
    }
}
