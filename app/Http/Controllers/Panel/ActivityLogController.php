<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

/** Riwayat aktivitas (PA-16, NFR-SEC-03): siapa mengubah apa dan kapan, hanya baca. */
class ActivityLogController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->hasAnyRole([Role::Admin->value, Role::SuperAdmin->value]), 403);
        $filters = $request->validate([
            'pengguna' => ['nullable', 'integer'],
            'jenis' => ['nullable', 'string', 'max:50'],
            'tanggal' => ['nullable', 'date'],
        ]);

        $logs = Activity::query()
            ->with('causer')
            ->when($filters['pengguna'] ?? null, fn ($query, $user) => $query->where('causer_type', (new User)->getMorphClass())->where('causer_id', $user))
            ->when($filters['jenis'] ?? null, fn ($query, $kind) => $query->where('log_name', $kind))
            ->when($filters['tanggal'] ?? null, fn ($query, $date) => $query->whereDate('created_at', $date))
            ->latest('id')
            ->paginate(20)->withQueryString()
            ->through(fn (Activity $log) => [
                'id' => $log->id,
                'at' => $log->created_at?->toIso8601String(),
                'user' => $log->causer?->getAttribute('name'),
                'kind' => $log->log_name,
                'description' => $log->description,
            ]);

        return Inertia::render('panel/activity-log', [
            'logs' => $logs,
            'filters' => $filters,
            'kinds' => Activity::query()->distinct()->orderBy('log_name')->pluck('log_name')->filter()->values(),
            'users' => User::whereIn('id', Activity::query()->where('causer_type', (new User)->getMorphClass())->distinct()->select('causer_id'))
                ->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
