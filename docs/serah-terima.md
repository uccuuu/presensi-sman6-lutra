# Dokumen Serah Terima dan Panduan Operasional — Sistem Presensi SMAN 6 Luwu Utara

Dokumen ini merupakan panduan resmi serah terima dan operasional harian Sistem
Presensi SMAN 6 Luwu Utara bagi **Admin Sekolah (Guru/Staf TU)** dan **Kepala
Sekolah**, disertai lampiran teknis ringkas bagi **Super Admin**.

## 1. Identitas Sistem dan Ringkasan Serah Terima

| Keterangan              | Isian                                                           |
| ----------------------- | --------------------------------------------------------------- |
| Nama Sistem             | Sistem Presensi Berbasis Web (PWA) SMA Negeri 6 Luwu Utara      |
| Satuan Pendidikan       | SMA Negeri 6 Luwu Utara                                         |
| Alamat Sekolah          | Jl. Poros Beton Km.2 Amassangan Kec. Malangke Barat, Luwu Utara |
| Alamat Web Produksi     | `https://[DOMAIN_PRODUKSI_SCH_ID]`                              |
| Alamat Web Staging      | `https://[DOMAIN_STAGING]`                                      |
| Zona Waktu Sistem       | WITA (`Asia/Makassar`)                                          |
| Tanggal Serah Terima    | `[DD Bulan YYYY]`                                               |
| Kepala Sekolah Penerima | `[Nama Kepala Sekolah]` (NIP: `[NIP Kepala Sekolah]`)           |
| Admin Sekolah Penerima  | `[Nama Admin Sekolah / Operator TU]`                            |
| Tim Pengembang Penyerah | `[Nama Tim Pengembang — Muh. Yusuf Ma'ruf & Efraim]`            |

## 2. Daftar 8 Peran Pengguna dan Hak Akses

Satu akun dapat memiliki lebih dari satu peran (misalnya seorang Guru yang juga
menjabat sebagai Wali Kelas dan Pembina). Pengguna berperang ganda dapat
berpindah tampilan peran dari menu **Profil** atau bagian bawah menu samping
tanpa perlu keluar dan masuk ulang.

| No  | Peran (`kode`)                        | Wajib Presensi | Ringkasan Hak Akses Utama                                                                                                                                                                                                                                                                                    |
| --- | ------------------------------------- | -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 1   | **Super Admin** (`super_admin`)       | Tidak          | Menggambar area dasar absensi di peta satelit dan batas akurasi GPS, mengelola akun Admin & Kepala Sekolah, mengelola data akun/perangkat, melihat Riwayat aktivitas, serta mengakses panel antrean `/horizon`.                                                                                              |
| 2   | **Admin** (`admin`)                   | Tidak          | Mengelola pengaturan sekolah, kalender akademik, tahun ajaran, kelas, data siswa, data guru & pegawai, jadwal pelajaran, kelas kegiatan, persetujuan izin guru/pegawai, koreksi seluruh presensi, laporan Excel, jurnal mengajar (baca), pengumuman, Riwayat aktivitas, serta membuat 1 akun Kepala Sekolah. |
| 3   | **Kepala Sekolah** (`kepala_sekolah`) | Tidak          | Melihat dasbor pemantauan, mengunduh seluruh laporan Excel, membaca jurnal mengajar semua guru, mengirim pengumuman sekolah/jenjang/kelas/kegiatan, serta menggambar dan memperluas area absensi.                                                                                                            |
| 4   | **Guru** (`guru`)                     | Ya             | Melakukan presensi masuk/pulang, mengajukan izin/sakit/dinas luar/cepat pulang, melihat jadwal mengajar, mengisi jurnal mengajar, serta melihat/mengoreksi kehadiran siswa di kelas yang diajar hari itu.                                                                                                    |
| 5   | **Wali Kelas** (`wali_kelas`)         | Ya             | Semua hak Guru ditambah menyetujui/menolak pengajuan siswa perwalian, memeriksa swafoto siswa, mengoreksi presensi harian & sholat siswa perwalian, mengirim pengumuman kelas, mengisi keputusan kenaikan kelas, serta mengunduh rekap rapor Excel.                                                          |
| 6   | **Pembina** (`pembina`)               | Tidak\*        | Mengelola sesi dan koreksi presensi pada kelas kegiatan binaannya, mengirim pengumuman ke anggota kegiatan, serta mengunduh rekap kegiatan. (\*Pembina dari luar sekolah tidak wajib presensi harian; bila pembina adalah guru sekolah, kewajiban presensi mengikuti peran Guru.)                            |
| 7   | **Pegawai** (`pegawai`)               | Ya             | Melakukan presensi masuk/pulang, mengajukan izin/sakit/dinas luar/cepat pulang, serta melihat riwayat presensi dan pengumuman.                                                                                                                                                                               |
| 8   | **Siswa** (`siswa`)                   | Ya             | Melakukan presensi masuk/pulang, presensi sholat (Dzuhur/Jumat, Ashar, serta pilihan Berhalangan khusus siswi), presensi kelas kegiatan, mengajukan izin/sakit (dengan foto surat orang tua) & cepat pulang, melihat jadwal, kartu pelajar di Profil, riwayat, dan pengumuman.                               |

