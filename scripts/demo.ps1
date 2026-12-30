# Uji coba SIMANEM oleh pihak sekolah dari laptop ini, lewat https://simanem.loca.lt, sampai jam tertentu.
#
#   powershell -ExecutionPolicy Bypass -File scripts\demo.ps1            # sampai 18.00
#   powershell -ExecutionPolicy Bypass -File scripts\demo.ps1 -Sampai 16  # sampai 16.00
#   powershell -ExecutionPolicy Bypass -File scripts\demo.ps1 -Cloudflare # Cloudflare: lebih stabil, link acak
#
# -Cloudflare memakai cloudflared (harus sudah terpasang) dan tidak punya halaman sandi tunnel. Linknya acak dan
# berganti tiap dijalankan; bungkus dengan link pendek tetap (misalnya s.id/simanem) lalu ubah tujuannya tiap hari.
#
# Yang dilakukan: memakai .env.demo selama demo (dibuat sekali dari .env.demo.example dengan APP_KEY, VAPID, dan
# database .env laptop), build ulang aplikasi, membuka batas 50 perangkat untuk akun uji, menyalakan server, jadwal
# harian, antrean, dan tunnel, lalu pada jamnya mematikan semuanya, mengembalikan .env laptop, dan batas perangkat
# akun uji ke 1. Menekan Ctrl+C juga menutup demo dengan rapi.
param(
    [int] $Sampai = 18,
    [string] $Nama = 'simanem',
    [switch] $Cloudflare
)

$ErrorActionPreference = 'Stop'
Set-Location (Split-Path $PSScriptRoot -Parent)

if (-not (Test-Path .env)) { throw '.env laptop tidak ditemukan.' }

# .env.demo dibuat sekali; nilai rahasia diambil dari .env laptop supaya akun dan sandi awal tetap terbaca.
if (-not (Test-Path .env.demo)) {
    $laptop = @{}
    foreach ($line in Get-Content .env) {
        if ($line -match '^\s*([A-Z0-9_]+)\s*=(.*)$') { $laptop[$Matches[1]] = $Matches[2] }
    }
    if (-not $laptop['APP_KEY']) { throw 'APP_KEY di .env laptop kosong. Isi dulu sebelum demo.' }
    $copy = 'APP_KEY', 'VAPID_SUBJECT', 'VAPID_PUBLIC_KEY', 'VAPID_PRIVATE_KEY', 'DB_DATABASE'
    $demo = foreach ($line in Get-Content .env.demo.example) {
        if ($line -match '^([A-Z0-9_]+)=' -and $copy -contains $Matches[1] -and $laptop.ContainsKey($Matches[1])) {
            "$($Matches[1])=$($laptop[$Matches[1]])"
        } else { $line }
    }
    if ($laptop.ContainsKey('DB_DATABASE') -and -not ($demo -match '^DB_DATABASE=')) { $demo += "DB_DATABASE=$($laptop['DB_DATABASE'])" }
    $demo = $demo -replace '^APP_URL=.*$', "APP_URL=https://$Nama.loca.lt"
    [IO.File]::WriteAllLines((Join-Path (Get-Location) '.env.demo'), [string[]] $demo) # UTF-8 tanpa BOM
    Write-Host '.env.demo dibuat dari .env.demo.example.'
}

$akhir = (Get-Date).Date.AddHours($Sampai)
if ($akhir -le (Get-Date)) { throw "Sudah lewat jam $Sampai.00. Pakai -Sampai dengan jam yang belum lewat." }

