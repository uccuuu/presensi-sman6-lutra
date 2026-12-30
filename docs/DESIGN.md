# DESIGN.md: SIMANEM (Sistem Informasi Smanem), SMA Negeri 6 Luwu Utara

Versi 2.0, 14 Desember 2026. Dokumen ini adalah satu-satunya acuan visual untuk prototipe (Google Stitch) dan implementasi (React 19, Tailwind CSS 4, shadcn/ui). Bila ada yang bertentangan, dokumen ini yang berlaku.

## 1. Identitas

- Produk: aplikasi presensi sekolah berbasis web yang dipasang sebagai PWA.
- Pengguna: siswa, guru, wali kelas, pegawai (ponsel); pembina, admin, kepala sekolah, super admin (laptop, tablet, dan ponsel).
- Pembacaan desain: aplikasi harian yang rapi, ramah, dan resmi, memakai warna pamflet sekolah. Gaya mengacu pada contoh aplikasi presensi yang diberikan pengembang (latar terang, kartu putih bersih, ilustrasi tanpa latar, dialog konfirmasi dan hasil), bukan pada tata letaknya.
- Dial: ENERGY 2 / RHYTHM 1 / MOTION 1. Ramah untuk siswa, setiap layar konsisten karena dipakai setiap hari, dan gerakan hanya sebagai umpan balik karena ponsel siswa beragam.
- Ciri khas: jam absen besar bertebal 800, ilustrasi tokoh siswa sesuai jenis kelamin, dan tombol Absen di tengah navigasi bawah.

## 2. Warna

### 2.1 Warna merek (dari pamflet sekolah)

| Peran             | Token                        | Nilai   | Pemakaian                                                                                                                                |
| ----------------- | ---------------------------- | ------- | ---------------------------------------------------------------------------------------------------------------------------------------- |
| Primary           | `primary`                    | #1558D4 | Tombol utama, tautan, ikon aktif, garis area di peta, tombol Absen tengah                                                                |
| Primary hover     | `primary-hover`              | #1248B0 | Hover dan tekan tombol utama                                                                                                             |
| Primary container | `primary-container`          | #E8F0FC | Latar kotak ikon, chip berketerangan, sorotan baris terpilih                                                                             |
| Secondary biru    | `secondary-blue`             | #0A1D6C | Judul, teks utama, latar kartu jam di Beranda, latar item sidebar aktif                                                                  |
| Secondary kuning  | `secondary-yellow`           | #F6E00C | Penanda aktif (titik di navigasi, garis tab aktif), latar ikon pengumuman, tombol di atas kartu biru tua. Teks di atasnya selalu #0A1D6C |
| Kuning muda       | `secondary-yellow-container` | #FFF8C7 | Latar kartu pengumuman                                                                                                                   |

### 2.2 Netral

| Token          | Nilai                                 | Pemakaian                                     |
| -------------- | ------------------------------------- | --------------------------------------------- |
| `background`   | #EBF0F8                               | Latar halaman (dari #F4F7FD, 21 Des 2026)     |
| `surface`      | #FFFFFF                               | Kartu, input, navigasi, dialog                |
| `border`       | #DAE3F2                               | Garis kartu dan pemisah (dekoratif)           |
| `border-input` | #7489B3                               | Batas input dan kontrol (kontras 3,52:1)      |
| `text`         | #0A1D6C                               | Teks utama                                    |
| `text-muted`   | #4A5F82                               | Teks pendukung (kontras 6,02:1 di atas latar) |
| `scrim`        | #0A1D6C dengan transparansi 45 persen | Latar gelap di belakang dialog                |

### 2.3 Status kehadiran

| Kelompok        | Status       | Latar   | Teks    | Ikon              |
| --------------- | ------------ | ------- | ------- | ----------------- |
| Aman            | Hadir        | #DCFCE7 | #166534 | check_circle      |
| Perlu perhatian | Terlambat    | #FEF3C7 | #92400E | schedule          |
| Perlu perhatian | Cepat pulang | #FEF3C7 | #92400E | logout            |
| Pelanggaran     | Alpa         | #FEE2E2 | #991B1B | cancel            |
| Pelanggaran     | Tidak sholat | #FEE2E2 | #991B1B | error             |
| Ada keterangan  | Izin         | #E8F0FC | #0A1D6C | assignment        |
| Ada keterangan  | Sakit        | #E8F0FC | #0A1D6C | medical_services  |
| Ada keterangan  | Dinas luar   | #E8F0FC | #0A1D6C | work              |
| Ada keterangan  | Berhalangan  | #E8F0FC | #0A1D6C | do_not_disturb_on |

