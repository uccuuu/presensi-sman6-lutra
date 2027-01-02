# SRS: Sistem Presensi Sekolah Berbasis Web (PWA)

| Atribut       | Isi                                                                                                                        |
| ------------- | -------------------------------------------------------------------------------------------------------------------------- |
| Produk        | Sistem Presensi Sekolah Berbasis Web                                                                                       |
| Klien         | SMA Negeri 6 Luwu Utara                                                                                                    |
| Versi dokumen | 2.0                                                                                                                        |
| Tanggal       | 14 Desember 2026                                                                                                           |
| Penyusun      | Muh. Yusuf Ma'ruf                                                                                                          |
| Acuan         | PRD.md, DESIGN.md, Spesifikasi Kebutuhan Sistem yang disetujui sekolah                                                     |
| Dasar fitur   | Isian Dokumen Analisis Kebutuhan 9 Desember 2026 dan keputusan lanjutan yang disetujui sekolah melalui komunikasi tertulis |

## 1. Pendahuluan

### 1.1 Tujuan

Dokumen ini merinci kebutuhan fungsional dan non-fungsional sistem sebagai acuan pengembangan, pengujian, dan serah terima. Setiap kebutuhan memiliki ID unik yang dirujuk oleh issue, pull request, dan pengujian.

### 1.2 Ruang lingkup

Aplikasi web PWA untuk presensi harian, presensi sholat, presensi kelas kegiatan, pengajuan dan persetujuan ketidakhadiran, jadwal, jurnal mengajar, pengumuman, notifikasi, pengelolaan data, dan laporan. Hal di luar ruang lingkup tercantum di PRD bagian 5.2.

### 1.3 Istilah

| Istilah         | Arti                                                                    |
| --------------- | ----------------------------------------------------------------------- |
| Area absensi    | Polygon batas sekolah tempat presensi diperbolehkan                     |
| Area dasar      | Polygon yang digambar Super Admin                                       |
| Perluasan       | Jarak tambahan 0 sampai 50 meter di luar area dasar, diatur per 5 meter |
| Akurasi         | Radius ketidakpastian lokasi dalam meter yang dilaporkan browser        |
| Swafoto         | Foto kamera depan saat presensi                                         |
| Sesi kegiatan   | Rentang waktu presensi untuk satu kelas kegiatan                        |
| Token perangkat | Penanda acak per perangkat, disimpan sebagai hash di server             |

### 1.4 Prioritas

W = wajib pada rilis 29 Desember 2026. P = penting, rilis berikutnya bila waktu tidak cukup.

## 2. Deskripsi Umum

### 2.1 Perspektif produk

Satu aplikasi Laravel dengan frontend React melalui Inertia, dipasang sebagai PWA. Tidak ada API publik terpisah.

### 2.2 Kelas pengguna

Super Admin, Admin, Kepala Sekolah, Guru, Wali Kelas, Pembina Kegiatan, Pegawai, Siswa. Satu akun dapat memiliki beberapa peran; hak akses merupakan gabungan dari peran-perannya.

### 2.3 Lingkungan operasi

| Komponen               | Ketentuan                                                                                                                                 |
| ---------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| Klien ponsel           | Chrome Android dan Safari iOS versi terbaru; iOS 16.4 ke atas untuk notifikasi                                                            |
| Klien desktop          | Chrome, Edge, Firefox versi terbaru                                                                                                       |
| Server                 | VPS Ubuntu 24.04 LTS, 2 core, RAM 4 GB, 60 GB, di Indonesia                                                                               |
| Perangkat lunak server | PHP 8.4, Laravel 13, MySQL 8.4 LTS, Redis 7, Nginx, Supervisor                                                                            |
| Frontend               | React 19, TypeScript, Inertia.js 3, Tailwind CSS 4, shadcn/ui, vite-plugin-pwa, Leaflet, font Plus Jakarta Sans, Material Symbols Rounded |
| Jaringan               | HTTPS lewat Cloudflare                                                                                                                    |

### 2.4 Batasan

1. Geolocation, kamera, dan service worker hanya berjalan di HTTPS.
2. Browser tidak menyediakan deteksi lokasi palsu.
3. Ikon hanya dari Material Symbols Rounded (weight 500, fill 0) sesuai daftar terkunci di DESIGN.md bagian 4.
4. Tanpa emoji di seluruh antarmuka dan notifikasi.
5. Ilustrasi berupa vektor flat dengan satu gaya, tanpa latar, hanya pada tempat yang disebut di DESIGN.md bagian 5.
6. Warna mengikuti pamflet resmi sekolah: biru sekolah #1558D4 sebagai warna utama, biru tua #0A1D6C dan kuning #F6E00C sebagai warna sekunder.

### 2.5 Asumsi dan ketergantungan

1. Sekolah menyerahkan data Excel guru, pegawai, siswa (termasuk jenis kelamin), dan jadwal.
2. Sekolah menyerahkan logo, contoh format laporan, kalender akademik, daftar kegiatan, dan rentang waktu sholat.
3. Domain `.sch.id` atau subdomain sekolah tersedia sebelum 23 Desember 2026.

## 3. Kebutuhan Fungsional

### 3.1 Autentikasi dan akun

