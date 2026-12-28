<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator as ValidatorFactory;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Inertia\Inertia;
use Inertia\Response;

/** Tahun ajaran, kelas dan wali kelas, mata pelajaran, serta jadwal mengajar (FR-DATA-02). */
class ClassController extends Controller
{
    private const DAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu'];

    /** Jadwal pelajaran (PA-11): jadwal satu kelas tahun ajaran aktif, dikelompokkan per hari di halaman. */
    public function schedules(Request $request): Response
    {
        Gate::authorize('manage-school');
        $year = AcademicYear::active();
        $classes = $year ? SchoolClass::where('academic_year_id', $year->id)->orderBy('grade')->orderBy('name')->get(['id', 'name']) : collect();
        $class = $classes->firstWhere('id', $request->integer('kelas')) ?? $classes->first();

        return Inertia::render('panel/schedules', [
            'year' => $year?->only('id', 'name'),
            'classes' => $classes,
            'classId' => $class?->id,
            'schedules' => $class ? Schedule::where('school_class_id', $class->id)
                ->with(['subject:id,name', 'teacher.user:id,name'])->orderBy('day')->orderBy('period')->get()
                ->map(fn (Schedule $schedule) => [
                    'id' => $schedule->id,
                    'day' => $schedule->day,
                    'period' => $schedule->period,
                    'starts_at' => $schedule->starts_at ? substr($schedule->starts_at, 0, 5) : null,
                    'ends_at' => $schedule->ends_at ? substr($schedule->ends_at, 0, 5) : null,
                    'subject' => $schedule->subject->name ?? '',
                    'teacher' => $schedule->teacher->user->name ?? '',
                ]) : [],
            'subjects' => Subject::orderBy('name')->get(['id', 'name']),
            'teachers' => Teacher::with('user:id,name')->get()
                ->map(fn (Teacher $teacher) => ['id' => $teacher->id, 'name' => $teacher->user->name ?? ''])
                ->sortBy('name')->values(),
        ]);
    }

    public function storeYear(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', 'unique:academic_years,name'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
        ]);
        AcademicYear::create($data);

        return $this->saved($request, "Tahun ajaran {$data['name']} ditambah");
    }

    /** Hanya satu tahun ajaran aktif; kelas baru dibuat di tahun aktif. */
    public function activateYear(Request $request, AcademicYear $year): RedirectResponse
    {
        Gate::authorize('manage-school');

        DB::transaction(function () use ($year) {
            AcademicYear::whereKeyNot($year->id)->update(['is_active' => false]);
            $year->update(['is_active' => true]);
        });

        return $this->saved($request, "Tahun ajaran {$year->name} diaktifkan");
    }

    public function storeClass(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');

        $year = AcademicYear::active();
        if (! $year) {
            return back()->withErrors(['name' => 'Aktifkan tahun ajaran terlebih dahulu.']);
        }

        $data = $this->validateClass($request, $year->id);
        SchoolClass::create([...$data, 'academic_year_id' => $year->id]);

        return $this->saved($request, "Kelas {$data['name']} ditambah");
    }

    public function updateClass(Request $request, SchoolClass $class): RedirectResponse
    {
        Gate::authorize('manage-school');

        $class->update($this->validateClass($request, $class->academic_year_id, $class));

        return $this->saved($request, "Kelas {$class->name} diubah");
    }

    public function storeSubject(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');

        $data = $request->validate(['name' => ['required', 'string', 'max:100', 'unique:subjects,name']]);
        Subject::create($data);

        return $this->saved($request, "Mata pelajaran {$data['name']} ditambah");
    }

    public function storeSchedule(Request $request, SchoolClass $class): RedirectResponse
    {
        Gate::authorize('manage-school');

        $data = $request->validate([
            'teacher_id' => ['required', 'integer', 'exists:teachers,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'day' => ['required', 'integer', 'between:1,6'],
            'period' => ['required', 'integer', 'between:1,15',
                Rule::unique('schedules')->where('school_class_id', $class->id)->where('day', $request->integer('day'))],
            // Boleh kosong: jadwal sekolah baru memakai jam ke-n, waktunya diisi kemudian.
            'starts_at' => ['nullable', 'required_with:ends_at', 'date_format:H:i'],
            'ends_at' => ['nullable', 'required_with:starts_at', 'date_format:H:i', 'after:starts_at'],
        ], [
            'period.unique' => 'Jam ke-:input hari '.(self::DAYS[$request->integer('day')] ?? '').' sudah terisi di kelas ini.',
        ]);
        Schedule::create([...$data, 'school_class_id' => $class->id]);

        return $this->saved($request, "Jadwal kelas {$class->name} ditambah");
    }

    public function destroySchedule(Request $request, Schedule $schedule): RedirectResponse
    {
        Gate::authorize('manage-school');

        $schedule->delete();

        return $this->saved($request, 'Jadwal dihapus');
    }

    /** @return array<string, mixed> */
    private function validateClass(Request $request, int $yearId, ?SchoolClass $class = null): array
    {
        return ValidatorFactory::make($request->all(), [
            'name' => ['required', 'string', 'max:30',
                Rule::unique('school_classes')->where('academic_year_id', $yearId)->ignore($class)],
            'grade' => ['required', 'integer', 'in:10,11,12'],
            'homeroom_teacher_id' => ['nullable', 'integer', 'exists:teachers,id',
                Rule::unique('school_classes')->where('academic_year_id', $yearId)->ignore($class)],
        ], [
            'homeroom_teacher_id.unique' => 'Guru ini sudah menjadi wali kelas lain.',
        ])->after(function (Validator $validator) use ($request) {
            $teacher = Teacher::find($request->integer('homeroom_teacher_id'));
            if ($request->filled('homeroom_teacher_id') && ! $teacher?->user?->hasRole(Role::WaliKelas->value)) {
                $validator->errors()->add('homeroom_teacher_id', 'Beri peran wali kelas pada guru ini terlebih dahulu.');
            }
        })->validate();
    }

    private function saved(Request $request, string $description): RedirectResponse
    {
        activity('kelas')->causedBy($request->user())->log($description);

        return $this->success($description.'.');
    }
}
