<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\Teacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Jurnal mengajar per pertemuan, tanpa persetujuan (FR-JRN-01). */
class JournalController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $teacher = $this->teacher($request);
        (new Journal($this->validated($request, $teacher)))->teacher()->associate($teacher)->save();

        return $this->success('Jurnal disimpan.');
    }

    public function update(Request $request, Journal $journal): RedirectResponse
    {
        $teacher = $this->teacher($request);
        abort_unless($journal->teacher_id === $teacher->id, 403);

        $journal->update($this->validated($request, $teacher, $journal));

        return $this->success('Jurnal diperbarui.');
    }

    public function destroy(Request $request, Journal $journal): RedirectResponse
    {
        abort_unless($journal->teacher_id === $this->teacher($request)->id, 403);

        $journal->delete();

        return $this->success('Jurnal dihapus.');
    }

    private function teacher(Request $request): Teacher
    {
        return $request->user()->teacher ?? abort(403, 'Jurnal hanya diisi oleh guru.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Teacher $teacher, ?Journal $journal = null): array
    {
        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            // Hanya kelas yang memang diajar guru ini.
            'school_class_id' => ['required', 'integer', Rule::exists('schedules', 'school_class_id')->where('teacher_id', $teacher->id)],
            'period' => ['required', 'integer', 'between:1,15'],
            'material' => ['required', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $date = Carbon::parse($data['date']);
        $sameLesson = Journal::where('teacher_id', $teacher->id)->where('school_class_id', $data['school_class_id'])
            ->whereDate('date', $date)->where('period', $data['period'])->whereKeyNot($journal?->id);
        if ($sameLesson->exists()) {
            throw ValidationException::withMessages(['period' => 'Jurnal jam ini sudah ada. Ubah jurnal itu di daftar.']);
        }

        // Mapel mengikuti jadwal; jam di luar jadwal (mis. tukar jam) dibiarkan tanpa mapel.
        return [...$data, 'subject_id' => $teacher->schedules()->where('school_class_id', $data['school_class_id'])
            ->where('day', $date->isoWeekday())->where('period', $data['period'])->value('subject_id')];
    }
}
