<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\PromotionClass;
use App\Models\PromotionDecision;
use App\Models\PromotionPeriod;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Notifications\PromotionOpened;
use App\Support\ClassAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kenaikan kelas (PA-08, FR-DATA-03). Admin membuka periode dan memetakan kelas lama ke kelas
 * tahun ajaran berikutnya, wali kelas mengonfirmasi tiap siswa, lalu admin memproses semuanya
 * sekaligus: siswa pindah kelas, lulus, pindah sekolah, atau keluar, dan tahun ajaran baru aktif.
 */
class PromotionController extends Controller
{
    public const DECISIONS = ['naik', 'tidak_naik', 'lulus', 'pindah', 'keluar'];

    public function index(): Response
    {
        Gate::authorize('manage-school');
        $active = AcademicYear::where('is_active', true)->first();
        $period = PromotionPeriod::open();

        return Inertia::render('panel/promotion', [
            'activeYear' => $active?->only('id', 'name'),
            'period' => $period ? [
                'id' => $period->id,
                'to_year' => $period->toYear()->value('name'),
                'classes' => $period->classes()
                    ->with(['schoolClass.homeroomTeacher.user:id,name', 'nextClass:id,name', 'repeatClass:id,name'])
                    ->withCount(['decisions', 'decisions as staying_count' => fn ($query) => $query->where('decision', 'tidak_naik'),
                        'decisions as leaving_count' => fn ($query) => $query->whereIn('decision', ['pindah', 'keluar'])])
                    ->get()
                    ->sortBy(fn (PromotionClass $row) => [$row->schoolClass->grade ?? 0, $row->schoolClass->name ?? ''])->values()
                    ->map(fn (PromotionClass $row) => [
                        'id' => $row->id,
                        'class' => $row->schoolClass->name ?? '',
                        'grade' => $row->schoolClass->grade ?? 0,
                        'homeroom' => $row->schoolClass?->homeroomTeacher?->user?->name,
                        'next' => $row->nextClass?->name,
                        'repeat' => $row->repeatClass?->name,
                        'students' => $row->schoolClass ? $row->schoolClass->students()->where('status', 'aktif')->count() : 0,
                        'submitted_at' => $row->submitted_at?->toIso8601String(),
                        'staying' => (int) $row->getAttribute('staying_count'),
                        'leaving' => (int) $row->getAttribute('leaving_count'),
                    ]),
            ] : null,
            // Untuk membuka periode: kelas tahun aktif dan tahun ajaran tujuan beserta kelasnya.
            'classes' => $active && ! $period ? SchoolClass::where('academic_year_id', $active->id)
                ->withCount(['students' => fn ($query) => $query->where('status', 'aktif')])
                ->orderBy('grade')->orderBy('name')->get(['id', 'name', 'grade'])
                ->map(fn (SchoolClass $class) => [
                    'id' => $class->id, 'name' => $class->name, 'grade' => $class->grade,
                    'students' => (int) $class->getAttribute('students_count'),
                ]) : [],
            'years' => $active && ! $period ? AcademicYear::whereKeyNot($active->id)->orderByDesc('starts_on')
                ->with(['classes' => fn ($query) => $query->orderBy('grade')->orderBy('name')])->get()
                ->map(fn (AcademicYear $year) => [
                    'id' => $year->id, 'name' => $year->name,
                    'classes' => $year->classes->map(fn (SchoolClass $class) => $class->only('id', 'name', 'grade')),
                ]) : [],
        ]);
    }

