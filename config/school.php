<?php

return [
    // Kop laporan (FR-REP-03). Logo diletakkan di public/images/logo-sekolah.png.
    'name' => env('SCHOOL_NAME', 'SMA Negeri 6 Luwu Utara'),
    'agency' => env('SCHOOL_AGENCY', 'PEMERINTAH PROVINSI SULAWESI SELATAN'),
    'address' => env('SCHOOL_ADDRESS', 'Jl. Poros Beton Km.2 Amassangan Kec. Malangke Barat'),
    'city' => env('SCHOOL_CITY', 'Luwu Utara'),
    'district' => env('SCHOOL_DISTRICT', 'Malangke Barat'),

    // Kartu pelajar (profil siswa). Logo sekolah: public/images/logo-sekolah.png.
    'card_title' => env('SCHOOL_CARD_TITLE', 'UPT SMAN 6 LUWU UTARA'),
    // Alamat seperti tercetak di kartu (lebih pendek dari SCHOOL_ADDRESS untuk kop laporan).
    'card_address' => env('SCHOOL_CARD_ADDRESS', 'Jl. Poros Beton Km.2 Amassangan Kec.Malangke Barat'),
    'principal' => env('SCHOOL_PRINCIPAL'),
    'principal_nip' => env('SCHOOL_PRINCIPAL_NIP'),
    'card_date' => env('SCHOOL_CARD_DATE'), // tanggal terbit seperti tercetak, contoh: 09 Juli 2024

    // Sisi belakang kartu. Isi persis seperti dokumen resmi sekolah.
    'vision' => null,
    'missions' => [],
];
