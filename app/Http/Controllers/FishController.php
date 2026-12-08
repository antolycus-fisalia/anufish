<?php

# [BACKEND] Controller ensiklopedia ikan: pencarian spesies, detail taksonomi, info ekstra, dan galeri foto

namespace App\Http\Controllers;

use App\Http\Requests\FishPhotosRequest;
use App\Http\Requests\FishQueryRequest;
use App\Services\FishDetailService;
use App\Services\InaturalistService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;

class FishController extends Controller
{
    # Ambil daftar foto observasi tambahan spesies ikan berdasarkan cursor paginasi (before)
    public function photos(FishPhotosRequest $request, string $taxonId, FishDetailService $details): JsonResponse
    {
        $before = $request->validated()['before'] ?? null;
        $result = $details->photos((int) $taxonId, $before !== null ? (int) $before : null);

        return response()->json($result, $result['status']);
    }

    # Muat data tambahan (deskripsi fallback & foto berlisensi) secara asinkron untuk halaman detail ikan
    public function extras(string $taxonId, FishDetailService $details): JsonResponse
    {
        $result = $details->enrich((int) $taxonId);

        return response()->json($result, $result['status']);
    }

    # Tampilkan halaman detail satu spesies ikan (mendukung Web Blade dan JSON REST API)
    public function show(FishQueryRequest $request, string $taxonId, FishDetailService $details): Response|JsonResponse
    {
        # Ambil data detail spesies ikan dari service berdasarkan taxonId
        $validated = $request->validated();
        $result = $details->find((int) $taxonId);

        # Jika user datang dari kata kunci pencarian (q), utamakan nama daerah yang persis cocok sebagai judul
        if ($result['fish'] && isset($validated['q'])) {
            $needle = mb_convert_case(trim($validated['q']), MB_CASE_FOLD, 'UTF-8');
            foreach ($result['fish']['vernacular_names'] as $name) {
                if (mb_convert_case($name['name'], MB_CASE_FOLD, 'UTF-8') === $needle) {
                    $result['fish']['common_name'] = $name['name'];
                    break;
                }
            }
        }

        # Kembalikan JSON jika request berasal dari API atau AJAX
        if ($request->expectsJson()) {
            return response()->json([
                'data' => $result['fish'],
                'message' => $result['message'] ?? null,
            ], $result['status']);
        }

        # Siapkan tautan kembali agar mempertahankan query dan halaman pencarian sebelumnya
        $returnParameters = isset($validated['q']) && $validated['q'] !== ''
            ? ['q' => $validated['q'], 'page' => (int) ($validated['page'] ?? 1)] : [];

        # Render tampilan Blade detail spesies dengan HTTP status yang sesuai
        return response()->view('pages.fish.show', [
            'fish' => $result['fish'],
            'status' => $result['status'],
            'returnUrl' => route('fish.index', $returnParameters),
            'returnLabel' => $returnParameters ? __('Kembali ke hasil pencarian') : __('Kembali ke Jelajahi Ikan'),
        ], $result['status']);
    }

    # Tampilkan halaman Jelajahi Ikan beserta hasil pencarian bila parameter kata kunci (q) diisi
    public function index(FishQueryRequest $request, InaturalistService $inaturalist): View|JsonResponse
    {
        $validated = $request->validated();

        # Jalankan pencarian ke iNaturalist hanya ketika kata kunci tidak kosong
        $result = isset($validated['q']) && $validated['q'] !== ''
            ? $inaturalist->searchSpecies($validated['q'], 20, (int) ($validated['page'] ?? 1))
            : ['success' => true, 'data' => [], 'message' => null];

        # Kembalikan respons JSON untuk klien API
        if ($request->expectsJson()) {
            return response()->json($result, $result['status'] ?? 200);
        }

        # Render halaman Blade daftar ikan beserta info error dan paginasi
        return view('pages.fish.index', [
            'fishes' => $result['data'],
            'error' => $result['success'] ? null : $result['message'],
            'pagination' => $result['pagination'] ?? null,
        ]);
    }

    # Endpoint JSON khusus pencarian spesies ikan dengan paginasi 20 item per halaman
    public function search(
        FishQueryRequest $request,
        InaturalistService $inaturalist
    ): JsonResponse {
        $validated = $request->validated();

        $result = $inaturalist->searchSpecies($validated['q'], 20, (int) ($validated['page'] ?? 1));

        return response()->json(
            $result,
            $result['status'] ?? 200
        );
    }
}
