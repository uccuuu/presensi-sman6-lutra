<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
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
        }
    }

    /**
     * Abilities that follow the access matrix in SRS section 4.
     */
    protected function configureGates(): void
    {
        // Area dasar hanya Super Admin; perluasan juga Kepala Sekolah (FR-AREA-01, FR-AREA-03, FR-AREA-05).
        Gate::define('draw-area', fn (User $user) => $user->hasRole(Role::SuperAdmin->value));
        // Jadwal, pengaturan, kalender, dan kelas kegiatan dikelola Admin.
        // Data, akun, dan perangkat dikelola Super Admin dan Admin.
        Gate::define('manage-accounts', fn (User $user) => $user->hasAnyRole([Role::SuperAdmin->value, Role::Admin->value]));
        Gate::define('manage-school', fn (User $user) => $user->hasRole(Role::Admin->value));
        Gate::define('attend', fn (User $user) => $user->hasAnyRole([Role::Guru->value, Role::WaliKelas->value, Role::Pegawai->value, Role::Siswa->value]));
        Gate::define('adjust-area', fn (User $user) => $user->hasAnyRole([Role::SuperAdmin->value, Role::KepalaSekolah->value]));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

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
