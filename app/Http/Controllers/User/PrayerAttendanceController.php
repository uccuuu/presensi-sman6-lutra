<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\PrayerAttendance;
use App\Models\PrayerWindow;
use App\Support\OnSiteCheck;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Presensi sholat siswa (FR-PRAY-01 sampai FR-PRAY-03). */
class PrayerAttendanceController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('attend');
        $student = $request->user()->student ?? abort(403, 'Presensi sholat hanya untuk siswa.');

        $isHadir = $request->input('status') !== 'berhalangan';
        $data = $request->validate([
            'type' => ['required', 'in:dhuha,dzuhur,jumat,ashar'],
            'status' => ['required', 'in:hadir,berhalangan'],
            ...($isHadir ? OnSiteCheck::rules() : []),
        ]);

        $now = now();
        OnSiteCheck::deviceAndSchoolDay($request);

        // Hari Jumat siswa laki-laki absen Jumat sebagai ganti Dzuhur (FR-PRAY-02).
        if (in_array($data['type'], ['dzuhur', 'jumat'], true)) {
            $expected = $now->isFriday() && $student->gender === 'L' ? 'jumat' : 'dzuhur';
            if ($data['type'] !== $expected) {
                OnSiteCheck::fail($expected === 'jumat' ? 'Hari ini absen sholat Jumat, bukan Dzuhur.' : 'Absen sholat Jumat hanya untuk siswa laki-laki pada hari Jumat.');
            }
        }

        // Berhalangan hanya untuk siswi (FR-PRAY-03).
        if (! $isHadir && $student->gender !== 'P') {
            OnSiteCheck::fail('Pilihan berhalangan hanya untuk siswi.');
        }

        $window = PrayerWindow::where('type', $data['type'])->first() ?? OnSiteCheck::fail('Waktu sholat ini belum diatur admin.');
        if ($now->lt($now->setTimeFromTimeString($window->starts_at)) || $now->gt($now->setTimeFromTimeString($window->ends_at))) {
            OnSiteCheck::fail("Absen sholat {$data['type']} dibuka pukul ".substr($window->starts_at, 0, 5).' sampai '.substr($window->ends_at, 0, 5).'.');
        }

        $record = ['date' => $now->toDateString(), 'type' => $data['type'], 'status' => $data['status'], 'recorded_at' => $now];
        if ($isHadir) {
            OnSiteCheck::location($data);
            $record += [
                'lat' => $data['lat'],
                'lng' => $data['lng'],
                'accuracy_m' => $data['accuracy'],
                'photo_path' => OnSiteCheck::storePhoto($data['photo']),
            ];
        }

        try {
            $student->prayerAttendances()->create($record);
        } catch (UniqueConstraintViolationException) {
            if (isset($record['photo_path'])) {
                Storage::disk('local')->delete($record['photo_path']);
            }
            OnSiteCheck::fail("Anda sudah absen sholat {$data['type']} hari ini.");
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Presensi sholat tercatat pukul '.$now->format('H:i').'.']);

        return back();
    }

    /** Tautan bertanda tangan 10 menit untuk swafoto sholat. */
    public static function photoUrl(PrayerAttendance $prayer): ?string
    {
        return $prayer->photo_path
            ? URL::temporarySignedRoute('prayer-attendance.photo', now()->addMinutes(10), ['prayer' => $prayer])
            : null;
    }

    public function photo(PrayerAttendance $prayer): StreamedResponse
    {
        Gate::authorize('viewPhoto', $prayer);
        abort_unless($prayer->photo_path && Storage::disk('local')->exists($prayer->photo_path), 404);

        return Storage::disk('local')->response($prayer->photo_path, headers: ['Cache-Control' => 'private, no-store']);
    }
}