| ID         | Kebutuhan                                                                                                                                                                                                                                                                                                                                                                    | Prioritas | Kode  |
| ---------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------- | ----- |
| FR-AUTH-01 | Sistem menerima login dengan username dan kata sandi.                                                                                                                                                                                                                                                                                                                        | W         | BE-04 |
| FR-AUTH-02 | Sistem mengunci percobaan login sementara setelah 5 kali gagal dalam 1 menit untuk kombinasi username dan IP, dan mengunci akun 1 jam setelah 10 kali salah sandi; perangkat yang sudah terdaftar di akun itu dihitung terpisah.                                                                                                                                             | W         | BE-04 |
| FR-AUTH-03 | Sandi awal siswa = kata kedua nama (maks. 6 huruf) + angka acak hingga 8 karakter; sandi awal non-admin lain = 4 huruf pertama nama + 2 angka acak; ganti sandi opsional (min. 8 karakter, huruf dan angka). Admin dapat melihat sandi awal (terenkripsi, tercatat) sampai pengguna menggantinya; sandi admin dan kepala sekolah acak 10 karakter, hanya ditampilkan sekali. | W         | BE-05 |
| FR-AUTH-04 | Dicabut (27 Desember 2026, keputusan pemilik proyek): 2FA tidak dipakai. Sebelumnya Super Admin dan Admin wajib 2FA berbasis aplikasi autentikator.                                                                                                                                                                                                                          | -         | BE-06 |
| FR-AUTH-05 | Sistem mencatat token perangkat saat login. Login dari perangkat baru ditolak bila batas perangkat akun sudah tercapai, dengan pesan untuk menghubungi admin.                                                                                                                                                                                                                | W         | BE-08 |
| FR-AUTH-06 | Batas perangkat awal 1. Admin dapat mengubah batas per akun dan mereset perangkat; setiap perubahan tercatat.                                                                                                                                                                                                                                                                | W         | BE-08 |
| FR-AUTH-07 | Pengguna dengan beberapa peran dapat berpindah tampilan peran tanpa login ulang.                                                                                                                                                                                                                                                                                             | W         | BE-07 |

### 3.2 Area absensi

| ID         | Kebutuhan                                                                                                                     | Prioritas | Kode         |
| ---------- | ----------------------------------------------------------------------------------------------------------------------------- | --------- | ------------ |
| FR-AREA-01 | Super Admin atau Kepala Sekolah menggambar area dasar berupa polygon pada peta satelit dan menyimpannya sebagai GeoJSON.      | W         | BE-11, PA-17 |
| FR-AREA-02 | Super Admin dapat memakai lingkaran (titik pusat dan radius) sebagai alternatif polygon.                                      | P         | BE-11        |
| FR-AREA-03 | Kepala Sekolah dapat memperluas atau memperkecil area per 5 meter, dengan batas 0 sampai 50 meter dari area dasar.            | W         | BE-11, PA-06 |
| FR-AREA-04 | Setiap penyimpanan area meminta konfirmasi kata sandi, tercatat di riwayat aktivitas, dan mengirim notifikasi ke Super Admin. | W         | BE-11        |
| FR-AREA-05 | Admin dan peran lain tidak dapat melihat atau mengubah pengaturan area.                                                       | W         | BE-07        |
| FR-AREA-06 | Halaman area menyediakan tombol Cek lokasi saya yang menampilkan apakah posisi saat ini di dalam atau di luar area.           | W         | PA-06        |

### 3.3 Presensi harian

| ID         | Kebutuhan                                                                                                                                                                                                              | Prioritas | Kode                |
| ---------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------- | ------------------- |
| FR-ATT-00  | Halaman presensi dibuka dengan peta yang menampilkan area sekolah dan posisi pengguna, beserta kartu status lokasi (mencari, di dalam area, di luar area dengan jarak ke batas).                                       | W         | FE-04, PU-04        |
| FR-ATT-00A | Tombol Absen sekarang hanya tampil saat posisi di dalam area dan akurasi memenuhi batas. Di luar area, yang tampil hanya tombol Cek lokasi lagi. Posisi diperbarui otomatis selama halaman terbuka.                    | W         | FE-04, FE-05, PU-04 |
| FR-ATT-00B | Setelah Absen sekarang ditekan, dialog konfirmasi tampil ("Absen masuk sekarang?" atau "Absen pulang sekarang?") dengan tombol Batal dan Ya, absen.                                                                    | W         | FE-05, PU-04        |
| FR-ATT-00C | Setelah konfirmasi, kamera depan terbuka untuk swafoto. Setelah terkirim, dialog berhasil menampilkan jam dan status; dialog gagal menampilkan alasan dari server dan tombol Coba lagi.                                | W         | FE-03, FE-05, PU-04 |
| FR-ATT-00D | Sebelum peta, halaman pembuka Absen Masuk, Absen Pulang, dan Pengajuan izin menampilkan ilustrasi, judul, keterangan singkat, dan satu tombol lanjut.                                                                  | W         | PU-04               |
| FR-ATT-01  | Pengguna mengirim presensi masuk atau pulang berisi koordinat, akurasi, swafoto atau isi kode QR presensi sekolah, dan token perangkat. Server tetap memeriksa ulang lokasi meskipun tombol sudah tampil di perangkat. | W         | BE-09, PU-04        |
| FR-ATT-02  | Server menolak presensi bila posisi di luar area (area dasar ditambah perluasan).                                                                                                                                      | W         | BE-10               |
| FR-ATT-03  | Server menolak presensi bila akurasi lebih buruk dari batas yang diatur Super Admin (awal 50 meter).                                                                                                                   | W         | BE-10               |
| FR-ATT-04  | Server menolak presensi tanpa swafoto atau dari perangkat yang tidak terdaftar.                                                                                                                                        | W         | BE-09               |
| FR-ATT-05  | Presensi masuk dibuka sepanjang hari sekolah.                                                                                                                                                                          | W         | BE-12               |
| FR-ATT-06  | Presensi pulang sebelum jam pulang ditolak kecuali pengajuan cepat pulang hari itu sudah disetujui.                                                                                                                    | W         | BE-13               |
| FR-ATT-07  | Sistem menentukan status harian sesuai Tabel 3.3.1.                                                                                                                                                                    | W         | BE-12               |
| FR-ATT-08  | Setiap presensi menyimpan waktu server, koordinat, jarak ke batas area, akurasi, dan swafoto. Waktu dari perangkat tidak dipakai.                                                                                      | W         | BE-09               |
| FR-ATT-09  | Presensi tidak dapat dilakukan pada hari libur di kalender akademik.                                                                                                                                                   | W         | BE-20               |

Tabel 3.3.1 Penentuan status harian:

| Kondisi                                               | Status                                     |
| ----------------------------------------------------- | ------------------------------------------ |
| Masuk pada atau sebelum jam masuk                     | Hadir                                      |
| Masuk setelah jam masuk                               | Terlambat, dengan menit                    |
| Tidak ada masuk, ada presensi sholat atau pulang      | Terlambat (tidak absen masuk), tanpa menit |
| Ada masuk, tidak ada pulang setelah hari berakhir     | Hadir, tidak absen pulang                  |
| Pulang sebelum jam pulang dengan persetujuan          | Cepat pulang                               |
| Izin atau sakit disetujui                             | Izin atau Sakit                            |
| Dinas luar disetujui (guru, pegawai)                  | Dinas luar                                 |
| Tidak ada presensi dan tidak ada izin pada jam pulang | Alpa (otomatis)                            |

