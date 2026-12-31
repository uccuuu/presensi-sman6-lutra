# Panduan Arsitektur dan Setup VPS — Presensi SMAN 6 Luwu Utara

Dokumen ini menjadi acuan penyiapan server VPS Ubuntu 24.04 LTS untuk lingkungan
**staging** dan **produksi** aplikasi Sistem Presensi SMAN 6 Luwu Utara. Seluruh
rincian konfigurasi diselaraskan dengan kode aktual repositori (Laravel 13,
Inertia 3 + React 19, `vite-plus`, zona waktu WITA `Asia/Makassar`).

## 1. Arsitektur Server dan Alur Trafik

```text
Pengguna (Chrome Android / Safari iOS / Desktop)
  |
  | HTTPS (TLS 1.2/1.3)
  v
Cloudflare DNS + Proxy (SSL/TLS: Full Strict)
  |
  | HTTPS (Cloudflare Origin Certificate)
  v
VPS Ubuntu 24.04 LTS (2 vCPU, 4 GB RAM, 60 GB SSD, region Indonesia)
  |-- Nginx (reverse proxy + aset statis /build/assets/*, /sw.js, /offline.html)
  |     |
  |     v
  |-- PHP 8.4-FPM + OPcache (Laravel 13 + Inertia 3 + SecurityHeaders CSP)
  |     |-- MySQL 8.4 LTS (127.0.0.1:3306, utf8mb4_unicode_ci)
  |     |-- Redis 7 (127.0.0.1:6379, client: predis -> queue, cache)
  |     |-- Disk privat: storage/app/private/ (tidak pernah disajikan langsung)
  |
  |-- Supervisor -> php artisan horizon (worker antrean Redis, panel /horizon)
  |-- Cron (tiap menit) -> php artisan schedule:run (WITA)
  |
  +---> Cloudflare R2 (backup terenkripsi harian 02:00 WITA, retensi 14 hari)
  +---> SMTP Email Unhas (notifikasi kegagalan backup)
  ^
  |
UptimeRobot (pantau HTTP GET /up -> notifikasi ke Yusuf & Efraim)
```

### Spesifikasi Target dan Pemisahan Lingkungan

| Komponen      | Ketentuan                                                                     |
| ------------- | ----------------------------------------------------------------------------- |
| VPS           | Ubuntu 24.04 LTS, 2 vCPU, 4 GB RAM, 60 GB SSD, lokasi server Indonesia        |
| Pemisahan     | Staging dan produksi wajib berbeda subdomain, direktori, database, dan prefix |
| Subdomain     | Produksi: `https://[DOMAIN_PRODUKSI]` ; Staging: `https://[DOMAIN_STAGING]`   |
| Pemantauan    | UptimeRobot memantau `/up` (`NFR-REL-02`); antrean dipantau lewat `/horizon`  |
| Zona waktu OS | `Asia/Makassar` (WITA), selaras dengan `config/app.php`                       |

Setel zona waktu sistem operasi sejak awal:

```bash
sudo timedatectl set-timezone Asia/Makassar
timedatectl
```

## 2. Instalasi Paket dan Ekstensi Wajib

### 2.1 PHP 8.4-FPM, Ekstensi Wajib, dan OPcache

Pasang PHP 8.4 dari PPA `ondrej/php` beserta seluruh ekstensi yang dibutuhkan
oleh Laravel 13, `intervention/image-laravel` (konversi swafoto dan gambar ke
WebP), `spatie/laravel-backup` (arsip ZIP terenkripsi), `spatie/simple-excel`,
`laravel/horizon`, dan `pdo_mysql`:

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y software-properties-common curl git unzip acl ufw fail2ban supervisor
sudo add-apt-repository -y ppa:ondrej/php
sudo apt update
sudo apt install -y \
    php8.4-fpm php8.4-cli php8.4-common \
    php8.4-mysql php8.4-gd php8.4-zip php8.4-intl php8.4-bcmath \
    php8.4-mbstring php8.4-curl php8.4-xml php8.4-opcache
