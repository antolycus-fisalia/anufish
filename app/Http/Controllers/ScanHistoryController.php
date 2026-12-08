<?php

# [BACKEND] Controller riwayat scan: daftar, detail, streaming foto privat, dan simpan referensi terpilih

namespace App\Http\Controllers;

use App\Http\Resources\ScanHistoryResource;
use App\Models\RiwayatScan;
use App\Services\ScanReferenceResolver;
use App\Support\UploadPath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ScanHistoryController extends Controller
{
    # Pastikan riwayat scan benar-benar milik pengguna yang login; kembalikan 404 jika bukan
    private function owned(Request $request, RiwayatScan $history): void
    {
        abort_unless($history->user_id === $request->user()->id, 404);
    }

    # Tampilkan daftar riwayat scan milik pengguna (12 item per halaman, mendukung Web & JSON API)
    public function index(Request $request)
    {
        # Ambil riwayat terbaru milik pengguna dengan paginasi
        $histories = RiwayatScan::where('user_id', $request->user()->id)->latest()->orderByDesc('id')->paginate(12);

        # Kembalikan koleksi JSON Resource jika diakses lewat REST API / AJAX
        if ($request->expectsJson()) {
            return ScanHistoryResource::collection($histories);
        }

        # Render halaman Blade daftar riwayat scan
        return view('pages.scan.history.index', compact('histories'));
    }

    # Tampilkan detail satu catatan riwayat scan milik pengguna
    public function show(Request $request, RiwayatScan $history)
    {
        # Verifikasi kepemilikan riwayat
        $this->owned($request, $history);

        # Kembalikan JSON Resource untuk request API
        if ($request->expectsJson()) {
            return new ScanHistoryResource($history);
        }

        # Render halaman Blade detail riwayat scan
        return view('pages.scan.history.show', compact('history'));
    }

    # Streaming file foto scan privat dari storage lokal dengan header keamanan anti-cache
    public function image(Request $request, RiwayatScan $history)
    {
        # Pastikan pengguna berhak mengakses foto ini dan path gambar berada di folder scans yang valid
        $this->owned($request, $history);
        abort_unless(UploadPath::isImage($history->image_path, 'scans'), 404);
        abort_unless(Storage::disk('local')->exists($history->image_path), 404);

        # Kirim respons file gambar tanpa menyimpannya di cache publik
        return Storage::disk('local')->response($history->image_path, null, [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    # Cocokkan kandidat pilihan pengguna ke iNaturalist lalu simpan status pencocokannya ke riwayat
    public function reference(Request $request, RiwayatScan $history, ScanReferenceResolver $resolver)
    {
        # Verifikasi kepemilikan dan validasi indeks kandidat yang dipilih
        $this->owned($request, $history);
        $validated = $request->validate(['candidate_index' => ['required', 'integer', 'min:0', 'max:'.(count($history->candidates) - 1)]]);

        # Ambil data kandidat lalu lakukan pencocokan referensi spesies ke iNaturalist
        $index = (int) $validated['candidate_index'];
        $candidate = $history->candidates[$index];
        $resolved = $resolver->enrich([$candidate])[0];

        # Simpan kandidat terpilih beserta status match dan taxon_id iNaturalist ke database
        try {
            $history->selected_candidate_index = $index;
            $history->scientific_name = $candidate['scientific_name'];
            $history->confidence = $candidate['confidence'] ?? null;
            $history->match_status = $resolved['match_status'];
            $history->inaturalist_taxon_id = $resolved['match_status'] === 'matched' ? $resolved['taxon_id'] : null;
            if (! $history->save()) {
                throw new RuntimeException('Scan reference was not persisted.');
            }
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => __('history.save_failed')], 500);
        }

        # Kembalikan hasil referensi iNaturalist dalam format JSON
        return response()->json(['data' => $resolved]);
    }
}
