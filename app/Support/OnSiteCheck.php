<?php

namespace App\Support;

use App\Actions\BindDevice;
use App\Models\AttendanceArea;
use App\Models\SchoolDay;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Format;
use Intervention\Image\Laravel\Facades\Image;

/**
 * Pengecekan yang sama untuk presensi harian, sholat, dan kelas kegiatan.
 * Semua dilakukan di server walaupun tombol sudah tampil di perangkat (NFR-SEC-03).
 */
class OnSiteCheck
{
    /** @return array<string, list<string>> */
    public static function rules(bool $photoRequired = true): array
    {
        return [
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['required', 'numeric', 'min:0'],
            'photo' => [$photoRequired ? 'required' : 'nullable', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
        ];
    }

    public static function fail(string $message): never
    {
        throw ValidationException::withMessages(['attendance' => $message]);
    }

    public static function device(Request $request): void
    {
        $token = $request->cookies->getString(BindDevice::COOKIE);
        if ($token === '' || ! $request->user()->devices()->where('token_hash', hash('sha256', $token))->exists()) {
            self::fail('Perangkat ini tidak terdaftar untuk akun Anda.');
        }
    }

    /** Perangkat terdaftar dan hari sekolah; mengembalikan pengaturan hari ini. */
    public static function deviceAndSchoolDay(Request $request): SchoolDay
    {
        self::device($request);

        return SchoolCalendar::schoolDay(now()) ?? self::fail('Hari ini bukan hari sekolah.');
    }

    /**
     * Posisi di dalam area dan akurasi GPS memenuhi batas; mengembalikan jarak ke batas area.
     *
     * @param  array<string, mixed>  $data  hasil validasi rules()
     */
    public static function location(array $data): float
    {
        $area = AttendanceArea::first() ?? self::fail('Area sekolah belum diatur.');

        if ($data['accuracy'] > $area->accuracy_limit_m) {
            self::fail("Akurasi GPS {$data['accuracy']} m, batasnya {$area->accuracy_limit_m} m. Coba di tempat terbuka.");
        }

        $distance = $area->distanceToEdge((float) $data['lat'], (float) $data['lng']);
        if ($distance > $area->expansion_m) {
            self::fail('Anda berada '.round($distance - $area->expansion_m).' m di luar area sekolah.');
        }

        return $distance;
    }

    /** Konversi ulang ke WebP 480 px: membuang metadata EXIF dan isi berkas yang bukan gambar (FR-PHOTO-03). */
    public static function storePhoto(UploadedFile $photo): string
    {
        $path = 'selfies/'.now()->format('Y-m').'/'.Str::uuid().'.webp';
        $webp = Image::decodePath($photo->getRealPath())->scaleDown(480, 480)->encodeUsingFormat(Format::WEBP, quality: 75);
        Storage::disk('local')->put($path, (string) $webp);

        return $path;
    }
}
