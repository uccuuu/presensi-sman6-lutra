# Panduan Uji Beban k6 (Khusus Staging) — Presensi SMAN 6 Luwu Utara

Skrip `k6/presensi-load.js` digunakan untuk memverifikasi kebutuhan kinerja
`NFR-PERF-01` pada `docs/SRS.md`: melayani **600 presensi dalam 30 menit**
dengan waktu respons presensi persentil ke-95 (**`p(95) < 2 detik`**).

> **PERINGATAN KERAS:** Uji beban ini **DILARANG** dijalankan terhadap server
> produksi. Skrip memiliki pengaman _fail-fast_ yang menolak eksekusi apabila
> `ALLOW_STAGING_LOAD_TEST=1` tidak disetel atau host target tidak dikenali
> sebagai staging/lokal.

## 1. Prasyarat

1. **k6 terpasang** pada mesin penguji (mis. `k6 version`).
2. **Server staging terpisah** dengan database, Redis, dan penyimpanan berkas
   terpisah dari produksi.
3. **Area absensi staging sudah digambar** (Super Admin) dan koordinat
   `TEST_LAT` / `TEST_LNG` yang dipakai berada di dalam polygon area staging
   serta `TEST_ACCURACY` (bawaan `15` meter) tidak melebihi batas akurasi area
   (bawaan `50` meter).
4. **Waktu uji berada dalam jam presensi aktif staging:**
    - Hari ini harus berstatus hari sekolah aktif dan bukan hari libur di
      kalender akademik staging.
    - Untuk `ATTENDANCE_TYPE=masuk`, jam server staging (WITA) harus sebelum
      batas tutup absen masuk (`jam_masuk + toleransi`, paling lambat jam
      pulang). Sesuaikan sementara jam sekolah staging bila uji dilakukan di luar
      jam sekolah.
    - Untuk `ATTENDANCE_TYPE=pulang`, jam server staging harus pada atau setelah
      jam pulang.
5. **Minimal 600 akun uji unik** untuk mode penuh (atau minimal 5 akun untuk
   mode _smoke_) dengan peran wajib presensi (`siswa`, `guru`, `pegawai`, atau
   `wali_kelas`), status aktif, belum memiliki catatan presensi pada hari uji,
   dan perangkatnya belum penuh (sebaiknya kosong agar `BindDevice` menanam
   cookie `device_token` baru saat login).

## 2. Menyiapkan Daftar Akun Uji (`users.json`)

Buat berkas lokal `k6/users.json` (jangan pernah di-commit ke Git) berisi array
JSON akun uji khusus staging:

```json
[
    { "username": "uji_siswa_001", "password": "[SANDI_UJI_STAGING]" },
    { "username": "uji_siswa_002", "password": "[SANDI_UJI_STAGING]" },
    { "username": "uji_siswa_003", "password": "[SANDI_UJI_STAGING]" }
]
```

> Mengapa setiap iterasi membutuhkan akun unik?
>
> 1. Endpoint `POST /presensi` memakai `throttle:10,1` per akun terautentikasi.
> 2. Satu akun hanya dapat mengirim presensi `masuk` satu kali per hari
>    (dilindungi _unique constraint_ database).
> 3. Pengikatan perangkat (`BindDevice`) membatasi perangkat terdaftar per akun
>    (bawaan 1 perangkat).

## 3. Antisipasi Rate Limit IP Runner

Karena seluruh Virtual User (VU) berasal dari 1 alamat IP mesin penguji:

- **Rate limiter Fortify (`POST /login`):** Kunci limiter menggunakan kombinasi
  `username|IP` dengan batas 5 percobaan per menit. Karena tiap akun unik hanya
  login 1 kali, limiter Fortify tidak terpicu selama seluruh akun di
  `users.json` berbeda.
- **Cloudflare / Nginx:** Jika staging berada di balik Cloudflare WAF atau
  `limit_req` Nginx per IP, buat pengecualian sementara khusus IP runner pada
  subdomain staging selama sesi uji, lalu hapus pengecualian setelah uji
  selesai.

## 4. Menjalankan Uji Beban

### 4.1 Mode Smoke (Uji Coba Cepat, 5 Akun)

Selalu jalankan mode _smoke_ terlebih dulu untuk memastikan login, cookie
`device_token`, koordinat geofence, dan unggah swafoto berjalan lancar:

```bash
BASE_URL="https://staging-presensi.example.com" \
ALLOW_STAGING_LOAD_TEST=1 \
SMOKE=1 \
SMOKE_VUS=2 \
SMOKE_ITERATIONS=5 \
USERS_FILE="./k6/users.json" \
TEST_LAT="-2.750000" \
TEST_LNG="120.300000" \
TEST_ACCURACY="15" \
ATTENDANCE_TYPE="masuk" \
k6 run k6/presensi-load.js
```

