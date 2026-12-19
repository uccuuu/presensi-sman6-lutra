# PRD: Sistem Presensi Sekolah Berbasis Web (PWA)

| Atribut         | Isi                                                                                                |
| --------------- | -------------------------------------------------------------------------------------------------- |
| Produk          | Sistem Presensi Sekolah Berbasis Web                                                               |
| Klien           | SMA Negeri 6 Luwu Utara, Kecamatan Malangke Barat                                                  |
| Tim             | Muh. Yusuf Ma'ruf (penanggung jawab, backend, panel manajemen), Efraim (frontend pengguna, deploy) |
| Versi dokumen   | 2.0                                                                                                |
| Tanggal         | 14 Desember 2026                                                                                   |
| Status          | Fitur disetujui sekolah melalui dokumen Spesifikasi Kebutuhan Sistem (bagian 1 sampai 9)           |
| Dokumen terkait | DESIGN.md, SRS.md, Spesifikasi Kebutuhan Sistem yang disetujui SMA Negeri 6 Luwu Utara             |

## 1. Ringkasan

Sekolah saat ini memakai mesin sidik jari. Rekap absensi hanya bisa dikeluarkan dengan bantuan orang lain, sehingga kepala sekolah tidak bisa memantau kehadiran secara mandiri. Produk ini menggantinya dengan aplikasi web yang dipasang di ponsel (PWA). Guru, pegawai, dan siswa melakukan presensi sendiri di dalam area sekolah dengan swafoto, lalu rekap tersedia langsung untuk wali kelas, admin, dan kepala sekolah.

## 2. Masalah

1. Rekap absensi sidik jari harus dikeluarkan oleh orang lain, bukan oleh kepala sekolah atau admin sekolah sendiri.
2. Belum ada pencatatan kehadiran siswa harian, sholat, dan kegiatan dalam satu tempat.
3. Izin, sakit, dinas luar, dan cepat pulang belum tercatat dengan alur persetujuan yang jelas.
4. Keterlambatan dan cepat pulang guru serta pegawai belum dihitung otomatis berdasarkan jam masuk dan jam pulang.

## 3. Tujuan Produk

| Kode | Tujuan                                                                          | Cara mengukur                                                                                |
| ---- | ------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| G-1  | Kepala sekolah dan admin dapat mengunduh rekap bulanan tanpa bantuan pihak lain | Rekap PDF berkop dan Excel dapat diunduh dari panel dalam satu alur                          |
| G-2  | Seluruh guru, pegawai, dan siswa dapat presensi dari ponsel masing-masing       | Presensi hanya berhasil di dalam area sekolah dan tercatat dengan waktu, lokasi, dan swafoto |
| G-3  | Keterlambatan dan cepat pulang dihitung otomatis                                | Laporan menampilkan menit terlambat dan status cepat pulang per orang                        |
| G-4  | Pengajuan izin dan persetujuannya tercatat                                      | Setiap pengajuan memiliki status menunggu, disetujui, atau ditolak beserta penyetujunya      |
| G-5  | Sistem siap dipakai sekolah pada awal Januari 2027                              | Serah terima paling lambat 29 Desember 2026                                                  |

Angka keberhasilan kuantitatif (misalnya persentase kehadiran) belum ditetapkan karena belum ada data dasar dari sekolah. Angka tersebut ditetapkan bersama sekolah setelah satu bulan pemakaian.

## 4. Pengguna

| Peran            | Perangkat utama    | Kebutuhan inti                                                                                        |
| ---------------- | ------------------ | ----------------------------------------------------------------------------------------------------- |
| Siswa            | Ponsel pribadi     | Absen masuk, pulang, sholat, kegiatan; ajukan izin; lihat riwayat dan jadwal                          |
| Guru             | Ponsel pribadi     | Absen masuk dan pulang; ajukan izin dan dinas luar; isi jurnal; kontrol kehadiran siswa di kelas      |
| Wali Kelas       | Ponsel pribadi     | Hak guru ditambah persetujuan izin siswa, pemeriksaan swafoto, rekap kelas, koreksi, pengumuman kelas |
| Pegawai          | Ponsel pribadi     | Absen masuk dan pulang; ajukan izin                                                                   |
| Pembina Kegiatan | Ponsel atau laptop | Kelola presensi kelas kegiatan yang dibina                                                            |
| Admin            | Laptop sekolah     | Kelola data, akun, perangkat, jadwal, pengaturan, kalender, kegiatan, persetujuan guru dan pegawai    |
| Kepala Sekolah   | Ponsel dan laptop  | Dasbor, rekap, laporan berkop, jurnal seluruh guru, penyesuaian area absensi                          |
| Super Admin      | Laptop             | Pengembang: gambar area absensi, akun admin dan kepala sekolah, pemantauan teknis                     |

