<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan sekolah yang diisi admin (PA-12): visi, misi, dan kepala sekolah di kartu pelajar,
 * serta toleransi terlambat absen masuk. Hanya satu baris.
 *
 * @property string|null $vision
 * @property list<string>|null $missions
 * @property string|null $principal
 * @property string|null $principal_nip
 * @property CarbonImmutable|null $card_date
 * @property string|null $signature_path
 * @property string|null $stamp_path
 * @property int|null $late_tolerance_minutes
 * @property string|null $qr_token rahasia di dalam kode QR presensi; null berarti absen QR mati
 */
#[Fillable(['vision', 'missions', 'principal', 'principal_nip', 'card_date', 'late_tolerance_minutes'])]
class SchoolProfile extends Model
{
    protected $table = 'school_profile';

    protected function casts(): array
    {
        return ['missions' => 'array', 'card_date' => 'date:Y-m-d', 'late_tolerance_minutes' => 'integer'];
    }

    /** Isi kode QR presensi yang dicetak sekolah, atau null bila absen QR belum dinyalakan admin. */
    public function qrCode(): ?string
    {
        return $this->qr_token ? 'SIMANEM:'.$this->qr_token : null;
    }

    public static function current(): self
    {
        return self::first() ?? new self;
    }

    /**
     * Blok tanda tangan di sisi depan kartu pelajar.
     *
     * @return array<string, string|null>
     */
    public function signatureBlock(): array
    {
        $image = fn (string $part, ?string $path): ?string => $path
            ? route('school-card.image', ['part' => $part, 'v' => substr(md5($path), 0, 8)], false)
            : null;

        return [
            'place' => config('school.district'),
            'date' => $this->card_date?->translatedFormat('d F Y'),
            'principal' => $this->principal,
            'principal_nip' => $this->principal_nip,
            'signature' => $image('ttd', $this->signature_path),
            'stamp' => $image('stempel', $this->stamp_path),
        ];
    }

    /** Batas akhir absen masuk hari ini: jam masuk + toleransi, paling lambat jam pulang. */
    public function checkInClosesAt(CarbonInterface $checkIn, CarbonInterface $checkOut): CarbonInterface
    {
        return $this->late_tolerance_minutes === null
            ? $checkOut
            : $checkIn->addMinutes($this->late_tolerance_minutes)->min($checkOut);
    }
}
