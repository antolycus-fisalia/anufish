<?php

# [BACKEND] Middleware web untuk menerapkan pilihan bahasa (id/en) yang tersimpan di session pengguna

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    # Baca locale dari session (validasi hanya id atau en, bawaan: id) sebelum controller berjalan
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get('locale', 'id');
        app()->setLocale(in_array($locale, ['id', 'en'], true) ? $locale : 'id');

        return $next($request);
    }
}
