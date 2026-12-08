<?php

# [BACKEND] Middleware proteksi rute panel admin agar hanya admin berstatus aktif yang boleh masuk

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    # Pastikan pengguna memiliki role `admin` sekaligus status akun `aktif`, jika tidak balas 403
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user?->isAdmin() && $user->isActive(), 403);

        return $next($request);
    }
}
