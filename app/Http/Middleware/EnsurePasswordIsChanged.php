<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Akun baru wajib mengganti kata sandi bawaan sebelum membuka halaman lain (FR-AUTH-03). */
class EnsurePasswordIsChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password
            && ! $request->routeIs('password.change', 'user-password.update', 'logout')) {
            return redirect()->route('password.change');
        }

        return $next($request);
    }
}
