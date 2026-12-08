<?php

# [BACKEND] Event domain immutable yang dipicu setelah admin menyelesaikan moderasi artikel

namespace App\Events;

# Menyimpan payload aksi (approve|reject|delete), ID aktor admin, ID artikel, pemilik, status, dan judul
readonly class ArtikelModerated
{
    # Inisialisasi data peristiwa moderasi sebagai properti readonly
    /**
     * @param  string  $action  approve|reject|delete
     */
    public function __construct(
        public string $action,
        public int $actorId,
        public int $artikelId,
        public int $ownerId,
        public string $status,
        public string $title,
    ) {}
}