### 3.4 Swafoto

| ID          | Kebutuhan                                                                                                                                                                                                                                                                                                                                                                                                           | Prioritas | Kode         |
| ----------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------- | ------------ |
| FR-PHOTO-01 | Klien mengambil swafoto dari kamera depan secara langsung; unggah dari galeri tidak tersedia.                                                                                                                                                                                                                                                                                                                       | W         | FE-03        |
| FR-PHOTO-05 | Sebagai ganti swafoto, pengguna boleh memindai kode QR presensi yang dicetak sekolah, untuk presensi harian, sholat, dan kegiatan. Kode QR hanya diterima bila posisi di dalam area dan kode masih berlaku; admin menyalakan, mengganti, atau mematikannya di Pengaturan. Setiap catatan menyimpan caranya (Foto atau QR) dan menampilkannya di riwayat, kontrol kelas, pemeriksaan swafoto, kegiatan, dan laporan. | W         | FE-03, PA-12 |
| FR-PHOTO-02 | Klien mengompres swafoto menjadi WebP dengan sisi terpanjang sekitar 480 px sebelum dikirim.                                                                                                                                                                                                                                                                                                                        | W         | FE-03        |
| FR-PHOTO-03 | Server mengonversi ulang ke WebP, menghapus metadata EXIF, dan menyimpan di disk privat.                                                                                                                                                                                                                                                                                                                            | W         | BE-14        |
| FR-PHOTO-04 | Swafoto hanya dapat dibuka lewat tautan bertanda tangan yang kedaluwarsa, oleh pemiliknya, wali kelas terkait, pembina terkait, admin, dan kepala sekolah.                                                                                                                                                                                                                                                          | W         | BE-14        |
| FR-PHOTO-05 | Swafoto dihapus otomatis pada akhir semester; data presensi dan rekap tetap disimpan.                                                                                                                                                                                                                                                                                                                               | W         | BE-29        |

### 3.5 Presensi sholat

| ID         | Kebutuhan                                                                                                                                                                                  | Prioritas | Kode         |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------- | ------------ |
| FR-PRAY-01 | Siswa dapat absen Dzuhur dan Ashar hanya dalam rentang waktu yang diatur admin, di dalam area, dengan swafoto.                                                                             | W         | BE-17, PU-05 |
| FR-PRAY-02 | Pada hari Jumat, siswa laki-laki absen Jumat sebagai ganti Dzuhur.                                                                                                                         | W         | BE-17        |
| FR-PRAY-03 | Siswi dapat memilih Berhalangan sebagai ganti absen sholat. Pilihan ini tidak tampil untuk siswa laki-laki.                                                                                | W         | BE-17        |
| FR-PRAY-04 | Siswa laki-laki yang tidak absen dalam rentang waktu mendapat tanda Tidak sholat setelah rentang berakhir, kecuali yang izin atau sakit. Presensi sholat hanya untuk siswa beragama Islam. | W         | BE-17        |
| FR-PRAY-05 | Tanda Tidak sholat dan data berhalangan hanya dapat dilihat oleh siswa yang bersangkutan, wali kelasnya, dan admin.                                                                        | W         | BE-18        |

### 3.6 Pengajuan dan persetujuan

| ID        | Kebutuhan                                                                                                                                                                                                                            | Prioritas | Kode                |
| --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------- | ------------------- |
| FR-REQ-01 | Siswa mengajukan izin atau sakit dengan foto surat bertanda tangan orang tua, dan cepat pulang.                                                                                                                                      | W         | BE-16, PU-09        |
| FR-REQ-02 | Guru dan pegawai mengajukan izin, sakit, dinas luar, dan cepat pulang dengan lampiran.                                                                                                                                               | W         | BE-16, PU-09        |
| FR-REQ-03 | Pengajuan siswa disetujui wali kelas; pengajuan guru, pegawai, dan siswa yang kelasnya belum punya wali kelas disetujui admin. Admin bisa memutuskan pengajuan siswa bila wali kelasnya berhalangan; keputusan pertama yang berlaku. | W         | BE-16               |
| FR-REQ-04 | Pengajuan berstatus Menunggu, Disetujui, atau Ditolak. Penolakan wajib menyertakan alasan.                                                                                                                                           | W         | BE-16               |
| FR-REQ-05 | Pengajuan yang disetujui mengubah status harian pada tanggal terkait.                                                                                                                                                                | W         | BE-12, BE-16        |
| FR-REQ-06 | Pengaju mengubah atau membatalkan pengajuannya selama masih Menunggu. Tanggal yang sudah ada di pengajuan Menunggu atau Disetujui tidak bisa diajukan lagi.                                                                          | W         | BE-16, PU-08        |
| FR-REQ-07 | Guru memilih guru pengganti (opsional) untuk tiap kelas yang ditinggal selama izin. Admin bisa mengisi atau menggantinya. Pengganti diberi tahu setelah pengajuan disetujui.                                                         | W         | BE-16, PU-09, PA-15 |

### 3.7 Koreksi presensi

| ID        | Kebutuhan                                                                                                              | Prioritas | Kode         |
| --------- | ---------------------------------------------------------------------------------------------------------------------- | --------- | ------------ |
| FR-COR-01 | Guru dapat mengoreksi status harian siswa di kelas yang diajarnya pada hari itu.                                       | W         | BE-15, PU-12 |
| FR-COR-02 | Wali kelas dapat mengoreksi presensi siswa di kelas perwaliannya.                                                      | W         | BE-15, PU-20 |
| FR-COR-03 | Pembina dapat mengoreksi presensi anggota pada sesi kegiatannya.                                                       | W         | BE-15, PA-01 |
| FR-COR-04 | Admin dapat mengoreksi presensi seluruh pengguna.                                                                      | W         | BE-15        |
| FR-COR-05 | Setiap koreksi wajib menyertakan alasan dan tercatat beserta pengubah dan waktunya. Koreksi menjadi data yang berlaku. | W         | BE-15        |

