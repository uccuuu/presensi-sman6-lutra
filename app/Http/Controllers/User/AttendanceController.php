<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\SchoolProfile;
use App\Support\DailyStatusUpdater;
use App\Support\OnSiteCheck;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Presensi masuk dan pulang (FR-ATT-01 sampai FR-ATT-09, FR-PHOTO-03). */
class AttendanceController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('attend');

        $data = $request->validate([
            'type' => ['required', 'in:masuk,pulang'],
            ...OnSiteCheck::rules(),
        ]);

        $user = $request->user();
        $now = now();
        $fail = OnSiteCheck::fail(...);

        $schoolDay = OnSiteCheck::deviceAndSchoolDay($request);
        $distance = OnSiteCheck::location($data);

        if ($user->attendances()->whereDate('date', $now->toDateString())->where('type', $data['type'])->exists()) {
            $fail('Anda sudah absen '.$data['type'].' hari ini.');
        }

        $checkOutTime = $now->setTimeFromTimeString($schoolDay->check_out_at);
        $checkInCloses = SchoolProfile::current()->checkInClosesAt($now->setTimeFromTimeString($schoolDay->check_in_at), $checkOutTime);
        if ($data['type'] === 'masuk' && $now->gte($checkInCloses)) {
            $fail($checkInCloses->eq($checkOutTime)
                ? 'Absen masuk sudah ditutup karena jam pulang telah lewat.'
                : 'Absen masuk sudah ditutup pukul '.$checkInCloses->format('H:i').'. Ajukan izin bila ada keperluan.');
        }

        if ($data['type'] === 'pulang' && $now->lt($checkOutTime) && ! $user->leaveRequests()->approvedOn($now->toDateString())->where('type', 'cepat_pulang')->exists()) {
            $fail('Belum jam pulang. Ajukan cepat pulang bila perlu pulang lebih awal.');
        }

        $path = OnSiteCheck::storePhoto($data['photo']);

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

        return $this->privateFile($attendance->photo_path);
    }
}
