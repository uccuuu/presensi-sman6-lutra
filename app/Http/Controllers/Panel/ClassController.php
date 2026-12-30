<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Support\PeopleSheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator as ValidatorFactory;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\SimpleExcel\SimpleExcelReader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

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

    /** Hapus tahun ajaran yang salah dibuat; ditolak bila sudah dipakai siswa, jurnal, atau kenaikan kelas. */
    public function destroyYear(Request $request, AcademicYear $year): RedirectResponse
    {
        Gate::authorize('manage-school');

        if ($reason = $year->usage()) {
            return $this->failure("Tahun ajaran {$year->name} tidak bisa dihapus karena {$reason}.");
        }
        DB::transaction(function () use ($year) {
            $year->classes()->delete(); // jadwalnya ikut terhapus (cascade)
            $year->delete();
        });

        return $this->saved($request, "Tahun ajaran {$year->name} dihapus");
    }

    public function classTemplate(): BinaryFileResponse
    {
        Gate::authorize('manage-school');

        return response()->download(PeopleSheet::writeTemplate('kelas', $this->teacherNames()->map(fn (Collection $teachers) => $teachers->first()->user->name ?? '')->sort()->values()->all()), 'templat-kelas.xlsx', ['Cache-Control' => 'no-store'])
            ->setPrivate()->deleteFileAfterSend();
    }

    /**
     * Impor kelas ke tahun ajaran aktif dengan isian yang sama seperti formulir: nama kelas, tingkat, wali kelas.
     * Satu baris salah membatalkan seluruh berkas; wali kelas yang dipilih otomatis mendapat peran wali kelas.
     */
    public function importClasses(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');
        $request->validate(['file' => ['required', 'file', 'max:2048', 'mimes:xlsx,csv,txt']]);
        $year = AcademicYear::active();
        if (! $year) {
            return back()->withErrors(['file' => 'Aktifkan tahun ajaran terlebih dahulu.']);
        }

        $file = $request->file('file');
        $rows = SimpleExcelReader::create((string) $file?->getRealPath(), $file?->getClientOriginalExtension() === 'xlsx' ? 'xlsx' : 'csv')
            ->formatHeadersUsing(PeopleSheet::key(...))->take(101)->getRows()
            ->map(fn (array $row) => array_map(fn ($value) => Str::squish((string) (is_scalar($value) ? $value : '')), $row))
            ->reject(PeopleSheet::blank(...))->all();
        if ($rows === [] || count($rows) > 100) {
            return back()->withErrors(['file' => 'Berkas harus berisi 1 sampai 100 kelas.']);
        }

        $existing = SchoolClass::where('academic_year_id', $year->id)->get(['name', 'homeroom_teacher_id']);
        $takenNames = $existing->map(fn (SchoolClass $class) => Str::upper($class->name))->all();
        $takenHomerooms = $existing->pluck('homeroom_teacher_id')->filter()->all();
        $teachers = $this->teacherNames();
        $errors = [];
        $classes = [];
        foreach ($rows as $index => $row) {
            $line = 'Baris '.($index + 2).': ';
            $name = $row['nama_kelas'] ?? '';
            $grade = ['10' => 10, 'X' => 10, '11' => 11, 'XI' => 11, '12' => 12, 'XII' => 12][Str::upper(Str::after($row['tingkat'] ?? '', 'Kelas '))] ?? null;
            $homeroom = $row['wali_kelas'] ?? '';
            $teacher = $homeroom === '' ? null : ($teachers->get(Str::lower($homeroom)) ?? Teacher::where('nip', $homeroom)->get(['id']));
            $teacherId = $teacher?->count() === 1 ? $teacher->first()?->id : null;
            $error = match (true) {
                $name === '' || mb_strlen($name) > 30 => 'nama kelas wajib diisi, paling panjang 30 karakter.',
                in_array(Str::upper($name), $takenNames, true) => "kelas {$name} sudah ada atau tertulis dua kali.",
                $grade === null => 'tingkat harus 10, 11, atau 12.',
                $teacher?->isEmpty() === true => "wali kelas {$homeroom} tidak ada di data guru.",
                $teacher !== null && $teacherId === null => "ada dua guru bernama {$homeroom}; tulis NIP-nya.",
                in_array($teacherId, $takenHomerooms, true) => "{$homeroom} sudah menjadi wali kelas lain.",
                default => null,
            };
            if ($error) {
                $errors[] = $line.$error;
            } else {
                $classes[] = ['name' => $name, 'grade' => $grade, 'homeroom_teacher_id' => $teacherId];
            }
            $takenNames[] = Str::upper($name);
            if ($teacherId) {
                $takenHomerooms[] = $teacherId;
            }
        }
        if ($errors !== []) {
            return back()->withErrors(['file' => collect($errors)->take(20)->implode("\n")]);
        }

        DB::transaction(function () use ($classes, $year) {
            foreach ($classes as $class) {
                $created = SchoolClass::create([...$class, 'academic_year_id' => $year->id]);
                $created->homeroomTeacher?->user?->assignRole(Role::WaliKelas->value);
            }
        });

        return $this->saved($request, count($classes)." kelas diimpor ke tahun ajaran {$year->name}");
    }

    /**
     * Pilihan wali kelas di templat: nama guru (huruf kecil) => guru dengan nama itu.
     *
     * @return Collection<int|string, Collection<int, Teacher>>
     */
    private function teacherNames(): Collection
    {
        return Teacher::with('user:id,name')->get(['id', 'user_id'])->toBase()
            ->groupBy(fn (Teacher $teacher) => Str::lower(Str::squish($teacher->user->name ?? '')));
    }

    public function storeClass(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');

        $year = AcademicYear::active();
        if (! $year) {
            return back()->withErrors(['name' => 'Aktifkan tahun ajaran terlebih dahulu.']);
        }

        $data = $this->validateClass($request, $year->id);
        $this->syncHomeroomRoles(SchoolClass::create([...$data, 'academic_year_id' => $year->id]), null);

        return $this->saved($request, "Kelas {$data['name']} ditambah");
    }

    public function updateClass(Request $request, SchoolClass $class): RedirectResponse
    {
        Gate::authorize('manage-school');

        $previous = $class->homeroom_teacher_id;
        $class->update($this->validateClass($request, $class->academic_year_id, $class));
        $this->syncHomeroomRoles($class, $previous);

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
        ])->validate();
    }

    /**
     * Memilih guru sebagai wali kelas sekaligus memberinya peran wali kelas; guru yang diganti kehilangan peran itu
     * bila tidak lagi menjadi wali kelas mana pun di tahun ajaran aktif.
     */
    private function syncHomeroomRoles(SchoolClass $class, ?int $previousTeacherId): void
    {
        $class->homeroomTeacher?->user?->assignRole(Role::WaliKelas->value);
        if ($previousTeacherId === null || $previousTeacherId === $class->homeroom_teacher_id) {
            return;
        }
        $stillHomeroom = SchoolClass::inActiveYear()->where('homeroom_teacher_id', $previousTeacherId)->exists();
        if (! $stillHomeroom) {
            Teacher::find($previousTeacherId)?->user?->removeRole(Role::WaliKelas->value);
        }
    }

    private function saved(Request $request, string $description): RedirectResponse
    {
        activity('kelas')->causedBy($request->user())->log($description);

        return $this->success($description.'.');
    }
}