### 3.8 Kelas kegiatan

| ID        | Kebutuhan                                                                                                                          | Prioritas | Kode         |
| --------- | ---------------------------------------------------------------------------------------------------------------------------------- | --------- | ------------ |
| FR-ACT-01 | Admin membuat kelas kegiatan berjenis ekstrakurikuler atau kokurikuler, menetapkan pembina dan anggota.                            | W         | BE-19, PA-14 |
| FR-ACT-02 | Admin mengatur jadwal sesi dengan jam mulai dan jam selesai presensi, satu sesi atau berulang tiap minggu sampai tanggal tertentu. | W         | BE-19        |
| FR-ACT-03 | Sesi kokurikuler hanya dapat dibuat pada tanggal yang ditandai di kalender akademik.                                               | W         | BE-19, BE-20 |
| FR-ACT-04 | Anggota absen sesi di dalam area dengan swafoto, hanya dalam jam sesi.                                                             | W         | PU-06        |
| FR-ACT-05 | Pembina dari luar sekolah didaftarkan admin dan hanya mendapat akses ke kelas kegiatannya.                                         | W         | BE-07        |

### 3.9 Jadwal, jurnal, pengumuman

| ID        | Kebutuhan                                                                                                                                                                                                                                                                                                                                                                        | Prioritas | Kode                |
| --------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------- | ------------------- |
| FR-SCH-01 | Admin mengelola jadwal pelajaran secara manual atau lewat impor Excel. Setiap perubahan punya tanggal berlaku; jadwal lama disimpan agar rekap KBM periode sebelumnya tetap.                                                                                                                                                                                                     | W         | BE-21, PA-11        |
| FR-SCH-02 | Guru melihat jadwal mengajarnya; siswa melihat jadwal kelasnya.                                                                                                                                                                                                                                                                                                                  | W         | PU-10               |
| FR-JRN-01 | Guru mengisi jurnal per pertemuan: tanggal, kelas, jam ke-, materi, catatan.                                                                                                                                                                                                                                                                                                     | W         | BE-22, PU-11        |
| FR-JRN-02 | Kepala sekolah dan admin membaca seluruh jurnal dengan saringan guru, kelas, dan tanggal. Jurnal tidak memerlukan persetujuan.                                                                                                                                                                                                                                                   | W         | PA-05               |
| FR-JRN-04 | Guru pengganti membenarkan bahwa ia mengajar, lalu mengisi jurnal kelas yang digantikan. Guru yang izin tetap tercatat izin atau sakit; jam pengganti tercatat di jurnal dan belum dihitung sebagai jam mengajar penggantinya.                                                                                                                                                   | W         | BE-22, PU-11        |
| FR-JRN-05 | Jurnal diisi, diubah, dan dihapus paling lambat 3 hari sesudah tanggal mengajar.                                                                                                                                                                                                                                                                                                 | W         | BE-22, PU-11        |
| FR-ANN-01 | Admin, kepala sekolah, guru, dan siswa pengurus OSIS mengirim pengumuman ke semua pengguna, jenjang, atau kelas tanpa persetujuan. Nama dan sebutan pengirim tampil di setiap pengumuman. Pengirim menghapus kirimannya sendiri; admin menghapus kiriman siapa pun. Isi dan gambarnya bisa diubah oleh pengirimnya atau admin; penerima melihat isi baru tanpa notifikasi ulang. | W         | BE-23, PA-02        |
| FR-ANN-02 | Pengumuman ke anggota kegiatan dikirim admin, kepala sekolah, guru, dan pembina kegiatan itu. Pembina dari luar sekolah hanya ke kegiatannya.                                                                                                                                                                                                                                    | W         | BE-23, PU-21, PA-02 |

### 3.10 Data dan impor

| ID         | Kebutuhan                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        | Prioritas | Kode                |
| ---------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------- | ------------------- |
| FR-DATA-01 | Admin mengelola data guru, pegawai, siswa (termasuk jenis kelamin), kelas, dan wali kelas. Admin mengunduh username dan sandi awal siswa per kelas, jenjang, atau semua; setiap unduhan tercatat di Riwayat aktivitas.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           | W         | BE-02, PA-07, PA-08 |
| FR-DATA-02 | Admin mengimpor data dari file Excel sesuai template. Baris yang gagal ditampilkan beserta alasannya; baris yang valid tetap tersimpan. Semua templat dan unduhan Excel memakai gaya daftar sekolah (kolom NO di depan, judul kolom huruf kapital, KODE dan NAMA guru berurutan seperti berkas Waka). Format baku jadwal adalah berkas penyusun jadwal Waka Kurikulum (sheet DESIGN, SUSUN, JAM MASUK): berkas itu diunggah apa adanya dan mengisi kode guru, kelas dan wali kelas, mapel, jadwal, serta jam pelajaran; unduhan jadwal memakai format yang sama; satu kesalahan membatalkan seluruh impor jadwal. Kelas diimpor dengan isian formulir Tambah kelas (nama kelas, tingkat, wali kelas) dengan aturan yang sama. Tahun ajaran yang belum dipakai siswa, jurnal, pengumuman kelas, atau kenaikan kelas bisa dihapus. | W         | BE-24, PA-09        |
| FR-DATA-03 | Admin menjalankan kenaikan kelas dan mengarsipkan siswa lulus atau pindah tanpa menghapus riwayatnya.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            | W         | PA-08               |
| FR-DATA-04 | Admin mengatur hari aktif, jam masuk dan pulang per hari, dan rentang waktu sholat.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              | W         | BE-20, PA-12        |
| FR-DATA-05 | Admin mengelola kalender akademik: hari libur, cuti bersama, tanggal kokurikuler, dan jam khusus. Jam khusus mengganti jam masuk dan pulang untuk tanggal itu saja; pelajaran dan sholat sesudah jam pulangnya tidak ditagih.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    | W         | BE-20, PA-13        |

### 3.11 Laporan dan dasbor

