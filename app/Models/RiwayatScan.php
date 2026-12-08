<?php

# [BACKEND] Model Eloquent tabel riwayat_scan untuk menyimpan hasil identifikasi foto ikan pengguna

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiwayatScan extends Model
{
    # Nama tabel database untuk catatan riwayat scan
    protected $table = 'riwayat_scan';

    # Daftar kolom hasil scan yang boleh diisi saat menyimpan atau memperbarui riwayat
    protected $fillable = [
        'user_id', 'operation_id', 'image_hash', 'image_path', 'candidates',
        'selected_candidate_index', 'scientific_name', 'confidence',
        'inaturalist_taxon_id', 'match_status',
    ];

    # Sembunyikan path file lokal dan hash internal gambar dari serialisasi JSON
    protected $hidden = ['image_path', 'image_hash'];

    # Konversi tipe data kolom JSON kandidat, skor kepercayaan (float), dan indeks terpilih (integer)
    protected function casts(): array
    {
        return ['candidates' => 'array', 'confidence' => 'float', 'selected_candidate_index' => 'integer'];
    }

    # Relasi kepemilikan: setiap riwayat scan dimiliki oleh satu User
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