```

Verifikasi ekstensi wajib dan dukungan WebP pada GD:

```bash
php -m | grep -E '^(bcmath|curl|dom|exif|fileinfo|gd|intl|mbstring|pcntl|pdo_mysql|posix|xml|zip|Zend OPcache)$'
php -r "var_dump(gd_info()['WebP Support'] ?? false);"
```

> **Catatan penting `composer.json`:** Berkas `composer.json` saat ini mem-pin
> `config.platform` untuk `ext-pcntl` dan `ext-posix` ke `8.5.0` agar proses
> pengembangan lokal di Windows tetap berjalan. Akibatnya, `composer install`
> tidak akan memperingatkan bila kedua ekstensi tersebut hilang di server.
> Pastikan `php -m` di VPS PHP 8.4 benar-benar menampilkan `pcntl` dan `posix`
> (biasanya terkompilasi bawaan di `php8.4-cli`/`php8.4-common`).

Aktifkan dan sesuaikan konfigurasi PHP-FPM (`/etc/php/8.4/fpm/conf.d/99-presensi.ini`):

```ini
expose_php = Off
memory_limit = 256M
upload_max_filesize = 8M
post_max_size = 12M
max_execution_time = 60
date.timezone = Asia/Makassar

opcache.enable = 1
opcache.enable_cli = 0
opcache.memory_consumption = 128
opcache.interned_strings_buffer = 16
opcache.max_accelerated_files = 20000
opcache.validate_timestamps = 0
opcache.revalidate_freq = 0
```

> Karena `opcache.validate_timestamps = 0`, muat ulang PHP-FPM (`sudo systemctl
> reload php8.4-fpm`) setiap selesai deploy agar perubahan kode PHP terbaca.

Bawaan Ubuntu hanya menyediakan 5 proses PHP dan 511 antrean, terlalu kecil saat
satu sekolah absen bersamaan. Ubah di `/etc/php/8.4/fpm/pool.d/www.conf`:

```ini
pm = static
pm.max_children = 20
pm.max_requests = 1000
listen.backlog = 4096
```

Ubah juga `worker_connections` Nginx (lihat awal `nginx-presensi.conf.example`) dan
`innodb_buffer_pool_size = 1G` di `mysqld.cnf`. Kapasitas terukur ada di bagian 7.

### 2.2 Composer, Node.js 24 LTS, dan `mysqldump`

- **Composer 2:** Pasang dari [getcomposer.org](https://getcomposer.org) ke
  `/usr/local/bin/composer`.
- **Node.js 24 LTS:** Diperlukan untuk menjalankan `npm ci` dan `npm run build`
  (`vp build` + `vite-plugin-pwa`) saat deploy.
- **Nginx:** `sudo apt install -y nginx` (template lengkap ada di
  `docs/deploy/nginx-presensi.conf.example`).
- **`mysqldump`:** Wajib tersedia dan kompatibel dengan MySQL 8.4 agar perintah
  `php artisan backup:run` berhasil melakukan dump dengan opsi
  `useSingleTransaction => true` (`config/database.php`). Verifikasi dengan:

```bash
which mysqldump && mysqldump --version
node -v && npm -v
composer --version
```

## 3. Pengaturan Dasar MySQL 8.4 dan Redis 7

### 3.1 MySQL 8.4 LTS

1. Pasang MySQL 8.4 LTS dari repositori resmi MySQL APT untuk Ubuntu 24.04 LTS
   (pastikan versi server dan `mysqldump` cocok).
2. Jalankan `sudo mysql_secure_installation`.
3. Pastikan MySQL hanya mendengarkan `127.0.0.1` (`bind-address = 127.0.0.1` di
   `/etc/mysql/mysql.conf.d/mysqld.cnf`).
4. Buat database dan pengguna terpisah untuk staging dan produksi dengan
   character set `utf8mb4` dan collation `utf8mb4_unicode_ci`:

```sql
CREATE DATABASE presensi_prod CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'presensi_prod'@'127.0.0.1' IDENTIFIED BY '[SANDI_DB_PRODUKSI_KUAT]';
GRANT ALL PRIVILEGES ON presensi_prod.* TO 'presensi_prod'@'127.0.0.1';
GRANT PROCESS ON *.* TO 'presensi_prod'@'127.0.0.1';