## 3. Panduan Operasional Harian Admin dan Kepala Sekolah

Struktur panduan berikut mengikuti urutan dan nama menu yang tampil di panel
pengelola aplikasi.

### 3.1 Persiapan Awal Tahun Ajaran (Admin)

1. **Pengaturan (`/panel/pengaturan`):**
    - Atur **hari aktif sekolah**, **jam masuk**, **jam pulang** per hari, serta
      **toleransi terlambat** (0–240 menit; menentukan batas tutup absen masuk).
    - Atur **rentang waktu sholat** (Dzuhur, Jumat, dan Ashar).
    - **Absen dengan kode QR** (opsional): tekan **Nyalakan absen QR**, lalu
      **Unduh untuk dicetak** dan tempel lembarnya di sekolah. Siswa, guru, dan
      tenaga kependidikan memilih **Pindai kode QR** sebagai ganti swafoto,
      hanya bisa di dalam area absensi. Bila foto kode QR tersebar ke luar
      sekolah, tekan **Ganti kode QR** lalu cetak ulang; lembar lama langsung
      tidak berlaku. Cara absen (Foto atau QR) tampil di riwayat, kontrol kelas,
      pemeriksaan swafoto, dan kolom **Absen masuk pakai QR** di laporan.
    - Lengkapi **isi kartu pelajar**: visi, daftar misi (maksimal 10 poin), nama
      dan NIP Kepala Sekolah, tanggal terbit kartu, serta unggah gambar **tanda
      tangan** dan **stempel** berformat PNG atau WebP (latar transparan,
      maksimal 2 MB).
2. **Kalender (`/panel/kalender`):**
    - Tambahkan tanggal **Libur**, **Cuti bersama**, dan **Kokurikuler**. Libur
      panjang cukup diisi sekali dengan tanggal **Sampai** (paling lama 60 hari).
    - Bila hari libur mendadak baru ditambahkan setelah jam pulang, sistem
      otomatis menghapus tanda alpa dan tidak sholat otomatis pada tanggal
      tersebut. Sebaliknya, bila tanda libur pada tanggal yang sudah lewat
      dihapus, sistem akan menandai ulang alpa/tidak sholat secara otomatis.
    - **Jam khusus** mengganti jam masuk dan pulang untuk tanggal itu saja, mis.
      pulang pukul 11.00 karena rapat guru, atau satu bulan Ramadan. Setelah itu
      jam kembali seperti biasa. Pelajaran dan sholat sesudah jam pulangnya
      tidak ditagih. Bila salah, isi lagi tanggal yang sama untuk menggantinya.