Status selalu tampil sebagai ikon dan teks, tidak pernah warna saja.

### 2.4 Bidang warna

Tidak ada gradasi. Penekanan dibuat dengan bidang warna polos: kartu jam di Beranda berlatar #0A1D6C dengan teks putih (14,94:1) dan tombol kuning, header panel kepala sekolah berlatar #1558D4. Selebihnya kartu putih di atas latar #EBF0F8.

### 2.5 Kontras yang sudah dihitung

| Pasangan                              | Rasio |
| ------------------------------------- | ----- |
| Putih di atas #1558D4                 | 6,22  |
| Putih di atas #0A1D6C                 | 14,94 |
| #0A1D6C di atas #F6E00C               | 11,09 |
| #0A1D6C di atas #EBF0F8               | 13,06 |
| #4A5F82 di atas #EBF0F8               | 5,65  |
| #1558D4 di atas #FFFFFF               | 6,22  |
| #1558D4 di atas #E8F0FC               | 5,42  |
| #0A1D6C di atas #FFF8C7               | 13,88 |
| #7489B3 di atas #FFFFFF (garis input) | 3,52  |

Kuning #F6E00C tidak pernah dipakai sebagai warna teks di atas putih.

## 3. Tipografi

Satu keluarga: Plus Jakarta Sans (400, 500, 600, 700, 800), dimuat dari server sendiri, subset latin, `font-display: swap`. Angka memakai `font-variant-numeric: tabular-nums`.

| Gaya        | Ukuran / tinggi baris    | Tebal | Pemakaian                                 |
| ----------- | ------------------------ | ----- | ----------------------------------------- |
| Angka besar | 36 / 40 (ponsel 32 / 36) | 800   | Jam absen, angka ringkasan dasbor         |
| Judul 1     | 24 / 32                  | 700   | Judul halaman                             |
| Judul 2     | 20 / 28                  | 700   | Judul kartu utama, judul dialog           |
| Judul 3     | 16 / 24                  | 700   | Judul kartu, judul bagian                 |
| Isi         | 16 / 24                  | 400   | Teks utama, isi input                     |
| Isi kecil   | 14 / 20                  | 500   | Keterangan, tabel, label input            |
| Keterangan  | 12 / 16                  | 600   | Label chip, tanggal kecil, label navigasi |

Ukuran terkecil 12 px. Tanpa huruf kapital semua, tanpa jarak huruf lebar.

## 4. Ikon

Satu set: Material Symbols Rounded, weight 500, fill 0, grade 0. Ukuran 24 px (20 px di dalam chip dan tombol kecil). Ikon menu berdiri di dalam kotak 40 px bersudut 12 px berlatar #E8F0FC dengan ikon #1558D4. Tidak ada emoji dan tidak ada ikon di luar daftar ini.

| Makna                  | Ikon            | Makna                 | Ikon               |
| ---------------------- | --------------- | --------------------- | ------------------ |
| Beranda                | home            | Absen (tombol tengah) | photo_camera       |
| Presensi atau swafoto  | photo_camera    | Peta posisi           | map                |
| Di dalam area          | location_on     | Di luar area          | location_off       |
| Posisi saya            | my_location     | Riwayat               | history            |
| Pengajuan              | description     | Jadwal                | calendar_month     |
| Jurnal mengajar        | menu_book       | Pengumuman            | campaign           |
| Notifikasi             | notifications   | Profil                | person             |
| Sholat                 | mosque          | Kelas kegiatan        | groups             |
| Kelas atau siswa       | school          | Data guru dan pegawai | badge              |
| Persetujuan            | fact_check      | Setujui               | check              |
| Tolak                  | close           | Koreksi               | edit               |
| Unduh                  | download        | Impor                 | upload_file        |
| Rekap atau laporan     | bar_chart       | Dasbor                | dashboard          |
| Pengaturan             | settings        | Kalender akademik     | event              |
| Akun                   | manage_accounts | Perangkat             | smartphone         |
| Riwayat aktivitas      | manage_history  | Cari                  | search             |
| Kode QR presensi       | qr_code_2       | Pindai kode QR        | qr_code_scanner    |
| Saring                 | filter_list     | Kembali               | arrow_back         |
| Muat ulang             | refresh         | Lihat kata sandi      | visibility         |
| Sembunyikan kata sandi | visibility_off  | Panduan               | help               |
| Menu (laci)            | menu            | Keluar akun           | power_settings_new |
| Pindah peran           | swap_horiz      | Tambah                | add                |
| Hapus                  | delete          | Berikutnya di daftar  | chevron_right      |