| ID        | Kebutuhan                                                                                                                                                                                                                                                                                                                                                                                                      | Prioritas | Kode         |
| --------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------- | ------------ |
| FR-REP-01 | Rekap harian, bulanan, dan semester untuk guru, pegawai, siswa per kelas, sholat, dan kelas kegiatan. Rekap siswa dan sholat bisa diunduh untuk satu kelas, satu jenjang, atau semua kelas (satu lembar per kelas). Laporan tahun ajaran lalu tetap bisa dibuka, termasuk siswa yang sudah naik kelas, lulus, pindah, atau keluar.                                                                             | W         | BE-25        |
| FR-REP-02 | Rekap guru dan pegawai menampilkan jumlah menit terlambat dan jumlah cepat pulang per orang.                                                                                                                                                                                                                                                                                                                   | W         | BE-25        |
| FR-REP-03 | Laporan diunduh sebagai Excel berisi jumlah per orang (hari sekolah, rincian status, % kehadiran) dan baris jumlah. PDF berkop dihapus (27 Desember 2026, keputusan pemilik proyek).                                                                                                                                                                                                                           | W         | BE-26        |
| FR-REP-04 | Wali kelas mengunduh rekap rapor: jumlah sakit, izin, alpa per siswa per semester.                                                                                                                                                                                                                                                                                                                             | W         | BE-25, PU-19 |
| FR-REP-05 | Dasbor menampilkan ringkasan hari ini per kelompok status dan daftar yang perlu ditindaklanjuti.                                                                                                                                                                                                                                                                                                               | W         | BE-27, PA-03 |
| FR-REP-06 | Rekap kehadiran guru dalam KBM per jam pelajaran (T, S, I/D, A seperti sheet R-HD Waka). Hadir = ada jurnal mengajar untuk kelas, tanggal, dan jam itu; T = presensi masuk sesudah jam mulai atau pulang sebelum jam selesai; tanpa jurnal: sakit = S, izin/dinas luar = I/D, selain itu A. Unduhan mengisi sheet R-HD di file jadwal Waka terakhir yang diimpor (29 Desember 2026, keputusan kepala sekolah). | W         | BE-25        |

### 3.12 Notifikasi

| ID          | Kebutuhan                                                                                                                          | Prioritas | Kode         |
| ----------- | ---------------------------------------------------------------------------------------------------------------------------------- | --------- | ------------ |
| FR-NOTIF-01 | Pengguna dapat mengaktifkan web push dari tombol di aplikasi; di iPhone tombol hanya tampil bila aplikasi dibuka dari layar utama. | W         | BE-28, FE-09 |
| FR-NOTIF-02 | Sistem mengirim notifikasi untuk kejadian pada Tabel 3.12.1.                                                                       | W         | BE-28, BE-29 |
| FR-NOTIF-03 | Setiap notifikasi juga tersimpan di halaman Notifikasi di dalam aplikasi.                                                          | W         | PU-14        |
| FR-NOTIF-04 | Teks notifikasi tanpa emoji.                                                                                                       | W         | BE-28        |

Tabel 3.12.1 Kejadian notifikasi:

| Kejadian                                | Penerima                                  |
| --------------------------------------- | ----------------------------------------- |
| Pengingat absen masuk sebelum jam masuk | Guru, pegawai, siswa                      |
| Pengingat absen pulang pada jam pulang  | Guru, pegawai, siswa                      |
| Rentang waktu sholat dibuka             | Siswa                                     |
| Sesi kelas kegiatan dibuka              | Anggota                                   |
| Pengajuan baru                          | Wali kelas (siswa), admin (guru, pegawai) |
| Pengajuan disetujui atau ditolak        | Pengaju                                   |
| Siswa alpa atau Tidak sholat            | Wali kelas                                |
| Pengumuman baru                         | Sasaran pengumuman                        |
| Area absensi diubah                     | Super Admin                               |

### 3.13 Riwayat aktivitas

| ID        | Kebutuhan                                                                                           | Prioritas | Kode  |
| --------- | --------------------------------------------------------------------------------------------------- | --------- | ----- |
| FR-LOG-01 | Sistem mencatat perubahan area, koreksi presensi, perubahan akun, peran, perangkat, dan pengaturan. | W         | BE-15 |
| FR-LOG-02 | Admin dan Super Admin melihat riwayat dengan saringan pengguna, jenis, dan tanggal.                 | W         | PA-16 |

### 3.14 Tampilan dan ilustrasi

| ID       | Kebutuhan                                                                                                                                                     | Prioritas | Kode                              |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------- | --------------------------------- |
| FR-UI-01 | Sistem memilih ilustrasi tokoh berdasarkan jenis kelamin di data pengguna: tokoh laki-laki untuk siswa, tokoh perempuan untuk siswi.                          | W         | BE-02, FE-01                      |
| FR-UI-02 | Ilustrasi tampil di halaman pembuka absen dan pengajuan, layar berhasil dan gagal, panduan, dan kondisi kosong. Login memakai ilustrasi gedung sekolah.       | W         | FE-01, PU-01, PU-04, PU-09, PU-16 |
| FR-UI-03 | Ilustrasi berformat SVG atau WebP transparan tanpa latar, paling besar 80 KB per berkas, dimuat setelah konten utama, dengan alt kosong karena dekoratif.     | W         | FE-10                             |
| FR-UI-04 | Beranda menampilkan kartu jam berlatar biru tua (jam masuk dan pulang hari ini, status) dan kisi menu berikon sesuai peran, sebagaimana DESIGN.md bagian 9.2. | W         | PU-03                             |
| FR-UI-05 | Halaman login menempatkan judul, input, dan tombol masuk di dalam satu kartu putih bersudut 20 px.                                                            | W         | PU-01                             |

### 3.15 Navigasi dan responsif

