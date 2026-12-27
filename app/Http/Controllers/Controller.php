<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

abstract class Controller
{
    /** Kembali ke halaman asal dengan pemberitahuan berhasil. */
    protected function success(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    /** Kembali ke halaman asal dengan pemberitahuan mengapa tindakan ditolak. */
    protected function failure(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return back();
    }

    /** Berkas dari penyimpanan privat; pemanggil sudah memeriksa hak aksesnya. */
    protected function privateFile(?string $path, string $cacheControl = 'private, no-store'): StreamedResponse
    {
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, headers: ['Cache-Control' => $cacheControl]);
    }
}