## 5. Ilustrasi

- Gaya: ilustrasi vektor datar (flat) seperti contoh referensi, warna terbatas pada #1558D4, #0A1D6C, #F6E00C, #E8F0FC, warna kulit, dan abu-abu seragam. Satu gaya untuk seluruh aplikasi.
- Tanpa latar: berkas SVG atau WebP transparan. Tidak ada lingkaran, gumpalan, atau bentuk latar di belakang tokoh.
- Tokoh mengikuti jenis kelamin di data: siswa tampil sebagai remaja laki-laki berseragam SMA putih abu-abu; siswi tampil sebagai remaja perempuan berseragam SMA putih abu-abu berjilbab putih, sesuai pamflet sekolah. Varian siswi tanpa jilbab disiapkan bila sekolah meminta.
- Guru dan pegawai memakai tokoh dewasa sesuai jenis kelamin bila data tersedia; bila tidak, memakai ilustrasi benda (gedung sekolah, papan klip, kalender).
- Tempat: login (gedung sekolah dengan sepasang tokoh siswa dan siswi), halaman pembuka Presensi, halaman pembuka Pengajuan, dialog berhasil dan gagal, Panduan, kondisi kosong.
- Ukuran: tinggi 120 sampai 200 px di ponsel, paling besar 280 px di layar lebar. Alt kosong karena dekoratif. Paling besar 60 KB per berkas.
- Bila sekolah lebih memilih ilustrasi 3D, cukup ganti baris "Gaya" di atas; aturan tanpa latar dan jenis kelamin tetap berlaku.

## 6. Tata letak dan jarak

### 6.1 Dasar

- Grid dasar 4 px. Skala jarak: 4, 8, 12, 16, 20, 24, 32, 40, 48, 64.
- Ukuran layar mengikuti kelas lebar jendela Material Design 3 (dalam px CSS):

| Kelas    | Lebar           | Contoh                        | Navigasi pengguna (PU)       | Navigasi panel (PA)    |
| -------- | --------------- | ----------------------------- | ---------------------------- | ---------------------- |
| Compact  | 0 sampai 599    | Ponsel tegak, 320 sampai 599  | Navigasi bawah               | Bilah atas + laci menu |
| Medium   | 600 sampai 839  | Tablet tegak, ponsel lipat    | Navigation rail kiri (80 px) | Navigation rail kiri   |
| Expanded | 840 sampai 1199 | Tablet mendatar, laptop kecil | Sidebar kiri (256 px)        | Sidebar kiri (256 px)  |
| Large    | 1200 ke atas    | Laptop, monitor               | Sidebar kiri (256 px)        | Sidebar kiri (280 px)  |

- Lebar terkecil yang wajib didukung: 320 px, tanpa gulir menyamping.

### 6.2 Margin tepi layar (kiri dan kanan sama)

| Kelas    | Margin | Lebar konten maksimum                            |
| -------- | ------ | ------------------------------------------------ |
| Compact  | 16 px  | Penuh                                            |
| Medium   | 24 px  | Halaman pengguna 640 px di tengah                |
| Expanded | 32 px  | Halaman pengguna 720 px; panel penuh             |
| Large    | 32 px  | Halaman pengguna 720 px; panel 1280 px di tengah |

### 6.3 Kolom

| Kelas              | Kolom | Jarak antarkolom |
| ------------------ | ----- | ---------------- |
| Compact            | 4     | 16 px            |
| Medium             | 8     | 24 px            |
| Expanded dan Large | 12    | 24 px            |