3. **Data siswa dan kelas (`/panel/siswa`):**
    - Buat dan aktifkan **Tahun ajaran** (hanya satu tahun ajaran yang aktif).
      Tahun ajaran yang belum dipakai data siswa/jurnal/kenaikan kelas masih bisa
      dihapus. Nama dan tanggalnya bisa diperbaiki lewat tombol ubah, juga sesudah
      dipakai.
    - Tambah **Kelas** secara manual atau melalui **Impor kelas** (Excel/CSV
      maksimal 100 kelas per berkas).
    - Tambah siswa satu per satu atau lewat **Impor Excel** sesuai templat
      resmi. Pada impor siswa/guru/pegawai, baris yang valid langsung tersimpan,
      sedangkan baris yang gagal tidak membatalkan impor dan dilaporkan beserta
      alasannya pada lembar **`Gagal`** di berkas hasil unduhan. Lembar
      **`Akun`** berisi username dan sandi awal yang diunduh satu kali untuk
      dibagikan.
    - **Unduh akun** membuat daftar username dan sandi awal siswa untuk satu
      kelas, satu jenjang, atau semua kelas (satu lembar per kelas). Siswa yang
      sudah mengganti sandinya ditulis **Sudah diganti**. Hanya Admin, dan setiap
      unduhan tercatat di Riwayat aktivitas.
    - Di akhir tahun ajaran, buat tahun ajaran berikutnya tanpa mengaktifkannya,
      lalu gunakan menu **Kenaikan kelas** (`/panel/kenaikan-kelas`) untuk
      menyalin kelas dan membuka proses kenaikan bersama Wali Kelas
      dan memproses perpindahan kelas secara serentak. Untuk siswa yang lulus,
      pindah, atau keluar, ubah statusnya (jangan hapus akun yang sudah memiliki
      riwayat) agar seluruh riwayat presensi tetap terjaga.
4. **Data guru dan tenaga kependidikan (`/panel/guru`):**
    - Kelola daftar **Guru**, **Tenaga kependidikan**, dan **Pembina luar** (tab
      terpisah). Guru dan tenaga kependidikan bisa diimpor dari templat Excel;
      pembina dari luar sekolah ditambah satu per satu.
    - Di formulir tambah dan ubah guru, admin memilih kelas perwalian (**Wali
      kelas**) dan menandai guru sebagai **Pembina kegiatan**. Peran wali kelas
      mengikuti kelasnya di tahun ajaran aktif, jadi tidak ada wali kelas tanpa
      kelas. Tenaga kependidikan juga bisa menjadi pembina.
    - Wali kelas tidak bisa dinonaktifkan sebelum kelasnya diberi wali baru, dan
      peran pembina tidak bisa dilepas selama masih memegang kegiatan.
    - **NIP** yang salah diperbaiki di formulir ubah. NIP adalah username, jadi
      beri tahu orangnya untuk masuk dengan NIP yang baru.
    - Isi **Kode guru** (angka 1–999) untuk memudahkan pencocokan otomatis saat
      mengimpor jadwal pelajaran.
5. **Jadwal pelajaran (`/panel/jadwal`):**
    - Tambah jadwal per kelas secara manual atau impor berkas Excel berbentuk
      jadwal sekolah (memuat lembar Pembagian tugas dan lembar Senin–Sabtu).
    - Seluruh sel jadwal diperiksa terlebih dulu; bila ada satu galat, seluruh
      impor dibatalkan agar jadwal lama tidak terganti setengah jalan.
    - Isi **Berlaku mulai** saat menambah, mengubah, menghapus, atau mengimpor
      jadwal. Rekap KBM sebelum tanggal itu tetap memakai jadwal lama.
6. **Kelas kegiatan (`/panel/kegiatan`):**
    - Buat kelas kegiatan berjenis **Ekstrakurikuler** atau **Kokurikuler**,
      tetapkan Pembina (guru, tenaga kependidikan, atau pembina luar sekolah;
      perannya diberikan otomatis) serta daftar anggota siswa. Kegiatan dan sesi
      yang belum punya catatan presensi bisa dihapus.
    - Jadwalkan **sesi kegiatan** dengan jam mulai dan jam selesai. Untuk kegiatan
      rutin, isi **Ulangi tiap minggu sampai**; hari libur dilewati. Bila salah,
      hapus satu sesi dan centang sesi sesudahnya. Khusus sesi
      **Kokurikuler**, tanggal sesi hanya bisa dibuat pada tanggal yang sudah
      ditandai sebagai Kokurikuler di menu **Kalender**.

### 3.2 Operasional Harian (Admin dan Kepala Sekolah)

1. **Dasbor (`/dashboard`):**
    - Memantau ringkasan kehadiran hari ini (hadir, terlambat, izin/sakit/dinas
      luar, alpa) serta daftar hal yang perlu segera ditindaklanjuti.
