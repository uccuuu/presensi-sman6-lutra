<?php

namespace App\Http\Controllers\User;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\DailyStatus;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Notifications\LeaveRequestUpdate;
use App\Support\SchoolCalendar;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Pengajuan izin, sakit, dinas luar, cepat pulang, dan persetujuannya (FR-REQ-01 sampai FR-REQ-05). */
class LeaveRequestController extends Controller
{
    private const LABELS = ['izin' => 'Izin', 'sakit' => 'Sakit', 'dinas_luar' => 'Dinas luar', 'cepat_pulang' => 'Cepat pulang'];

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('attend');

        $user = $request->user();
        $isStudent = $user->hasRole(Role::Siswa->value);
        $types = $isStudent ? ['izin', 'sakit', 'cepat_pulang'] : ['izin', 'sakit', 'dinas_luar', 'cepat_pulang'];
        $today = now()->toDateString();

        $data = $request->validate([
            'type' => ['required', Rule::in($types)],
            'starts_on' => ['required', 'date', 'after_or_equal:'.now()->subDays(7)->toDateString()],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on', 'before_or_equal:'.now()->addDays(30)->toDateString()],
            'reason' => ['required', 'string', 'max:1000'],
            // Siswa wajib melampirkan foto surat bertanda tangan orang tua untuk izin dan sakit.
            'attachment' => [Rule::requiredIf($isStudent && $request->input('type') !== 'cepat_pulang'), 'nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:2048'],
        ]);

        if ($data['type'] === 'cepat_pulang') {
            $data['starts_on'] = $data['ends_on'] = $today;
        }

        $leave = $user->leaveRequests()->create([
            ...$data,
            'attachment_path' => $request->file('attachment')?->store('leave-attachments/'.now()->format('Y-m'), 'local'),
        ]);

        Notification::send(
            $this->approvers($user),
            new LeaveRequestUpdate($leave, 'Pengajuan baru', self::LABELS[$leave->type].' dari '.$user->name.'.'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengajuan terkirim dan menunggu persetujuan.']);

        return back();
    }

    public function approve(Request $request, LeaveRequest $leave): RedirectResponse
    {
        Gate::authorize('decide', $leave);
        $this->ensurePending($leave);

        $leave->forceFill(['status' => 'disetujui', 'approver_id' => $request->user()->id, 'decided_at' => now()])->save();
        $this->applyToDailyStatuses($leave);

        $leave->user->notify(new LeaveRequestUpdate($leave, 'Pengajuan disetujui', self::LABELS[$leave->type].' Anda disetujui.'));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengajuan disetujui.']);

        return back();
    }

    public function reject(Request $request, LeaveRequest $leave): RedirectResponse
    {
        Gate::authorize('decide', $leave);
        $this->ensurePending($leave);

        // Penolakan wajib menyertakan alasan (FR-REQ-04).
        $data = $request->validate(['rejection_reason' => ['required', 'string', 'max:500']]);

        $leave->forceFill([
            'status' => 'ditolak',
            'approver_id' => $request->user()->id,
            'decided_at' => now(),
            'rejection_reason' => $data['rejection_reason'],
        ])->save();

        $leave->user->notify(new LeaveRequestUpdate($leave, 'Pengajuan ditolak', self::LABELS[$leave->type].' Anda ditolak: '.$data['rejection_reason']));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengajuan ditolak.']);

        return back();
    }

    public function attachment(LeaveRequest $leave): StreamedResponse
    {
        Gate::authorize('viewAttachment', $leave);
        abort_unless($leave->attachment_path && Storage::disk('local')->exists($leave->attachment_path), 404);

        return Storage::disk('local')->response($leave->attachment_path, headers: ['Cache-Control' => 'private, no-store']);
    }

    /** @return Collection<int, User> */
    private function approvers(User $user)
    {
        $homeroom = $user->student?->schoolClass?->homeroomTeacher?->user;

        return $user->student
            ? collect([$homeroom])->filter()
            : User::role(Role::Admin->value)->get();
    }

    private function ensurePending(LeaveRequest $leave): void
    {
        abort_unless($leave->status === 'menunggu', 409, 'Pengajuan ini sudah diputuskan.');
    }

    /** Pengajuan yang disetujui mengubah status harian pada tanggal yang sudah lewat (FR-REQ-05). */
    private function applyToDailyStatuses(LeaveRequest $leave): void
    {
        if ($leave->type === 'cepat_pulang') {
            return; // ditangani saat absen pulang
        }

        $end = min($leave->ends_on, now()->startOfDay());
        foreach (CarbonPeriod::create($leave->starts_on, $end) as $date) {
            if (! SchoolCalendar::schoolDay($date)) {
                continue;
            }

            $status = DailyStatus::firstOrNew(['user_id' => $leave->user_id, 'date' => $date->toDateString()]);
            if ($status->source !== 'koreksi') {
                $status->fill(['status' => $leave->type, 'late_minutes' => null])->save();
            }
        }
    }
}