### 4.2 Mode Penuh (`NFR-PERF-01`: 600 Presensi dalam 30 Menit)

Pastikan `k6/users.json` berisi minimal 600 akun uji unik yang belum absen hari
itu, lalu jalankan:

```bash
BASE_URL="https://staging-presensi.example.com" \
ALLOW_STAGING_LOAD_TEST=1 \
USERS_FILE="./k6/users.json" \
TEST_LAT="-2.750000" \
TEST_LNG="120.300000" \
TEST_ACCURACY="15" \
ATTENDANCE_TYPE="masuk" \
k6 run k6/presensi-load.js
```

### Daftar Variabel Lingkungan yang Didukung

| Variabel                                          | Wajib | Default        | Keterangan                                                                  |
| ------------------------------------------------- | ----- | -------------- | --------------------------------------------------------------------------- |
| `BASE_URL`                                        | Ya    | -              | URL staging (`https://...`, `http://localhost...`, atau `http://127.0.0.1`) |
| `ALLOW_STAGING_LOAD_TEST`                         | Ya    | -              | Wajib bernilai `1` agar skrip mau berjalan                                  |
| `CONFIRM_CUSTOM_STAGING_HOST`                     | Tidak | `0`            | Setel `1` hanya bila host staging tidak mengandung kata `staging`/`stg.`    |
| `USERS_FILE`                                      | Tidak | `./users.json` | Path berkas JSON akun uji (relatif terhadap berkas skrip k6)                |
| `TEST_LAT`, `TEST_LNG`                            | Ya    | -              | Koordinat GPS di dalam area geofence staging                                |
| `TEST_ACCURACY`                                   | Tidak | `15`           | Akurasi GPS dalam meter (harus <= batas akurasi area staging)               |
| `ATTENDANCE_TYPE`                                 | Tidak | `masuk`        | `masuk` atau `pulang`                                                       |
| `SMOKE`                                           | Tidak | `0`            | Setel `1` untuk mode _smoke_ ringan                                         |
| `SMOKE_VUS`, `SMOKE_ITERATIONS`, `SMOKE_DURATION` | Tidak | `2`, `5`, `2m` | Parameter mode _smoke_                                                      |
| `TARGET_RATE_PER_MIN`, `TARGET_DURATION`          | Tidak | `20`, `30m`    | Parameter laju & durasi mode penuh (20/menit x 30 menit = 600 presensi)     |
| `PRE_ALLOCATED_VUS`, `MAX_VUS`                    | Tidak | `10`, `30`     | Alokasi Virtual User mode penuh                                             |

## 5. Membaca Hasil dan Mendiagnosis Galat

Kriteria lulus utama sesuai `NFR-PERF-01`:

- `presensi_duration` (dan `http_req_duration{endpoint:presensi}`):
  **`p(95) < 2000 ms`**.
- `http_req_failed`: **`< 1%`**.
- `login_success_rate` dan `presensi_success_rate`: **`> 99%`**.

Panduan cepat status kode galat bila muncul pada ringkasan k6:

| Metrik / Status          | Kemungkinan Penyebab                                                                                                                                      |
| ------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `http_422_count` (`422`) | Koordinat di luar geofence, akurasi melebihi batas, bukan hari/jam sekolah, akun sudah absen hari ini, akun salah sandi, atau batas perangkat akun penuh. |
| `http_429_count` (`429`) | Terkena rate limit Fortify (`login`), `throttle:10,1` (`/presensi`), Nginx, atau Cloudflare WAF.                                                          |
| `500` / `502` / `504`    | PHP-FPM kehabisan worker (`pm.max_children`), buffer FastCGI terlalu kecil, MySQL/Redis jenuh, atau disk penuh saat menyimpan WebP.                       |

## 6. Pembersihan Data Uji Staging Pasca-Uji

Setelah hasil uji dicatat:

1. Hapus berkas swafoto uji di direktori privat staging
   (`storage/app/private/selfies/[YYYY-MM]/`) sesuai rentang waktu uji.
2. Hapus catatan `attendances`, `daily_statuses`, dan `devices` milik akun uji
   staging (hanya di database **staging**).
3. Kembalikan pengaturan jam sekolah staging dan aturan firewall/WAF sementara
   ke kondisi semula.
4. Hapus berkas lokal `k6/users.json` dari mesin penguji bila tidak diperlukan
   lagi.
