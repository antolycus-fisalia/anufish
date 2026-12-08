<?php

# [BACKEND] API Resource pemformat model RiwayatScan menjadi JSON lengkap dengan URL gambar dinamis

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ScanHistoryResource extends JsonResource
{
    # Ubah model RiwayatScan menjadi array JSON dan tambahkan `image_url` sesuai rute Web atau API v1
    public function toArray(Request $request): array
    {
        # Pilih nama rute gambar sesuai konteks request (REST API v1 vs web biasa)
        $route = $request->routeIs('api.v1.*') ? 'api.v1.scan.history.image' : 'scan.history.image';

        return [
            ...parent::toArray($request),
            'image_url' => route($route, ['history' => $this->id]),
        ];
    }
}
