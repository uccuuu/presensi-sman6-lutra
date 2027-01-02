<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Support\ScheduleSheet;
use App\Support\WorkbookCells;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Impor jadwal pelajaran (PA-11) langsung dari berkas penyusun jadwal Waka Kurikulum (sheet DESIGN, SUSUN, dan
 * JAM MASUK): kode guru, kelas dan wali kelas, mapel, jadwal, serta jam pelajaran. Semua isi diperiksa dulu;
 * satu kesalahan membatalkan seluruh impor agar data tidak setengah terganti.
 */
class ScheduleImportController extends Controller
{
    /** Templat sekaligus salinan jadwal yang berlaku, dalam format berkas Waka Kurikulum. */
    public function template(): BinaryFileResponse
    {
        Gate::authorize('manage-school');

        return $this->xlsx(ScheduleSheet::export(), 'jadwal-pelajaran');
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:xlsx']]);
        $year = AcademicYear::active();
        $from = ClassController::effectiveFrom($request);
        if (! $year) {
            return back()->withErrors(['file' => 'Aktifkan tahun ajaran terlebih dahulu.']);
        }

        $sheet = ScheduleSheet::read((string) $request->file('file')?->getRealPath());
        $errors = $sheet['errors'];
        $warnings = [];
        $existing = SchoolClass::where('academic_year_id', $year->id)->get(['id', 'name', 'grade', 'homeroom_teacher_id'])
            ->keyBy(fn (SchoolClass $class) => Str::upper($class->name));
        $gradeOf = fn (string $name) => $existing->get($name)->grade ?? $sheet['classes'][$name] ?? null;
        foreach (array_unique(array_column($sheet['cells'], 'class')) as $name) {
            if ($gradeOf($name) === null) {
                $errors[] = "Kelas {$name} ada di SUSUN tetapi tidak punya jam pelajaran di DESIGN dan belum ada di tahun ajaran aktif.";
            }
        }

        // Guru dicocokkan lewat kode; guru tanpa kode di aplikasi dicocokkan lewat nama lalu diberi kode dari berkas.
        $teachers = Teacher::with('user:id,name')->get();
        $byCode = $teachers->whereNotNull('code')->keyBy('code');
        $named = $teachers->whereNull('code')->groupBy(fn (Teacher $teacher) => ScheduleSheet::personKey($teacher->user->name ?? ''));
        $resolved = [];
        $newCodes = [];
        foreach ($sheet['teachers'] as $code => $row) {
            $match = $named->get(ScheduleSheet::personKey($row['name']));
            if ($byCode->has($code)) {
                $resolved[$code] = $byCode->get($code);
            } elseif ($match?->count() === 1) {
                $resolved[$code] = $newCodes[$code] = $match->first();
                $named->forget(ScheduleSheet::personKey($row['name']));
            }
        }
        $missing = fn (int $code) => "Guru kode {$code} (".($sheet['teachers'][$code]['name'] ?? '').') belum ada di Data guru atau namanya berbeda. Tambahkan gurunya atau isi kode gurunya di Data guru.';

        $rows = [];
        foreach ($sheet['cells'] as $cell) {
            $grade = $gradeOf($cell['class']);
            if ($grade === null) {
                continue; // sudah dilaporkan
            }
            if (! isset($sheet['teachers'][$cell['code']])) {
                $errors[] = "{$cell['at']}: kode {$cell['code']} tidak ada di DESIGN.";

                continue;
            }
            if (! isset($resolved[$cell['code']])) {
                $errors[] = $missing($cell['code']);

                continue;
            }
            $subjects = $sheet['teachers'][$cell['code']]['subjects'];
            $subject = ScheduleSheet::subjectName($subjects[$grade] ?? '');
            $others = collect($subjects)->map(ScheduleSheet::subjectName(...))->filter()->unique();
            if ($subject === '' && $others->count() === 1) {
                // Berkas Waka kadang lupa mengisi mapel satu tingkat; guru dengan satu mapel saja aman diisi otomatis.
                $subject = (string) $others->first();
                $warnings[] = "kode {$cell['code']} belum punya mapel kelas ".ScheduleSheet::GRADES[$grade]." di DESIGN, dipakai {$subject}";
            }
            if ($subject === '') {
                $errors[] = "{$cell['at']}: kode {$cell['code']} tidak punya mapel kelas ".ScheduleSheet::GRADES[$grade].' di DESIGN.';

                continue;
            }
            $time = ScheduleSheet::timesFor($sheet['times'], $cell['day'], $cell['period']);
            $rows[] = ['class' => $cell['class'], 'teacher_id' => $resolved[$cell['code']]->id, 'subject' => $subject, 'day' => $cell['day'],
                'period' => $cell['period'], 'starts_at' => $time[0] ?? null, 'ends_at' => $time[1] ?? null];
        }

        // Wali kelas dari kolom WALI KELAS di DESIGN.
        $homerooms = [];
        foreach ($sheet['teachers'] as $code => $row) {
            $class = $row['homeroom'];
            if ($class === '') {
                continue;
            }
            if ($gradeOf($class) === null) {
                $errors[] = "Wali kelas kode {$code}: kelas {$class} tidak ada.";
            } elseif (isset($homerooms[$class])) {
                $errors[] = "Kelas {$class} punya dua wali kelas di DESIGN.";
            } elseif (! isset($resolved[$code])) {
                $errors[] = $missing($code);
            } else {
                $homerooms[$class] = $resolved[$code];
            }
        }
        foreach ($homerooms as $class => $teacher) {
            $current = $existing->first(fn (SchoolClass $other) => $other->homeroom_teacher_id === $teacher->id && Str::upper($other->name) !== $class);
            if ($current && ! isset($homerooms[Str::upper($current->name)])) {
                $errors[] = "Kode {$teacher->code} ({$teacher->user?->name}) masih wali kelas {$current->name}. Ubah wali kelas {$current->name} dulu atau cantumkan di DESIGN.";
            }
        }

        $errors = array_values(array_unique($errors));
        if ($errors !== []) {
            return back()->withErrors(['file' => collect($errors)->take(20)->implode("\n").(count($errors) > 20 ? "\n…dan ".(count($errors) - 20).' kesalahan lain.' : '')]);
        }

        $created = 0;
        $classIds = DB::transaction(function () use ($rows, $newCodes, $sheet, $existing, $homerooms, $year, $from, &$created) {
            foreach ($newCodes as $code => $teacher) {
                $teacher->update(['code' => $code]);
            }
            foreach ($sheet['classes'] as $name => $grade) {
                if (! $existing->has($name)) {
                    $existing->put($name, SchoolClass::create(['academic_year_id' => $year->id, 'name' => $name, 'grade' => $grade]));
                    $created++;
                }
            }
            foreach ($homerooms as $name => $teacher) {
                $existing[$name]->setHomeroom($teacher);
            }

            $classIds = collect($sheet['gridClasses'])->map(fn (string $name) => $existing->get($name)?->id)->filter()->values()->all();
            $subjects = Subject::all()->keyBy(fn (Subject $subject) => Str::lower($subject->name));
            // Jam yang tidak berubah dibiarkan; yang berubah disimpan dulu untuk rekap sebelum tanggal berlaku.
            $slot = fn (int $classId, int $day, int $period) => "{$classId}|{$day}|{$period}";
            $current = Schedule::whereIn('school_class_id', $classIds)->get()
                ->keyBy(fn (Schedule $lesson) => $slot($lesson->school_class_id, $lesson->day, $lesson->period));
            foreach ($rows as $row) {
                $subject = $subjects[Str::lower($row['subject'])] ??= Subject::create(['name' => $row['subject']]);
                $classId = $existing[$row['class']]->id;
                $lesson = $current->pull($slot($classId, $row['day'], $row['period']));
                $data = [...collect($row)->except(['subject', 'class'])->all(), 'school_class_id' => $classId, 'subject_id' => $subject->id, 'starts_on' => $from->toDateString()];
                if ($lesson && $lesson->teacher_id === $row['teacher_id'] && $lesson->hours() === Arr::map(Arr::only($row, ['starts_at', 'ends_at']), fn (?string $time) => $time ? substr($time, 0, 5) : null)) {
                    Schedule::freeSlot($classId, $row['day'], $row['period'], $from);
                    $lesson->update(['subject_id' => $subject->id, 'starts_on' => $lesson->starts_on?->min($from)->toDateString()]);

                    continue;
                }
                $lesson ? $lesson->archive($from) : Schedule::freeSlot($classId, $row['day'], $row['period'], $from);
                $lesson?->delete();
                Schedule::create($data);
            }
            $current->each(function (Schedule $lesson) use ($from) {
                $lesson->archive($from);
                $lesson->delete();
            });

            return $classIds;
        });

        $message = 'Jadwal diimpor: '.count($rows).' jam pelajaran untuk '.count($classIds).' kelas'
            .($created ? ", {$created} kelas baru" : '').($homerooms ? ', '.count($homerooms).' wali kelas' : '')
            .($newCodes ? ', kode '.count($newCodes).' guru diisi dari nama' : '');
        // Berkas Waka terakhir disimpan utuh: jam masuk untuk unduhan berikutnya dan cetakan rekap R-HD.
        $request->file('file')?->storeAs(dirname(ScheduleSheet::STORED), basename(ScheduleSheet::STORED), 'local');
        if (WorkbookCells::hasSheet((string) $request->file('file')?->getRealPath(), ScheduleSheet::RECAP_SHEET)) {
            ScheduleSheet::retireRecap($from);
            $request->file('file')?->storeAs(dirname(ScheduleSheet::RECAP), basename(ScheduleSheet::RECAP), 'local');
        }
        activity('kelas')->causedBy($request->user())->log($message);
        $warnings = array_values(array_unique($warnings));

        return $this->success($message.'.'.($warnings ? ' Perlu dicek: '.implode('; ', $warnings).'.' : ''));
    }
}
