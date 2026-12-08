<?php

# [BACKEND] Controller halaman beranda (homepage) pengguna dan ringkasan artikel terbaru (Web & API)

namespace App\Http\Controllers;

use App\Http\Requests\FishQueryRequest;
use App\Models\Artikel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class HomeController extends Controller
{
    # Tampilkan beranda berisi artikel komunitas terbaru, atau alihkan pencarian cepat ke halaman Jelajahi Ikan
    public function __invoke(FishQueryRequest $request): View|RedirectResponse|JsonResponse
    {
        $query = $request->validated();

        # Jika user mengetik kata kunci pencarian ikan dari kotak cari beranda, redirect ke /fish
        if ($request->filled('q') && ! $request->expectsJson()) {
            return to_route('fish.index', $query);
        }

        # Ambil 1 artikel komunitas terbaru yang berstatus disetujui untuk ditampilkan sebagai sorotan
        $latestArticle = Artikel::query()
            ->where('status', 'disetujui')
            ->latest('created_at')
            ->orderByDesc('id')
            ->first(['id', 'judul', 'kategori']);

        # Kembalikan JSON untuk endpoint API /api/v1/home
        if ($request->expectsJson()) {
            return response()->json(['data' => ['latest_article' => $latestArticle]]);
        }

        # Render tampilan Blade halaman beranda
        return view('pages.dashboard.index', ['latestArticle' => $latestArticle]);
    }
}
