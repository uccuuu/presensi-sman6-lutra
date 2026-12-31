<?php

namespace App\Http\Controllers\User;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\DailyStatus;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Notifications\LeaveRequestUpdate;
use App\Support\SchoolCalendar;
use App\Support\StoredImage;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Intervention\Image\Laravel\Facades\Image;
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

        $file = $request->file('attachment');
        $isPdf = $file?->getMimeType() === 'application/pdf';

        $data = $request->validate([
            'type' => ['required', Rule::in($types)],
            'starts_on' => ['required', 'date', 'after_or_equal:'.now()->subDays(7)->toDateString()],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on', 'before_or_equal:'.now()->addDays(30)->toDateString()],
            'reason' => ['required', 'string', 'max:1000'],
            // Siswa wajib melampirkan foto surat bertanda tangan orang tua untuk izin dan sakit.
            'attachment' => [Rule::requiredIf($isStudent && $request->input('type') !== 'cepat_pulang'), 'nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:2048',
                ...($isPdf ? [] : ['dimensions:max_width=4096,max_height=4096'])],
        ]);

        if ($data['type'] === 'cepat_pulang') {
            $data['starts_on'] = $data['ends_on'] = $today;
        }

        $directory = 'leave-attachments/'.now()->format('Y-m');
        $leave = $user->leaveRequests()->create([
            ...$data,
            'attachment_path' => match (true) {
                $file === null => null,
                $isPdf => $file->store($directory, 'local'),
                default => StoredImage::put(Image::decodePath($file->getRealPath())->scaleDown(1600, 1600), $directory),
            },
        ]);

        Notification::send(
            $this->approvers($user),
            new LeaveRequestUpdate($leave, 'Pengajuan baru', self::LABELS[$leave->type].' dari '.$user->name.'.'),
        );

        return $this->success('Pengajuan terkirim dan menunggu persetujuan.');
    }

    public function approve(Request $request, LeaveRequest $leave): RedirectResponse
    {
        Gate::authorize('decide', $leave);
        DB::transaction(function () use ($request, $leave) {
            $this->decide($request, $leave, 'disetujui');
            $this->applyToDailyStatuses($leave);
        });
        $leave->user->notify(new LeaveRequestUpdate($leave, 'Pengajuan disetujui', self::LABELS[$leave->type].' Anda disetujui.'));

        return $this->success('Pengajuan disetujui.');
    }

    public function reject(Request $request, LeaveRequest $leave): RedirectResponse
    {
        Gate::authorize('decide', $leave);

        // Penolakan wajib menyertakan alasan (FR-REQ-04).
        $reason = $request->validate(['rejection_reason' => ['required', 'string', 'max:500']])['rejection_reason'];
        $this->decide($request, $leave, 'ditolak', $reason);
        $leave->user->notify(new LeaveRequestUpdate($leave, 'Pengajuan ditolak', self::LABELS[$leave->type].' Anda ditolak: '.$reason));

        return $this->success('Pengajuan ditolak.');
    }

    public function attachment(LeaveRequest $leave): StreamedResponse
    {
        Gate::authorize('viewAttachment', $leave);

        return $this->privateFile($leave->attachment_path);
    }

    /** @return Collection<int, User> */
    private function approvers(User $user)
    {
        $homeroom = $user->student?->schoolClass?->homeroomTeacher?->user;

        return $homeroom ? collect([$homeroom]) : User::role(Role::Admin->value)->get();
    }

    /** Hanya keputusan pertama yang berlaku, juga bila dua penyetuju menekan tombol pada detik yang sama. */
    private function decide(Request $request, LeaveRequest $leave, string $status, ?string $reason = null): void
    {
        $decided = LeaveRequest::whereKey($leave->id)->where('status', 'menunggu')->update([
            'status' => $status,
            'approver_id' => $request->user()->id,
            'decided_at' => now(),
            'rejection_reason' => $reason,
        ]);
        abort_if($decided === 0, 409, 'Pengajuan ini sudah diputuskan.');
        $leave->refresh();
    }

    /** Pengajuan yang disetujui mengubah status harian pada tanggal yang sudah lewat (FR-REQ-05). */
    private function applyToDailyStatuses(LeaveRequest $leave): void
    {
        if ($leave->type === 'cepat_pulang') {
            return; // ditangani saat absen pulang
        }

        $end = min($leave->ends_on, now()->startOfDay());
        $leave->user->student?->prayerAttendances()->where('status', 'tidak_sholat')
            ->whereBetween('date', [$leave->starts_on->toDateString(), $end->toDateString()])->delete();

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
