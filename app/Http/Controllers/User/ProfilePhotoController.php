<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Format;
use Intervention\Image\Laravel\Facades\Image;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Foto profil pilihan pengguna sendiri; terlihat oleh semua pengguna yang sudah masuk. */
class ProfilePhotoController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'photo' => ['required', 'file', 'mimes:jpeg,png,webp', 'max:5120', 'dimensions:min_width=200,min_height=200'],
        ]);

        // Diencode ulang: potong pas foto 2x3 (400x600 piksel, sesuai kotak foto kartu pelajar), buang metadata EXIF termasuk lokasi.
        $webp = Image::decodePath($request->file('photo')->getRealPath())
            ->cover(400, 600)
            ->encodeUsingFormat(Format::WEBP, quality: 80);

        $user = $request->user();
        $old = $user->avatar_path;
        $path = 'avatars/'.Str::uuid().'.webp';
        Storage::disk('local')->put($path, (string) $webp);
        $user->forceFill(['avatar_path' => $path])->save();

        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return back()->with('success', 'Foto profil diperbarui.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->avatar_path) {
            Storage::disk('local')->delete($user->avatar_path);
            $user->forceFill(['avatar_path' => null])->save();
        }

        return back()->with('success', 'Foto profil dihapus.');
    }

    public function show(User $user): StreamedResponse
    {
        abort_unless($user->avatar_path && Storage::disk('local')->exists($user->avatar_path), 404);

        // URL memuat versi (?v=), jadi aman disimpan lama di cache peramban pengguna.
        return Storage::disk('local')->response($user->avatar_path, headers: [
            'Cache-Control' => 'private, max-age=604800, immutable',
        ]);
    }
}
