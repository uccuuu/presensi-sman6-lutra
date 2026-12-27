<?php

return [
    // Identitas sekolah di halaman masuk dan kartu pelajar. Logo: public/images/logo-sekolah.png.
    'name' => env('SCHOOL_NAME', 'SMA Negeri 6 Luwu Utara'),
    'agency' => env('SCHOOL_AGENCY', 'PEMERINTAH PROVINSI SULAWESI SELATAN'),
    'address' => env('SCHOOL_ADDRESS', 'Jl. Poros Beton Km.2 Amassangan Kec. Malangke Barat'),
    'city' => env('SCHOOL_CITY', 'Luwu Utara'),
    'district' => env('SCHOOL_DISTRICT', 'Malangke Barat'),

    // Kartu pelajar (profil siswa). Logo sekolah: public/images/logo-sekolah.png.
    'card_title' => env('SCHOOL_CARD_TITLE', 'UPT SMAN 6 LUWU UTARA'),
    // Visi, misi, dan kepala sekolah di kartu diisi admin di halaman Pengaturan.
];