    public function open(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');
        abort_if(PromotionPeriod::open() !== null, 409, 'Masih ada kenaikan kelas yang belum diproses.');
        $active = AcademicYear::where('is_active', true)->firstOrFail();
        $classes = SchoolClass::where('academic_year_id', $active->id)->get();

        $data = $request->validate([
            'to_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id'), Rule::notIn([$active->id])],
            'mapping' => ['required', 'array'],
            'mapping.*.next_class_id' => ['nullable', 'integer'],
            'mapping.*.repeat_class_id' => ['nullable', 'integer'],
        ]);
        $targets = SchoolClass::where('academic_year_id', $data['to_year_id'])->pluck('grade', 'id');

        $errors = [];
        foreach ($classes as $class) {
            $map = $data['mapping'][$class->id] ?? [];
            $next = $map['next_class_id'] ?? null;
            $repeat = $map['repeat_class_id'] ?? null;
            if ($class->grade < 12 && $next === null) {
                $errors["mapping.{$class->id}.next_class_id"] = "Pilih kelas tujuan untuk {$class->name}.";
            }
            foreach (['next_class_id' => $next, 'repeat_class_id' => $repeat] as $field => $id) {
                if ($id !== null && ! $targets->has($id)) {
                    $errors["mapping.{$class->id}.{$field}"] = 'Kelas harus dari tahun ajaran tujuan.';
                }
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $toYear = AcademicYear::whereKey((int) $data['to_year_id'])->firstOrFail();
        DB::transaction(function () use ($request, $active, $toYear, $classes, $data) {
            $period = PromotionPeriod::create(['from_year_id' => $active->id, 'to_year_id' => $toYear->id, 'opened_by' => $request->user()->id]);
            foreach ($classes as $class) {
                $period->classes()->create([
                    'school_class_id' => $class->id,
                    'next_class_id' => $class->grade < 12 ? $data['mapping'][$class->id]['next_class_id'] : null,
                    'repeat_class_id' => $data['mapping'][$class->id]['repeat_class_id'] ?? null,
                ]);
            }
        });

        foreach ($classes as $class) {
            $class->homeroomTeacher?->user?->notify(new PromotionOpened($class, $toYear->name));
        }

        return $this->saved($request, "Kenaikan kelas ke tahun ajaran {$toYear->name} dibuka");
    }

    /** Wali kelas (atau admin untuk kelas tanpa wali) menyimpan keputusan seluruh siswa sekaligus, lalu terkunci. */
    public function decide(Request $request, PromotionClass $promotionClass): RedirectResponse
    {
        $user = $request->user();
        $class = $promotionClass->schoolClass;
        abort_unless($user !== null && $class !== null && ($user->can('manage-school') || ClassAccess::isHomeroom($user, $class->id)), 403);
        abort_if($promotionClass->period?->processed_at !== null, 409, 'Kenaikan kelas sudah diproses.');
        abort_if($promotionClass->submitted_at !== null, 409, 'Keputusan sudah dikirim. Minta admin membukanya kembali.');

        $studentIds = $class->students()->where('status', 'aktif')->pluck('id');
        $allowed = $class->grade >= 12 ? ['lulus', 'tidak_naik', 'pindah', 'keluar'] : ['naik', 'tidak_naik', 'pindah', 'keluar'];
        $data = $request->validate([
            'decisions' => ['required', 'array', 'size:'.$studentIds->count()],
            'decisions.*.student_id' => ['required', 'integer', 'distinct', Rule::in($studentIds->all())],
            'decisions.*.decision' => ['required', Rule::in($allowed)],
            'decisions.*.note' => ['nullable', 'string', 'max:300'],
        ], ['decisions.size' => 'Keputusan harus diisi untuk semua siswa di kelas ini.']);

        if ($promotionClass->repeat_class_id === null && in_array('tidak_naik', array_column($data['decisions'], 'decision'), true)) {
            throw ValidationException::withMessages(['decisions' => 'Admin belum menentukan kelas untuk siswa yang tidak naik. Hubungi admin.']);
        }

        DB::transaction(function () use ($promotionClass, $data, $user) {
            $promotionClass->decisions()->delete();
            $promotionClass->decisions()->createMany(array_map(fn (array $row) => [
                'student_id' => $row['student_id'], 'decision' => $row['decision'], 'note' => $row['note'] ?? null,
            ], $data['decisions']));
            $promotionClass->forceFill(['submitted_at' => now(), 'submitted_by' => $user->id])->save();
        });

        activity('kelas')->causedBy($user)->performedOn($promotionClass)->log("Kenaikan kelas {$class->name} dikonfirmasi");
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Keputusan kenaikan kelas terkirim.']);

        return back();
    }

    /** Halaman isian admin untuk kelas tanpa wali kelas (atau setelah dibuka kembali). */
    public function edit(PromotionClass $promotionClass): Response
    {
        Gate::authorize('manage-school');
        abort_if($promotionClass->period?->processed_at !== null, 404);

        return Inertia::render('panel/promotion-class', self::decisionProps($promotionClass));
    }

    public function reopen(Request $request, PromotionClass $promotionClass): RedirectResponse
    {
        Gate::authorize('manage-school');
        abort_if($promotionClass->period?->processed_at !== null, 409, 'Kenaikan kelas sudah diproses.');
        $promotionClass->forceFill(['submitted_at' => null, 'submitted_by' => null])->save();

        return $this->saved($request, "Konfirmasi kelas {$promotionClass->schoolClass?->name} dibuka kembali");
    }

    public function cancel(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');
        $period = PromotionPeriod::open() ?? abort(404);
        $period->delete();

        return $this->saved($request, 'Kenaikan kelas dibatalkan');
    }

    /** Satu transaksi: pindahkan siswa, tandai lulus, pindah, atau keluar, lalu aktifkan tahun ajaran baru. */
    public function process(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');
        $period = PromotionPeriod::open() ?? abort(404);
        $rows = $period->classes()->with(['schoolClass', 'decisions'])->get();

        $waiting = $rows->whereNull('submitted_at')->map(fn (PromotionClass $row) => $row->schoolClass->name ?? '');
        if ($waiting->isNotEmpty()) {
            throw ValidationException::withMessages(['period' => 'Belum dikonfirmasi: '.$waiting->join(', ').'.']);
        }
        foreach ($rows as $row) {
            $current = Student::where('school_class_id', $row->school_class_id)->where('status', 'aktif')->pluck('id')->sort()->values();
            if ($current->all() !== $row->decisions->pluck('student_id')->sort()->values()->all()) {
                throw ValidationException::withMessages(['period' => "Siswa Kelas {$row->schoolClass?->name} berubah sejak dikonfirmasi. Buka kembali kelas itu."]);
            }
        }

        $counts = DB::transaction(function () use ($period, $rows) {
            $counts = array_fill_keys(self::DECISIONS, 0);
            foreach ($rows as $row) {
                foreach ($row->decisions as $decision) {
                    $this->apply($row, $decision);
                    $counts[$decision->decision]++;
                }
            }
            AcademicYear::whereKeyNot($period->to_year_id)->update(['is_active' => false]);
            AcademicYear::whereKey($period->to_year_id)->update(['is_active' => true]);
            $period->forceFill(['processed_at' => now()])->save();

            return $counts;
        });

        activity('kelas')->causedBy($request->user())->performedOn($period)->withProperties($counts)
            ->log('Kenaikan kelas diproses ke tahun ajaran '.$period->toYear()->value('name'));
        Inertia::flash('toast', ['type' => 'success', 'message' => "Kenaikan kelas selesai: {$counts['naik']} naik, {$counts['lulus']} lulus, {$counts['tidak_naik']} tidak naik."]);

        return to_route('panel.students.index');
    }

    /** @return array<string, mixed> */
    public static function decisionProps(PromotionClass $promotionClass): array
    {
        $class = $promotionClass->schoolClass;
        $decisions = $promotionClass->decisions()->get()->keyBy('student_id');

        return [
            'promotion' => [
                'id' => $promotionClass->id,
                'class' => $class->name ?? '',
                'grade' => $class->grade ?? 0,
                'to_year' => $promotionClass->period?->toYear()->value('name'),
                'next' => $promotionClass->nextClass()->value('name'),
                'repeat' => $promotionClass->repeatClass()->value('name'),
                'submitted_at' => $promotionClass->submitted_at?->toIso8601String(),
            ],
            'students' => $class ? $class->students()->where('status', 'aktif')->with('user:id,name')->get()
                ->map(fn (Student $student) => [
                    'id' => $student->id,
                    'name' => $student->user->name ?? '',
                    'nisn' => $student->nisn,
                    'decision' => $decisions->get($student->id)?->decision,
                    'note' => $decisions->get($student->id)?->note,
                ])->sortBy('name')->values() : [],
        ];
    }

    private function apply(PromotionClass $row, PromotionDecision $decision): void
    {
        $student = Student::findOrFail($decision->student_id);
        [$classId, $status] = match ($decision->decision) {
            'naik' => [$row->next_class_id, 'aktif'],
            'tidak_naik' => [$row->repeat_class_id, 'aktif'],
            default => [$student->school_class_id, $decision->decision], // lulus, pindah, keluar: tetap tercatat di kelas terakhir
        };
        $student->update(['school_class_id' => $classId, 'status' => $status]);
        if ($status !== 'aktif') {
            User::whereKey($student->user_id)->update(['is_active' => false]);
        }
    }

    private function saved(Request $request, string $description): RedirectResponse
    {
        activity('kelas')->causedBy($request->user())->log($description);
        Inertia::flash('toast', ['type' => 'success', 'message' => $description.'.']);

        return back();
    }
}