Perkiraan jumlah akun: 500 sampai 600, sesuai isian sekolah.

## 5. Ruang Lingkup

### 5.1 Termasuk

- Presensi masuk dan pulang berbasis area sekolah (polygon geofence) dengan swafoto.
- Presensi sholat siswa: Dhuha, Dzuhur atau Jumat, Ashar.
- Kelas kegiatan (ekstrakurikuler dan kokurikuler) dengan sesi yang dibuka admin.
- Pengajuan izin, sakit, dinas luar, cepat pulang, beserta persetujuan.
- Jadwal pelajaran, jurnal mengajar, pengumuman bersasaran, notifikasi web push.
- Pengelolaan data, impor Excel, pengaturan, kalender akademik.
- Dasbor, rekap, laporan PDF berkop dan Excel, rekap untuk rapor.
- PWA yang dapat dipasang di layar utama Android dan iPhone.

### 5.2 Tidak termasuk

- Pengiriman tugas dan bank soal.
- Integrasi langsung dengan Dapodik (data masuk lewat impor Excel).
- Integrasi mesin sidik jari.
- Aplikasi native di Play Store atau App Store.
- Notifikasi WhatsApp atau SMS.
- Pengenalan wajah otomatis.

## 6. Kebutuhan Produk per Peran

Kode fitur mengikuti dokumen pembagian tugas: BE (backend), PU (halaman pengguna), PA (halaman panel).

### 6.1 Siswa

| ID    | Sebagai siswa, saya ingin                                                                                 | Agar                                                 | Halaman             |
| ----- | --------------------------------------------------------------------------------------------------------- | ---------------------------------------------------- | ------------------- |
| US-S1 | melihat status hari ini dalam satu layar                                                                  | tahu absen apa yang belum saya lakukan               | PU-03               |
| US-S2 | melihat posisi saya di peta, lalu absen masuk atau pulang dengan swafoto saat sudah di dalam area sekolah | saya tahu sebelum absen apakah posisi saya sudah sah | PU-04               |
| US-S3 | absen sholat dalam rentang waktunya, dan memilih berhalangan bila saya siswi                              | sholat saya tercatat                                 | PU-05               |
| US-S4 | absen di sesi kelas kegiatan yang saya ikuti                                                              | kehadiran kegiatan tercatat terpisah                 | PU-06               |
| US-S5 | mengajukan izin atau sakit dengan foto surat bertanda tangan orang tua                                    | ketidakhadiran saya tidak dihitung alpa              | PU-08, PU-09        |
| US-S6 | melihat riwayat, jadwal, dan pengumuman                                                                   | tidak ketinggalan informasi                          | PU-07, PU-10, PU-13 |

### 6.2 Guru dan Pegawai

| ID    | Kebutuhan                                                                    | Halaman      |
| ----- | ---------------------------------------------------------------------------- | ------------ |
| US-G1 | Absen masuk dan pulang dengan swafoto di dalam area sekolah                  | PU-04        |
| US-G2 | Mengajukan izin, sakit, dinas luar, dan cepat pulang dengan lampiran         | PU-08, PU-09 |
| US-G3 | Melihat jadwal mengajar dan mengisi jurnal setiap pertemuan (guru)           | PU-10, PU-11 |
| US-G4 | Mengontrol dan mengoreksi kehadiran harian siswa di kelas yang diajar (guru) | PU-12        |

### 6.3 Wali Kelas

| ID    | Kebutuhan                                                                                              | Halaman |
| ----- | ------------------------------------------------------------------------------------------------------ | ------- |
| US-W1 | Menyetujui atau menolak izin, sakit, dan cepat pulang siswa di kelasnya                                | PU-17   |
| US-W2 | Memeriksa swafoto presensi harian dan sholat siswa                                                     | PU-18   |
| US-W3 | Melihat rekap kelas termasuk sholat, tanda Tidak sholat, dan berhalangan, serta mengekspor rekap rapor | PU-19   |
| US-W4 | Mengoreksi presensi siswa yang ponselnya bermasalah                                                    | PU-20   |
| US-W5 | Mengirim pengumuman ke siswa di kelasnya                                                               | PU-21   |

