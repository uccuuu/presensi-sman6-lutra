# Runbook Deploy, Rollback, dan Restore Drill — Presensi SMAN 6 Luwu Utara

Dokumen operasional ini digunakan oleh pengelola teknis (Super Admin / tim
pengembang) saat melakukan rilis ke server staging atau produksi, rollback bila
terjadi kendala, serta latihan pemulihan cadangan (restore drill) Cloudflare R2.

## 1. Prosedur Deploy Staging dan Produksi (Langsung dari `main`)

Seluruh deploy staging dan produksi bersumber langsung dari branch `main`
menggunakan Git dan perintah Artisan standar.

### 1.1 Prasyarat Sebelum Deploy

1. Pastikan seluruh pemeriksaan CI pada commit terbaru di branch `main` berstatus
   hijau.
2. Periksa apakah ada migrasi database baru di `database/migrations/`. Jika ada
   migrasi baru di produksi, jalankan cadangan cepat terlebih dulu:

```bash
cd /var/www/presensi
php artisan backup:run --only-db
```

3. Pastikan tidak sedang berada pada jam puncak presensi pagi (sekitar
   06:45–07:45 WITA) atau jam pulang untuk meminimalkan gangguan.

### 1.2 Urutan Perintah Deploy

Jalankan sebagai pengguna deploy non-root pada direktori aplikasi
(`/var/www/presensi`):

```bash
cd /var/www/presensi

# 1. Tarik kode terbaru secara aman (fast-forward only)
git fetch origin main
git pull --ff-only origin main

# 2. Pasang dependensi PHP produksi
composer install --no-dev --optimize-autoloader --no-interaction

# 3. Pasang dependensi frontend dan bangun aset + Service Worker (/public/sw.js)
npm ci
npm run build

# 4. Jalankan migrasi database
php artisan migrate --force

# 5. Bangun ulang cache Laravel
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# 6. Hentikan worker Horizon secara halus agar Supervisor memulai worker baru
php artisan horizon:terminate

# 7. Muat ulang PHP-FPM agar OPcache memuat kode terbaru
sudo systemctl reload php8.4-fpm
```

> Catatan: `npm run build` otomatis menjalankan `wayfinder` dan
> `vite-plugin-pwa` (`injectManifest`) yang menghasilkan `/public/sw.js` baru.

### 1.3 Smoke Test Wajib Pasca-Deploy

Jalankan pemeriksaan berikut segera setelah deploy selesai (ganti
`[DOMAIN_ANDA]` dengan domain lingkungan terkait):

1. **Health check (`/up`):**

```bash
curl -sS -o /dev/null -w "%{http_code}\n" https://[DOMAIN_ANDA]/up
# Harus mengembalikan: 200
```

2. **Halaman masuk (`/login`) dan header keamanan `SecurityHeaders`:**

```bash
curl -sSI https://[DOMAIN_ANDA]/login
```

Pastikan status `200`, tidak ada header `X-Powered-By`, dan header berikut
tampil tepat satu kali (tidak ganda): `Content-Security-Policy` (berisi
`nonce-...`), `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`,
`Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`,
`X-Robots-Tag: noindex, nofollow`, serta `Strict-Transport-Security` di
produksi.

3. **Service Worker (`/sw.js`) dan Manifest (`/manifest.webmanifest`):**

```bash
curl -sSI https://[DOMAIN_ANDA]/sw.js | grep -iE '^(http/|cache-control|content-type)'
curl -sSI https://[DOMAIN_ANDA]/manifest.webmanifest | grep -iE '^(http/|cache-control|content-type)'
```

Pastikan `/sw.js` mengembalikan `200` dengan `Cache-Control: no-cache, no-store,
must-revalidate`, dan `/manifest.webmanifest` mengembalikan `200` dengan
`Content-Type: application/manifest+json`.

4. **Akses Horizon (`/horizon`):**
    - Tanpa login atau login dengan akun non-`super_admin`: harus mengembalikan
      `403` (bukan `200`).
    - Login sebagai `super_admin`: harus mengembalikan `200` dan menampilkan
      status worker aktif.
