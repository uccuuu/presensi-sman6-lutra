<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\Substitution;
use App\Models\Teacher;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Jurnal mengajar per pertemuan, tanpa persetujuan (FR-JRN-01). */
class JournalController extends Controller
{
    private const CONTENT_RULES = ['material' => ['required', 'string', 'max:2000'], 'notes' => ['nullable', 'string', 'max:2000']];

    private const CLOSED = 'Jurnal hanya bisa diisi dan diubah pada hari mengajar sampai '.Journal::EDITABLE_DAYS.' hari sesudahnya.';

    public function store(Request $request): RedirectResponse
    {
        $teacher = $this->teacher($request);
        $journal = $request->filled('substitution_id')
            ? $this->asSubstitute($request, $teacher)
            : new Journal($this->validated($request, $teacher));
        $journal->teacher()->associate($teacher)->save();

        return $this->success('Jurnal disimpan.');
    }

    public function update(Request $request, Journal $journal): RedirectResponse
    {
        $teacher = $this->teacher($request);
        abort_unless($journal->teacher_id === $teacher->id, 403);
        if (! $journal->isEditable()) {
            return $this->failure(self::CLOSED);
        }

        // Jurnal sebagai pengganti: tanggal, kelas, dan jamnya mengikuti guru yang digantikan.
        $journal->update($journal->replaces_teacher_id ? $request->validate(self::CONTENT_RULES) : $this->validated($request, $teacher, $journal));

        return $this->success('Jurnal diperbarui.');
    }

    public function destroy(Request $request, Journal $journal): RedirectResponse
    {
        abort_unless($journal->teacher_id === $this->teacher($request)->id, 403);
        if (! $journal->isEditable()) {
            return $this->failure(self::CLOSED);
        }

        $journal->delete();

        return $this->success('Jurnal dihapus.');
    }

    /** Guru pengganti membenarkan bahwa ia mengajar, lalu mengisi jurnal satu jam pelajaran guru yang izin (FR-JRN-04). */
    private function asSubstitute(Request $request, Teacher $teacher): Journal
    {
        $data = $request->validate([
            'substitution_id' => ['required', 'integer'],
            'period' => ['required', 'integer'],
            'confirmed' => ['accepted'],
            ...self::CONTENT_RULES,
        ], ['confirmed.accepted' => 'Centang dulu bahwa Anda mengajar menggantikan guru ini.']);
        $row = Substitution::approved()->where('teacher_id', $teacher->id)->whereKey((int) $data['substitution_id'])->firstOrFail();
        $lesson = $row->lessons()->firstWhere('period', (int) $data['period']);
        if (! $lesson || $row->date->isAfter(today()) || $row->date < Journal::oldestEditable()) {
            throw ValidationException::withMessages(['period' => $lesson ? self::CLOSED : 'Jam ini tidak ada di jadwal guru yang digantikan.']);
        }
        $this->rejectDuplicate($teacher, $row->school_class_id, $row->date, $lesson->period);

        $journal = new Journal(['school_class_id' => $row->school_class_id, 'subject_id' => $lesson->subject_id, 'date' => $row->date->toDateString(),
            'period' => $lesson->period, 'material' => $data['material'], 'notes' => $data['notes'] ?? null]);

        return $journal->replaces()->associate($row->absentTeacher());
    }

    private function rejectDuplicate(Teacher $teacher, int $classId, CarbonInterface $date, int $period, ?Journal $journal = null): void
    {
        if ($teacher->journals()->where('school_class_id', $classId)->where('date', $date->toDateString())->where('period', $period)->whereKeyNot($journal?->id)->exists()) {
            throw ValidationException::withMessages(['period' => 'Jurnal jam ini sudah ada. Ubah jurnal itu di daftar.']);
        }
    }

    private function teacher(Request $request): Teacher
    {
        return $request->user()->teacher ?? abort(403, 'Jurnal hanya diisi oleh guru.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Teacher $teacher, ?Journal $journal = null): array
    {
        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.Journal::oldestEditable()->toDateString()],
            // Hanya kelas yang memang diajar guru ini.
            'school_class_id' => ['required', 'integer', Rule::exists('schedules', 'school_class_id')->where('teacher_id', $teacher->id)],
            'period' => ['required', 'integer', 'between:1,15'],
            ...self::CONTENT_RULES,
        ], ['date.after_or_equal' => self::CLOSED]);
        $date = Carbon::parse($data['date']);
        $this->rejectDuplicate($teacher, (int) $data['school_class_id'], $date, (int) $data['period'], $journal);

        // Mapel mengikuti jadwal; jam di luar jadwal (mis. tukar jam) dibiarkan tanpa mapel.
        return [...$data, 'subject_id' => $teacher->schedules()->where('school_class_id', $data['school_class_id'])
            ->where('day', $date->isoWeekday())->where('period', $data['period'])->value('subject_id')];
    }
}
