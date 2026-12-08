<?php

# [BACKEND] Controller aksi moderasi admin untuk menyetujui (approve), menolak (reject), atau menghapus artikel

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Artikel;
use App\Services\ArticleModerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AdminArtikelModerationController extends Controller
{
    # Setujui artikel setelah otorisasi policy dan validasi nomor revisi moderasi
    public function approve(Request $request, Artikel $artikel): JsonResponse
    {
        Gate::authorize('moderate', $artikel);

        return $this->respond(
            app(ArticleModerationService::class)->approve($request->user(), $artikel, $this->revision($request))
        );
    }

    # Tolak artikel setelah otorisasi policy dan validasi nomor revisi moderasi
    public function reject(Request $request, Artikel $artikel): JsonResponse
    {
        Gate::authorize('moderate', $artikel);

        return $this->respond(
            app(ArticleModerationService::class)->reject($request->user(), $artikel, $this->revision($request))
        );
    }

    # Hapus (soft delete) artikel melalui panel moderasi setelah cek otorisasi dan revisi
    public function delete(Request $request, Artikel $artikel): JsonResponse
    {
        Gate::authorize('moderate', $artikel);

        return $this->respond(
            app(ArticleModerationService::class)->deleteArticle($request->user(), $artikel, $this->revision($request))
        );
    }

    # Validasi dan ambil nilai integer `moderation_revision` dari body request untuk optimistic locking
    private function revision(Request $request): int
    {
        return (int) $request->validate(['moderation_revision' => ['required', 'integer', 'min:1']])['moderation_revision'];
    }

    # Konversi hasil ArticleModerationService menjadi respons JSON (200 sukses, 409 konflik revisi, 500 error)
    private function respond(array $result): JsonResponse
    {
        if ($result['success']) {
            # Tampilkan moderation_revision terbaru khusus untuk pemanggil REST API v1
            if (request()->routeIs('api.v1.*') && $result['data'] instanceof Artikel) {
                $result['data']->makeVisible('moderation_revision');
            }

            return response()->json([
                'message' => $result['message'],
                'data' => $result['data'],
            ]);
        }

        $code = $result['status'] === 'conflict' ? 409 : 500;

        return response()->json(['message' => $result['message']], $code);
    }
}
