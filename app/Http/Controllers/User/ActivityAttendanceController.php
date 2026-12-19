<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\ActivitySession;
use App\Support\OnSiteCheck;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

/** Anggota absen sesi kegiatan di dalam area dengan swafoto, hanya dalam jam sesi (FR-ACT-04). */
class ActivityAttendanceController extends Controller
{
    public function store(Request $request, ActivitySession $session): RedirectResponse
    {
        $student = $request->user()->student;
        abort_unless($student && $session->activity->members()->whereKey($student->id)->exists(), 403);

        $data = $request->validate(OnSiteCheck::rules());

        $now = now();
        $start = $session->date->setTimeFromTimeString($session->starts_at);
        $end = $session->date->setTimeFromTimeString($session->ends_at);
        if ($now->lt($start) || $now->gt($end)) {
            OnSiteCheck::fail('Presensi sesi ini dibuka '.$start->format('d/m H:i').' sampai '.$end->format('H:i').'.');
        }

        OnSiteCheck::device($request); // sesi ekstrakurikuler bisa di luar hari sekolah
        OnSiteCheck::location($data);
        $path = OnSiteCheck::storePhoto($data['photo']);

        try {
            $session->attendances()->create([
                'student_id' => $student->id,
                'recorded_at' => $now,
                'lat' => $data['lat'],
                'lng' => $data['lng'],
                'accuracy_m' => $data['accuracy'],
                'photo_path' => $path,
            ]);
        } catch (UniqueConstraintViolationException) {
            Storage::disk('local')->delete($path);
            OnSiteCheck::fail('Anda sudah absen pada sesi ini.');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Presensi kegiatan tercatat pukul '.$now->format('H:i').'.']);

        return back();
    }
}
