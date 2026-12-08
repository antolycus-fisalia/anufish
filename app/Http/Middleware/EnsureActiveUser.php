<?php

# [BACKEND] Middleware proteksi rute agar pengguna yang akunnya nonaktif/diblokir ditolak (HTTP 403)

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    # Tolak request dengan 403 Forbidden jika user tidak login atau status akunnya bukan `aktif`
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->isActive(), 403, __('Akun tidak aktif atau diblokir.'));

        return $next($request);
    }
}
