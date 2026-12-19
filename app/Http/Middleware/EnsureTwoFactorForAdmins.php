<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Super Admin dan Admin wajib mengaktifkan 2FA sebelum memakai aplikasi (FR-AUTH-04). */
class EnsureTwoFactorForAdmins
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user
            && $user->hasAnyRole([Role::SuperAdmin->value, Role::Admin->value])
            && ! $user->hasEnabledTwoFactorAuthentication()
            && ! $request->routeIs('security.edit', 'two-factor.*', 'password.*', 'user-password.update', 'logout')) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => 'Aktifkan autentikasi dua langkah untuk melanjutkan.']);

            return redirect()->route('security.edit');
        }

        return $next($request);
    }
}
