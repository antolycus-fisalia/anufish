<?php

namespace App\Support;

final class UploadPath
{
    public static function isImage(?string $path, string $directory): bool
    {
        return is_string($path)
            && preg_match('~\A'.preg_quote($directory, '~').'/[a-zA-Z0-9_-]+\.(?:jpg|jpeg|png|webp)\z~i', $path) === 1;
    }
}