### 6.4 Jarak antarkomponen

| Hubungan                        | Compact | Medium ke atas         |
| ------------------------------- | ------- | ---------------------- |
| Padding dalam kartu             | 16 px   | 20 px (24 px di panel) |
| Antar kartu dalam satu kelompok | 12 px   | 16 px                  |
| Antar bagian halaman            | 24 px   | 32 px                  |
| Antar field form                | 16 px   | 16 px                  |
| Label ke input                  | 8 px    | 8 px                   |
| Ikon ke teks                    | 8 px    | 8 px                   |
| Isi kartu bertumpuk             | 12 px   | 12 px                  |
| Judul halaman ke konten         | 4 px*   | 8 px*                  |
| Baris daftar (tinggi minimum)   | 56 px   | 56 px                  |
| Baris tabel panel (tinggi)      | 52 px   | 52 px                  |

\* Diukur dari tepi bawah header. Header menyatu dengan latar halaman saat diam (putih bergaris setelah digulir) dan `theme-color` = #EBF0F8, sehingga jarak teks judul ke kartu pertama sekitar 22 px (compact) dan 28 px (medium ke atas). Diubah atas permintaan pemilik (21 Des 2026).

### 6.5 Bilah dan area aman

- Bilah atas: tinggi 56 px (compact) dan 64 px (medium ke atas). Saat diam berlatar sama dengan halaman tanpa garis; setelah digulir putih dengan garis bawah. `theme-color` #EBF0F8 agar bilah status menyatu.
- Navigasi bawah: tinggi 64 px ditambah `env(safe-area-inset-bottom)`. Konten di atasnya diberi ruang bawah 96 px agar tidak tertutup.
- Tombol Absen tengah: lingkaran 56 px, naik 16 px dari bilah, bingkai putih 4 px.
- Seluruh tepi menghormati `env(safe-area-inset-*)` untuk ponsel berponi.

### 6.6 Target sentuh

- Minimal 48 x 48 px untuk semua kontrol (pedoman Material); tidak pernah di bawah 44 px. Jarak antar target minimal 8 px.
- Tombol utama: tinggi 52 px, lebar penuh di compact.

## 7. Bentuk dan kedalaman

| Elemen                              | Sudut     |
| ----------------------------------- | --------- |
| Chip status, tab kecil              | 8 px      |
| Input, tombol, kotak ikon           | 12 px     |
| Kartu                               | 16 px     |
| Dialog, lembar bawah, kartu login   | 20 px     |
| Tombol Absen tengah, avatar inisial | Lingkaran |

Tidak ada elemen lain berbentuk kapsul.

Kedalaman: kartu memakai garis 1 px #DAE3F2 dan satu bayangan lembut `0 4px 16px rgba(10,29,108,0.06)`. Dialog memakai `0 12px 32px rgba(10,29,108,0.16)`. Tidak ada bayangan lain.

## 8. Komponen

### 8.1 Kartu

Semua isi layar dibungkus kartu putih. Kartu yang dapat diklik: bayangan sedikit menguat saat disentuh dan teks judulnya berwarna #1558D4 saat hover. Tidak ada kartu di dalam kartu lebih dari dua tingkat.

### 8.2 Tombol

| Jenis                   | Tampilan                                                       |
| ----------------------- | -------------------------------------------------------------- |
| Utama                   | Latar #1558D4, teks putih 16 px 700, tinggi 52 px, sudut 12 px |
| Utama di kartu biru tua | Latar #F6E00C, teks #0A1D6C                                    |
| Sekunder                | Latar putih, garis 1 px #7489B3, teks #0A1D6C                  |
| Teks                    | Tanpa latar, teks #1558D4 600, tinggi minimal 48 px            |
| Bahaya                  | Latar putih, garis 1 px #991B1B, teks #991B1B (hapus, tolak)   |
| Ikon                    | Kotak 48 px, ikon 24 px, nama aksesibel wajib                  |

Satu tombol utama per layar. Label berupa kata kerja dan objek: Absen sekarang, Kirim pengajuan, Unduh rekap. Tanpa panah dekoratif. Keadaan: hover menggelap, tekan mengecil 2 persen, nonaktif berlatar #DAE3F2 dengan teks #4A5F82 dan alasannya ditulis di bawah tombol.

