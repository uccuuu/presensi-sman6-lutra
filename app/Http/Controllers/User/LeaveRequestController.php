<?php

namespace App\Http\Controllers\User;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\DailyStatus;
use App\Models\LeaveRequest;
use App\Models\Substitution;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\LeaveRequestUpdate;
use App\Notifications\Reminder;
use App\Support\SchoolCalendar;
use App\Support\StoredImage;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Laravel\Facades\Image;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Pengajuan izin, sakit, dinas luar, cepat pulang, dan persetujuannya (FR-REQ-01 sampai FR-REQ-05). */
class LeaveRequestController extends Controller
{
    private const LABELS = ['izin' => 'Izin', 'sakit' => 'Sakit', 'dinas_luar' => 'Dinas luar', 'cepat_pulang' => 'Cepat pulang'];

    private const DECIDED = 'Pengajuan ini sudah diputuskan.';

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('attend');

        $user = $request->user();
        $data = $this->validated($request, $user);
        $substitutes = $this->substitutes($request, $user);
        $leave = DB::transaction(function () use ($request, $user, $data, $substitutes) {
            $this->rejectOverlap($user, $data);
            $leave = $user->leaveRequests()->create([...$data, 'attachment_path' => $this->storeAttachment($request)]);
            $this->assign($leave, $substitutes);

            return $leave;
        });

        Notification::send(
            $this->approvers($user),
            new LeaveRequestUpdate($leave, 'Pengajuan baru', self::LABELS[$leave->type].' dari '.$user->name.'.'),
        );