CREATE DATABASE presensi_staging CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'presensi_staging'@'127.0.0.1' IDENTIFIED BY '[SANDI_DB_STAGING_KUAT]';
GRANT ALL PRIVILEGES ON presensi_staging.* TO 'presensi_staging'@'127.0.0.1';
GRANT PROCESS ON *.* TO 'presensi_staging'@'127.0.0.1';

FLUSH PRIVILEGES;
```

> Hak `PROCESS` diperlukan agar `mysqldump` (dengan `useSingleTransaction`)
> dapat membaca metadata tablespace tanpa galat izin.

### 3.2 Redis 7

Pasang `redis-server` dan sunting `/etc/redis/redis.conf`:

```conf
bind 127.0.0.1 ::1
protected-mode yes
supervised systemd
requirepass [SANDI_REDIS_KUAT]
maxmemory 384mb
maxmemory-policy noeviction
```

Catatan penting:

- Gunakan `maxmemory-policy noeviction` agar antrean Horizon tidak terhapus
  diam-diam saat memori penuh.
- Jika staging dan produksi berada pada VPS yang sama, bedakan `REDIS_PREFIX`,
  `HORIZON_PREFIX`, `REDIS_DB`, dan `REDIS_CACHE_DB` di `.env` masing-masing
  agar cache dan antrean tidak bercampur.
- Mulai ulang Redis lalu verifikasi:

```bash
sudo systemctl restart redis-server
sudo systemctl enable redis-server
```

## 4. Variabel `.env` Staging dan Produksi

Jangan pernah menyalin `.env` lokal ke server dan jangan pernah menyimpan isi
`.env` asli di repositori. Salin dari `.env.production.example`, lalu isi semua nilai
`[..]`; arti tiap variabel:

| Variabel                                                                                                                        | Nilai Wajib / Aturan Pengisian                                                                                                                                                                                                                                         |
| ------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `APP_ENV`                                                                                                                       | `staging` atau `production`. Kritis: mematikan akses lokal `/horizon`; di `production`, `AppServiceProvider` memaksa `app.debug=false`, `URL::forceHttps()`, melarang perintah DB destruktif, dan mengaktifkan cek sandi bocor (`uncompromised`).                      |
| `APP_KEY`                                                                                                                       | Dihasilkan lewat `php artisan key:generate` di masing-masing server.                                                                                                                                                                                                   |
| `APP_DEBUG`                                                                                                                     | `false` (wajib di staging dan produksi).                                                                                                                                                                                                                               |
| `APP_URL`                                                                                                                       | `https://[DOMAIN_ANDA]` tanpa garis miring di akhir.                                                                                                                                                                                                                   |
| `TRUSTED_PROXIES`                                                                                                               | Daftar CIDR IP Cloudflare resmi (IPv4 dan IPv6) dipisah koma, ditambah `127.0.0.1` bila Nginx lokal meneruskan header proxy. **Jangan isi `*`**. `AppServiceProvider` membaca `config('app.trusted_proxies')` untuk memvalidasi `X-Forwarded-Proto` dan IP asli klien. |
| `DB_CONNECTION`                                                                                                                 | `mysql`.                                                                                                                                                                                                                                                               |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`                                                               | Kredensial MySQL 8.4 lokal (`127.0.0.1:3306`) sesuai lingkungan masing-masing.                                                                                                                                                                                         |
| `REDIS_CLIENT`                                                                                                                  | `predis` (wajib diisi eksplisit karena repo memakai `predis/predis`, sedangkan fallback `config/database.php` adalah `phpredis`).                                                                                                                                      |
| `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD`                                                                                    | `127.0.0.1`, `6379`, dan sandi Redis dari `/etc/redis/redis.conf`.                                                                                                                                                                                                     |
| `QUEUE_CONNECTION`                                                                                                              | `redis` (wajib agar Horizon memproses antrean Web Push dan notifikasi).                                                                                                                                                                                                |
| `CACHE_STORE`                                                                                                                   | `redis` (disarankan di staging dan produksi untuk rate limiter dan kunci pengingat harian).                                                                                                                                                                            |
| `SESSION_DRIVER`                                                                                                                | `database` (wajib: reset sandi dan reset perangkat memutus sesi lama lewat tabel `sessions`).                                                                                                                                                                          |
| `SESSION_SECURE_COOKIE`                                                                                                         | `true`, agar cookie sesi dan `device_token` hanya dikirim lewat HTTPS.                                                                                                                                                                                                 |
| `LOG_STACK`                                                                                                                     | `daily` (rotasi log harian, bukan `single`).                                                                                                                                                                                                                           |
| `LOG_LEVEL`                                                                                                                     | `warning` (atau `info` sementara saat investigasi di staging).                                                                                                                                                                                                         |
| `SEED_SUPER_ADMIN_USERNAME`, `SEED_SUPER_ADMIN_PASSWORD`                                                                        | Isi hanya saat seeding Super Admin pertama, lalu kosongkan dari `.env` setelah akun dibuat dan segera ganti sandi akun tersebut.                                                                                                                                       |
| `MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Konfigurasi SMTP akun email Unhas untuk notifikasi kegagalan backup (`BackupHasFailedNotification`, `UnhealthyBackupWasFoundNotification`, `CleanupHasFailedNotification`).                                                                                            |
| `BACKUP_NAME`                                                                                                                   | Nama unik per lingkungan, mis. `presensi-sman6-lutra-prod` atau `presensi-sman6-lutra-staging` (otomatis di-slug di `config/backup.php`).                                                                                                                              |
| `BACKUP_ARCHIVE_PASSWORD`                                                                                                       | **Wajib diisi dengan sandi panjang dan acak.** Jika dibiarkan kosong, enkripsi AES-256 arsip ZIP nonaktif diam-diam. Simpan salinan sandi ini secara aman di luar VPS (mis. password manager tim).                                                                     |
| `BACKUP_NOTIFICATION_EMAIL`                                                                                                     | Email penerima peringatan backup (mendukung beberapa alamat dipisah koma, mis. email Yusuf dan Efraim).                                                                                                                                                                |
| `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_REGION`, `R2_BUCKET`, `R2_ENDPOINT`, `R2_USE_PATH_STYLE_ENDPOINT`               | Kredensial Cloudflare R2 (`R2_REGION=auto`, `R2_USE_PATH_STYLE_ENDPOINT=false`, `R2_ENDPOINT=https://[ACCOUNT_ID].r2.cloudflarestorage.com`). Disk `r2` sudah disetel `'throw' => true` di `config/filesystems.php`.                                                   |
| `VAPID_SUBJECT`                                                                                                                 | Wajib berformat `mailto:[EMAIL_ADMIN_SEKOLAH]` atau `https://[DOMAIN_ANDA]` (divalidasi ketat oleh Safari iOS).                                                                                                                                                        |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`                                                                                         | Dibuat **sekali saja per lingkungan** via `php artisan webpush:vapid`. **Dilarang menjalankan ulang di produksi** yang sudah memiliki pelanggan aktif karena seluruh langganan notifikasi lama akan putus. Simpan cadangan privat di luar VPS.                         |
| `SCHOOL_NAME`, `SCHOOL_AGENCY`, `SCHOOL_ADDRESS`, `SCHOOL_CITY`, `SCHOOL_DISTRICT`                                              | Identitas resmi SMAN 6 Luwu Utara untuk halaman masuk dan kartu pelajar.                                                                                                                                                                                               |
| `SCHOOL_CARD_TITLE`                                                                                                             | Opsional. Variabel ini dibaca di `config/school.php` dengan bawaan `UPT SMAN 6 LUWU UTARA`. Tambahkan ke `.env` hanya bila judul kartu perlu diubah.                                                                                                                   |

Catatan zona waktu: `config/app.php` sudah mengunci `'timezone' =>
'Asia/Makassar'` (WITA), sehingga jadwal cron (`dailyAt`) dan pencatatan waktu
server otomatis mengikuti WITA.

## 5. Hardening Dasar Server

1. **Pengguna deploy non-root:** Buat pengguna khusus (mis. `deploy`) dengan
   akses `sudo` terbatas; jangan gunakan `root` untuk operasi harian.
2. **SSH key-only:** Sunting `/etc/ssh/sshd_config` lalu muat ulang `ssh`:
    - `PermitRootLogin no`
    - `PasswordAuthentication no`
    - `PubkeyAuthentication yes`
3. **Firewall UFW:**

```bash
sudo ufw default deny incoming
sudo ufw default allow outgoing
sudo ufw allow 22/tcp
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw enable
```

> Untuk keamanan lebih ketat di produksi, port `80` dan `443` dapat dibatasi
> hanya dari daftar CIDR resmi Cloudflare (`https://www.cloudflare.com/ips-v4`
> dan `https://www.cloudflare.com/ips-v6`) agar alamat IP asli VPS tidak bisa
> diakses langsung melewati Cloudflare.

