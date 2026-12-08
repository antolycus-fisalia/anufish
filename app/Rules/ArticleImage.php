<?php

# [BACKEND] Aturan validasi kustom keamanan gambar artikel: cek magic bytes, batas 8 MP, memori PHP, & decode GD

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

class ArticleImage implements ValidationRule
{
    # Verifikasi isi biner gambar secara mendalam untuk mencegah file palsu atau image decompression bomb
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        # Pastikan input benar-benar berupa objek file unggahan Laravel
        if (! $value instanceof UploadedFile) {
            $fail(__('article.validation.image_invalid'));

            return;
        }
        # Cek dimensi dan tipe gambar asli dari header biner (harus JPEG, PNG, atau WebP)
        $size = @getimagesize($value->getRealPath());
        if (! is_array($size) || ! in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            $fail(__('article.validation.image_invalid'));

            return;
        }
        # Tolak gambar melebihi 8 megapiksel untuk melindungi memori server
        if ($size[0] * $size[1] > 8000000) {
            $fail(__('article.validation.image_dimensions'));

            return;
        }
        # Perkirakan kebutuhan RAM proses decode dan tolak jika berisiko melampaui memory_limit PHP
        $memoryLimit = ini_parse_quantity((string) ini_get('memory_limit'));
        $estimate = $size[0] * $size[1] * 8 + $value->getSize() * 2 + 8 * 1024 * 1024;
        if ($memoryLimit > 0 && $estimate > $memoryLimit - memory_get_usage(true)) {
            $fail(__('article.validation.image_resources'));

            return;
        }
        # Coba decode penuh dengan GD untuk memastikan gambar utuh tidak rusak/korup lalu bebaskan memori
        $image = @imagecreatefromstring(file_get_contents($value->getRealPath()));
        if ($image === false) {
            $fail(__('article.validation.image_invalid'));
        }
        unset($image);
    }
}
