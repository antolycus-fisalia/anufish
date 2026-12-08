<?php

# [BACKEND] Controller dashboard admin untuk menampilkan ringkasan statistik artikel dan pengguna

namespace App\Http\Controllers;

use App\Models\Artikel;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    # Hitung agregasi jumlah artikel per status, 3 artikel pending terbaru, dan jumlah user per status
    public function index(Request $request): View|JsonResponse
    {
        # Hitung total artikel dikelompokkan berdasarkan status moderasi
        $articleCounts = Artikel::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        # Ambil maksimal 3 artikel terbaru berstatus menunggu untuk pratinjau antrean dashboard
        $pendingArticles = Artikel::query()
            ->with('user:id,name')
            ->where('status', 'menunggu')
            ->latest()
            ->orderByDesc('id')
            ->limit(3)
            ->get(['id', 'judul', 'user_id', 'created_at']);

        # Hitung total pengguna dikelompokkan berdasarkan status akun (aktif/nonaktif)
        $userCounts = User::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        # Kembalikan JSON untuk endpoint API /api/v1/admin/dashboard
        if ($request->expectsJson()) {
            return response()->json(['data' => [
                'article_counts' => $articleCounts,
                'pending_articles' => $pendingArticles,
                'user_counts' => $userCounts,
            ]]);
        }

        # Render halaman Blade dashboard admin
        return view('pages.admin.dashboard', [
            'articleCounts' => $articleCounts,
            'pendingArticles' => $pendingArticles,
            'userCounts' => $userCounts,
        ]);
    }
}
