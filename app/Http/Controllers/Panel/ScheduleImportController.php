<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Support\ScheduleSheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Impor jadwal pelajaran (PA-11) dari berkas berbentuk jadwal sekolah. Semua sel diperiksa dulu; satu galat
 * membatalkan seluruh impor agar jadwal tidak setengah terganti.
 */
class ScheduleImportController extends Controller
{
    public function template(): BinaryFileResponse
    {
        Gate::authorize('manage-school');

        return response()->download(ScheduleSheet::template(), 'templat-jadwal-pelajaran.xlsx', ['Cache-Control' => 'no-store'])
            ->setPrivate()->deleteFileAfterSend();
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-school');
        $request->validate(['file' => ['required', 'file', 'max:2048', 'mimes:xlsx']]);

        $sheet = ScheduleSheet::read((string) $request->file('file')?->getRealPath());
        $errors = $sheet['errors'];
        $classes = SchoolClass::inActiveYear()->get(['id', 'name', 'grade'])->keyBy(fn (SchoolClass $class) => Str::upper($class->name));
        // Kolom kelas yang tidak ada di aplikasi hanya ditolak bila berisi kode (jadwal sekolah memuat kelas kosong).
        foreach (array_diff(array_unique(array_column($sheet['cells'], 'class')), $classes->keys()->all()) as $name) {
            $errors[] = "Kelas {$name} tidak ada di tahun ajaran aktif.";
        }

        // Kode dari pembagian tugas yang belum dimiliki guru mana pun diisi ke guru dengan nama yang sama.
        $teachers = Teacher::with('user:id,name')->get();
        $byCode = $teachers->whereNotNull('code')->keyBy('code');
        $named = $teachers->whereNull('code')->groupBy(fn (Teacher $teacher) => ScheduleSheet::personKey($teacher->user->name ?? ''));
        $newCodes = [];
        foreach ($sheet['assignments'] as $code => $assignment) {
            $match = $named->get(ScheduleSheet::personKey($assignment['name']));
            if (! $byCode->has($code) && $match?->count() === 1) {
                $newCodes[$code] = $match->first();
                $byCode->put($code, $match->first());
            }
        }

        $rows = [];
        foreach ($sheet['cells'] as $cell) {
            $teacher = $byCode->get($cell['code']);
            $class = $classes->get($cell['class']);
            if ($class === null) {
                continue; // sudah dilaporkan sebagai kelas tidak dikenal
            }
            $subject = ScheduleSheet::subjectName($sheet['assignments'][$cell['code']]['subjects'][$class->grade] ?? '');
            if ($teacher === null) {
                $errors[] = "{$cell['at']}: kode {$cell['code']} belum dimiliki guru. Isi kode di Data guru atau samakan nama di Pembagian tugas.";
            } elseif ($subject === '') {
                $errors[] = "{$cell['at']}: kode {$cell['code']} tidak punya mapel kelas {$this->grade($class->grade)} di Pembagian tugas.";
            } else {
                $time = ScheduleSheet::timesFor($sheet['times'], $cell['day'], $cell['period']);
                $rows[] = ['school_class_id' => $class->id, 'teacher_id' => $teacher->id, 'subject' => $subject, 'day' => $cell['day'], 'period' => $cell['period'],
                    'starts_at' => $time[0] ?? null, 'ends_at' => $time[1] ?? null];
            }
        }
        $errors = array_values(array_unique($errors));
        if ($errors === [] && $sheet['classes'] === []) {
            $errors[] = 'Lembar Senin sampai Sabtu tidak ditemukan. Gunakan templat jadwal.';
        }
        if ($errors !== []) {
            return back()->withErrors(['file' => collect($errors)->take(20)->implode("\n").(count($errors) > 20 ? "\n…dan ".(count($errors) - 20).' galat lain.' : '')]);
        }

        $classIds = collect($sheet['classes'])->map(fn (string $name) => $classes->get($name)?->id)->filter()->values()->all();
        DB::transaction(function () use ($rows, $classIds, $newCodes) {
            foreach ($newCodes as $code => $teacher) {
                $teacher->update(['code' => $code]);
            }
            $subjects = Subject::all()->keyBy(fn (Subject $subject) => Str::lower($subject->name));
            Schedule::whereIn('school_class_id', $classIds)->delete();
            foreach ($rows as $row) {
                $subject = $subjects[Str::lower($row['subject'])] ??= Subject::create(['name' => $row['subject']]);
                Schedule::create([...collect($row)->except('subject')->all(), 'subject_id' => $subject->id]);
            }
        });

        $message = 'Jadwal '.count($classIds).' kelas diimpor: '.count($rows).' jam pelajaran'.($newCodes ? ', kode '.count($newCodes).' guru diisi dari nama' : '');
        activity('kelas')->causedBy($request->user())->log($message);

        return $this->success($message.'.');
    }

    private function grade(int $grade): string
    {
        return [10 => 'X', 11 => 'XI', 12 => 'XII'][$grade] ?? (string) $grade;
    }
}