| ID        | Kebutuhan                                                                                                                                                                                                      | Prioritas | Kode         |
| --------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------- | ------------ |
| FR-NAV-01 | Setiap halaman memiliki minimal satu jalan masuk dari navigasi, menu Beranda, hub, atau tombol di halaman lain sesuai peta navigasi DESIGN.md bagian 9.2.                                                      | W         | FE-02        |
| FR-NAV-02 | Setiap item navigasi membuka halaman yang ada; tidak ada item menuju halaman yang belum dibuat.                                                                                                                | W         | FE-02        |
| FR-NAV-03 | Di bawah 600 px, halaman pengguna memakai navigasi bawah 5 posisi dengan tombol Absen di tengah; 600 sampai 839 px memakai navigation rail; 840 px ke atas memakai sidebar yang juga memuat item menu Beranda. | W         | FE-02        |
| FR-NAV-04 | Halaman panel memakai laci menu di bawah 600 px (kecuali kepala sekolah yang memakai navigasi bawah), navigation rail di 600 sampai 839 px, dan sidebar di 840 px ke atas.                                     | W         | FP-01        |
| FR-NAV-05 | Setiap sub-halaman memiliki tombol Kembali di bilah atas; lonceng notifikasi ada di semua halaman utama.                                                                                                       | W         | FE-02, FP-01 |
| FR-NAV-06 | Akun dengan beberapa peran dapat berpindah peran dari Profil dan kaki sidebar.                                                                                                                                 | W         | FE-02, FP-01 |
| FR-NAV-07 | Tata letak tidak menimbulkan gulir menyamping pada lebar 320 sampai 1920 px, kecuali tabel rekap lebar yang diberi petunjuk gulir.                                                                             | W         | FE-12        |

## 4. Matriks Hak Akses

| Tindakan                                      | SA  | Admin | Kepsek | Guru         | Wali       | Pembina  | Pegawai | Siswa         |
| --------------------------------------------- | --- | ----- | ------ | ------------ | ---------- | -------- | ------- | ------------- |
| Gambar area dasar                             | Ya  | -     | -      | -            | -          | -        | -       | -             |
| Perluas atau perkecil area                    | Ya  | -     | Ya     | -            | -          | -        | -       | -             |
| Kelola data, akun, perangkat                  | Ya  | Ya    | -      | -            | -          | -        | -       | -             |
| Kelola jadwal, pengaturan, kalender, kegiatan | -   | Ya    | -      | -            | -          | -        | -       | -             |
| Presensi diri                                 | -   | -     | -      | Ya           | Ya         | -        | Ya      | Ya            |
| Presensi sholat                               | -   | -     | -      | -            | -          | -        | -       | Ya            |
| Ajukan izin                                   | -   | -     | -      | Ya           | Ya         | -        | Ya      | Ya            |
| Setujui pengajuan siswa                       | -   | -     | -      | -            | Ya         | -        | -       | -             |
| Setujui pengajuan guru dan pegawai            | -   | Ya    | -      | -            | -          | -        | -       | -             |
| Koreksi presensi                              | -   | Semua | -      | Kelas diajar | Kelas wali | Kegiatan | -       | -             |
| Lihat Tidak sholat dan berhalangan            | -   | Ya    | -      | -            | Kelas wali | -        | -       | Milik sendiri |
| Jurnal mengajar                               | -   | Baca  | Baca   | Tulis        | Tulis      | -        | -       | -             |
| Buat pengumuman                               | -   | Ya    | Ya     | Ya           | Ya         | Kegiatan | -       | Pengurus OSIS |
| Dasbor dan laporan                            | -   | Ya    | Ya     | Kelas diajar | Kelas wali | Kegiatan | -       | -             |
| Riwayat aktivitas                             | Ya  | Ya    | -      | -            | -          | -        | -       | -             |

## 5. Kebutuhan Antarmuka

### 5.1 Antarmuka pengguna

1. Seluruh tampilan mengikuti DESIGN.md versi 2.0: warna, tipografi, ikon terkunci, ilustrasi, jarak, bentuk, komponen, gerak, dan larangan.
2. Primary biru sekolah #1558D4; secondary biru tua #0A1D6C dan kuning #F6E00C, diambil dari pamflet sekolah. Tanpa gradasi.
3. Seluruh isi layar dibungkus kartu putih; input di dalam kartu; ilustrasi vektor datar tanpa latar yang mengikuti jenis kelamin pengguna.
4. Responsif dari 320 px sampai layar laptop dan monitor dengan kelas lebar compact, medium, expanded, dan large (DESIGN.md bagian 6).
5. Navigasi dan jalan masuk setiap halaman mengikuti DESIGN.md bagian 9 (FR-NAV-01 sampai FR-NAV-07).
6. Konfirmasi, hasil berhasil, dan hasil gagal ditampilkan sebagai dialog dengan ikon status di tengah.
7. Setiap layar data memiliki kondisi kosong, memuat, dan galat dengan langkah yang dapat dilakukan pengguna.
8. Bahasa antarmuka Indonesia yang lugas. Tombol berupa kata kerja dan objek, misalnya Absen sekarang, Setujui izin, Unduh rekap.

### 5.2 Antarmuka perangkat keras

- GPS ponsel melalui Geolocation API dengan `enableHighAccuracy`.
- Kamera depan melalui `getUserMedia` dengan `facingMode: user`.

### 5.3 Antarmuka perangkat lunak

- Web Push dengan VAPID.
- Peta: Leaflet dengan citra satelit Esri World Imagery beserta atribusinya.
- Penyimpanan backup: Cloudflare R2.

## 6. Kebutuhan Non-Fungsional

