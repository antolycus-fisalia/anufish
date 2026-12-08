<?php

# [BACKEND] Middleware khusus grup rute API untuk memaksa respons JSON, bahasa, dan header no-store

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiContext
{
    # Paksa header Accept JSON, atur locale dari Accept-Language (id/en), dan nonaktifkan cache respons API
    public function handle(Request $request, Closure $next): Response
    {
        # Pastikan controller & exception handler selalu membalas dalam format JSON
        $request->headers->set('Accept', 'application/json');
        # Pilih bahasa respons berdasarkan header Accept-Language (bawaan: id)
        app()->setLocale($request->getPreferredLanguage(['id', 'en']) ?? 'id');

        # Jalankan request lalu pasang header Cache-Control privat agar data API tidak di-cache perantara
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
