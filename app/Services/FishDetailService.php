<?php

# [BACKEND] Service perakit data detail lengkap spesies ikan (taksonomi, deskripsi, fallback foto, & galeri)

namespace App\Services;

class FishDetailService
{
    # Suntikkan service iNaturalist, HTTP client, dan mapper taksonomi
    public function __construct(
        private InaturalistService $inaturalist,
        private InaturalistClient $client,
        private InaturalistTaxonMapper $mapper,
    ) {}

    # Ambil detail awal spesies ikan beserta daftar foto, ringkasan Wikipedia, dan flag perlu muat extras
    public function find(int $taxonId): array
    {
        # Ambil data takson mentah dari iNaturalist
        $result = $this->inaturalist->taxon($taxonId);
        if (! $result['taxon']) {
            return ['status' => $result['status'], 'fish' => null];
        }

        # Petakan takson menjadi format internal dan tandai needs_extras bila foto atau deskripsi ID kosong
        $taxon = $result['taxon'];
        $fish = $this->inaturalist->mapSpecies($taxon);
        $fish['photos'] = $this->mapper->photos($taxon);
        $fish['description'] = $this->mapper->plainText($taxon['wikipedia_summary'] ?? null);
        $fish['description_language'] = app()->getLocale();
        $fish['needs_extras'] = ! $fish['image'] || ($fish['description'] === '' && app()->getLocale() === 'id');

        return ['status' => 200, 'fish' => $fish];
    }

    # Lengkapi data detail ikan secara asinkron: fallback deskripsi bahasa Inggris dan foto observasi berlisensi
    public function enrich(int $taxonId): array
    {
        # Hitung batas waktu total request dan ambil ulang data takson utama
        $deadline = microtime(true) + $this->client->timeout();
        $result = $this->inaturalist->taxon($taxonId, $deadline);
        if (! $result['taxon']) {
            return ['status' => $result['status']];
        }

        # Cek ringkasan Wikipedia pada locale saat ini
        $fish = $this->inaturalist->mapSpecies($result['taxon']);
        $description = $this->mapper->plainText($result['taxon']['wikipedia_summary'] ?? null);
        $descriptionStatus = $description === '' ? 404 : 200;
        $language = app()->getLocale();

        # Jika locale Indonesia belum punya ringkasan Wikipedia, coba ambil versi bahasa Inggris sebagai fallback
        if ($description === '' && $language === 'id') {
            $english = $this->inaturalist->taxon($taxonId, $deadline, 'en');
            $description = $this->mapper->plainText($english['taxon']['wikipedia_summary'] ?? null);
            $descriptionStatus = $english['status'] !== 200 ? $english['status'] : ($description === '' ? 404 : 200);
            if ($description !== '') {
                $language = 'en';
            }
        }

        # Gunakan foto utama jika sudah ada, atau cari 1 foto observasi berlisensi CC sebagai cadangan
        $photo = $fish['image']
            ? ['status' => 200, 'image' => $fish['image']]
            : $this->inaturalist->licensedPhoto($taxonId, $deadline);

        return [
            'status' => 200,
            'image' => $photo['image'],
            'image_status' => $photo['status'],
            'description' => $description,
            'description_status' => $descriptionStatus,
            'description_language' => $language,
        ];
    }

    # Ambil galeri foto observasi berlisensi CC untuk satu spesies dengan cursor pagination (id_below)
    public function photos(int $taxonId, ?int $before = null): array
    {
        # Validasi takson ikan masih tersedia sebelum meminta observasi
        $deadline = microtime(true) + $this->client->timeout();
        $taxon = $this->inaturalist->taxon($taxonId, $deadline);
        if (! $taxon['taxon']) {
            return ['status' => $taxon['status'], 'photos' => [], 'next_cursor' => null];
        }

        # Susun query observasi berfoto dengan lisensi terbuka (CC0, CC-BY, CC-BY-SA)
        $query = ['taxon_id' => $taxonId, 'photos' => 'true', 'photo_license' => 'cc0,cc-by,cc-by-sa',
            'per_page' => 12, 'order_by' => 'id', 'order' => 'desc'];
        if ($before !== null) {
            $query['id_below'] = $before;
        }

        # Panggil endpoint /observations iNaturalist
        $result = $this->client->request('/observations', $query, $deadline);
        if ($result['status'] !== 200) {
            return ['status' => $result['status'], 'photos' => [], 'next_cursor' => null];
        }

        # Hitung cursor berikutnya dari ID observasi terkecil pada halaman saat ini
        $rows = $result['payload']['results'];
        $ids = array_filter(array_column($rows, 'id'), fn ($id) => is_int($id) && $id > 0 && ($before === null || $id < $before));

        return ['status' => 200, 'photos' => $this->mapper->observationPhotos($rows, $taxonId),
            'next_cursor' => count($rows) === 12 && $ids !== [] ? min($ids) : null];
    }
}
