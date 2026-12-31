<?php

namespace App\Support;

use App\Actions\BindDevice;
use App\Models\AttendanceArea;
use App\Models\SchoolDay;
use App\Models\SchoolProfile;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Laravel\Facades\Image;

/**
 * Pengecekan yang sama untuk presensi harian, sholat, dan kelas kegiatan.
 * Semua dilakukan di server walaupun tombol sudah tampil di perangkat (NFR-SEC-03).
 */
class OnSiteCheck
{
    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return [
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['required', 'numeric', 'min:0'],
            // Bukti kehadiran: swafoto, atau isi kode QR cetak sekolah yang dipindai di area sekolah.
            'photo' => ['required_without:qr_code', 'nullable', 'image', 'mimes:jpeg,png,webp', 'max:2048', 'dimensions:max_width=4096,max_height=4096'],
            'qr_code' => ['nullable', 'string', 'max:100'],
        ];
    }

    public static function fail(string $message): never
    {
        throw ValidationException::withMessages(['attendance' => $message]);
    }

    public static function device(Request $request): void
    {
        if (! $request->user()->ownsDevice($request->cookies->getString(BindDevice::COOKIE))) {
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

    /**
     * Simpan bukti setelah lokasi lolos: swafoto disimpan, kode QR dicocokkan dengan kode sekolah yang berlaku.
     *
     * @param  array<string, mixed>  $data  hasil validasi rules()
     * @return array{method: 'foto'|'qr', photo_path: string|null}
     */
    public static function proof(array $data): array
    {
        if (filled($data['qr_code'] ?? null)) {
            $code = SchoolProfile::current()->qrCode() ?? self::fail('Absen dengan kode QR belum dinyalakan sekolah. Pakai swafoto.');
            if (! hash_equals($code, (string) $data['qr_code'])) {
                self::fail('Kode QR ini bukan kode presensi sekolah yang berlaku. Pindai kode QR yang tertempel di sekolah.');
            }

            return ['method' => 'qr', 'photo_path' => null];
        }

        return ['method' => 'foto', 'photo_path' => self::storePhoto($data['photo'])];
    }

    public static function storePhoto(UploadedFile $photo): string
    {
        return StoredImage::put(Image::decodePath($photo->getRealPath())->scaleDown(480, 480), 'selfies/'.now()->format('Y-m'), 75);
    }
}
