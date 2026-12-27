<?php

namespace App\Http\Controllers\Panel;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\SchoolProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Format;
use Intervention\Image\Laravel\Facades\Image;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tanda tangan dan stempel kepala sekolah di kartu pelajar (PA-12). Rawan ditiru, jadi hanya admin yang mengubah,
 * hanya siswa dan admin yang memuatnya, dan ukurannya dibatasi secukupnya untuk layar.
 */
class CardImageController extends Controller
{
    private const COLUMNS = ['ttd' => 'signature_path', 'stempel' => 'stamp_path'];

    private const LABELS = ['ttd' => 'Tanda tangan', 'stempel' => 'Stempel'];

    public function show(Request $request, string $part): StreamedResponse
    {
        abort_unless($request->user()?->hasAnyRole([Role::Siswa->value, Role::Admin->value]), 404);

        // URL memuat versi (?v=), jadi aman disimpan lama di cache peramban.
        return $this->privateFile(SchoolProfile::current()->getAttribute(self::COLUMNS[$part]), 'private, max-age=604800, immutable');
    }

    public function store(Request $request, string $part): RedirectResponse
    {
        Gate::authorize('manage-school');
        $request->validate([
            'image' => ['required', 'image', 'mimes:png,webp', 'max:2048', 'dimensions:max_width=2048,max_height=2048'],
        ], [], ['image' => 'gambar']);

        // Diencode ulang dengan latar transparan: membuang metadata dan isi berkas yang bukan gambar.
        $path = 'school/'.Str::uuid().'.webp';
        $webp = Image::decodePath($request->file('image')->getRealPath())->scaleDown(480, 480)->encodeUsingFormat(Format::WEBP, quality: 90);
        Storage::disk('local')->put($path, (string) $webp);

        return $this->replace($request, $part, $path);
    }

    public function destroy(Request $request, string $part): RedirectResponse
    {
        Gate::authorize('manage-school');

        return $this->replace($request, $part, null);
    }

    private function replace(Request $request, string $part, ?string $path): RedirectResponse
    {
        $profile = SchoolProfile::current();
        $old = $profile->getAttribute(self::COLUMNS[$part]);
        $profile->forceFill([self::COLUMNS[$part] => $path])->save();
        if ($old) {
            Storage::disk('local')->delete($old);
        }

        $message = self::LABELS[$part].' kartu pelajar '.($path ? 'disimpan' : 'dihapus');
        activity('pengaturan')->causedBy($request->user())->log($message);

        return $this->success($message.'.');
    }
}