| ID           | Kategori       | Kebutuhan                                                                                                                                                               |
| ------------ | -------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| NFR-PERF-01  | Kinerja        | Sistem melayani 600 presensi dalam 30 menit dengan waktu respons presensi di bawah 2 detik pada persentil 95, diuji dengan k6 sebelum produksi.                         |
| NFR-PERF-02  | Kinerja        | Skor performa Lighthouse ponsel minimal 90 untuk halaman PU-03 dan PU-04, diukur sebelum serah terima.                                                                  |
| NFR-PERF-03  | Kinerja        | Font dan aset dimuat dari server sendiri; halaman dikirim per bagian (code splitting).                                                                                  |
| NFR-PERF-04  | Kinerja        | Setiap ilustrasi WebP maksimal 60 KB dengan lebar dan tinggi tertulis di markup; ilustrasi di luar layar pertama dimuat lambat.                                         |
| NFR-USA-04   | Kegunaan       | Setiap ilustrasi memiliki teks alternatif kosong (dekoratif) karena pesannya sudah tertulis di teks sekitarnya.                                                         |
| NFR-SEC-01   | Keamanan       | Seluruh lalu lintas HTTPS; header CSP aktif.                                                                                                                            |
| NFR-SEC-02   | Keamanan       | Kata sandi di-hash dengan bcrypt atau argon2id bawaan Laravel.                                                                                                          |
| NFR-SEC-03   | Keamanan       | Pengecekan area, waktu, dan perangkat dilakukan di server.                                                                                                              |
| NFR-SEC-04   | Keamanan       | Rahasia tidak tersimpan di repositori; disimpan di GitHub Secrets.                                                                                                      |
| NFR-PRIV-01  | Privasi        | Swafoto, data berhalangan, dan tanda Tidak sholat hanya untuk pihak dalam matriks hak akses.                                                                            |
| NFR-REL-01   | Keandalan      | Backup basis data harian ke Cloudflare R2 dengan rotasi 14 hari; pemulihan diuji sekali sebelum serah terima.                                                           |
| NFR-REL-02   | Keandalan      | Pemantauan uptime memberi notifikasi ke pengembang bila server tidak merespons.                                                                                         |
| NFR-USA-01   | Kegunaan       | Kontras teks memenuhi WCAG AA; target sentuh minimal 48 px dan tidak pernah di bawah 44 px; tombol utama setinggi 52 px.                                                |
| NFR-USA-02   | Kegunaan       | Seluruh kontrol dapat dioperasikan dengan keyboard dan memiliki indikator fokus yang terlihat.                                                                          |
| NFR-USA-03   | Kegunaan       | Gerakan berhenti saat pengguna mengaktifkan prefers-reduced-motion.                                                                                                     |
| NFR-COMP-01  | Kompatibilitas | Berjalan di Chrome Android dan Safari iOS terbaru serta browser desktop utama.                                                                                          |
| NFR-RESP-01  | Responsif      | Diuji pada lebar 320, 360, 390, 600, 768, 1024, 1280, dan 1440 px tanpa elemen terpotong, bertumpuk, atau gulir menyamping.                                             |
| NFR-RESP-02  | Responsif      | Margin tepi kiri dan kanan sama: 16 px di bawah 600 px, 24 px di 600 sampai 839 px, 32 px di 840 px ke atas; konten halaman pengguna dibatasi 720 px dan panel 1280 px. |
| NFR-MAINT-01 | Pemeliharaan   | CI menjalankan Pest, Larastan, Pint, ESLint, composer audit, dan npm audit pada setiap pull request.                                                                    |

## 7. Kebutuhan Data

### 7.1 Entitas utama

| Entitas                                                               | Atribut kunci                                                                                                |
| --------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| users                                                                 | id, username, password, device_limit, is_active                                                              |
| devices                                                               | id, user_id, token_hash, last_used_at                                                                        |
| teachers, staff, students                                             | id, user_id, nama, NIP atau NISN, kode guru (guru), jenis kelamin (siswa), kelas_id (siswa)                  |
| classes                                                               | id, nama, jenjang, wali_kelas_id, tahun_ajaran                                                               |
| subjects, schedules                                                   | kelas, guru, mata pelajaran, hari, jam ke-, jam mulai dan selesai (opsional)                                 |
| school_days                                                           | hari, aktif, jam_masuk, jam_pulang                                                                           |
| prayer_windows                                                        | jenis (dzuhur, jumat, ashar), jam_mulai, jam_selesai                                                         |
| calendar_events                                                       | tanggal, jenis (libur, cuti bersama, kokurikuler, jam khusus), keterangan, jam masuk dan pulang (jam khusus) |
| attendance_areas                                                      | base_geojson, expansion_m, accuracy_limit_m, updated_by                                                      |
| attendances                                                           | user_id, tanggal, jenis (masuk, pulang), waktu_server, lat, lng, akurasi, jarak_batas, foto_path             |
| daily_statuses                                                        | user_id, tanggal, status, menit_terlambat, sumber (otomatis, koreksi)                                        |
| prayer_attendances                                                    | student_id, tanggal, jenis, status (hadir, berhalangan, tidak_sholat), foto_path                             |
| activities, activity_members, activity_sessions, activity_attendances | kelas kegiatan, pembina, anggota, sesi, presensi                                                             |
| leave_requests                                                        | user_id, jenis, tanggal, lampiran_path, status, approver_id, alasan_tolak                                    |
| substitutions                                                         | leave_request_id, tanggal, school_class_id, teacher_id (guru pengganti)                                      |
| journals                                                              | guru_id, kelas_id, tanggal, jam_ke, materi, catatan, replaces_teacher_id (guru yang digantikan)              |
| announcements                                                         | pembuat_id, sasaran (semua, jenjang, kelas, kegiatan), isi                                                   |
| push_subscriptions, notifications                                     | langganan web push dan riwayat notifikasi                                                                    |
| activity_log                                                          | dari spatie/laravel-activitylog                                                                              |

### 7.2 Retensi

| Data                          | Masa simpan               |
| ----------------------------- | ------------------------- |
| Swafoto dan lampiran presensi | Satu semester             |
| Data presensi dan rekap       | Selama sistem dipakai     |
| Riwayat aktivitas             | Minimal satu tahun ajaran |
| Backup basis data             | 14 hari bergulir          |

## 8. Kriteria Penerimaan

