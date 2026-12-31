<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

abstract class Controller
{
    /** Kembali ke halaman asal dengan pemberitahuan berhasil. */
    protected function success(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    /** Seperti success(), dan perubahannya tercatat di Riwayat aktivitas. */
    protected function recorded(Request $request, string $log, string $description): RedirectResponse
    {
        activity($log)->causedBy($request->user())->log($description);

        return $this->success($description.'.');
    }

    /** Kembali ke halaman asal dengan pemberitahuan mengapa tindakan ditolak. */
    protected function failure(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return back();
    }

    /** Unduhan Excel berisi data orang: tidak boleh tersimpan di cache mana pun, dan berkas sementaranya dihapus setelah terkirim. */
    protected function xlsx(string $path, string $filename): BinaryFileResponse
    {
        return response()->download($path, "{$filename}.xlsx", ['Cache-Control' => 'no-store'])->setPrivate()->deleteFileAfterSend();
    }

    /** Berkas dari penyimpanan privat; pemanggil sudah memeriksa hak aksesnya. */
    protected function privateFile(?string $path, string $cacheControl = 'private, no-store'): StreamedResponse
    {
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, headers: ['Cache-Control' => $cacheControl]);
    }
}
