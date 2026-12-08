<?php

# [BACKEND] Controller halaman detail satu artikel komunitas berstatus disetujui (Web & API)

namespace App\Http\Controllers;

use App\Models\Artikel;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicArticleDetailController extends Controller
{
    # Tampilkan detail artikel publik berdasarkan ID; kembalikan 404 jika belum disetujui atau tidak ada
    public function show(Request $request, string $artikel): View|JsonResponse
    {
        # Ambil artikel beserta nama penulisnya hanya jika statusnya sudah disetujui
        $article = Artikel::query()
            ->with('user:id,name')
            ->where('status', 'disetujui')
            ->whereKey($artikel)
            ->firstOrFail();

        # Kembalikan JSON untuk klien API
        if ($request->expectsJson()) {
            return response()->json(['data' => $article]);
        }

        # Render halaman detail artikel sembari menyimpan nomor halaman daftar asal (page >= 2)
        return view('pages.article.public.show', [
            'article' => $article,
            'listPage' => filter_var($request->query('page'), FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 2],
            ]) ?: null,
        ]);
    }
}