### 6.4 Pembina Kegiatan

| ID    | Kebutuhan                                                                             | Halaman |
| ----- | ------------------------------------------------------------------------------------- | ------- |
| US-P1 | Melihat anggota, sesi, dan presensi kelas kegiatan; mengoreksi dan mengunduh rekapnya | PA-01   |
| US-P2 | Mengirim pengumuman ke anggota kegiatan                                               | PA-02   |

### 6.5 Admin

| ID    | Kebutuhan                                                                             | Halaman          |
| ----- | ------------------------------------------------------------------------------------- | ---------------- |
| US-A1 | Mengelola data guru, pegawai, siswa, kelas, termasuk kenaikan kelas dan arsip         | PA-07, PA-08     |
| US-A2 | Mengimpor data dan jadwal dari Excel, dengan laporan baris yang gagal                 | PA-09            |
| US-A3 | Membuat akun, mereset kata sandi, mengatur batas perangkat                            | PA-10            |
| US-A4 | Mengatur jadwal, jam sekolah per hari, rentang waktu sholat, kalender, kelas kegiatan | PA-11 s.d. PA-14 |
| US-A5 | Menyetujui pengajuan guru dan pegawai                                                 | PA-15            |
| US-A6 | Melihat riwayat aktivitas penting                                                     | PA-16            |

### 6.6 Kepala Sekolah

| ID    | Kebutuhan                                                                 | Halaman |
| ----- | ------------------------------------------------------------------------- | ------- |
| US-K1 | Melihat ringkasan kehadiran hari ini dan siapa yang perlu ditindaklanjuti | PA-03   |
| US-K2 | Mengunduh rekap dan laporan berkop tanpa bantuan orang lain               | PA-04   |
| US-K3 | Membaca jurnal mengajar seluruh guru tanpa perlu menyetujui               | PA-05   |
| US-K4 | Memperluas atau memperkecil area absensi dengan tombol sederhana          | PA-06   |

## 7. Aturan Bisnis Utama

1. Hari sekolah Senin sampai Sabtu, dapat diubah admin.
2. Jam masuk 07.30 dan jam pulang 16.15 untuk semua peran, dapat diatur per hari. Tanpa toleransi keterlambatan.
3. Absen masuk dibuka sepanjang hari. Setelah 07.30 dicatat terlambat beserta menitnya.
4. Tidak absen masuk tetapi ada absen sholat atau pulang: Terlambat (tidak absen masuk), tanpa menit.
5. Tidak absen pulang: Hadir, tidak absen pulang.
6. Absen pulang sebelum jam pulang hanya bila cepat pulang disetujui (siswa oleh wali kelas, guru dan pegawai oleh admin).
7. Tidak ada presensi dan tidak ada izin hingga 16.15: Alpa otomatis.
8. Presensi dimulai dari peta; tombol absen hanya muncul di dalam area sekolah. Area digambar Super Admin; kepala sekolah dapat memperluas atau memperkecil per 5 meter, paling jauh 50 meter.
9. Presensi sholat hanya untuk siswa, dalam rentang waktu dari admin. Pilihan berhalangan hanya untuk siswi. Siswa laki-laki tanpa absen sholat mendapat tanda Tidak sholat, yang hanya terlihat oleh siswa itu, wali kelas, dan admin.
10. Satu akun satu perangkat; admin dapat menambah batas atau mereset perangkat.
11. Swafoto disimpan satu semester lalu dihapus; rekap tetap disimpan.

## 8. Arah Desain

Rincian lengkap ada di DESIGN.md versi 2.0. Ringkasan keputusan:

