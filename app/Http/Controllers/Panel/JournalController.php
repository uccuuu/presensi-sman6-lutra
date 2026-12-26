<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\SchoolClass;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Jurnal mengajar seluruh guru, hanya baca (PA-05, FR-JRN-03). */
class JournalController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->hasAnyRole([Role::KepalaSekolah->value, Role::Admin->value]), 403);
        $filters = $request->validate([
            'guru' => ['nullable', 'integer'],
            'kelas' => ['nullable', 'integer'],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
        ]);
        $filters['dari'] ??= today()->subDays(6)->toDateString();
        $filters['sampai'] ??= today()->toDateString();

        $journals = Journal::query()
            ->with(['teacher.user:id,name', 'schoolClass:id,name', 'subject:id,name'])
            ->whereBetween('date', [$filters['dari'], $filters['sampai']])
            ->when($filters['guru'] ?? null, fn ($query, $teacher) => $query->where('teacher_id', $teacher))
            ->when($filters['kelas'] ?? null, fn ($query, $class) => $query->where('school_class_id', $class))
            ->orderByDesc('date')->orderBy('period')
            ->paginate(15)->withQueryString()
            ->through(fn (Journal $journal) => [
                'id' => $journal->id,
                'date' => $journal->date->toDateString(),
                'period' => $journal->period,
                'teacher' => $journal->teacher->user->name ?? '',
                'class' => $journal->schoolClass->name ?? '',
                'subject' => $journal->subject->name ?? null,
                'material' => $journal->material,
                'notes' => $journal->notes,
            ]);

        return Inertia::render('panel/journals', [
            'journals' => $journals,
            'filters' => $filters,
            'teachers' => Teacher::with('user:id,name')->get()
                ->map(fn (Teacher $teacher) => ['id' => $teacher->id, 'name' => $teacher->user->name ?? ''])
                ->sortBy('name')->values(),
            'classes' => SchoolClass::whereHas('academicYear', fn ($q) => $q->where('is_active', true))
                ->orderBy('grade')->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
