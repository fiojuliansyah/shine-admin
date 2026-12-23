<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan standar untuk semua respons:
 * - anti clickjacking (halaman tidak bisa di-iframe situs lain),
 * - browser tidak menebak jenis file (cegah file upload dijalankan sebagai script),
 * - HSTS saat HTTPS (paksa HTTPS), referrer & izin perangkat dibatasi,
 * - jejak versi server/PHP dihapus.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(self), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        // Batasi framing ke domain sendiri juga lewat CSP (browser modern)
        $headers->set('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'");

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $headers->remove('X-Powered-By');
        $headers->remove('Server');
        header_remove('X-Powered-By');

        return $response;
    }
}
