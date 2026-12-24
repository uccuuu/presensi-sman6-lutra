<?php

declare(strict_types=1);

/**
 * Generator ikon PWA dari logo sekolah (RGBA PNG).
 *
 * Penggunaan:
 *   php scripts/generate-pwa-icons.php
 *   php scripts/generate-pwa-icons.php public/images/logo-sekolah-hd.png
 */
if (! extension_loaded('gd')) {
    fwrite(STDERR, "Ekstensi PHP GD wajib aktif.\n");
    exit(1);
}

$root = dirname(__DIR__);
$sourcePath = $argv[1] ?? $root.'/public/images/logo-sekolah.png';
$outputDir = $root.'/public/icons';

if (! is_file($sourcePath)) {
    fwrite(STDERR, "File sumber tidak ditemukan: {$sourcePath}\n");
    exit(1);
}

if (! is_dir($outputDir) && ! mkdir($outputDir, 0755, true) && ! is_dir($outputDir)) {
    fwrite(STDERR, "Gagal membuat direktori: {$outputDir}\n");
    exit(1);
}

$source = imagecreatefrompng($sourcePath);
if (! $source instanceof GdImage) {
    fwrite(STDERR, "Gagal membaca PNG sumber: {$sourcePath}\n");
    exit(1);
}

imagealphablending($source, true);
imagesavealpha($source, true);

$srcW = imagesx($source);
$srcH = imagesy($source);

/**
 * @param  array{0: int, 1: int, 2: int}|null  $bgRgb
 */
function renderIcon(
    GdImage $source,
    int $srcW,
    int $srcH,
    string $destPath,
    int $canvasSize,
    float $fitRatio,
    ?array $bgRgb,
): void {
    $canvas = imagecreatetruecolor($canvasSize, $canvasSize);
    if (! $canvas instanceof GdImage) {
        throw new RuntimeException("Gagal membuat kanvas untuk {$destPath}");
    }

    if ($bgRgb === null) {
        imagealphablending($canvas, false);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        if ($transparent === false) {
            throw new RuntimeException('Gagal mengalokasikan warna transparan.');
        }
        imagefilledrectangle($canvas, 0, 0, $canvasSize - 1, $canvasSize - 1, $transparent);
        imagealphablending($canvas, true);
        imagesavealpha($canvas, true);
    } else {
        imagealphablending($canvas, true);
        imagesavealpha($canvas, false);
        $bgColor = imagecolorallocate($canvas, $bgRgb[0], $bgRgb[1], $bgRgb[2]);
        if ($bgColor === false) {
            throw new RuntimeException('Gagal mengalokasikan warna latar.');
        }
        imagefilledrectangle($canvas, 0, 0, $canvasSize - 1, $canvasSize - 1, $bgColor);
    }

    $maxBox = $canvasSize * $fitRatio;
    $scale = min($maxBox / $srcW, $maxBox / $srcH);
    $dstW = (int) round($srcW * $scale);
    $dstH = (int) round($srcH * $scale);
    $dstX = (int) round(($canvasSize - $dstW) / 2);
    $dstY = (int) round(($canvasSize - $dstH) / 2);

    $ok = imagecopyresampled(
        $canvas,
        $source,
        $dstX,
        $dstY,
        0,
        0,
        $dstW,
        $dstH,
        $srcW,
        $srcH,
    );

    if (! $ok) {
        throw new RuntimeException("Gagal me-resample logo ke {$destPath}");
    }

    if (! imagepng($canvas, $destPath, 9)) {
        throw new RuntimeException("Gagal menyimpan ikon ke {$destPath}");
    }

    $bytes = filesize($destPath);
    echo sprintf(
        "OK %-24s %dx%d px  logo=%dx%d px (+%d,%d)  %d bytes\n",
        basename($destPath),
        $canvasSize,
        $canvasSize,
        $dstW,
        $dstH,
        $dstX,
        $dstY,
        $bytes === false ? 0 : $bytes,
    );
}

$targets = [
    // Ikon standar transparan dengan padding tipis aman (~4% tiap sisi)
    ['file' => 'icon-192.png', 'size' => 192, 'ratio' => 0.92, 'bg' => null],
    ['file' => 'icon-512.png', 'size' => 512, 'ratio' => 0.92, 'bg' => null],
    // Ikon maskable latar solid #2A73F5 dengan logo di safe zone tengah (~65%)
    ['file' => 'icon-512-maskable.png', 'size' => 512, 'ratio' => 0.65, 'bg' => [0x2A, 0x73, 0xF5]],
];

echo sprintf("Sumber: %s (%dx%d px)\n", $sourcePath, $srcW, $srcH);

foreach ($targets as $target) {
    renderIcon(
        $source,
        $srcW,
        $srcH,
        $outputDir.'/'.$target['file'],
        $target['size'],
        $target['ratio'],
        $target['bg'],
    );
}