5. **Status Supervisor:**

```bash
sudo supervisorctl status presensi-horizon
# Harus berstatus: RUNNING
```

## 2. Prosedur Rollback Aman

Jika ditemukan galat kritis setelah deploy:

1. Catat hash commit sebelumnya (`git log -n 5 --oneline`).
2. Kembalikan kode ke commit stabil sebelumnya dan bangun ulang aset:

```bash
cd /var/www/presensi
git checkout [COMMIT_STABIL_SEBELUMNYA]
composer install --no-dev --optimize-autoloader --no-interaction
npm ci
npm run build
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
php artisan horizon:terminate
sudo systemctl reload php8.4-fpm
```

3. **Peringatan keras migrasi database:**
    - **Jangan** menjalankan `php artisan migrate:rollback` secara refleks bila
      migrasi terakhir menghapus kolom/tabel atau mengubah data secara
      destruktif.
    - Di lingkungan `production`, `AppServiceProvider` mengaktifkan
      `DB::prohibitDestructiveCommands(true)` untuk mencegah perintah destruktif
      seperti `migrate:fresh` atau `migrate:rollback` berjalan tanpa sengaja.
    - Bila perubahan skema bersifat destruktif dan harus dikembalikan, prioritaskan
      pemulihan dari cadangan database pra-deploy yang dibuat pada Langkah 1.1.

## 3. Kerangka Rancangan CD GitHub Actions (Contoh Referensi)

Rancangan berikut disimpan sebagai referensi di dokumen ini (belum dibuat
sebagai berkas workflow aktif karena VPS dan SSH Secrets belum tersedia).

### GitHub Secrets yang Dibutuhkan

| Nama Secret   | Keterangan                                                              |
| ------------- | ----------------------------------------------------------------------- |
| `VPS_HOST`    | Alamat IP atau hostname VPS target                                      |
| `VPS_PORT`    | Port SSH (bawaan `22`)                                                  |
| `VPS_USER`    | Nama pengguna deploy non-root                                           |
| `VPS_SSH_KEY` | Kunci privat SSH khusus deploy (pasangan kunci publik sudah ada di VPS) |
| `DEPLOY_PATH` | Path absolut aplikasi di VPS (mis. `/var/www/presensi`)                 |

### Contoh Sketsa Workflow

```yaml
name: Deploy Produksi

on:
    workflow_dispatch:
    push:
        branches: [main]

concurrency:
    group: deploy-production
    cancel-in-progress: false

jobs:
    deploy:
        runs-on: ubuntu-latest
        steps:
            - name: Deploy melalui SSH
              uses: appleboy/ssh-action@v1
              with:
                  host: ${{ secrets.VPS_HOST }}
                  port: ${{ secrets.VPS_PORT }}
                  username: ${{ secrets.VPS_USER }}
                  key: ${{ secrets.VPS_SSH_KEY }}
                  script: |
                      set -euo pipefail
                      cd "${{ secrets.DEPLOY_PATH }}"
                      git fetch origin main
                      git pull --ff-only origin main
                      composer install --no-dev --optimize-autoloader --no-interaction
                      npm ci
                      npm run build
                      php artisan migrate --force
                      php artisan config:cache
                      php artisan route:cache
                      php artisan view:cache
                      php artisan event:cache
                      php artisan horizon:terminate
                      sudo systemctl reload php8.4-fpm
```

> `cancel-in-progress: false` wajib dipertahankan agar proses deploy yang sedang
> berjalan (misalnya migrasi atau build aset) tidak terputus di tengah jalan
> saat ada push baru ke `main`.

## 4. Prosedur Restore Drill Cloudflare R2

Latihan pemulihan cadangan wajib dilakukan **minimal 1 kali sebelum serah
terima** (`NFR-REL-01`) dan disarankan diulang berkala setiap awal semester.

### 4.1 Isi Aktual Arsip Backup (`config/backup.php`)

