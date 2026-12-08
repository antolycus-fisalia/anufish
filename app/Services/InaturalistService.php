<?php

# [BACKEND] Service pencarian spesies, pengambilan detail takson, dan foto berlisensi iNaturalist dengan cache & lock

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class InaturalistService
{
    # Suntikkan HTTP client dan mapper taksonomi iNaturalist
    public function __construct(
        private InaturalistClient $client,
        private InaturalistTaxonMapper $mapper,
    ) {}

    # Cari spesies ikan berdasarkan kata kunci dengan caching dan cache-lock anti stampede
    public function searchSpecies(string $keyword, int $limit = 20, int $page = 1): array
    {
        # Normalisasi kata kunci dan validasi panjang 1..150 karakter
        $keyword = $this->mapper->normalizeText($keyword);
        if (mb_strlen($keyword) < 1 || mb_strlen($keyword) > 150) {
            return $this->failure(__('Masukkan nama ikan, maksimal 150 karakter.'), 422);
        }

        # Batasi limit (1..100) & halaman (>=1), lalu cek hasil pencarian di cache berdasarkan locale
        $limit = max(1, min(100, $limit));
        $page = max(1, $page);
        $cacheKey = 'inaturalist:search:v1:'.hash('sha256', json_encode([
            config('services.inaturalist.base_url'), mb_convert_case($keyword, MB_CASE_FOLD, 'UTF-8'), app()->getLocale(), $limit, $page,
        ], JSON_THROW_ON_ERROR));
        if (($cached = Cache::get($cacheKey)) !== null) {
            return $cached;
        }

        # Gunakan distributed cache lock agar banyak request identik bersamaan hanya memicu 1 panggilan API
        $lock = Cache::lock($cacheKey.':lock', (int) ceil($this->client->timeout()) + 5);
        $waitUntil = microtime(true) + $this->client->timeout();
        do {
            if ($lock->get()) {
                try {
                    if (($cached = Cache::get($cacheKey)) !== null) {
                        return $cached;
                    }
                    $cacheable = true;
                    $result = $this->fetchSearch($keyword, $limit, $page, $waitUntil, $cacheable);
                    # Simpan ke cache hanya jika pencarian sukses dan seluruh batch detail berhasil diambil
                    if ($result['success'] && $cacheable) {
                        Cache::put($cacheKey, $result, now()->addMinutes(max(1, (int) config('services.inaturalist.search_cache_minutes', 30))));
                    }

                    return $result;
                } finally {
                    $lock->release();
                }
            }
            # Tunggu singkat 100ms jika worker lain sedang mengisi cache yang sama
            if (($cached = Cache::get($cacheKey)) !== null) {
                return $cached;
            }
            usleep(100000);
        } while (microtime(true) < $waitUntil);

        # Cek cache terakhir sebelum mengembalikan status 429 sibuk
        if (($cached = Cache::get($cacheKey)) !== null) {
            return $cached;
        }

        return $this->failure($this->errorMessage(429), 429);
    }

    # Ambil hasil pencarian /taxa dari iNaturalist, perkaya detail secara batch, lalu filter hanya spesies ikan
    private function fetchSearch(string $keyword, int $limit, int $page, float $deadline, bool &$cacheable): array
    {
        # Panggil endpoint pencarian takson berperingkat spesies
        $result = $this->client->request('/taxa', ['q' => $keyword, 'rank' => 'species', 'is_active' => 'true', 'locale' => app()->getLocale(), 'all_names' => 'true', 'per_page' => $limit, 'page' => $page], $deadline);
        if ($result['status'] !== 200) {
            return $this->failure($this->errorMessage($result['status']), $result['status']);
        }

        # Saring hanya takson yang termasuk klade ikan dan hilangkan duplikat ID
        $payload = $result['payload'];
        $taxa = collect($payload['results'])->filter(fn ($taxon) => is_array($taxon) && $this->mapper->isFish($taxon))->unique('id')->values()->all();

        # Ambil detail lengkap seluruh takson dalam 1 request batch (menghindari N+1 request ke API)
        if ($taxa !== []) {
            $details = $this->client->request('/taxa/'.implode(',', array_column($taxa, 'id')), ['locale' => app()->getLocale(), 'all_names' => 'true'], $deadline);
            if ($details['status'] === 200) {
                $enriched = collect($details['payload']['results'])->filter(fn ($taxon) => is_array($taxon) && $this->mapper->isFish($taxon))->keyBy('id');
                $taxa = array_map(fn ($taxon) => isset($enriched[$taxon['id']]) && $this->mapper->isFish($enriched[$taxon['id']]) ? $enriched[$taxon['id']] : $taxon, $taxa);
            } else {
                # Jangan cache hasil parsial jika batch enrichment gagal
                $cacheable = false;
            }
        }

        # Petakan tiap takson dan filter ulang kecocokan nama ilmiah/nama daerah (ID/EN) dengan kata kunci
        $fishes = array_values(array_filter(
            array_map(fn ($taxon) => $this->mapper->mapSpecies($taxon, $keyword), $taxa),
            fn ($fish) => $this->mapper->matchesSearch($fish, $keyword),
        ));

        # Kembalikan daftar ikan beserta metadata paginasi
        return ['success' => true, 'status' => 200, 'message' => $fishes === [] ? __('Data ikan tidak ditemukan pada halaman ini, coba halaman berikutnya atau kata kunci lain.') : null,
            'data' => $fishes,
            'pagination' => ['current_page' => $page, 'per_page' => $limit, 'has_more' => isset($payload['total_results']) ? $page * $limit < (int) $payload['total_results'] : count($payload['results']) === $limit]];
    }

    # Ambil satu data takson ikan mentah berdasarkan ID dan pastikan benar-benar termasuk klade ikan
    public function taxon(int $id, ?float $deadline = null, ?string $locale = null): array
    {
        # Tolak ID di luar rentang integer positif 32-bit
        if ($id < 1 || $id > 2147483647) {
            return ['status' => 404, 'taxon' => null];
        }

        # Request detail takson ke /taxa/{id}
        $result = $this->client->request('/taxa/'.$id, ['locale' => $locale ?? app()->getLocale(), 'all_names' => 'true'], $deadline);
        if ($result['status'] !== 200) {
            return ['status' => $result['status'], 'taxon' => null];
        }

        # Validasi struktur respons dan kecocokan ID takson
        $taxon = $result['payload']['results'][0] ?? null;
        if (! is_array($taxon)) {
            return ['status' => 404, 'taxon' => null];
        }
        if (! is_int($taxon['id'] ?? null) || ! is_string($taxon['name'] ?? null)) {
            return ['status' => 502, 'taxon' => null];
        }
        if ($taxon['id'] !== $id) {
            return ['status' => 404, 'taxon' => null];
        }

        # Pastikan takson yang dikembalikan valid termasuk kelompok ikan
        return $this->mapper->isFish($taxon) ? ['status' => 200, 'taxon' => $taxon] : ['status' => 404, 'taxon' => null];
    }

    # Cari 1 foto observasi berkualitas research-grade dengan lisensi terbuka (CC0/CC-BY/CC-BY-SA)
    /** @return array{status: int, image: ?array} */
    public function licensedPhoto(int $id, float $deadline): array
    {
        $result = $this->client->request('/observations', [
            'taxon_id' => $id,
            'quality_grade' => 'research',
            'photos' => 'true',
            'photo_license' => 'cc0,cc-by,cc-by-sa',
            'per_page' => 1,
        ], $deadline);
        if ($result['status'] !== 200) {
            return ['status' => $result['status'], 'image' => null];
        }

        $image = $this->mapper->observationPhoto($result['payload']['results'], $id);

        return ['status' => $image ? 200 : 404, 'image' => $image];
    }

    # Delegasikan pemetaan struktur spesies ke InaturalistTaxonMapper
    public function mapSpecies(array $taxon, string $keyword = ''): array
    {
        return $this->mapper->mapSpecies($taxon, $keyword);
    }

    # Tentukan pesan error ramah pengguna berdasarkan kode status HTTP (429 vs gangguan umum)
    private function errorMessage(int $status): string
    {
        return $status === 429 ? __('Layanan iNaturalist sedang sibuk. Tunggu beberapa saat lalu coba lagi.') : __('Tidak dapat mengambil data dari iNaturalist. Coba lagi nanti.');
    }

    # Bangun struktur array respons kegagalan standar
    private function failure(string $message, int $status): array
    {
        return ['success' => false, 'status' => $status, 'message' => $message, 'data' => []];
    }
}