| ID    | Skenario                                                        | Hasil yang diharapkan                                                                          |
| ----- | --------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| AC-01 | Siswa absen masuk pukul 07.29 di dalam area                     | Status Hadir                                                                                   |
| AC-02 | Guru absen masuk pukul 07.45                                    | Status Terlambat 15 menit                                                                      |
| AC-03 | Siswa tidak absen masuk, absen Dzuhur                           | Terlambat (tidak absen masuk), tanpa menit                                                     |
| AC-04 | Pegawai absen pulang pukul 15.00 tanpa persetujuan              | Ditolak dengan pesan untuk mengajukan cepat pulang                                             |
| AC-05 | Siswa tanpa presensi dan izin sampai 16.15                      | Alpa otomatis                                                                                  |
| AC-06 | Presensi dari 140 meter di luar batas                           | Ditolak dengan jarak ke batas dan langkah berikutnya                                           |
| AC-07 | Presensi dengan akurasi 80 meter                                | Ditolak dengan pesan mencoba lagi                                                              |
| AC-08 | Login dari perangkat kedua dengan batas 1                       | Ditolak dengan pesan menghubungi admin                                                         |
| AC-09 | Siswi memilih Berhalangan saat Dzuhur                           | Tercatat Berhalangan, tidak muncul tanda Tidak sholat                                          |
| AC-10 | Siswa laki-laki tidak absen Ashar sampai rentang selesai        | Tanda Tidak sholat, terlihat hanya oleh siswa, wali kelas, admin                               |
| AC-11 | Kepala sekolah memperluas area 60 meter                         | Ditolak, maksimal 50 meter                                                                     |
| AC-12 | Admin membuka halaman area                                      | Tidak memiliki akses                                                                           |
| AC-13 | Wali kelas mengoreksi alpa menjadi sakit dengan alasan          | Status berubah, koreksi tercatat                                                               |
| AC-14 | Sesi kokurikuler dibuat pada tanggal di luar kalender           | Ditolak                                                                                        |
| AC-15 | Impor Excel dengan 3 baris tidak valid                          | Baris valid tersimpan, 3 baris gagal ditampilkan dengan alasan                                 |
| AC-16 | Kepala sekolah mengunduh rekap bulanan guru                     | Excel berisi menit terlambat, cepat pulang, dan % kehadiran per guru                           |
| AC-17 | Pengguna membuka Presensi di luar area                          | Peta dan jarak ke batas tampil, tombol Absen sekarang tidak tampil                             |
| AC-18 | Pengguna berjalan masuk ke area dengan halaman tetap terbuka    | Kartu status berubah menjadi Di dalam area dan tombol Absen sekarang muncul tanpa memuat ulang |
| AC-19 | Siswi membuka halaman pembuka Absen Masuk                       | Ilustrasi tokoh perempuan tampil                                                               |
| AC-20 | Pengguna menekan Absen sekarang lalu Batal di dialog konfirmasi | Tidak ada absen terkirim, kembali ke peta                                                      |
| AC-21 | Siswa membuka aplikasi di ponsel 320 px                         | Navigasi bawah tampil utuh, tidak ada gulir menyamping                                         |
| AC-22 | Guru membuka aplikasi di laptop 1440 px                         | Sidebar tampil berisi semua item navigasi dan menu Beranda; konten terpusat maksimal 720 px    |
| AC-23 | Penguji membuka setiap halaman dari navigasi saja               | Seluruh halaman di Lampiran 9 untuk peran tersebut dapat dicapai tanpa mengetik alamat         |
| AC-24 | Penguji menekan setiap item navigasi                            | Setiap item membuka halaman yang ada                                                           |

## 9. Lampiran: Daftar Halaman

| Kode  | Halaman                                 | Peran                                               |
| ----- | --------------------------------------- | --------------------------------------------------- |
| PU-01 | Login                                   | Semua                                               |
| PU-02 | Ganti kata sandi pertama                | Semua                                               |
| PU-03 | Beranda Hari Ini                        | Guru, Wali Kelas, Pegawai, Siswa                    |
| PU-04 | Presensi masuk dan pulang               | Guru, Wali Kelas, Pegawai, Siswa                    |
| PU-05 | Presensi sholat                         | Siswa                                               |
| PU-06 | Presensi kelas kegiatan                 | Siswa                                               |
| PU-07 | Riwayat presensi                        | Guru, Wali Kelas, Pegawai, Siswa                    |
| PU-08 | Daftar pengajuan                        | Guru, Wali Kelas, Pegawai, Siswa                    |
| PU-09 | Buat pengajuan                          | Guru, Wali Kelas, Pegawai, Siswa                    |
| PU-10 | Jadwal                                  | Guru, Siswa                                         |
| PU-11 | Jurnal mengajar                         | Guru                                                |
| PU-12 | Kontrol kehadiran siswa                 | Guru                                                |
| PU-13 | Pengumuman                              | Semua                                               |
| PU-14 | Notifikasi                              | Semua                                               |
| PU-15 | Profil dan kata sandi                   | Semua                                               |
| PU-16 | Panduan pemasangan dan penggunaan       | Semua                                               |
| PU-17 | Persetujuan pengajuan siswa             | Wali Kelas                                          |
| PU-18 | Pemeriksaan swafoto siswa               | Wali Kelas                                          |
| PU-19 | Rekap kelas dan ekspor rapor            | Wali Kelas                                          |
| PU-20 | Koreksi presensi kelas perwalian        | Wali Kelas                                          |
| PU-21 | Pengumuman kelas                        | Wali Kelas                                          |
| PA-01 | Kelas kegiatan saya                     | Pembina                                             |
| PA-02 | Buat pengumuman                         | Admin, Kepala Sekolah, Pembina, Guru, Pengurus OSIS |
| PA-03 | Dasbor pemantauan                       | Kepala Sekolah, Admin                               |
| PA-04 | Rekap dan laporan                       | Kepala Sekolah, Admin                               |
| PA-05 | Jurnal mengajar seluruh guru            | Kepala Sekolah, Admin                               |
| PA-06 | Area absensi (tampilan sederhana)       | Kepala Sekolah                                      |
| PA-07 | Data guru dan pegawai                   | Admin                                               |
| PA-08 | Data siswa dan kelas                    | Admin                                               |
| PA-09 | Impor Excel                             | Admin                                               |
| PA-10 | Akun, peran, dan perangkat              | Admin                                               |
| PA-11 | Kelola jadwal pelajaran                 | Admin                                               |
| PA-12 | Pengaturan jam sekolah dan waktu sholat | Admin                                               |
| PA-13 | Kalender akademik                       | Admin                                               |
| PA-14 | Kelola kelas kegiatan dan sesi          | Admin                                               |
| PA-15 | Persetujuan pengajuan guru dan pegawai  | Admin                                               |
| PA-16 | Riwayat aktivitas                       | Admin, Super Admin                                  |
| PA-17 | Penggambaran area absensi               | Super Admin                                         |
| PA-18 | Akun admin dan kepala sekolah           | Super Admin                                         |
