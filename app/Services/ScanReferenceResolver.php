<?php

# [BACKEND] Service pencocokan nama ilmiah hasil prediksi AI dengan data taksonomi resmi iNaturalist

namespace App\Services;

class ScanReferenceResolver
{
    # Suntikkan dependensi client HTTP iNaturalist, service spesies, dan mapper taksonomi
    public function __construct(
        private InaturalistClient $client,
        private InaturalistService $species,
        private InaturalistTaxonMapper $mapper,
    ) {}

    # Perkaya daftar kandidat hasil AI dengan status pencocokan dan detail referensi iNaturalist
    public function enrich(array $candidates): array
    {
        # Tetapkan batas waktu total pencarian dan cache lokal dalam satu request agar nama sama tidak dicari ulang
        $deadline = microtime(true) + $this->client->timeout();
        $resolved = [];

        return array_map(function (array $candidate) use ($deadline, &$resolved) {
            # Normalisasi teks nama ilmiah lalu cari atau ambil dari cache lokal request
            $name = $this->mapper->normalizeText($candidate['scientific_name']);
            $key = mb_convert_case($name, MB_CASE_FOLD, 'UTF-8');
            $resolved[$key] ??= $this->resolve($name, $deadline);

            # Gabungkan data kandidat awal dengan hasil referensi iNaturalist
            return array_merge($candidate, $resolved[$key]);
        }, $candidates);
    }

    # Cari kecocokan persis (exact match) spesies ikan di iNaturalist hingga maksimal 3 halaman hasil
    private function resolve(string $name, float $deadline): array
    {
        # Tahap 1: Cari takson berperingkat spesies yang aktif dengan nama ilmiah persis sama
        $matching = [];
        for ($page = 1; $page <= 3; $page++) {
            $result = $this->client->request('/taxa', [
                'q' => $name, 'rank' => 'species', 'is_active' => 'true',
                'locale' => app()->getLocale(), 'all_names' => 'true', 'per_page' => 100, 'page' => $page,
            ], $deadline);
            if ($result['status'] !== 200) {
                return $this->unavailable($result['status'], $result['reason'] ?? null);
            }
            $rows = $result['payload']['results'];
            foreach ($rows as $taxon) {
                if (is_array($taxon) && $this->exactFish($taxon, $name)) {
                    $matching[$taxon['id']] = $taxon;
                }
            }
            # Hentikan pagination bila seluruh hasil sudah terambil; tandai unavailable jika melebihi 3 halaman
            $total = $result['payload']['total_results'] ?? null;
            $more = is_numeric($total) ? $page * 100 < (int) $total : count($rows) === 100;
            if (! $more) {
                break;
            }
            if ($page === 3) {
                return $this->unavailable(502);
            }
        }
        # Kembalikan status 404 (not found) jika tidak ada spesies ikan yang cocok persis
        if ($matching === []) {
            return $this->unavailable(404);
        }

        # Tahap 2: Ambil detail lengkap untuk seluruh ID takson yang cocok agar metadata dan gambar tersedia
        $details = $this->client->request('/taxa/'.implode(',', array_keys($matching)), [
            'locale' => app()->getLocale(), 'all_names' => 'true',
        ], $deadline);
        if ($details['status'] !== 200) {
            return $this->unavailable($details['status'], $details['reason'] ?? null);
        }
        $references = [];
        foreach ($details['payload']['results'] as $taxon) {
            if (! is_array($taxon) || ! $this->exactFish($taxon, $name) || ! isset($matching[$taxon['id']])) {
                continue;
            }
            $references[$taxon['id']] = $this->mapper->mapSpecies($taxon);
        }
        # Pastikan jumlah detail cocok dengan hasil pencarian agar hasil ambigu tidak salah dianggap tunggal
        if (count($references) !== count($matching)) {
            return $this->unavailable(502);
        }
        # Jika ditemukan lebih dari satu takson ikan yang cocok, kembalikan status ambiguous beserta opsinya
        if (count($references) > 1) {
            return ['match_status' => 'ambiguous', 'taxon_id' => null, 'reference' => null,
                'reference_options' => array_values($references), 'reference_http_status' => 200];
        }

        # Tahap 3: Untuk kecocokan tunggal, lengkapi foto berlisensi jika foto default takson kosong
        $reference = array_values($references)[0];
        if ($reference['image'] === null) {
            $photo = $this->species->licensedPhoto($reference['taxon_id'], $deadline);
            $reference['image'] = $photo['image'];
        }

        # Kembalikan status matched beserta data referensi lengkap
        return ['match_status' => 'matched', 'taxon_id' => $reference['taxon_id'],
            'reference' => $reference, 'reference_options' => [], 'reference_http_status' => 200];
    }

    # Cek apakah takson termasuk klade ikan dan nama ilmiahnya sama persis (case-insensitive)
    private function exactFish(array $taxon, string $name): bool
    {
        return $this->mapper->isFish($taxon)
            && mb_convert_case($this->mapper->normalizeText($taxon['name']), MB_CASE_FOLD, 'UTF-8')
                === mb_convert_case($name, MB_CASE_FOLD, 'UTF-8');
    }

    # Bangun respons status unavailable dengan pesan error yang ramah pengguna sesuai penyebab kegagalan
    private function unavailable(int $status, ?string $reason = null): array
    {
        $message = match (true) {
            $reason === 'timeout' => __('scan.reference.timeout'),
            $reason === 'connection' => __('scan.reference.connection'),
            $status === 404 => __('scan.reference.not_found'),
            $status === 429 => __('scan.reference.rate_limit'),
            default => __('scan.reference.provider'),
        };

        return ['match_status' => 'unavailable', 'taxon_id' => null, 'reference' => null,
            'reference_options' => [], 'reference_http_status' => $status, 'reference_error' => $message];
    }
}