### 8.3 Input

Di dalam kartu. Label terlihat di atas (14 px 600). Tinggi 52 px, sudut 12 px, latar #EBF0F8, garis 1 px #7489B3; saat fokus garis 2 px #1558D4. Pesan galat di bawah field, 14 px #991B1B dengan ikon error. Kata sandi punya tombol visibility.

### 8.4 Chip status

Sudut 8 px, padding 4 x 8, ikon 20 px + teks 12 px 600, warna dari bagian 2.3.

### 8.5 Dialog

Kartu putih bersudut 20 px di tengah layar di atas scrim. Isi: ilustrasi atau ikon besar (48 px), judul 20 px, satu kalimat penjelasan, dan tombol. Jenis:

- Konfirmasi: "Apakah Anda yakin ingin absen sekarang?" dengan tombol Batal (sekunder) dan Ya, absen (utama).
- Berhasil: ikon check_circle #166534, "Absen masuk tercatat", jam, tombol Selesai.
- Gagal: ikon cancel #991B1B, alasan dalam satu kalimat, tombol Coba lagi.
  Dialog ditutup dengan Escape dan tombol, fokus berpindah ke dalam dialog.

### 8.6 Peta presensi

Kartu peta bersudut 16 px, tinggi 280 px di compact dan 360 px ke atas. Area sekolah: isi #1558D4 transparansi 12 persen dan garis 2 px #1558D4. Posisi pengguna: titik #0A1D6C dengan cincin putih, lingkaran akurasi tipis. Tombol my_location di pojok kanan bawah peta. Atribusi peta tetap terlihat.

### 8.7 Daftar dan tabel

Daftar di ponsel berupa kartu baris tinggi minimal 56 px dengan chevron_right bila dapat dibuka. Tabel panel: kepala tabel #EBF0F8, baris 52 px, angka rata kanan dengan angka tabular. Di compact, tabel berubah menjadi daftar kartu; tidak ada tabel yang memaksa gulir menyamping kecuali rekap lebar yang diberi bayangan tepi sebagai petunjuk gulir.

### 8.8 Kondisi layar

Setiap layar data punya tiga kondisi:

- Memuat: kerangka abu muda #DAE3F2 berbentuk sama dengan kartu, tanpa pemintal di seluruh layar.
- Kosong: ilustrasi tanpa latar, satu kalimat, dan satu tindakan bila ada.
- Galat: ikon error, kalimat sebab dan langkah, tombol Coba lagi.

### 8.9 Login

Logo sekolah dan nama sekolah di atas, ilustrasi gedung sekolah dengan sepasang tokoh tanpa latar, lalu satu kartu putih bersudut 20 px berisi judul "Masuk", input Username dan Kata sandi, tautan teks "Lupa kata sandi?", dan tombol utama "Masuk". Galat login tampil sebagai dialog gagal.

### 8.10 Alur presensi

1. Tombol Absen (navigasi) membuka halaman pembuka Presensi: ilustrasi tokoh sesuai jenis kelamin, judul absen yang sedang dibuka (misalnya "Absen Masuk"), keterangan jam, dan kartu pilihan Masuk, Pulang, Sholat, Kegiatan. Pilihan yang belum dibuka tampil nonaktif dengan jam bukanya.
2. Setelah memilih, halaman peta tampil: kartu peta, kartu status lokasi (mencari, di dalam area, di luar area dengan jarak ke batas).
3. Tombol "Absen sekarang" hanya muncul saat posisi di dalam area dan akurasi memenuhi batas. Di luar area, tombol yang tampil adalah "Cek lokasi lagi".
4. Absen sekarang membuka dialog konfirmasi, lalu kamera swafoto, lalu dialog berhasil atau gagal.

## 9. Navigasi

### 9.1 Pola

