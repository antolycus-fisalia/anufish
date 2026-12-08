<?php

# [BACKEND] Controller fitur scan ikan: upload foto ke 9Router AI, penyimpanan riwayat, dan pencarian referensi

namespace App\Http\Controllers;

use App\Http\Requests\ScanUploadRequest;
use App\Models\RiwayatScan;
use App\Services\NineRouterService;
use App\Services\ScanHistoryService;
use App\Services\ScanReferenceResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class ScanController extends Controller
{
    # Cari data referensi spesies iNaturalist berdasarkan nama ilmiah yang diminta
    public function reference(Request $request, ScanReferenceResolver $references): JsonResponse
    {
        # Validasi nama ilmiah wajib ada dan maksimal 200 karakter
        $validated = $request->validate([
            'scientific_name' => ['required', 'string', 'max:200'],
        ]);

        # Perkaya kandidat dengan metadata referensi iNaturalist lalu kembalikan sebagai JSON
        return response()->json(['data' => $references->enrich([
            ['scientific_name' => $validated['scientific_name']],
        ])[0]]);
    }

    # Terima upload foto ikan, cegah duplikasi request dengan lock + operation_id, lalu identifikasi
    public function upload(ScanUploadRequest $request, NineRouterService $identifier, ScanHistoryService $history): JsonResponse
    {
        # Gunakan operation_id dari client (idempotency) atau buat UUID baru
        $operationId = $request->validated('operation_id') ?? (string) Str::uuid();
        # Kunci proses upload per user + operation_id agar double-submit tidak memproses dua kali
        $lock = Cache::lock('scan-upload:'.$request->user()->id.':'.$operationId, 180);
        if (! $lock->get()) {
            return response()->json(['success' => false, 'message' => __('history.processing')], 409);
        }
        try {
            # Hitung hash SHA-256 file gambar untuk mendeteksi konflik konten pada operation_id yang sama
            $hash = hash_file('sha256', $request->file('fish_image')->getRealPath());
            # Cek apakah riwayat dengan operation_id ini sudah pernah tersimpan sebelumnya
            $existing = RiwayatScan::where('user_id', $request->user()->id)->where('operation_id', $operationId)->first();
            if ($existing) {
                # Tolak dengan 409 jika operation_id sama tapi isi fotonya berbeda
                if (! hash_equals($existing->image_hash, $hash)) {
                    return response()->json(['success' => false, 'message' => __('history.conflict')], 409);
                }

                # Kembalikan hasil riwayat lama secara idempoten jika fotonya identik
                return $this->uploaded($request, $existing->image_path, $existing->candidates, $existing);
            }

            # Lanjutkan proses simpan file, identifikasi AI, dan pencatatan riwayat baru
            return $this->identifyAndSave($request, $identifier, $history, $operationId, $hash);
        } finally {
            # Pastikan cache lock selalu dilepas setelah proses selesai atau gagal
            $lock->release();
        }
    }

    # Simpan foto ke storage lokal, kirim ke 9Router AI, lalu catat riwayat jika ikan teridentifikasi
    private function identifyAndSave(ScanUploadRequest $request, NineRouterService $identifier, ScanHistoryService $history, string $operationId, string $hash): JsonResponse
    {
        # Ambil file gambar tervalidasi dan buat nama file acak berbasis UUID
        $file = $request->file('fish_image');
        $extension = $file->guessExtension() ?? $file->getClientOriginalExtension();
        $filename = Str::uuid().'.'.$extension;

        # Simpan gambar sementara ke folder storage/app/private/scans
        try {
            $path = $file->storeAs('scans', $filename, 'local');
        } catch (Throwable) {
            $path = false;
        }

        # Gagalkan dengan HTTP 500 jika penyimpanan file ke disk gagal
        if (! is_string($path) || $path === '') {
            return response()->json([
                'success' => false,
                'message' => __('Gagal menyimpan foto ikan.'),
            ], 500);
        }

        # Kirim path foto ke service 9Router Vision AI; bersihkan file jika terjadi error
        try {
            $result = $identifier->identify($path);
        } catch (Throwable $exception) {
            $history->cleanup($path);
            report($exception);

            return response()->json(['success' => false, 'message' => __('history.identification_failed')], 502);
        }
        # Hapus file sementara dan balas 502 jika provider AI mengembalikan status gagal
        if (! $result['success']) {
            $history->cleanup($path);

            return response()->json(['success' => false, 'message' => $result['error']], 502);
        }

        # Simpan ke tabel riwayat_scan bila ada kandidat ikan; hapus foto jika tidak ada ikan terdeteksi
        $record = null;
        if ($result['candidates'] !== []) {
            try {
                $record = $history->save($request->user()->id, $operationId, $hash, $path, $result['candidates']);
            } catch (Throwable $exception) {
                $history->cleanup($path);
                report($exception);

                return response()->json(['success' => false, 'message' => __('history.save_failed')], 500);
            }
        } else {
            $history->cleanup($path);
        }

        # Kembalikan respons sukses berisi daftar kandidat dan tautan riwayat
        return $this->uploaded($request, $path, $result['candidates'], $record);
    }

    # Format payload JSON standar (HTTP 201) untuk hasil upload dan identifikasi scan
    private function uploaded(ScanUploadRequest $request, string $path, array $candidates, ?RiwayatScan $record): JsonResponse
    {
        $file = $request->file('fish_image');

        # Susun metadata file, daftar kandidat spesies, dan URL riwayat sesuai konteks Web/API
        return response()->json([
            'success' => true,
            'message' => $record ? __('Foto ikan berhasil diunggah.') : __('history.unknown'),
            'data' => [
                'path' => $record ? $path : null,
                'disk' => $record ? 'local' : null,
                'original_name' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
                'mime_type' => $file->getMimeType(),
                'candidates' => $candidates,
                'history_id' => $record?->id,
                'history_url' => $record ? route(
                    $request->routeIs('api.v1.*') ? 'api.v1.scan.history.show' : 'scan.history.show',
                    $record,
                ) : null,
            ],
        ], 201);
    }
}
