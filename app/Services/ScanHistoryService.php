<?php

# [BACKEND] Service penyimpanan record riwayat scan ke database dan pembersihan file foto sementara

namespace App\Services;

use App\Models\RiwayatScan;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ScanHistoryService
{
    # Buat dan simpan entri baru pada tabel riwayat_scan untuk hasil identifikasi pengguna
    public function save(int $userId, string $operationId, string $hash, string $path, array $candidates): RiwayatScan
    {
        # Isi properti model RiwayatScan lalu persist ke database
        $history = new RiwayatScan;
        $history->user_id = $userId;
        $history->operation_id = $operationId;
        $history->image_hash = $hash;
        $history->image_path = $path;
        $history->candidates = $candidates;
        if (! $history->save()) {
            throw new RuntimeException('Scan history was not persisted.');
        }

        return $history;
    }

    # Hapus file gambar scan dari disk lokal jika proses identifikasi atau penyimpanan gagal
    public function cleanup(string $path): void
    {
        try {
            if (! Storage::disk('local')->delete($path)) {
                report(new RuntimeException('Scan image cleanup failed.'));
            }
        } catch (Throwable $exception) {
            # Catat kegagalan penghapusan file tanpa menghentikan respons utama ke user
            report($exception);
        }
    }
}