- Compact (halaman pengguna): navigasi bawah 5 posisi, posisi tengah adalah tombol Absen (photo_camera, 64 px, sedikit lebih tinggi dari menu lain) yang membuka halaman Presensi. Item aktif: ikon dan label #1558D4 dengan titik kuning 6 px di bawahnya. Item lain #4A5F82.
- Medium: navigation rail 80 px di kiri berisi item yang sama, tombol Absen di atas rail.
- Expanded dan Large: sidebar 256 px berisi semua item navigasi utama dan item dari Menu Beranda, sehingga tidak ada halaman yang hanya bisa dicapai dari ponsel.
- Panel (PA): sidebar putih di expanded dan large, rail di medium, bilah atas dengan tombol menu yang membuka laci di compact. Kepala sekolah di compact memakai navigasi bawah karena sering membuka dari ponsel.
- Setiap sub-halaman punya tombol Kembali (arrow_back) di bilah atas. Lonceng notifications ada di bilah atas semua halaman utama.
- Akun dengan beberapa peran memiliki item "Pindah peran" (swap_horiz) di Profil dan di kaki sidebar.

### 9.2 Peta navigasi per peran

Setiap halaman memiliki minimal satu jalan masuk, dan setiap item navigasi memiliki halaman.

**Siswa** (navigasi bawah: Beranda, Jadwal, Absen, Riwayat, Profil)

| Halaman                     | Kode  | Jalan masuk                                                                    |
| --------------------------- | ----- | ------------------------------------------------------------------------------ |
| Login                       | PU-01 | Membuka aplikasi tanpa sesi; tombol Keluar akun                                |
| Ganti kata sandi pertama    | PU-02 | Otomatis setelah login pertama                                                 |
| Beranda                     | PU-03 | Navigasi: Beranda                                                              |
| Presensi (pembuka dan peta) | PU-04 | Navigasi: Absen; kartu jam di Beranda                                          |
| Presensi sholat             | PU-05 | Tab Sholat di halaman Presensi; kartu Sholat hari ini di Beranda; Menu Beranda |
| Presensi kegiatan           | PU-06 | Tab Kegiatan di halaman Presensi; Menu Beranda                                 |
| Riwayat                     | PU-07 | Navigasi: Riwayat                                                              |
| Daftar pengajuan            | PU-08 | Menu Beranda: Pengajuan; Profil                                                |
| Buat pengajuan              | PU-09 | Tombol Buat pengajuan di PU-08                                                 |
| Jadwal                      | PU-10 | Navigasi: Jadwal                                                               |
| Pengumuman                  | PU-13 | Menu Beranda; kartu pengumuman di Beranda                                      |
| Notifikasi                  | PU-14 | Lonceng di bilah atas                                                          |
| Profil                      | PU-15 | Navigasi: Profil                                                               |
| Panduan                     | PU-16 | Menu Beranda; Profil                                                           |

Menu Beranda siswa (kisi 4 kolom di compact): Sholat, Kegiatan, Pengajuan, Pengumuman, Panduan.

**Guru** (navigasi bawah: Beranda, Jadwal, Absen, Jurnal, Profil)

| Halaman                         | Kode                | Jalan masuk                                                           |
| ------------------------------- | ------------------- | --------------------------------------------------------------------- |
| Beranda                         | PU-03               | Navigasi: Beranda                                                     |
| Presensi harian                 | PU-04               | Navigasi: Absen                                                       |
| Jadwal mengajar                 | PU-10               | Navigasi: Jadwal                                                      |
| Jurnal mengajar                 | PU-11               | Navigasi: Jurnal; tombol Isi jurnal di setiap jam pelajaran           |
| Kontrol kehadiran siswa         | PU-12               | Tombol Kontrol kehadiran di setiap jam pelajaran (Beranda dan Jadwal) |
| Riwayat                         | PU-07               | Menu Beranda; Profil                                                  |
| Pengajuan                       | PU-08, PU-09        | Menu Beranda; Profil                                                  |
| Pengumuman, Notifikasi, Panduan | PU-13, PU-14, PU-16 | Menu Beranda, lonceng, Profil                                         |
| Profil                          | PU-15               | Navigasi: Profil                                                      |

Menu Beranda guru: Riwayat, Pengajuan, Pengumuman, Panduan.

**Guru yang juga wali kelas** (navigasi bawah: Beranda, Jadwal, Absen, Kelas, Profil)