4. **Fail2ban dan pembaruan keamanan otomatis:**

```bash
sudo systemctl enable --now fail2ban
sudo apt install -y unattended-upgrades
sudo dpkg-reconfigure -plow unattended-upgrades
```

5. **Kepemilikan dan izin direktori aplikasi:**

```bash
sudo chown -R deploy:www-data /var/www/presensi
sudo find /var/www/presensi -type d -exec chmod 755 {} \;
sudo find /var/www/presensi -type f -exec chmod 644 {} \;
sudo chgrp -R www-data /var/www/presensi/storage /var/www/presensi/bootstrap/cache
sudo chmod -R 775 /var/www/presensi/storage /var/www/presensi/bootstrap/cache
sudo chmod 640 /var/www/presensi/.env
```

Pastikan direktori privat yang dibutuhkan backup (`storage/app/private/school`,
`storage/app/private/announcements`, `storage/app/private/leave-attachments`)
dibuat sejak awal agar perintah `backup:run` tidak gagal karena folder sumber
belum ada:

```bash
mkdir -p /var/www/presensi/storage/app/private/{leave-attachments,announcements,school,selfies,avatars}
```

## 6. Pemantauan Uptime dan Antrean

- **Uptime (`NFR-REL-02`):** Daftarkan monitor HTTPS di UptimeRobot (interval 5
  menit) ke `https://[DOMAIN_PRODUKSI]/up`. Endpoint `/up` terdaftar bawaan di
  `bootstrap/app.php` dan sudah terlindungi middleware global `SecurityHeaders`.
  Arahkan notifikasi gangguan ke alamat email/kanal Yusuf dan Efraim.
