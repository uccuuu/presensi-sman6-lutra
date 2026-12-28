{{-- Satu tampilan untuk semua halaman galat bawaan Laravel (401 sampai 503); tidak menyentuh database atau JS aplikasi. --}}
@php
    $code = trim($__env->yieldContent('code'));
    [$title, $message] = [
        '401' => ['Anda belum masuk', 'Masuk dulu dengan akun dari sekolah.'],
        '403' => ['Tidak punya akses', 'Akun Anda tidak bisa membuka halaman ini.'],
        '404' => ['Halaman tidak ditemukan', 'Alamatnya salah, atau datanya sudah dihapus.'],
        '419' => ['Halaman sudah kedaluwarsa', 'Halaman terlalu lama terbuka. Buka lagi, lalu ulangi.'],
        '429' => ['Terlalu banyak percobaan', 'Tunggu satu menit, lalu coba lagi.'],
        '503' => ['Sedang diperbarui', 'Aplikasi sedang diperbarui. Coba beberapa menit lagi.'],
    ][$code] ?? ['Server bermasalah', 'Bukan kesalahan Anda. Coba beberapa saat lagi, atau beri tahu admin sekolah.'];
@endphp
<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="color-scheme" content="light">
        <meta name="theme-color" content="#EBF0F8">
        <title>{{ $title }} - Presensi SMAN 6 Luwu Utara</title>
        <link rel="icon" href="/favicon.ico" sizes="any">
        <style>
            * { box-sizing: border-box; margin: 0; }
            body {
                display: grid; place-items: center; min-height: 100dvh; padding: 24px 16px;
                background: #ebf0f8; color: #0a1d6c; text-align: center;
                font-family: 'Plus Jakarta Sans', system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif;
            }
            main { width: 100%; max-width: 420px; padding: 32px 24px; border: 1px solid #dae3f2; border-radius: 20px; background: #fff; }
            img { width: auto; height: 72px; }
            h1 { margin-top: 20px; font-size: 1.375rem; line-height: 1.3; }
            p { margin-top: 8px; color: #4a5f82; line-height: 1.5; }
            .code { font-size: .875rem; }
            a {
                display: flex; align-items: center; justify-content: center; min-height: 52px; margin-top: 24px;
                border-radius: 12px; background: #1558d4; color: #fff; font-weight: 700; text-decoration: none;
            }
            a:hover { background: #1248b0; }
            a:focus-visible { outline: 3px solid #0a1d6c; outline-offset: 2px; }
        </style>
    </head>
    <body>
        <main>
            <img src="/images/logo-sekolah.png?v=2" width="512" height="536" alt="">
            <h1>{{ $title }}</h1>
            <p>{{ $message }}</p>
            <a href="/">Ke halaman utama</a>
            <p class="code">Kode {{ $code }}</p>
        </main>
    </body>
</html>
