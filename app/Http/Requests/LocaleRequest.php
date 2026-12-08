<?php

# [BACKEND] Form Request validasi pilihan bahasa antarmuka (id/en) dan URL kembali opsional

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LocaleRequest extends FormRequest
{
    # Izinkan semua pengunjung (tamu maupun user login) mengubah bahasa tampilan
    public function authorize(): bool
    {
        return true;
    }

    # Validasi kode locale hanya `id` atau `en`, serta panjang maksimal path `return_to`
    public function rules(): array
    {
        return [
            'locale' => ['required', 'in:id,en'],
            'return_to' => ['nullable', 'string', 'max:2048'],
        ];
    }
}
