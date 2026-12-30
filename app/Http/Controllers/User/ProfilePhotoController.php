<?php

namespace App\Http\Controllers\User;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\StoredImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Laravel\Facades\Image;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Foto profil: siswa dan tenaga kependidikan hanya melihat fotonya sendiri, pembina anggota kegiatannya, guru dan pengelola semua. */
class ProfilePhotoController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'photo' => ['required', 'file', 'mimes:jpeg,png,webp', 'max:5120', 'dimensions:min_width=200,min_height=200,max_width=4096,max_height=4096'],
        ]);

        // Pas foto 2x3, sesuai kotak foto kartu pelajar.
        $image = Image::decodePath($request->file('photo')->getRealPath())->cover(400, 600);

        $user = $request->user();
        $old = $user->avatar_path;
        $user->forceFill(['avatar_path' => StoredImage::put($image, 'avatars')])->save();

        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return $this->success('Foto profil diperbarui.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->avatar_path) {
            Storage::disk('local')->delete($user->avatar_path);
            $user->forceFill(['avatar_path' => null])->save();
        }

        return $this->success('Foto profil dihapus.');
    }

    public function show(Request $request, User $user): StreamedResponse
    {
        $viewer = $request->user() ?? abort(403);
        abort_unless($user->is($viewer)
            || $viewer->hasAnyRole([Role::SuperAdmin->value, Role::Admin->value, Role::KepalaSekolah->value, Role::Guru->value, Role::WaliKelas->value])
            || $user->student?->activities()->where('coach_id', $viewer->id)->exists(), 403);

        // URL memuat versi (?v=), jadi aman disimpan lama di cache peramban pengguna.
        return $this->privateFile($user->avatar_path, 'private, max-age=604800, immutable');
    }
}
