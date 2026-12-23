<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan standar untuk semua halaman & API (anti-clickjacking, anti-MIME sniffing,
 * HSTS di HTTPS, dan Content-Security-Policy).
 *
 * Semua aset (Tailwind hasil build, Font Awesome, Chart.js, html2pdf, font) disajikan dari server
 * sendiri, jadi CSP hanya mengizinkan 'self'. 'unsafe-inline' masih perlu karena halaman memakai
 * <script>/<style> inline dan atribut onclick. Jangan menambah host CDN: simpan pustaka baru di public/vendor.
 */
class SecurityHeaders
{
    protected const CSP = [
        "default-src 'self'",
        "script-src 'self' 'unsafe-inline'",
        "style-src 'self' 'unsafe-inline'",
        "font-src 'self' data:",
        "img-src 'self' data: blob:",
        "connect-src 'self'",
        "frame-ancestors 'self'",
        "base-uri 'self'",
        "form-action 'self'",
        "object-src 'none'",
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (function_exists('header_remove')) {
            header_remove('X-Powered-By');
        }

        $headers = $response->headers;
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if (config('security.csp', true)) {
            $headers->set('Content-Security-Policy', implode('; ', self::CSP));
        }

        // HSTS hanya berlaku lewat HTTPS. Di balik reverse proxy, atur trustProxies agar terdeteksi.
        if ($request->isSecure() && config('security.hsts', true)) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
