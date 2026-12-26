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
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        // Akun nonaktif (lulus, pindah, dinonaktifkan admin) tidak bisa login.
        // Akun dikunci 1 jam setelah 10 kali salah sandi dari perangkat mana pun (sandi awal hanya 2 angka acak).
        Fortify::authenticateUsing(function (Request $request) {
            $username = $request->string(Fortify::username())->lower()->value();
            $lockKey = 'gagal-masuk:'.$username;

            if (RateLimiter::tooManyAttempts($lockKey, 10)) {
                throw ValidationException::withMessages([
                    Fortify::username() => 'Akun dikunci sementara karena terlalu banyak salah sandi. Coba lagi dalam '.ceil(RateLimiter::availableIn($lockKey) / 60).' menit atau hubungi admin.',
                ]);
            }

            $user = User::where('username', $username)->first();

            if (! $user || ! $user->is_active || ! Hash::check($request->string('password')->value(), $user->password)) {
                RateLimiter::hit($lockKey, 3600);

                return null;
            }

            RateLimiter::clear($lockKey);

            app(BindDevice::class)($request, $user);

            return $user;
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
