<?php

# [BACKEND] Middleware global keamanan HTTP: CSP berbasis nonce, anti-clickjacking, HSTS, dan anti-cache

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    # Buat nonce CSP baru per request untuk Vite lalu terapkan seluruh header keamanan pada respons
    public function handle(Request $request, Closure $next): Response
    {
        # Hasilkan nonce unik setiap request (termasuk pada worker jangka panjang)
        Vite::useCspNonce();

        return $this->apply($request, $next($request));
    }

    # Pasang header keamanan HTTP standar, Content-Security-Policy (non-local), dan HSTS (HTTPS)
    public function apply(Request $request, Response $response): Response
    {
        # Header pertahanan dasar: cegah MIME sniffing, clickjacking, kebocoran referrer, dan info versi PHP
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->remove('X-Powered-By');
        # Cegah cache browser/proxy menyimpan data dinamis, token CSRF, dan error validasi pengguna
        $response->headers->set('Cache-Control', 'no-store, private');

        # Terapkan Content-Security-Policy ketat di luar environment local (izinkan nonce Vite & eval Alpine.js)
        if (! app()->environment('local')) {
            $nonce = Vite::cspNonce();
            $scripts = "'self' 'unsafe-eval'".($nonce ? " 'nonce-{$nonce}'" : '');
            $response->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "script-src {$scripts}",
                "script-src-attr 'none'",
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' https: data: blob:",
                "font-src 'self' data:",
                "connect-src 'self'",
                "media-src 'self' blob:",
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'self'",
            ]));
        }

        # Aktifkan HSTS selama 1 tahun hanya bila request diterima melalui koneksi HTTPS
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
