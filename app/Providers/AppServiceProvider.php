<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureGates();
        $this->configureProxies();
        $this->logAdminLogins();
    }

    /**
     * Setiap login akun pengelola (Super Admin, Admin, Kepala Sekolah) tercatat beserta IP dan perangkatnya
     * di Riwayat aktivitas, supaya login asing (mis. sandi bocor lewat phishing) cepat ketahuan.
     */
    protected function logAdminLogins(): void
    {
        Event::listen(Login::class, function (Login $event) {
            $user = $event->user;
            if (! $user instanceof User || ! $user->hasAnyRole([Role::SuperAdmin->value, Role::Admin->value, Role::KepalaSekolah->value])) {
                return;
            }

            activity('keamanan')->causedBy($user)->performedOn($user)
                ->withProperties(['ip' => request()->ip(), 'perangkat' => substr((string) request()->userAgent(), 0, 250)])
                ->log("{$user->name} masuk");
        });
    }

    /**
     * Percayai hanya proxy yang disebut di TRUSTED_PROXIES; kosong berarti tidak ada,
     * agar X-Forwarded-For dan X-Forwarded-Proto tidak bisa dipalsukan pengguna langsung.
     */
    protected function configureProxies(): void
    {
        $proxies = (string) config('app.trusted_proxies');

        if ($proxies !== '') {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
            // Hanya IP dan https. X-Forwarded-Host dikirim utuh oleh Cloudflare dari pengunjung, jadi bila dipercaya
            // siapa pun bisa membuat aplikasi mengarahkan ke domain lain.
            TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        }
    }

    /** Hak akses sesuai matriks SRS bagian 4. */
    protected function configureGates(): void
    {
        // Area dasar dan perluasannya: Super Admin dan Kepala Sekolah (FR-AREA-01, FR-AREA-03, FR-AREA-05).
        Gate::define('manage-area', fn (User $user) => $user->hasAnyRole([Role::SuperAdmin->value, Role::KepalaSekolah->value]));
        // Data, akun, dan perangkat: Super Admin dan Admin. Jadwal, pengaturan, kalender, dan kegiatan: Admin.
        Gate::define('manage-accounts', fn (User $user) => $user->hasAnyRole([Role::SuperAdmin->value, Role::Admin->value]));
        Gate::define('manage-school', fn (User $user) => $user->hasRole(Role::Admin->value));
        // Pengumuman ke semua, jenjang, atau kelas (FR-ANN-01). Sasaran kegiatan: tanpa OSIS; pembina hanya kegiatannya.
        Gate::define('announce', fn (User $user) => $user->hasAnyRole([Role::Admin->value, Role::KepalaSekolah->value, Role::Guru->value, Role::Osis->value]));
        Gate::define('attend', fn (User $user) => $user->hasAnyRole(Role::ATTENDEES));
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        if (app()->isProduction()) {
            // Halaman debug membocorkan isi .env (sandi database), jadi tidak bisa menyala di production walau salah atur.
            config(['app.debug' => false]);
            URL::forceHttps();
        }

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Sandi buatan pengguna mudah diingat (guru dan siswa), tetap menolak sandi pasaran yang pernah bocor.
        Password::defaults(fn (): Password => app()->isProduction()
            ? Password::min(8)->letters()->numbers()->uncompromised()
            : Password::min(8)->letters()->numbers(),
        );
    }
}