2. **Persetujuan (`/panel/persetujuan` — Admin):**
    - Meninjau pengajuan izin, sakit, dinas luar, dan cepat pulang dari Guru,
      Tenaga Kependidikan, serta siswa yang kelasnya belum memiliki Wali Kelas.
    - Klik **Setujui** untuk langsung memperbarui status harian pada tanggal
      terkait, atau **Tolak** dengan **wajib menyertakan alasan penolakan**.
    - Pengajuan siswa lainnya ditangani langsung oleh Wali Kelas di menu
      kelasnya. Bila Wali Kelas berhalangan, Admin memutuskannya di tab **Izin
      siswa**; keputusan pertama yang berlaku.
    - Pada pengajuan guru tampil kelas yang ditinggal. Admin bisa mengisi atau
      mengganti **Guru pengganti** saat menyetujui, atau sesudahnya di tab
      **Disetujui**. Pengganti mendapat notifikasi dan mengisi jurnal kelas itu.
3. **Koreksi Presensi (Admin):**
    - Admin dapat mengoreksi status presensi harian seluruh pengguna (hadir,
      terlambat + menit, cepat pulang, izin, sakit, dinas luar, alpa), presensi
      sholat siswa, maupun presensi kelas kegiatan.
    - Setiap koreksi wajib disertai alasan dan otomatis tercatat pada riwayat.
4. **Laporan (`/panel/rekap` — Admin dan Kepala Sekolah):**
    - Pilih kelompok rekap (**Guru**, **Tenaga Kependidikan**, **Siswa**,
      **Sholat siswa**, atau **Kelas kegiatan**) serta rentang tanggal (maksimal
      1 tahun). Rekap siswa dan sholat bisa untuk satu kelas, satu jenjang, atau
      semua kelas; unduhannya satu file dengan satu lembar per kelas.
    - Pilih **Tahun ajaran** untuk membuka rekap tahun lalu. Siswa dan guru yang
      sudah keluar tetap ada di rekap periode mereka.
    - Layar menampilkan 3 angka ringkasan utama (tingkat kehadiran/sholat, total
      alpa/tidak sholat, jumlah orang di bawah batas kehadiran) dan pratinjau
      tabel.
    - Klik unduh untuk mendapatkan berkas **Excel (`.xlsx`)** lengkap dengan
      baris jumlah. Seluruh laporan di sistem ini disajikan dalam format Excel.
5. **Jurnal mengajar (`/panel/jurnal` — Admin dan Kepala Sekolah):**
    - Membaca catatan jurnal pertemuan seluruh guru dengan saringan guru, kelas,
      dan tanggal. Jurnal bersifat pencatatan dan tidak memerlukan persetujuan.
    - Guru mengisi dan mengubah jurnal paling lambat 3 hari sesudah mengajar.
6. **Area absensi (`/panel/area` dan `/panel/area/gambar` untuk Kepala Sekolah dan Super Admin):**
    - Menggambar area dasar polygon lokasi sekolah di peta satelit serta
      menetapkan batas akurasi GPS (5–200 meter, bawaan 50 meter).
    - Memperluas area dari **0 sampai 50 meter** (kelipatan 5 meter) di luar area
      dasar, misalnya saat upacara atau kegiatan di lapangan sekitar sekolah,
      serta memeriksa lokasi saat ini dengan tombol **Cek lokasi saya**.
    - Demi keamanan, setiap penyimpanan perubahan area meminta **konfirmasi kata
      sandi**, tercatat di Riwayat aktivitas, dan otomatis mengirim notifikasi ke
      Super Admin. Admin Sekolah tidak dapat melihat atau mengubah area absensi.
7. **Pengumuman (`/panel/pengumuman` untuk Admin, Kepala Sekolah, Pembina; `/pengumuman/buat` untuk Guru dan pengurus OSIS):**
    - Admin, Kepala Sekolah, dan Guru dapat mengirim pengumuman (dengan gambar
      opsional maksimal 5 MB) ke **semua pengguna**, **satu jenjang (Kelas
      10/11/12)**, **satu kelas**, atau **satu kelas kegiatan**. Pengurus OSIS
      dapat mengirim ke semua, jenjang, atau kelas. Pembina dari luar sekolah
      hanya ke anggota kegiatannya.
    - Siswa dijadikan **Pengurus OSIS** lewat tombol ubah di **Data siswa dan
      kelas**. Daftar pengurusnya dilihat dengan pilihan **Pengurus OSIS** di
      saringan kelas. Izinnya lepas otomatis saat siswa lulus, pindah, atau
      keluar.
    - Tidak ada persetujuan. Nama pengirim tampil di setiap pengumuman; Admin
      dapat mengubah dan menghapus pengumuman siapa pun, pengirim lain hanya
      miliknya sendiri.
