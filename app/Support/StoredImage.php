<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Format;
use Intervention\Image\Interfaces\ImageInterface;

class StoredImage
{
    /** Simpan sebagai WebP baru di penyimpanan privat: metadata (termasuk lokasi) dan isi berkas yang bukan gambar ikut terbuang (FR-PHOTO-03). */
    public static function put(ImageInterface $image, string $directory, int $quality = 80): string
    {
        $path = $directory.'/'.Str::uuid().'.webp';
        Storage::disk('local')->put($path, (string) $image->encodeUsingFormat(Format::WEBP, quality: $quality));

        return $path;
    }
}
