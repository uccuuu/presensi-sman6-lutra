<?php

namespace App\Actions;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Satu akun satu perangkat (FR-AUTH-05, FR-AUTH-06).
 *
 * Token perangkat disimpan di cookie httpOnly terenkripsi; server hanya menyimpan hash sha256-nya.
 */
class BindDevice
{
    public const COOKIE = 'device_token';

    public function __invoke(Request $request, User $user): void
    {
        // Fortify memanggil callback login dua kali per permintaan; pakai token yang sudah dibuat sebelumnya.
        $token = (string) ($request->attributes->get(self::COOKIE) ?? $request->cookie(self::COOKIE));
        $device = $token !== '' ? $user->devices()->where('token_hash', hash('sha256', $token))->first() : null;

        if ($device) {
            $device->update(['last_used_at' => now()]);

            return;
        }

        $token = $token !== '' ? $token : Str::random(64);
        // Super Admin dan Admin mengelola sistem dari beberapa perangkat dan tidak melakukan presensi, jadi tanpa batas.
        $limited = ! $user->hasAnyRole([Role::SuperAdmin->value, Role::Admin->value]);
        DB::transaction(function () use ($request, $user, $token, $limited) {
            // Baris akun dikunci: dua perangkat yang masuk bersamaan tidak bisa sama-sama lolos batas perangkat.
            User::whereKey($user->id)->lockForUpdate()->first();

            if ($limited && $user->devices()->count() >= $user->device_limit) {
                throw ValidationException::withMessages([
                    'username' => 'Akun ini sudah terdaftar di perangkat lain. Hubungi admin sekolah untuk mereset perangkat.',
                ]);
            }

            $user->devices()->create([
                'token_hash' => hash('sha256', $token),
                'label' => Str::limit((string) $request->userAgent(), 250, ''),
                'last_used_at' => now(),
            ]);
        });

        $request->attributes->set(self::COOKIE, $token);
        self::queueCookie($token);
    }

    /** 400 hari: umur terpanjang yang diizinkan browser; diperpanjang terus oleh RenewDeviceCookie. */
    public static function queueCookie(string $token): void
    {
        Cookie::queue(self::COOKIE, $token, 60 * 24 * 400, httpOnly: true, sameSite: 'lax');
    }
}
