<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\PromotionPeriod;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Support\PeopleSheet;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
                    ...$schedule->hours(),
                    'subject_id' => $schedule->subject_id,
                    'teacher_id' => $schedule->teacher_id,
                    'subject' => $schedule->subject->name ?? '',
                    'teacher' => $schedule->teacher->user->name ?? '',
                ]) : [],
            'effective' => self::effectiveRange(),
            'subjects' => Subject::orderBy('name')->get(['id', 'name']),
            'teachers' => Teacher::options(),
        ]);
    }

    public function storeYear(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');

        $data = $this->validateYear($request);
        AcademicYear::create($data);

        return $this->saved($request, "Tahun ajaran {$data['name']} ditambah");
    }

    /** Perbaiki nama atau tanggal tahun ajaran yang sudah dipakai. */
    public function updateYear(Request $request, AcademicYear $year): RedirectResponse
    {
        Gate::authorize('manage-school');

        $data = $this->validateYear($request, $year);
        // Swafoto sebelum tanggal mulai tahun aktif dihapus tiap malam, jadi salah ketik ke masa depan akan menghapus semuanya.
        if ($year->is_active && $data['starts_on'] > max($year->starts_on->toDateString(), today()->toDateString())) {
            throw ValidationException::withMessages(['starts_on' => 'Sedang berjalan, jadi tidak boleh sesudah hari ini.']);
        }
        $year->update($data);

        return $this->saved($request, "Tahun ajaran {$year->name} diubah");
    }

    /** @return array<string, mixed> */
    private function validateYear(Request $request, ?AcademicYear $year = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('academic_years', 'name')->ignore($year)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on'],
        ]);
    }

    /** Hanya satu tahun ajaran aktif; kelas baru dibuat di tahun aktif. */
    public function activateYear(Request $request, AcademicYear $year): RedirectResponse
    {
        Gate::authorize('manage-school');

        if (PromotionPeriod::open()) {
            return $this->failure('Kenaikan kelas masih berjalan. Proses atau batalkan dulu sebelum mengganti tahun ajaran aktif.');
        }
        $year->activate();

        return $this->saved($request, "Tahun ajaran {$year->name} diaktifkan");
    }

    /** Siapkan kelas tahun ajaran berikutnya dari kelas tahun aktif; wali kelasnya dipilih setelah tahun itu aktif. */
    public function copyClasses(Request $request, AcademicYear $year): RedirectResponse
    {
        Gate::authorize('manage-school');
        $source = AcademicYear::active();
        abort_if($source === null || $source->is($year), 404);

        foreach ($source->classes as $class) {
            $year->classes()->firstOrCreate(['name' => $class->name], ['grade' => $class->grade]);
        }

        return $this->saved($request, "Kelas {$source->name} disalin ke tahun ajaran {$year->name}");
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

        return $this->xlsx(PeopleSheet::writeTemplate('kelas', $this->teacherNames()->map(fn (Collection $teachers) => $teachers->first()->user->name ?? '')->sort()->values()->all()), 'templat-kelas');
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
            $matches = $homeroom === '' ? null : ($teachers->get(Str::lower($homeroom)) ?? Teacher::where('nip', $homeroom)->get());
            $teacher = $matches?->count() === 1 ? $matches->first() : null;
            $error = match (true) {
                $name === '' || mb_strlen($name) > 30 => 'nama kelas wajib diisi, paling panjang 30 karakter.',
                in_array(Str::upper($name), $takenNames, true) => "kelas {$name} sudah ada atau tertulis dua kali.",
                $grade === null => 'tingkat harus 10, 11, atau 12.',
                $matches?->isEmpty() === true => "wali kelas {$homeroom} tidak ada di data guru.",
                $matches !== null && $teacher === null => "ada dua guru bernama {$homeroom}; tulis NIP-nya.",
                in_array($teacher?->id, $takenHomerooms, true) => "{$homeroom} sudah menjadi wali kelas lain.",
                default => null,
            };
            if ($error) {
                $errors[] = $line.$error;
            } else {
                $classes[] = ['name' => $name, 'grade' => $grade, 'teacher' => $teacher];
            }
            $takenNames[] = Str::upper($name);
            if ($teacher) {
                $takenHomerooms[] = $teacher->id;
            }
        }
        if ($errors !== []) {
            return back()->withErrors(['file' => collect($errors)->take(20)->implode("\n")]);
        }

        DB::transaction(function () use ($classes, $year) {
            foreach ($classes as ['teacher' => $teacher, 'name' => $name, 'grade' => $grade]) {
                SchoolClass::create(['academic_year_id' => $year->id, 'name' => $name, 'grade' => $grade])->setHomeroom($teacher);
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

        $class = $this->saveClass($request, new SchoolClass(['academic_year_id' => $year->id]));

        return $this->saved($request, "Kelas {$class->name} ditambah");
    }

    public function updateClass(Request $request, SchoolClass $class): RedirectResponse
    {
        Gate::authorize('manage-school');

        $this->saveClass($request, $class);

        return $this->saved($request, "Kelas {$class->name} diubah");
    }

    /** Hapus kelas yang salah dibuat beserta jadwalnya. */
    public function destroyClass(Request $request, SchoolClass $class): RedirectResponse
    {
        Gate::authorize('manage-school');

        if ($reason = SchoolClass::usageOf([$class->id])) {
            return $this->failure("Kelas {$class->name} tidak bisa dihapus karena {$reason}.");
        }
        DB::transaction(function () use ($class) {
            $class->setHomeroom(null);
            $class->delete();
        });

        return $this->saved($request, "Kelas {$class->name} dihapus");
    }

    public function storeSubject(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');

        $data = $request->validate(['name' => ['required', 'string', 'max:100', 'unique:subjects,name']]);
        Subject::create($data);

        return $this->saved($request, "Mata pelajaran {$data['name']} ditambah");
    }

    public function updateSubject(Request $request, Subject $subject): RedirectResponse
    {
        Gate::authorize('manage-school');

        $old = $subject->name;
        $subject->update($request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('subjects', 'name')->ignore($subject)]]));

        return $this->saved($request, "Mata pelajaran {$old} diubah menjadi {$subject->name}");
    }

    public function destroySubject(Request $request, Subject $subject): RedirectResponse
    {
        Gate::authorize('manage-school');

        if (Schedule::where('subject_id', $subject->id)->exists()) {
            return $this->failure("{$subject->name} masih dipakai di jadwal pelajaran, jadi tidak bisa dihapus.");
        }
        $subject->delete();

        return $this->saved($request, "Mata pelajaran {$subject->name} dihapus");
    }

    public function storeSchedule(Request $request, SchoolClass $class): RedirectResponse
    {
        Gate::authorize('manage-school');

        $data = $this->validateSchedule($request, $class->id);
        $from = self::effectiveFrom($request);
        DB::transaction(function () use ($class, $data, $from) {
            Schedule::freeSlot($class->id, (int) $data['day'], (int) $data['period'], $from);
            $class->schedules()->create([...$data, 'starts_on' => $from->toDateString()]);
        });

        return $this->saved($request, "Jadwal kelas {$class->name} ditambah");
    }

    public function updateSchedule(Request $request, Schedule $schedule): RedirectResponse
    {
        Gate::authorize('manage-school');

        $data = $this->validateSchedule($request, $schedule->school_class_id, $schedule);
        $from = self::effectiveFrom($request);
        DB::transaction(function () use ($schedule, $data, $from) {
            $schedule->archive($from);
            Schedule::freeSlot($schedule->school_class_id, (int) $data['day'], (int) $data['period'], $from);
            $schedule->update([...$data, 'starts_on' => $from->toDateString()]);
        });

        return $this->saved($request, "Jadwal kelas {$schedule->schoolClass?->name} diubah");
    }

    /** @return array<string, mixed> */
    private function validateSchedule(Request $request, int $classId, ?Schedule $schedule = null): array
    {
        return $request->validate([
            'teacher_id' => ['required', 'integer', 'exists:teachers,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'day' => ['required', 'integer', 'between:1,6'],
            'period' => ['required', 'integer', 'between:1,15',
                Rule::unique('schedules')->where('school_class_id', $classId)->where('day', $request->integer('day'))->ignore($schedule)],
            // Boleh kosong: jadwal sekolah baru memakai jam ke-n, waktunya diisi kemudian.
            'starts_at' => ['nullable', 'required_with:ends_at', 'date_format:H:i'],
            'ends_at' => ['nullable', 'required_with:starts_at', 'date_format:H:i', 'after:starts_at'],
        ], [
            'period.unique' => 'Jam ke-:input hari '.(self::DAYS[$request->integer('day')] ?? '').' sudah terisi di kelas ini.',
        ]);
    }

    public function destroySchedule(Request $request, Schedule $schedule): RedirectResponse
    {
        Gate::authorize('manage-school');

        $from = self::effectiveFrom($request);
        DB::transaction(function () use ($schedule, $from) {
            $schedule->archive($from);
            $schedule->delete();
        });

        return $this->saved($request, 'Jadwal dihapus');
    }

    /** Tanggal perubahan jadwal mulai berlaku (bawaan hari ini); rekap KBM sebelum tanggal itu memakai jadwal lama. */
    public static function effectiveFrom(Request $request): CarbonImmutable
    {
        ['min' => $min, 'max' => $max] = self::effectiveRange();
        $date = $request->validate(['starts_on' => ['nullable', 'date_format:Y-m-d', "after_or_equal:{$min}", "before_or_equal:{$max}"]], [
            'starts_on.after_or_equal' => 'Paling awal tanggal mulai tahun ajaran.',
            'starts_on.before_or_equal' => 'Paling lambat dua minggu dari sekarang.',
        ])['starts_on'] ?? null;

        return CarbonImmutable::parse($date ?? max($min, today()->toDateString()));
    }

    /** @return array{min: string, max: string, default: string} */
    private static function effectiveRange(): array
    {
        $min = AcademicYear::active()?->starts_on->toDateString() ?? today()->toDateString();
        $default = max($min, today()->toDateString());

        return ['min' => $min, 'max' => CarbonImmutable::parse($default)->addDays(14)->toDateString(), 'default' => $default];
    }

    private function saveClass(Request $request, SchoolClass $class): SchoolClass
    {
        $sameYear = fn () => Rule::unique('school_classes')->where('academic_year_id', $class->academic_year_id)->ignore($class);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:30', $sameYear()],
            'grade' => ['required', 'integer', 'in:10,11,12'],
            'homeroom_teacher_id' => ['nullable', 'integer', 'exists:teachers,id', $sameYear()],
        ], [
            'homeroom_teacher_id.unique' => 'Guru ini sudah menjadi wali kelas lain.',
        ]);

        DB::transaction(function () use ($class, $data) {
            $class->fill(['name' => $data['name'], 'grade' => $data['grade']])->save();
            $class->setHomeroom(Teacher::firstWhere('id', $data['homeroom_teacher_id'] ?? null));
        });

        return $class;
    }

    private function saved(Request $request, string $description): RedirectResponse
    {
        return $this->recorded($request, 'kelas', $description);
    }
}
