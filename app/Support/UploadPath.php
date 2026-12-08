<?php

# [BACKEND] Helper keamanan validasi path gambar unggahan untuk mencegah path traversal (../)

namespace App\Support;

final class UploadPath
{
    # Pastikan path file berada tepat di dalam folder yang diizinkan dan berekstensi gambar (jpg/jpeg/png/webp)
    public static function isImage(?string $path, string $directory): bool
    {
        return is_string($path)
            && preg_match('~\A'.preg_quote($directory, '~').'/[a-zA-Z0-9_-]+\.(?:jpg|jpeg|png|webp)\z~i', $path) === 1;
    }
}
