<?php

namespace App\Http\Middleware;

use App\Actions\BindDevice;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser membuang cookie paling lama 400 hari sesudah dipasang. Penanda perangkat dipasang ulang sekali sehari selama
 * aplikasi dipakai, supaya ponsel yang sama tidak tiba-tiba ditolak setahun lebih kemudian.
 */
class RenewDeviceCookie
{
    private const SESSION_KEY = 'device_cookie_renewed_on';

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->cookies->getString(BindDevice::COOKIE);
        $today = today()->toDateString();
        if ($token !== '' && $request->user() && $request->session()->get(self::SESSION_KEY) !== $today) {
            BindDevice::queueCookie($token);
            $request->session()->put(self::SESSION_KEY, $today);
        }

        return $next($request);
    }
}
