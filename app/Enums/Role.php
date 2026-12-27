<?php

namespace App\Enums;

/** Peran pengguna sesuai SRS bagian 2.2 dan matriks hak akses. */
enum Role: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case KepalaSekolah = 'kepala_sekolah';
    case Guru = 'guru';
    case WaliKelas = 'wali_kelas';
    case Pembina = 'pembina';
    case Pegawai = 'pegawai';
    case Siswa = 'siswa';

    /** Peran yang wajib absen. */
    public const ATTENDEES = ['guru', 'wali_kelas', 'pegawai', 'siswa'];
}