| Halaman                      | Kode             | Jalan masuk                                             |
| ---------------------------- | ---------------- | ------------------------------------------------------- |
| Kelas perwalian (hub)        | PU-17 s.d. PU-21 | Navigasi: Kelas                                         |
| Persetujuan pengajuan siswa  | PU-17            | Hub Kelas; notifikasi pengajuan baru                    |
| Pemeriksaan swafoto          | PU-18            | Hub Kelas                                               |
| Rekap kelas dan ekspor rapor | PU-19            | Hub Kelas                                               |
| Koreksi presensi             | PU-20            | Hub Kelas; tombol Koreksi di rekap                      |
| Pengumuman kelas             | PU-21            | Hub Kelas                                               |
| Jurnal mengajar              | PU-11            | Menu Beranda; tombol Isi jurnal di setiap jam pelajaran |

Menu Beranda wali kelas: Jurnal, Riwayat, Pengajuan, Pengumuman, Panduan.

**Pegawai** (navigasi bawah: Beranda, Riwayat, Absen, Pengajuan, Profil)

Beranda PU-03, Presensi PU-04, Riwayat PU-07, Pengajuan PU-08 dan PU-09, Profil PU-15. Menu Beranda: Pengumuman, Panduan. Notifikasi lewat lonceng.

**Pembina kegiatan** (panel; guru pembina masuk lewat Pindah peran di Profil)

Sidebar: Kegiatan saya (PA-01), Pengumuman (PA-02), Profil. Kaki sidebar: Pindah peran, Keluar akun.

**Admin** (panel)

Sidebar berurutan: Dasbor (PA-03), Data guru dan pegawai (PA-07), Data siswa dan kelas (PA-08), Impor Excel (PA-09), Akun dan perangkat (PA-10), Jadwal (PA-11), Pengaturan (PA-12), Kalender (PA-13), Kelas kegiatan (PA-14), Persetujuan (PA-15), Laporan (PA-04), Jurnal mengajar (PA-05), Pengumuman (PA-02), Riwayat aktivitas (PA-16). Tombol Impor Excel juga ada di PA-07 dan PA-08.

**Kepala sekolah** (panel; compact memakai navigasi bawah: Dasbor, Laporan, Jurnal, Area, Profil)

Dasbor PA-03, Laporan PA-04, Jurnal mengajar PA-05, Area absensi PA-06, Profil. Pengumuman PA-02: kartu "Buat pengumuman" di Dasbor dan item di Profil (compact) atau sidebar (medium ke atas).

**Super admin** (panel)

Sidebar: Area absensi (PA-17), Akun admin dan kepala sekolah (PA-18), Riwayat aktivitas (PA-16).

## 10. Gerak

- Tombol: hover menggelap 120 ms, tekan mengecil 2 persen.
- Kartu yang dapat diklik: bayangan menguat 150 ms.
- Dialog: muncul memudar dan naik 8 px dalam 200 ms.
- Ilustrasi: muncul sekali saat layar dibuka (300 ms).
- Pembaruan posisi di peta: titik bergeser halus 300 ms.
- Semua gerak berhenti saat `prefers-reduced-motion: reduce`. Tidak ada gerak berulang, parallax, atau animasi saat menggulir.

## 11. Aksesibilitas

- Kontras teks WCAG AA (bagian 2.5).
- Target sentuh minimal 48 px (bagian 6.6).
- Cincin fokus 2 px #1558D4 dengan jarak 2 px pada semua kontrol; tidak pernah dihapus.
- Kontrol memakai elemen asli (`button`, `a`, `input`), nama aksesibel pada tombol ikon, `cursor: pointer` pada semua kontrol aktif.
- Struktur halaman: `header`, `nav`, `main`, satu `h1` per halaman, tanpa lompatan tingkat judul.
- Zoom tidak dikunci di meta viewport.
- Bahasa halaman `id`.

## 12. Larangan

- Warna ungu atau lavender di mana pun.
- Gradasi dalam bentuk apa pun.
- Glassmorphism, glow, pola atau grid latar, bayangan besar.
- Emoji, ikon di luar bagian 4, ikon kilau atau sihir.
- Latar di belakang ilustrasi.
- Elemen berbentuk kapsul selain yang disebut di bagian 7.
- Badge dekoratif dan panah dekoratif di tombol.
- Nama orang, angka, atau testimoni buatan di prototipe; pakai placeholder [Nama Siswa], [Kelas], [n].
- Halaman tanpa jalan masuk dan item navigasi tanpa halaman.
