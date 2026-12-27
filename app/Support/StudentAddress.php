<?php

namespace App\Support;

/**
 * Alamat siswa disimpan lengkap dalam satu kolom (dipisah koma); kartu pelajar hanya menampilkan sampai kecamatan.
 */
class StudentAddress
{
    /** Nama provinsi tanpa awalan "Provinsi", sebagai penanda bila admin tidak menulis "Kab."/"Prov.". */
    private const PROVINCES = ['aceh', 'sumatera', 'riau', 'jambi', 'bengkulu', 'lampung', 'bangka', 'jakarta', 'jawa', 'banten',
        'yogyakarta', 'bali', 'nusa tenggara', 'kalimantan', 'sulawesi', 'gorontalo', 'maluku', 'papua'];

    /**
     * "Jl. Poros, Desa Baloli, Kec. Masamba, Kab. Luwu Utara, Sulawesi Selatan" menjadi "Jl. Poros, Desa Baloli, Kec. Masamba".
     * Dipotong setelah bagian "Kec./Kecamatan"; bila tidak ada, sebelum bagian Kab./Kabupaten/Kota/Prov./nama provinsi;
     * bila tidak ada penanda sama sekali, alamat tampil apa adanya.
     */
    public static function upToDistrict(?string $address): ?string
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', (string) $address)), fn (string $part) => $part !== ''));
        if ($parts === []) {
            return null;
        }

        foreach ($parts as $i => $part) {
            if (preg_match('/^kec(\.|amatan\b)/i', $part)) {
                return implode(', ', array_slice($parts, 0, $i + 1));
            }
        }

        foreach ($parts as $i => $part) {
            $lower = mb_strtolower($part);
            $isRegion = preg_match('/^(kab(\.|upaten\b)|kota\b|prov(\.|insi\b))/', $lower)
                || array_filter(self::PROVINCES, fn (string $province) => str_starts_with($lower, $province));
            if ($i > 0 && $isRegion) {
                return implode(', ', array_slice($parts, 0, $i));
            }
        }

        return implode(', ', $parts);
    }
}
