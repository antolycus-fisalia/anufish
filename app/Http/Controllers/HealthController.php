<?php

# [BACKEND] Controller health check untuk pemantauan liveness (/up) dan readiness database (/ready)

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class HealthController extends Controller
{
    # Liveness probe: memastikan proses PHP/Laravel merespons dengan status 200 up
    public function live(): JsonResponse
    {
        return $this->status('up', 200);
    }

    # Readiness probe: memastikan aplikasi tidak dalam mode maintenance dan koneksi DB berjalan normal
    public function ready(): JsonResponse
    {
        try {
            # Kembalikan 503 bila aplikasi sedang dalam mode maintenance
            if (app()->isDownForMaintenance()) {
                return $this->status('unavailable', 503);
            }

            # Uji koneksi database dengan query ringan SELECT 1
            DB::connection()->selectFromWriteConnection('SELECT 1');

            return $this->status('ready', 200);
        } catch (Throwable $exception) {
            # Catat tipe exception saja ke log tanpa membocorkan detail kredensial DB
            rescue(fn () => Log::warning('health.readiness_failed', [
                'exception_type' => ($exception->getPrevious() ?? $exception)::class,
            ]), report: false);

            return $this->status('unavailable', 503);
        }
    }

    # Format respons JSON health check dengan header Cache-Control no-store agar selalu segar
    private function status(string $status, int $code): JsonResponse
    {
        return response()->json(['status' => $status], $code, ['Cache-Control' => 'no-store']);
    }
}