8. **Riwayat aktivitas (`/panel/riwayat-aktivitas` — Admin dan Super Admin):**
    - Memantau jejak audit perubahan akun, reset sandi/perangkat, penayangan
      sandi awal, koreksi presensi, perubahan pengaturan, perubahan area, serta
      catatan login akun pimpinan (lengkap dengan alamat IP dan info perangkat).
9. **Akun pimpinan (`/panel/akun-admin` — Super Admin, Admin, dan Kepala Sekolah):**
    - **Super Admin** membuat akun Admin dan Kepala Sekolah serta menukar peran
      keduanya.
    - Nama pemilik akun beserta gelarnya diubah lewat menu tindakan **Ubah nama**.
    - **Admin** dapat membuat dan melihat 1 akun Kepala Sekolah aktif (sistem
      menjaga agar hanya ada 1 akun Kepala Sekolah aktif pada satu waktu).
    - **Kepala Sekolah** dapat mereset sandi Admin yang lupa atau terkunci, lalu
      memberikan sandi barunya langsung ke orangnya. Tercatat di Riwayat
      aktivitas.

## 4. Pengelolaan Akun Awal, Sandi, dan Perangkat

### 4.1 Username dan Pola Sandi Awal

- **Username login:** Menggunakan **NISN** (untuk siswa) atau **NIP** (untuk
  guru dan pegawai), otomatis disimpan dalam huruf kecil.
- **Pola sandi awal (bukan sandi akun sungguhan, melainkan pola pembentukan otomatis):**
    - **Siswa (8 karakter):** Mengambil kata kedua dari nama lengkap (atau
      satu-satunya kata bila nama hanya 1 kata; gelar depan seperti `Dr.`,
      `Drs.`, `Dra.`, `Ir.`, `H.`, `Hj.`, `Prof.` dan bagian setelah koma
      diabaikan, hanya huruf `a-z`), dipotong paling banyak 6 huruf, lalu
      ditambah angka acak hingga genap 8 karakter. Contoh ilustratif pola: nama
      fiktif `"Andi Saputra"` menghasilkan pola `saputr` + 2 angka acak; nama
      fiktif `"Ani"` menghasilkan pola `ani` + 5 angka acak.
    - **Guru, Wali Kelas, Pegawai, Pembina (6 karakter):** Mengambil 4 huruf
      pertama nama (tanpa gelar depan dan tanda baca; bila kata pertama kurang
      dari 4 huruf disambung dengan kata berikutnya) + 2 angka acak. Contoh
      ilustratif pola: nama fiktif `"Drs. Muhammad Arif, M.Pd."` menghasilkan
      pola `muha` + 2 angka acak.
    - **Admin, Kepala Sekolah, Super Admin:** Sandi acak **10 karakter** huruf
      dan angka (tanpa simbol). Sandi pimpinan **tidak disimpan** sebagai sandi
      awal dan **hanya ditampilkan sekali** saat akun dibuat atau direset. Wajib
      segera dicatat dan diserahkan secara aman.

### 4.2 Melihat Sandi Awal dan Reset Kata Sandi

- **Melihat lagi sandi awal (non-pimpinan):** Selama pengguna belum mengganti
  sandinya sendiri, Admin dapat menampilkan ulang sandi awal dari dialog akun.
  Setiap penayangan otomatis tercatat di **Riwayat aktivitas**.
- **Reset kata sandi:** Buka dialog akun pengguna lalu pilih **Reset sandi**.
  Sistem membuat sandi baru sesuai pola perannya, mengeluarkan seluruh sesi
  aktif pengguna tersebut, dan langsung membuka kunci apabila akun sempat
  terkunci sementara karena salah sandi berulang.
- **Aturan ganti sandi oleh pengguna:** Ganti sandi bersifat opsional melalui
  menu **Profil**. Kata sandi baru minimal **8 karakter** mengandung huruf dan
  angka; di server produksi sistem otomatis menolak kata sandi pasaran yang
  pernah bocor di internet.

### 4.3 Batas Perangkat dan Reset Perangkat

