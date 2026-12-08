<?php

# [BACKEND] Form Request validasi parameter pencarian ikan (kata kunci q dan nomor halaman page)

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FishQueryRequest extends FormRequest
{
    # Hanya izinkan pengguna yang sudah terautentikasi
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    # Validasi `q` (wajib pada endpoint search, opsional pada index/show) dan `page` (1..5000)
    public function rules(): array
    {
        return [
            'q' => [$this->routeIs('fish.search', 'api.v1.fish.search') ? 'required' : 'nullable', 'string', 'min:1', 'max:150'],
            'page' => ['nullable', 'integer', 'min:1', 'max:5000'],
        ];
    }
}