Setiap arsip `.zip` yang dihasilkan `php artisan backup:run` (02:00 WITA) berisi:

1. **Dump database MySQL** (di dalam folder `db-dumps/` pada arsip ZIP), dibuat
   dengan `useSingleTransaction => true` agar tidak mengunci tabel InnoDB.
2. **Berkas privat penting** (relatif terhadap `storage/app/private`):
    - `leave-attachments/` (lampiran surat izin/sakit)
    - `announcements/` (gambar lampiran pengumuman)
    - `school/` (tanda tangan dan stempel kartu pelajar)

Yang **dikecualikan** dari backup: swafoto (`selfies/`), foto profil
(`avatars/`), `.env`, `.git`, `vendor/`, `node_modules/`, `storage/framework/`,
`storage/logs/`, dan `storage/app/backup-temp/`.

> **Peringatan `verify_backup`:** Opsi `'verify_backup' => true` di
> `config/backup.php` hanya memeriksa bahwa arsip ZIP bisa dibuka dan memuat
> direktori berkas (central directory). Opsi ini **tidak** menguji kecocokan
> `BACKUP_ARCHIVE_PASSWORD` saat dekripsi maupun integritas perintah SQL di
> dalam dump. Karena itu, restore drill nyata wajib dilakukan.

> **Catatan hari pertama deploy:** Penjadwal `backup:monitor` berjalan pukul
> 03:00 WITA. Sebelum `backup:run` pertama selesai (02:00 WITA atau dijalankan
> manual sekali dengan `php artisan backup:run`), `backup:monitor` wajar
> melaporkan status tidak sehat karena belum ada arsip di bucket R2.

### 4.2 Langkah Restore Drill (Di Database Uji Terpisah)

> **PERINGATAN KERAS:** Dilarang mengimpor dump latihan ke database produksi.
> Gunakan database uji/staging terpisah (`presensi_restore_drill`).

1. **Unduh arsip `.zip` terbaru dari Cloudflare R2** (via dasbor Cloudflare R2
   atau `aws s3 cp` dengan kredensial read-only):

```bash
mkdir -p /tmp/restore-drill
aws s3 ls "s3://[R2_BUCKET]/[BACKUP_NAME]/" --endpoint-url "https://[ACCOUNT_ID].r2.cloudflarestorage.com"
aws s3 cp \
    "s3://[R2_BUCKET]/[BACKUP_NAME]/[NAMA_ARSIP_TERBARU].zip" \
    /tmp/restore-drill/backup.zip \
    --endpoint-url "https://[ACCOUNT_ID].r2.cloudflarestorage.com"
```

2. **Dekripsi dan ekstrak arsip** menggunakan `BACKUP_ARCHIVE_PASSWORD` (gunakan
   `7z` karena mendukung ZIP terenkripsi AES-256; jangan tuliskan sandi di
   riwayat perintah shell, biarkan `7z` meminta sandi secara interaktif):

```bash
sudo apt install -y p7zip-full
cd /tmp/restore-drill
7z x backup.zip -oextracted
```

Pastikan folder `extracted/db-dumps/` berisi berkas `.sql` tidak kosong dan
folder `extracted/leave-attachments`, `extracted/announcements`, serta
`extracted/school` dapat dibuka tanpa galat dekripsi.

3. **Impor dump SQL ke database uji terpisah:**

```bash
mysql -u root -p -e "DROP DATABASE IF EXISTS presensi_restore_drill; CREATE DATABASE presensi_restore_drill CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p presensi_restore_drill < /tmp/restore-drill/extracted/db-dumps/mysql-*.sql
```

4. **Verifikasi jumlah baris tabel utama:**

```bash
mysql -u root -p presensi_restore_drill -e "
SELECT 'users' AS tabel, COUNT(*) AS jumlah FROM users
UNION ALL SELECT 'students', COUNT(*) FROM students
UNION ALL SELECT 'teachers', COUNT(*) FROM teachers
UNION ALL SELECT 'attendances', COUNT(*) FROM attendances
UNION ALL SELECT 'daily_statuses', COUNT(*) FROM daily_statuses
UNION ALL SELECT 'leave_requests', COUNT(*) FROM leave_requests
UNION ALL SELECT 'attendance_areas', COUNT(*) FROM attendance_areas;
"
```