- Setiap akun wajib presensi memiliki batas bawaan **1 perangkat**. Saat login
  pertama, sistem mengikat perangkat tersebut dengan penanda aman.
- Jika pengguna berganti ponsel atau ingin menggunakan perangkat cadangan yang
  sah, Admin membuka dialog akun pada menu **Data siswa dan kelas** atau **Data
  guru dan tenaga kependidikan**, lalu dapat:
    1. Mengubah **Batas perangkat** (`1` sampai `5` perangkat),
    2. Menghapus **satu perangkat** tertentu, atau
    3. Menekan **Reset perangkat** untuk menghapus seluruh perangkat terdaftar
       sekaligus mengeluarkan sesi lama sehingga pengguna dapat masuk dari ponsel
       baru.
- Akun **Super Admin** dan **Admin** tidak dibatasi jumlah perangkat karena
  mengelola sistem dari beberapa komputer/ponsel dan tidak melakukan presensi.

### 4.4 Imbauan Keamanan Akun Pengelola

- Gunakan kata sandi unik dan kuat minimal 8 karakter (disarankan 12 karakter
  atau lebih) yang tidak dipakai di layanan lain.
- Jangan membagikan akun atau kata sandi Admin dan Kepala Sekolah kepada pihak
  lain.
- Sistem otomatis mengunci akun selama **1 jam** bila terjadi **10 kali salah
  sandi**. Perangkat yang sudah terdaftar di akun itu dihitung terpisah, jadi
  orang lain yang sengaja salah sandi tidak bisa mengunci pemilik akun. Sistem
  juga mencatat setiap login Super Admin, Admin, serta
  Kepala Sekolah (termasuk IP dan info perangkat) di menu **Riwayat aktivitas**.
  Periksa catatan ini secara berkala dan segera ganti sandi bila menemukan
  aktivitas masuk yang tidak dikenali.

## 5. Jadwal Otomatis Harian dan Pencadangan Data (WITA)

Seluruh jadwal berikut berjalan otomatis di server mengikuti waktu **WITA
(`Asia/Makassar`)**:

| Jadwal (WITA)      | Tugas Otomatis                                                                                                                                                                                                     |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Setiap 1 menit     | Mengirim pengingat absen masuk (15 menit sebelum jam masuk), pengingat absen pulang, pembukaan waktu sholat, pembukaan sesi kelas kegiatan, serta ringkasan harian untuk Wali Kelas (30 menit setelah jam pulang). |
| Setiap 5 menit     | Menandai status **Alpa** otomatis setelah jam pulang bagi pengguna yang tidak absen dan tidak memiliki izin disetujui pada hari sekolah.                                                                           |
| Setiap 5 menit     | Menandai status **Tidak sholat** setelah rentang sholat berakhir bagi siswa laki-laki beragama Islam yang tidak absen sholat dan tidak sedang izin/sakit.                                                          |
| Harian pukul 01:00 | Menghapus berkas **swafoto** presensi harian, sholat, dan kegiatan dari semester sebelum tahun ajaran aktif (retensi swafoto 1 semester; seluruh data angka presensi dan rekap tetap utuh).                        |
| Harian pukul 02:00 | Mencadangkan (backup) basis data dan berkas penting sekolah secara terenkripsi ke Cloudflare R2.                                                                                                                   |
| Harian pukul 02:30 | Membersihkan arsip cadangan lama agar tersimpan **14 hari bergulir** (dengan batas pengaman kapasitas 5.000 MB).                                                                                                   |
| Harian pukul 03:00 | Memeriksa kesehatan arsip cadangan terbaru dan mengirim email peringatan ke pengelola teknis bila terjadi gangguan.                                                                                                |

**Cakupan cadangan harian Cloudflare R2:**

- Seluruh **basis data** (data akun, kelas, jadwal, presensi, status harian,
  sholat, pengajuan, jurnal, pengumuman, riwayat aktivitas, dan pengaturan).
- **Berkas lampiran privat:** lampiran surat izin/sakit (`leave-attachments`),
  gambar pengumuman (`announcements`), serta tanda tangan dan stempel kartu
  pelajar (`school`).
- Swafoto dan foto profil sengaja tidak dimasukkan ke arsip cadangan agar ukuran
  tetap ringan dan masa simpan swafoto tetap mengikuti aturan 1 semester.