Copy-Item .env .env.sebelum-demo -Force
$proses = @()
try {
    Copy-Item .env.demo .env -Force
    php artisan optimize:clear | Out-Null
    php artisan migrate --force
    npm run build
    if ($LASTEXITCODE -ne 0) { throw 'npm run build gagal.' }
    php artisan simanem:akun-uji --tanpa-buat --perangkat=50 | Out-Null
    Write-Host 'Akun uji: batas 50 perangkat, kunci salah sandi dibuka.'

    if ($Cloudflare) {
        if (-not (Get-Command cloudflared -ErrorAction SilentlyContinue)) { throw 'cloudflared belum terpasang: winget install Cloudflare.cloudflared' }
        # cloudflared menulis link acaknya ke stderr; ambil dari berkas log, lalu jadikan APP_URL selama demo.
        $log = Join-Path $env:TEMP 'simanem-cloudflared.log'
        Remove-Item $log -ErrorAction SilentlyContinue
        $proses += Start-Process cloudflared -ArgumentList 'tunnel --no-autoupdate --url http://localhost:8000' -PassThru -NoNewWindow -RedirectStandardError $log
        $link = $null
        for ($i = 0; $i -lt 60 -and -not $link; $i++) {
            Start-Sleep -Seconds 1
            if (Test-Path $log) {
                $found = Select-String -Path $log -Pattern 'https://[a-z0-9-]+\.trycloudflare\.com' | Select-Object -First 1
                if ($found) { $link = $found.Matches[0].Value }
            }
        }
        if (-not $link) { throw "Link Cloudflare tidak muncul dalam 60 detik. Cek koneksi internet; log: $log" }
        $env_ = (Get-Content .env) -replace '^APP_URL=.*$', "APP_URL=$link"
        [IO.File]::WriteAllLines((Join-Path (Get-Location) '.env'), [string[]] $env_) # UTF-8 tanpa BOM
        php artisan config:clear | Out-Null
    }

    $proses += Start-Process php -ArgumentList 'artisan serve --port=8000' -PassThru -NoNewWindow
    $proses += Start-Process php -ArgumentList 'artisan schedule:work' -PassThru -NoNewWindow
    $proses += Start-Process php -ArgumentList 'artisan queue:work --tries=3' -PassThru -NoNewWindow

    Write-Host ''
    if ($Cloudflare) {
        Write-Host "Link        : $link"
        Write-Host '              Tempel ke link pendek tetap (misalnya s.id/simanem). Tanpa sandi tunnel.'
    } else {
        $proses += Start-Process npx.cmd -ArgumentList "--yes localtunnel --port 8000 --subdomain $Nama" -PassThru -NoNewWindow
        Start-Sleep -Seconds 8
        try {
            $sandi = (Invoke-WebRequest https://loca.lt/mytunnelpassword -UseBasicParsing).Content.Trim()
        } catch {
            $sandi = '(gagal diambil; buka https://loca.lt/mytunnelpassword di browser laptop ini)'
        }
        Write-Host "Link        : https://$Nama.loca.lt  (pastikan baris 'your url is' di atas sama)"
        Write-Host "Sandi tunnel: $sandi"
    }
    Write-Host "Demo ditutup otomatis pukul $($akhir.ToString('HH.mm')). Tekan Ctrl+C untuk menutup lebih awal."
    Write-Host 'Jangan biarkan laptop sleep dan jangan tutup jendela ini.'

    while ((Get-Date) -lt $akhir) {
        Start-Sleep -Seconds 30
        foreach ($p in $proses) {
            if ($p.HasExited) { Write-Warning "Proses $($p.Id) berhenti sendiri. Tutup demo (Ctrl+C) lalu jalankan ulang skrip ini." }
        }
    }
} finally {
    Write-Host 'Menutup demo...'
    $ErrorActionPreference = 'Continue'
    foreach ($p in $proses) { if (-not $p.HasExited) { taskkill /PID $p.Id /T /F | Out-Null } }
    Copy-Item .env.sebelum-demo .env -Force
    Remove-Item .env.sebelum-demo
    php artisan optimize:clear | Out-Null
    php artisan simanem:akun-uji --tanpa-buat --perangkat=1 | Out-Null
    Write-Host 'Demo ditutup: link mati, .env laptop dikembalikan, batas perangkat akun uji kembali 1.'
}