5. **Verifikasi berkas privat yang diekstrak:** Cek sampel gambar/dokumen di
   `extracted/leave-attachments/`, `extracted/announcements/`, dan
   `extracted/school/` tidak rusak (ukuran > 0 byte dan header berkas valid via
   `file`).
6. **Bersihkan seluruh artefak latihan** segera setelah verifikasi selesai:

```bash
mysql -u root -p -e "DROP DATABASE IF EXISTS presensi_restore_drill;"
rm -rf /tmp/restore-drill
```

### 4.3 Templat Catatan Bukti Restore Drill

| Kolom                  | Isian                                        |
| ---------------------- | -------------------------------------------- |
| Tanggal latihan        | `[YYYY-MM-DD HH:MM WITA]`                    |
| Pelaksana              | `[Nama Pelaksana]`                           |
| Lingkungan sumber      | `[Staging / Produksi]`                       |
| Nama arsip ZIP         | `[YYYY-MM-DD-HH-MM-SS.zip]`                  |
| Ukuran arsip           | `[... MB]`                                   |
| Durasi unduh + ekstrak | `[... detik/menit]`                          |
| Durasi impor SQL       | `[... detik/menit]`                          |
| Verifikasi baris DB    | `[Lulus / Gagal — catat jumlah baris utama]` |
| Verifikasi lampiran    | `[Lulus / Gagal — sampel file dapat dibuka]` |
| Status akhir & catatan | `[Lulus / Perlu tindak lanjut]`              |

## 5. Checklist Uji Pasca-Deploy VPS

Lakukan seluruh pengujian berikut sebelum menyatakan sistem siap pakai:

- [ ] **Uji beban `k6` di staging (`NFR-PERF-01`):** Target 600 presensi dalam
      30 menit dengan `p95 < 2 detik`. Lihat panduan di `k6/README.md`.
- [ ] **Audit Lighthouse mobile (`NFR-PERF-02`):** Ukur halaman Beranda
      (`/beranda`, `PU-03`) dan Presensi (`/presensi`, `PU-04`) dengan target
      skor performa minimal `90`. Pantau dampak durasi splash screen pada sesi
      baru dan ukuran chunk JS utama.
- [ ] **Uji perangkat nyata (minimal 1 Android kelas bawah Chrome & 1 iPhone
      Safari iOS 16.4+):** - Tampilan safe-area (notch/home indicator) dan tata letak responsif pada
      lebar 320, 360, 390, 600, 768, 1024, 1280, 1440, hingga 1920 px
      (`NFR-RESP-01`). - Izin lokasi GPS, pembaruan jarak otomatis, dan izin kamera depan. - Kompresi foto surat izin pada halaman buat pengajuan. - Pemasangan ke Layar Utama (Add to Home Screen) dan pengiriman Web Push
      notifikasi (wajib diuji dari ikon Layar Utama pada iOS 16.4+). - Verifikasi header CSP aktif di DevTools tanpa galat blokir aset/peta.
- [ ] **Uji geofence di lokasi SMAN 6 Luwu Utara:** Uji presensi di dalam area
      dan di luar area setelah Super Admin menggambar polygon dasar.
- [ ] **Restore drill Cloudflare R2:** Minimal 1 kali lulus penuh dan dicatat
      pada tabel Bagian 4.3.
- [ ] **Catatan audit dependensi frontend:** Saat ini terdapat 4 temuan tingkat
      _moderate_ pada `npm audit` yang berasal dari rantai dependensi
      `workbox-build` (`vite-plugin-pwa`). Dependensi tersebut hanya berjalan
      saat proses build (bukan runtime produksi). **Jangan** menjalankan
      `npm audit fix --force` karena akan memicu _breaking downgrade_ paket.
