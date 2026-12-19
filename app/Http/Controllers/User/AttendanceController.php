<?php

namespace App\Http\Controllers\User;

use App\Actions\BindDevice;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AttendanceArea;
use App\Support\DailyStatusUpdater;
use App\Support\SchoolCalendar;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Intervention\Image\Format;
use Intervention\Image\Laravel\Facades\Image;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Presensi masuk dan pulang (FR-ATT-01 sampai FR-ATT-09, FR-PHOTO-03). */
class AttendanceController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('attend');

        $data = $request->validate([
            'type' => ['required', 'in:masuk,pulang'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['required', 'numeric', 'min:0'],
            'photo' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
        ]);

        $user = $request->user();
        $now = now();
        $fail = fn (string $message): never => throw ValidationException::withMessages(['attendance' => $message]);

        // Semua pengecekan dilakukan di server walaupun tombol sudah tampil di perangkat (NFR-SEC-03).
        $token = $request->cookies->getString(BindDevice::COOKIE);
        if ($token === '' || ! $user->devices()->where('token_hash', hash('sha256', $token))->exists()) {
            $fail('Perangkat ini tidak terdaftar untuk akun Anda.');
        }

        $schoolDay = SchoolCalendar::schoolDay($now) ?? $fail('Hari ini bukan hari sekolah.');
        $area = AttendanceArea::first() ?? $fail('Area sekolah belum diatur.');

        if ($data['accuracy'] > $area->accuracy_limit_m) {
            $fail("Akurasi GPS {$data['accuracy']} m, batasnya {$area->accuracy_limit_m} m. Coba di tempat terbuka.");
        }

        $distance = $area->distanceToEdge((float) $data['lat'], (float) $data['lng']);
        if ($distance > $area->expansion_m) {
            $fail('Anda berada '.round($distance - $area->expansion_m).' m di luar area sekolah.');
        }

        if ($user->attendances()->whereDate('date', $now->toDateString())->where('type', $data['type'])->exists()) {
            $fail('Anda sudah absen '.$data['type'].' hari ini.');
        }

        $checkOutTime = $now->setTimeFromTimeString($schoolDay->check_out_at);
        if ($data['type'] === 'masuk' && $now->gte($checkOutTime)) {
            $fail('Absen masuk sudah ditutup karena jam pulang telah lewat.');
        }

        if ($data['type'] === 'pulang' && $now->lt($checkOutTime) && ! $user->leaveRequests()
            ->where('type', 'cepat_pulang')->where('status', 'disetujui')
            ->whereDate('starts_on', '<=', $now->toDateString())->whereDate('ends_on', '>=', $now->toDateString())
            ->exists()) {
            $fail('Belum jam pulang. Ajukan cepat pulang bila perlu pulang lebih awal.');
        }

        // Konversi ulang ke WebP: membuang metadata EXIF dan isi berkas yang bukan gambar.
        $path = 'selfies/'.$now->format('Y-m').'/'.Str::uuid().'.webp';
        $webp = Image::decodePath($data['photo']->getRealPath())->scaleDown(480, 480)->encodeUsingFormat(Format::WEBP, quality: 75);
        Storage::disk('local')->put($path, (string) $webp);

        try {
            $user->attendances()->create([
                'date' => $now->toDateString(),
                'type' => $data['type'],
                'recorded_at' => $now,
                'lat' => $data['lat'],
                'lng' => $data['lng'],
                'accuracy_m' => $data['accuracy'],
                'distance_to_edge_m' => $distance,
                'photo_path' => $path,
            ]);
        } catch (UniqueConstraintViolationException) {
            Storage::disk('local')->delete($path); // dua permintaan bersamaan: yang kedua dibatalkan
            $fail('Anda sudah absen '.$data['type'].' hari ini.');
        }

        $status = DailyStatusUpdater::refresh($user, $now, $schoolDay);

        Inertia::flash('attendance', [
            'type' => $data['type'],
            'time' => $now->format('H:i'),
            'status' => $status->status,
            'late_minutes' => $status->late_minutes,
        ]);

        return back();
    }

    /** Tautan bertanda tangan yang kedaluwarsa dalam 10 menit untuk menampilkan swafoto. */
    public static function photoUrl(Attendance $attendance): ?string
    {
        return $attendance->photo_path
            ? URL::temporarySignedRoute('attendance.photo', now()->addMinutes(10), ['attendance' => $attendance])
            : null;
    }

    public function photo(Attendance $attendance): StreamedResponse
    {
        Gate::authorize('viewPhoto', $attendance);
        abort_unless($attendance->photo_path && Storage::disk('local')->exists($attendance->photo_path), 404);

        return Storage::disk('local')->response($attendance->photo_path, headers: ['Cache-Control' => 'private, no-store']);
    }
}
