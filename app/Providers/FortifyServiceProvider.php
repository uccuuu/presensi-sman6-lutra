<?php

namespace App\Providers;

use App\Actions\BindDevice;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    private const DUMMY_HASH = '$2y$12$whTjtZiVuKEf2HPb36L1LuI7ciD38cJgO/1pZGAyBXhBho2LaIgHa';

    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    private function configureActions(): void
    {
        // Akun nonaktif (lulus, pindah, dinonaktifkan admin) tidak bisa login.
        // Akun dikunci 1 jam setelah 10 kali salah sandi dari IP mana pun (sandi awal hanya 2 angka acak).
        Fortify::authenticateUsing(function (Request $request) {
            $username = $request->string(Fortify::username())->lower()->value();
            $user = User::where('username', $username)->first();
            $ownDevice = $user?->ownsDevice($request->cookies->getString(BindDevice::COOKIE)) ?? false;
            $lockKey = User::lockKey($username, $ownDevice);

            if (RateLimiter::tooManyAttempts($lockKey, 10)) {
                throw ValidationException::withMessages([
                    Fortify::username() => 'Akun dikunci sementara karena terlalu banyak salah sandi. Coba lagi dalam '.ceil(RateLimiter::availableIn($lockKey) / 60).' menit atau hubungi admin.',
                ]);
            }

            // Username yang tidak ada tetap menghitung hash, supaya lama jawaban tidak membocorkan username mana yang terdaftar.
            $passwordMatches = Hash::check($request->string('password')->value(), $user->password ?? self::DUMMY_HASH);
            if (! $user || ! $user->is_active || ! $passwordMatches) {
                RateLimiter::hit($lockKey, 3600);

                return null;
            }

            RateLimiter::clear($lockKey);

            app(BindDevice::class)($request, $user);

            return $user;
        });
    }

    private function configureViews(): void
    {
        Fortify::loginView(function (Request $request) {
            Inertia::clearHistory();

            return Inertia::render('auth/login', ['status' => $request->session()->get('status')]);
        });

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            // Pembatas berjalan sebelum validasi, jadi isian bukan teks harus aman di sini.
            $username = is_string($request->input(Fortify::username())) ? $request->input(Fortify::username()) : '';
            $throttleKey = Str::transliterate(Str::lower($username).'|'.$request->ip());

            return [
                Limit::perMinute(5)->by($throttleKey),
                // Satu percobaan masuk memakai sekitar 0,25 detik CPU (bcrypt). Tanpa batas ini satu laptop bisa memacetkan
                // server dengan username acak; 200 masih cukup untuk satu sekolah yang masuk bersamaan lewat satu Wi-Fi.
                Limit::perMinute(200)->by($request->ip()),
            ];
        });
    }
}