| Aspek           | Keputusan                                                                                                                                                                                   |
| --------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Warna primary   | Biru sekolah #1558D4 (dari pamflet)                                                                                                                                                         |
| Warna secondary | Biru tua #0A1D6C dan kuning #F6E00C (dari pamflet)                                                                                                                                          |
| Latar dan kartu | Latar #F4F7FD, seluruh isi dibungkus kartu putih bersudut 16 px                                                                                                                             |
| Gradasi         | Tidak dipakai; penekanan memakai bidang warna polos                                                                                                                                         |
| Huruf           | Plus Jakarta Sans                                                                                                                                                                           |
| Ikon            | Material Symbols Rounded, daftar terkunci di DESIGN.md bagian 4                                                                                                                             |
| Ilustrasi       | Vektor datar tanpa latar; tokoh mengikuti jenis kelamin (siswa laki-laki, siswi perempuan berjilbab sesuai pamflet)                                                                         |
| Navigasi        | Ponsel: navigasi bawah dengan tombol Absen di tengah; tablet: navigation rail; laptop: sidebar. Peta navigasi per peran di DESIGN.md bagian 9.2 memastikan setiap halaman punya jalan masuk |
| Responsif       | Mengikuti kelas lebar Material Design 3: compact di bawah 600 px, medium 600 sampai 839, expanded 840 sampai 1199, large 1200 ke atas; lebar terkecil 320 px                                |
| Jarak           | Grid 4 px; margin tepi 16 px (ponsel), 24 px (tablet), 32 px (laptop); jarak antarkartu 12 px dan 16 px                                                                                     |
| Target sentuh   | Minimal 48 px                                                                                                                                                                               |
| Dial            | ENERGY 2 / RHYTHM 1 / MOTION 1                                                                                                                                                              |

Gaya mengacu pada contoh aplikasi presensi yang diberikan pengembang (kartu putih bersih, ilustrasi tanpa latar, dialog konfirmasi dan hasil), bukan pada tata letaknya.

### 8.1 Alur presensi

1. Tombol Absen di tengah navigasi membuka halaman pembuka Presensi: ilustrasi tokoh sesuai jenis kelamin dan pilihan Masuk, Pulang, Sholat, Kegiatan.
2. Halaman peta menampilkan area sekolah, posisi pengguna, dan status lokasi.
3. Tombol Absen sekarang hanya muncul di dalam area. Di luar area, yang tampil adalah Cek lokasi lagi beserta jarak ke batas.
4. Absen sekarang membuka dialog konfirmasi, kamera swafoto, lalu dialog berhasil atau gagal.

## 9. Kebutuhan Non-Fungsional Utama

- Berjalan lancar di ponsel Android kelas bawah dan iPhone, Chrome dan Safari terbaru.
- Menampung sekitar 600 pengguna yang absen dalam 30 menit menjelang 07.30.
- HTTPS wajib; pengecekan area dilakukan di server; swafoto di penyimpanan privat.
- Kontras teks memenuhi WCAG AA; target sentuh minimal 44 px.
- Backup basis data harian ke penyimpanan di luar server.

Rincian lengkap ada di SRS.

## 10. Keterbatasan yang Disepakati

1. Aplikasi web tidak dapat mendeteksi aplikasi lokasi palsu secara pasti.
2. Sistem tidak memastikan otomatis bahwa wajah pada swafoto adalah pemilik akun; wali kelas memeriksa silang.
3. Presensi sholat membuktikan kehadiran di area sekolah pada waktunya, bukan pelaksanaan sholat.
4. Akurasi GPS dapat menurun di dalam gedung atau saat cuaca buruk.
5. Presensi memerlukan internet; gangguan ditangani dengan koreksi manual.
6. Notifikasi iPhone memerlukan pemasangan di layar utama.

## 11. Target Penggunaan

Sistem direncanakan dipakai sekolah mulai awal Januari 2027. Rincian jadwal pengerjaan dikelola terpisah dalam dokumen pembagian tugas tim dan disesuaikan dengan jadwal libur sekolah.

## 12. Pertanyaan Terbuka

| No. | Pertanyaan                                                                | Pemilik           |
| --- | ------------------------------------------------------------------------- | ----------------- |
| Q-1 | Logo sekolah resolusi tinggi dan kecocokan warna utama dengan logo        | Sekolah           |
| Q-2 | Contoh format laporan resmi berkop                                        | Sekolah           |
| Q-3 | Rentang waktu Dhuha, Dzuhur, Jumat, dan Ashar                             | Sekolah           |
| Q-4 | Daftar kelas kegiatan, pembina, dan anggota                               | Sekolah           |
| Q-5 | Domain .sch.id sekolah atau pengurusan baru                               | Sekolah dan Yusuf |
| Q-6 | Persetujuan gaya ilustrasi, termasuk tokoh siswi berjilbab sesuai pamflet | Sekolah           |
| Q-7 | Sumber aset ilustrasi final: dibuat sendiri atau lisensi paket ilustrasi  | Yusuf             |
