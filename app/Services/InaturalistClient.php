<?php

# [BACKEND] HTTP client ke API publik iNaturalist dilengkapi caching, deadline timeout, dan rate-limit budget

namespace App\Services;

use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Exception\ResponseTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class InaturalistClient
{
    # Kirim GET request ke API iNaturalist dengan cek cache, batas deadline, dan pelacakan kuota global
    public function request(string $path, array $query, ?float $deadline = null): array
    {
        # Cek apakah respons untuk URL + query yang sama sudah tersimpan di cache
        $cacheKey = 'inaturalist:v2:'.hash('sha256', config('services.inaturalist.base_url').$path.http_build_query($query));
        if ($cached = Cache::get($cacheKey)) {
            return ['status' => 200, 'payload' => $cached];
        }

        # Batalkan segera jika sisa waktu deadline kurang dari 50ms
        $deadline ??= microtime(true) + $this->timeout();
        if ($deadline - microtime(true) < 0.05) {
            return ['status' => 502, 'payload' => null, 'reason' => 'timeout'];
        }

        # Pesan slot kuota request agar tidak melampaui batas rate limit iNaturalist
        if (! $this->reserveRequest()) {
            return ['status' => 429, 'payload' => null];
        }

        # Jalankan HTTP GET request dengan verifikasi SSL/CA bundle dan sisa timeout yang tersedia
        try {
            $remaining = max(0.01, $deadline - microtime(true));
            $response = Http::acceptJson()->withOptions(['verify' => config('services.inaturalist.ca_bundle') ?: true])
                ->connectTimeout(min(2, $remaining))->timeout($remaining)
                ->get(rtrim(config('services.inaturalist.base_url'), '/').$path, $query);
        } catch (ConnectionException $exception) {
            # Bedakan kegagalan timeout dengan gangguan koneksi jaringan
            $previous = $exception->getPrevious();
            $timedOut = $previous instanceof ConnectTimeoutException
                || $previous instanceof NetworkTimeoutException
                || $previous instanceof ResponseTimeoutException;

            return ['status' => 502, 'payload' => null,
                'reason' => $timedOut ? 'timeout' : 'connection'];
        }

        # Jika iNaturalist membalas 429, aktifkan cooldown global sesuai header Retry-After
        if ($response->status() === 429) {
            $retry = $response->header('Retry-After');
            $seconds = is_numeric($retry) ? (int) $retry : (($date = strtotime($retry ?: '')) ? $date - time() : 60);
            Cache::put('inaturalist:cooldown', true, max(1, $seconds));

            return ['status' => 429, 'payload' => null];
        }

        # Tangani status error lainnya (404 not found atau 502 upstream error)
        if (! $response->successful()) {
            return ['status' => $response->status() === 404 ? 404 : 502, 'payload' => null];
        }

        # Validasi struktur JSON memiliki list `results` lalu simpan hasilnya ke cache
        $payload = $response->json();
        if (! is_array($payload) || ! is_array($payload['results'] ?? null) || ! array_is_list($payload['results'])) {
            return ['status' => 502, 'payload' => null];
        }
        Cache::put($cacheKey, $payload, now()->addMinutes(max(1, (int) config('services.inaturalist.cache_minutes', 15))));

        return ['status' => 200, 'payload' => $payload];
    }

    # Reservasi kuota request secara atomik di cache bersama (maks 60/menit & 9999/hari lintas semua user)
    private function reserveRequest(): bool
    {
        # Ambil lock cache 5 detik agar penghitungan kuota aman dari race condition antar worker
        $lock = Cache::lock('inaturalist:budget-lock', 5);
        if (! $lock->get()) {
            return false;
        }
        try {
            # Tolak request bila sedang dalam masa cooldown 429 dari iNaturalist
            if (Cache::has('inaturalist:cooldown')) {
                return false;
            }
            # Hitung jumlah request dalam 60 detik terakhir (rolling window) dan total harian
            $minute = 'inaturalist:rolling-minute';
            $day = 'inaturalist:day:'.now()->format('Ymd');
            $recent = array_values(array_filter(Cache::get($minute, []), fn ($time) => $time > microtime(true) - 60));
            $dayCount = (int) Cache::get($day, 0);
            if (count($recent) >= 60 || $dayCount >= 9999) {
                return false;
            }
            # Catat timestamp request baru dan naikkan counter harian
            $recent[] = microtime(true);
            Cache::put($minute, $recent, 120);
            Cache::put($day, $dayCount + 1, now()->endOfDay()->addMinute());

            return true;
        } finally {
            $lock->release();
        }
    }

    # Ambil nilai timeout request iNaturalist yang dibatasi aman antara 0.1 hingga 4 detik
    public function timeout(): float
    {
        return max(0.1, min(4, (float) config('services.inaturalist.timeout', 4)));
    }
}