## 6. Pemecahan Masalah Umum Warga Sekolah

| Kendala yang Dialami                          | Langkah Penyelesaian                                                                                                                                                                                                                                            |
| --------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Izin lokasi ditolak / GPS tidak akurat**    | Pastikan izin lokasi aktif untuk browser (Chrome/Safari) dan situs sekolah. Bila berada di dalam ruangan beton/beratap tebal, bergeser ke teras/area terbuka lalu tekan **Cek lokasi lagi** hingga akurasi memenuhi batas (bawaan <= 50 m).                     |
| **Izin kamera ditolak / gagal swafoto**       | Buka pengaturan izin situs di browser (ikon gembok/pengaturan di bilah alamat), izinkan **Kamera**, tutup aplikasi lain yang sedang memakai kamera, lalu muat ulang halaman.                                                                                    |
| **Notifikasi di iPhone tidak muncul**         | Pastikan iPhone memakai **iOS 16.4 atau lebih baru**. Pasang aplikasi ke Layar Utama lewat Safari (`Bagikan` -> `Tambah ke Layar Utama`), lalu buka aplikasi dari **ikon Layar Utama** (bukan langsung dari tab Safari) agar tombol aktifkan notifikasi muncul. |
| **Notifikasi tertunda di ponsel Android**     | Matikan mode hemat baterai agresif atau optimasi baterai untuk browser Chrome/aplikasi terpasang di Pengaturan Android. Seluruh pemberitahuan tetap selalu tersimpan di menu **Notifikasi** di dalam aplikasi.                                                  |
| **Lupa sandi atau akun terkunci 1 jam**       | Akun terkunci sementara setelah 10 kali salah sandi. Hubungi **Admin Sekolah** untuk melakukan **Reset sandi** (langsung membuka kunci akun). Bila yang lupa adalah Admin, Kepala Sekolah meresetnya di menu **Akun admin**.                                    |
| **Ganti HP / ditolak karena batas perangkat** | Hubungi **Admin Sekolah** agar melakukan **Reset perangkat** pada akun terkait, lalu login ulang dari ponsel baru.                                                                                                                                              |

## 7. Lampiran Teknis Singkat untuk Super Admin

- **Dokumentasi infrastruktur server:** Seluruh panduan penyiapan VPS Ubuntu
  24.04 LTS, Nginx, Supervisor Horizon, crontab, deploy, rollback, dan latihan
  pemulihan cadangan tersedia di folder `docs/deploy/`:
    - `docs/deploy/README.md`
    - `docs/deploy/nginx-presensi.conf.example`
    - `docs/deploy/supervisor-horizon.conf.example`
    - `docs/deploy/runbook-deploy-restore.md`
- **Pemantauan antrean (`/horizon`):** Akses `https://[DOMAIN_PRODUKSI_SCH_ID]/horizon`
  menggunakan akun peran **`super_admin`** untuk memantau antrean pengiriman
  notifikasi Web Push dan email. Pengguna lain dan tamu otomatis ditolak (`403`).
- **Pemantauan uptime (`/up`):** Endpoint `https://[DOMAIN_PRODUKSI_SCH_ID]/up`
  dipantau otomatis oleh UptimeRobot untuk memberi peringatan cepat bila server
  tidak merespons.
- **Akun uji coba sekolah:** `php artisan simanem:akun-uji` menampilkan nama,
  username (NIP/NISN), dan sandi awal (bila belum diganti) tiap peran, lalu
  membuat satu akun uji untuk peran yang belum punya akun (pola username dan
  sandi sama dengan akun dari panel). Tambah `--excel=akun-simanem.xlsx` untuk
  menyimpan daftarnya, atau `--tanpa-buat` untuk hanya menampilkan. Hapus atau
  nonaktifkan akun "... Uji" setelah uji coba selesai.
- **Uji coba dari laptop sebelum server siap:** jalankan
  `powershell -ExecutionPolicy Bypass -File scripts\demo.ps1` (pilihan `-Sampai 16`
  untuk jam tutup, `-Cloudflare` untuk tunnel Cloudflare yang lebih stabil dengan
  link acak, bisa dibungkus link pendek tetap). Skrip memakai `.env.demo` (dibuat dari `.env.demo.example`),
  membuka link `https://simanem.loca.lt`, menampilkan sandi tunnel, memberi akun
  uji batas 50 perangkat, lalu pada jamnya menutup semuanya dan mengembalikan
  `.env` laptop. Untuk server, mulai dari `.env.production.example`.
