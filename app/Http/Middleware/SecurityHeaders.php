<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan untuk semua respons web:
 * - CSP dengan nonce: skrip sisipan (mis. iklan judi online lewat XSS) tidak bisa jalan, dan halaman
 *   tidak bisa dimuat di bingkai situs lain (clickjacking pada admin).
 * - noindex: mesin pencari tidak mengindeks aplikasi internal, jadi halaman sisipan tidak ikut terindeks.
 * - HSTS di production agar sesi tidak bisa disadap lewat HTTP.
 */
class SecurityHeaders
{
    /** Ubin peta Leaflet (satelit Esri dan OpenStreetMap). */
    private const MAP_TILES = 'https://server.arcgisonline.com https://tile.openstreetmap.org';

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $headers = $response->headers;
        $headers->remove('X-Powered-By');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=(), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->set('X-Robots-Tag', 'noindex, nofollow');

        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', $this->policy($nonce));
        }

        if (app()->isProduction() && $request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function policy(string $nonce): string
    {
        // Server dev Vite (npm run dev) memuat skrip dan websocket dari origin lain.
        $dev = Vite::isRunningHot() ? ' '.rtrim((string) file_get_contents(public_path('hot'))).' ws: wss:' : '';

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'{$dev}",
            "style-src 'self' 'unsafe-inline'{$dev}",
            "img-src 'self' data: blob: ".self::MAP_TILES,
            "font-src 'self' data:{$dev}",
            "connect-src 'self'{$dev}",
            "media-src 'self' blob:",
            "worker-src 'self'",
            "manifest-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}