- **Antrean Horizon:** Pantau pekerjaan latar belakang (pengiriman Web Push,
  notifikasi pengumuman, dan antrean email) melalui `https://[DOMAIN_ANDA]/horizon`.
  Gate `viewHorizon` di `app/Providers/HorizonServiceProvider.php` membatasi
  akses hanya untuk akun dengan peran `super_admin` selama `APP_ENV` bukan
  `local`.
- **Worker & Cron:** Pasang konfigurasi Supervisor dan crontab mengikuti
  `docs/deploy/supervisor-horizon.conf.example`.

## 7. Kapasitas Terukur

Uji beban 31 Desember 2026 di mesin 2 vCPU dan 8 GB RAM (pembuat beban berjalan di
mesin yang sama): PHP 8.4 dengan OPcache (FrankenPHP, 20 thread), MariaDB 10.11, Redis,
dan Nginx, berisi
999 akun dan data satu tahun (199 ribu status harian, 359 ribu presensi, 364 ribu
sholat). Tiap pengguna membuka beranda, membuka halaman presensi, mengirim swafoto,
lalu kembali ke beranda.

| Keadaan                              | Hasil                                                                |
| ------------------------------------ | -------------------------------------------------------------------- |
| 995 orang absen dalam 90 detik       | Semua tercatat, 95% permintaan di bawah 0,9 detik, terlama 1,2 detik |
| 995 orang absen dalam 60 detik       | Semua tercatat, 95% permintaan di bawah 2,7 detik, terlama 2,9 detik |
| 995 orang absen dalam 3 detik        | Semua tercatat, separuh permintaan di atas 5 detik, terlama 19 detik |
| 999 orang masuk (login) pertama kali | Sekitar 9 orang per detik, selesai kurang dari 2 menit               |
| Pengumuman ke semua pengguna         | Terkirim 1 detik, diterima semua dalam 11 detik                      |

Bila sekolah nanti lebih ramai dari ini, tambah vCPU lebih dulu; pemakaian memori dan
database masih longgar. Hasil ini tidak berlaku untuk `php artisan serve` di laptop,
yang melayani satu permintaan pada satu waktu.