- **Kewajiban penyimpanan kunci rahasia di luar VPS:** Simpan salinan aman
  **`BACKUP_ARCHIVE_PASSWORD`** (dibutuhkan untuk membuka arsip cadangan R2)
  dan **`VAPID_PRIVATE_KEY`** di pengelola kata sandi terpisah di luar VPS.
  **Jangan** menjalankan ulang `php artisan webpush:vapid` di server produksi
  yang sudah digunakan warga sekolah agar langganan notifikasi tidak putus.
- **Kontak dukungan teknis tim pengembang:**

| Nama                  | Peran               | Email            | Nomor Kontak  |
| --------------------- | ------------------- | ---------------- | ------------- |
| `[Muh. Yusuf Ma'ruf]` | Pengembang Utama    | `[email@domain]` | `[08xx-xxxx]` |
| `[Efraim]`            | Infrastruktur & PWA | `[email@domain]` | `[08xx-xxxx]` |

## 8. Daftar Periksa Serah Terima dan Tanda Tangan

### 8.1 Status Kesiapan Komponen

**Sudah siap di repositori kode:**

- [x] Seluruh fitur pengguna (presensi harian, sholat, kegiatan, pengajuan izin,
      jadwal, jurnal, pengumuman, notifikasi, profil & kartu pelajar, panduan).
- [x] Seluruh panel manajemen Admin, Kepala Sekolah, Pembina, dan Super Admin
      (termasuk ekspor Excel, kenaikan kelas, area absensi, dan riwayat
      aktivitas).
- [x] Konfigurasi PWA (manifest, ikon, Service Worker, fallback luring,
      safe-area), proteksi header keamanan CSP, gate `/horizon`, serta konfigurasi
      backup harian terenkripsi ke Cloudflare R2.
- [x] Paket dokumentasi server (`docs/deploy/`), skrip uji beban staging
      (`k6/`), dan dokumen serah terima ini.

**Menunggu prasyarat infrastruktur dan data sekolah (dilengkapi saat go-live):**

- [ ] Penyediaan VPS produksi & staging aktif beserta domain `.sch.id` dan SSL
      Cloudflare Full Strict.
- [ ] Penyerahan logo resmi sekolah resolusi tinggi (`logo-sekolah.png`), data
      Excel guru/pegawai/siswa/jadwal, daftar kelas kegiatan, dan kalender
      akademik.
- [ ] Pembuatan akun Super Admin, Admin, dan Kepala Sekolah produksi serta
      penggambaran area absensi dasar SMAN 6 Luwu Utara.
- [ ] Pelaksanaan **restore drill** cadangan Cloudflare R2 minimal 1 kali di
      database uji terpisah (bukti dicatat di `docs/deploy/runbook-deploy-restore.md`).
- [ ] Pelaksanaan uji beban `k6` di server staging (`NFR-PERF-01`: 600 presensi
      / 30 menit, `p95 < 2 detik`) dan audit Lighthouse mobile (`NFR-PERF-02`:
      skor >= 90 untuk Beranda dan Presensi).
- [ ] Uji perangkat nyata (Android Chrome dan iPhone Safari iOS 16.4+) serta
      verifikasi geofence langsung di lokasi SMA Negeri 6 Luwu Utara.
- [ ] Pengaktifan monitor UptimeRobot ke `/up` dan verifikasi penerimaan email
      peringatan backup.

### 8.2 Pengesahan Serah Terima

Diserahkan pada tanggal `[DD Bulan YYYY]` di SMA Negeri 6 Luwu Utara:

| Pihak Penyerah (Tim Pengembang) | Pihak Penerima (Admin Sekolah) | Mengetahui (Kepala Sekolah) |
| ------------------------------- | ------------------------------ | --------------------------- |
|                                 |                                |                             |
|                                 |                                |                             |
| `[Nama Perwakilan Tim]`         | `[Nama Admin Sekolah]`         | `[Nama Kepala Sekolah]`     |
| Tanggal: `[DD/MM/YYYY]`         | Tanggal: `[DD/MM/YYYY]`        | NIP: `[NIP Kepala Sekolah]` |
