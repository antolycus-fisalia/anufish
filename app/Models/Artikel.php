<?php

# [BACKEND] Model Eloquent tabel artikel untuk konten komunitas, moderasi, dan sanitasi HTML

namespace App\Models;

use App\Services\ArticleHtmlSanitizer;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Artikel extends Model
{
    # Gunakan soft delete agar artikel terhapus tetap tercatat di kolom deleted_at
    use SoftDeletes;

    # Nama tabel database yang dipetakan oleh model ini
    protected $table = 'artikel';

    # Daftar kolom artikel yang boleh diisi lewat mass-assignment
    protected $fillable = [
        'judul',
        'kategori',
        'isi',
        'gambar',
    ];

    # Nilai bawaan revisi moderasi untuk melacak versi peninjauan artikel
    protected $attributes = ['moderation_revision' => 1];

    # Sembunyikan nomor revisi moderasi internal dari respons JSON publik
    protected $hidden = ['moderation_revision'];

    # Konversi tipe data kolom otomatis ke integer dan objek datetime
    protected $casts = [
        'moderation_revision' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    # Relasi kepemilikan: setiap artikel ditulis oleh satu User
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    # Accessor & mutator kolom isi: otomatis bersihkan tag HTML berbahaya (cegah XSS) saat dibaca/disimpan
    protected function isi(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => app(ArticleHtmlSanitizer::class)->sanitize((string) $value),
            set: fn ($value) => app(ArticleHtmlSanitizer::class)->sanitize((string) $value),
        );
    }
}