        return $this->success('Pengajuan terkirim dan menunggu persetujuan.');
    }

    /** Pengaju memperbaiki pengajuannya selama belum diputuskan. */
    public function update(Request $request, LeaveRequest $leave): RedirectResponse
    {
        Gate::authorize('manage', $leave);

        $user = $request->user();
        $data = $this->validated($request, $user, $leave);
        $substitutes = $this->substitutes($request, $user);
        $old = $leave->attachment_path;
        $path = $this->storeAttachment($request) ?? ($data['type'] === 'cepat_pulang' ? null : $old);
        DB::transaction(function () use ($user, $leave, $data, $path, $substitutes) {
            $this->rejectOverlap($user, $data, $leave);
            $changed = LeaveRequest::whereKey($leave->id)->where('status', 'menunggu')->update([...$data, 'attachment_path' => $path]);
            if ($changed === 0) {
                abort($this->failure(self::DECIDED));
            }
            $leave->refresh()->substitutions()->delete(); // tanggalnya bisa berubah, jadi disusun ulang
            $this->assign($leave, $substitutes);
        });
        if ($old && $old !== $path) {
            Storage::disk('local')->delete($old);
        }

        $this->notices($leave)->delete();
        Notification::send(
            $this->approvers($user),
            new LeaveRequestUpdate($leave, 'Pengajuan diubah', self::LABELS[$leave->type].' dari '.$user->name.'.'),
        );

        return $this->success('Pengajuan diperbarui.');
    }

    /** Pengaju membatalkan pengajuannya selama belum diputuskan; kabarnya ikut hilang dari penyetuju. */
    public function destroy(LeaveRequest $leave): RedirectResponse
    {
        Gate::authorize('manage', $leave);

        if (LeaveRequest::whereKey($leave->id)->where('status', 'menunggu')->delete() === 0) {
            return $this->failure(self::DECIDED);
        }
        $this->notices($leave)->delete();
        if ($leave->attachment_path) {
            Storage::disk('local')->delete($leave->attachment_path);
        }

        return $this->success('Pengajuan dibatalkan.');
    }

    public function approve(Request $request, LeaveRequest $leave): RedirectResponse
    {
        Gate::authorize('decide', $leave);
        // Admin bisa mengisi atau mengganti guru pengganti sekaligus saat menyetujui.
        $substitutes = $request->has('substitutes') ? $this->substitutes($request, $leave->user) : null;
        DB::transaction(function () use ($request, $leave, $substitutes) {
            $this->decide($request, $leave, 'disetujui');
            $this->applyToDailyStatuses($leave);
            if ($substitutes !== null) {
                $this->assign($leave, $substitutes);
            }
        });
        $this->tellSubstitutes($leave, new Collection);
        $leave->user->notify(new LeaveRequestUpdate($leave, 'Pengajuan disetujui', self::LABELS[$leave->type].' Anda disetujui.'));

        return $this->success('Pengajuan disetujui.');
    }

    /** Guru pengganti untuk izin yang sudah disetujui, mis. penggantinya ikut berhalangan. */
    public function substitute(Request $request, LeaveRequest $leave): RedirectResponse
    {
        Gate::authorize('decide', $leave);
        abort_unless($leave->status === 'disetujui', 409);

        $substitutes = $this->substitutes($request, $leave->user);
        $before = $leave->substitutions()->with(['teacher.user', 'schoolClass'])->get()->toBase();
        DB::transaction(fn () => $this->assign($leave, $substitutes));
        $this->tellSubstitutes($leave, $before);

        return $this->success('Guru pengganti disimpan.');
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

    /** @return array{type: string, starts_on: string, ends_on: string, reason: string} isi pengajuan tanpa lampiran */
    private function validated(Request $request, User $user, ?LeaveRequest $leave = null): array
    {
        $isStudent = $user->hasRole(Role::Siswa->value);
        $types = $isStudent ? ['izin', 'sakit', 'cepat_pulang'] : ['izin', 'sakit', 'dinas_luar', 'cepat_pulang'];
        $isPdf = $request->file('attachment')?->getMimeType() === 'application/pdf';
        // Pengajuan lama yang sedang diperbaiki boleh tetap mulai pada tanggal semula.
        $earliest = min(now()->subDays(7)->toDateString(), $leave?->starts_on->toDateString() ?? now()->toDateString());

        $data = $request->validate([
            'type' => ['required', Rule::in($types)],
            'starts_on' => ['required', 'date', 'after_or_equal:'.$earliest],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on', 'before_or_equal:'.now()->addDays(30)->toDateString()],
            'reason' => ['required', 'string', 'max:1000'],
            // Siswa wajib melampirkan foto surat bertanda tangan orang tua untuk izin dan sakit.
            'attachment' => [Rule::requiredIf($isStudent && $request->input('type') !== 'cepat_pulang' && ! $leave?->attachment_path), 'nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:2048',
                ...($isPdf ? [] : ['dimensions:max_width=4096,max_height=4096'])],
        ]);
        $today = $data['type'] === 'cepat_pulang';

        return [
            'type' => $data['type'],
            'starts_on' => $today ? now()->toDateString() : Carbon::parse($data['starts_on'])->toDateString(),
            'ends_on' => $today ? now()->toDateString() : Carbon::parse($data['ends_on'])->toDateString(),
            'reason' => $data['reason'],
        ];
    }

    /**
     * Satu tanggal hanya punya satu pengajuan yang menunggu atau disetujui. Baris pengguna dikunci dulu,
     * agar tombol Kirim yang tertekan dua kali tidak menyimpan dua pengajuan.
     *
     * @param  array{type: string, starts_on: string, ends_on: string, reason: string}  $data
     */
    private function rejectOverlap(User $user, array $data, ?LeaveRequest $leave = null): void
    {
        User::whereKey($user->id)->lockForUpdate()->value('id');
        $other = $user->leaveRequests()->whereKeyNot($leave?->id)->where('status', '!=', 'ditolak')
            ->where('starts_on', '<=', $data['ends_on'])->where('ends_on', '>=', $data['starts_on'])->first();
        if ($other) {
            $dates = $other->starts_on->format('d/m/Y').($other->ends_on->is($other->starts_on) ? '' : ' s.d. '.$other->ends_on->format('d/m/Y'));
            throw ValidationException::withMessages(['starts_on' => 'Anda sudah punya pengajuan '.self::LABELS[$other->type]." untuk {$dates} ({$other->status})."
                .($other->status === 'menunggu' ? ' Ubah atau batalkan pengajuan itu.' : ' Pilih tanggal lain.')]);
        }
    }

    private function storeAttachment(Request $request): ?string
    {
        $file = $request->file('attachment');
        $directory = 'leave-attachments/'.now()->format('Y-m');

        return match (true) {
            $file === null || $request->input('type') === 'cepat_pulang' => null,
            $file->getMimeType() === 'application/pdf' => $file->store($directory, 'local') ?: null,
            default => StoredImage::put(Image::decodePath($file->getRealPath())->scaleDown(1600, 1600), $directory),
        };
    }

    /** @return Builder<DatabaseNotification> kabar tentang pengajuan ini di halaman Notifikasi */
    private function notices(LeaveRequest $leave): Builder
    {
        return DatabaseNotification::where('type', LeaveRequestUpdate::class)->where('data->leave_request_id', $leave->id);
    }

    /** @return Collection<int, User> */
    private function approvers(User $user)
    {
        $homeroom = $user->student?->schoolClass?->homeroomTeacher?->user;

        return $homeroom ? collect([$homeroom]) : User::role(Role::Admin->value)->get();
    }

    /**
     * Pilihan guru pengganti dari formulir: guru lain yang masih aktif.
     *
     * @return array<string, int> "tanggal|id kelas" => id guru
     */
    private function substitutes(Request $request, User $user): array
    {
        if (! $user->teacher) {
            return [];
        }
        $others = Teacher::options()->pluck('id')->reject(fn (int $id) => $id === $user->teacher->id);
        $rows = $request->validate([
            'substitutes' => ['nullable', 'array', 'max:400'],
            'substitutes.*.date' => ['required', 'date_format:Y-m-d'],
            'substitutes.*.school_class_id' => ['required', 'integer'],
            'substitutes.*.teacher_id' => ['required', 'integer', Rule::in($others)],
        ], ['substitutes.*.teacher_id.in' => 'Guru pengganti harus guru lain yang masih aktif.'])['substitutes'] ?? [];

        $substitutes = [];
        foreach ($rows as $row) {
            $substitutes["{$row['date']}|{$row['school_class_id']}"] = (int) $row['teacher_id'];
        }

        return $substitutes;
    }

    /**
     * Simpan guru pengganti; hanya kelas yang memang ditinggal guru ini pada masa izinnya.
     *
     * @param  array<string, int>  $substitutes
     */
    private function assign(LeaveRequest $leave, array $substitutes): void
    {
        foreach ($leave->load('substitutions')->classesLeft() as $row) {
            $teacherId = $substitutes["{$row['date']}|{$row['school_class_id']}"] ?? null;
            if ($teacherId === $row['teacher_id']) {
                continue;
            }
            $leave->substitutions()->where('date', $row['date'])->where('school_class_id', $row['school_class_id'])->delete();
            if ($teacherId) {
                $leave->substitutions()->create(['date' => $row['date'], 'school_class_id' => $row['school_class_id'], 'teacher_id' => $teacherId]);
            }
        }
    }

    /**
     * Kabari guru yang baru ditunjuk, dan guru yang batal menggantikan.
     *
     * @param  Collection<int, Substitution>  $before  pengganti sebelum perubahan ini
     */
    private function tellSubstitutes(LeaveRequest $leave, Collection $before): void
    {
        $after = $leave->substitutions()->with(['teacher.user', 'schoolClass'])->get()->toBase();
        $key = fn (Substitution $row) => "{$row->teacher_id}|{$row->school_class_id}|{$row->date->toDateString()}";
        $tell = fn (Collection $rows, string $title) => $rows->groupBy('teacher_id')->each(fn (Collection $mine) => $mine->first()?->teacher?->user?->notify(new Reminder(
            $title,
            $mine->sortBy('date')->map(fn (Substitution $row) => 'Kelas '.($row->schoolClass->name ?? '').', '.$row->date->translatedFormat('l j F'))->implode('; ').'.',
            '/jurnal',
        )));

        $tell($after->reject(fn (Substitution $row) => $before->map($key)->contains($key($row))), "Anda menggantikan {$leave->user->name}");
        $tell($before->reject(fn (Substitution $row) => $after->map($key)->contains($key($row))), "Tidak jadi menggantikan {$leave->user->name}");
    }

    /** Hanya keputusan pertama yang berlaku, juga bila dua penyetuju menekan tombol pada detik yang sama. */
    private function decide(Request $request, LeaveRequest $leave, string $status, ?string $reason = null): void
    {
        // Isi yang disetujui harus isi yang tadi dibaca: pengaju bisa saja baru mengubahnya.
        $seen = $request->integer('version');
        if ($seen && $seen !== $leave->updated_at?->timestamp) {
            abort($this->failure('Pengajuan ini baru saja diubah pengajunya. Periksa lagi isinya.'));
        }

        $decided = LeaveRequest::whereKey($leave->id)->where('status', 'menunggu')->where('updated_at', $leave->updated_at)->update([
            'status' => $status,
            'approver_id' => $request->user()->id,
            'decided_at' => now(),
            'rejection_reason' => $reason,
        ]);
        abort_if($decided === 0, 409, self::DECIDED);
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
