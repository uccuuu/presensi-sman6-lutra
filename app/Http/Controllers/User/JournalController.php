<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\Teacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Jurnal mengajar per pertemuan, tanpa persetujuan (FR-JRN-01). */
class JournalController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $teacher = $this->teacher($request);
        $journal = new Journal($this->validated($request));
        $journal->teacher()->associate($teacher)->save();

        return $this->saved('Jurnal disimpan.');
    }

    public function update(Request $request, Journal $journal): RedirectResponse
    {
        abort_unless($journal->teacher_id === $this->teacher($request)->id, 403);

        $journal->update($this->validated($request));

        return $this->saved('Jurnal diperbarui.');
    }

    public function destroy(Request $request, Journal $journal): RedirectResponse
    {
        abort_unless($journal->teacher_id === $this->teacher($request)->id, 403);

        $journal->delete();

        return $this->saved('Jurnal dihapus.');
    }

    private function teacher(Request $request): Teacher
    {
        return $request->user()->teacher ?? abort(403, 'Jurnal hanya diisi oleh guru.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            // Hanya kelas yang memang diajar guru ini.
            'school_class_id' => ['required', 'integer', Rule::exists('schedules', 'school_class_id')->where('teacher_id', $request->user()?->teacher?->id)],
            'subject_id' => ['nullable', 'integer', Rule::exists('subjects', 'id')],
            'period' => ['required', 'integer', 'between:1,15'],
            'material' => ['required', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
