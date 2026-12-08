<?php

# [BACKEND] Controller daftar artikel komunitas yang telah disetujui untuk dibaca seluruh pengguna

namespace App\Http\Controllers;

use App\Models\Artikel;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicArticleController extends Controller
{
    # Ambil daftar artikel berstatus disetujui beserta nama penulisnya (10 per halaman, Web & API)
    public function index(Request $request): View|JsonResponse
    {
        # Query kolom yang dibutuhkan saja untuk artikel disetujui dari yang terbaru
        $artikel = Artikel::query()
            ->with('user:id,name')
            ->select([
                'id',
                'user_id',
                'judul',
                'kategori',
                'isi',
                'gambar',
                'status',
                'created_at',
            ])
            ->where('status', 'disetujui')
            ->latest('created_at')
            ->orderByDesc('id')
            ->paginate(10);

        # Kembalikan JSON untuk request REST API
        if ($request->expectsJson()) {
            return response()->json($artikel);
        }

        # Render halaman Blade daftar artikel publik
        return view('pages.article.public.index', [
            'artikel' => $artikel,
        ]);
    }
}
