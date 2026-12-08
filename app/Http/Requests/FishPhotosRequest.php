<?php

# [BACKEND] Form Request validasi parameter cursor paginasi (before) untuk galeri foto spesies ikan

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FishPhotosRequest extends FormRequest
{
    # Hanya izinkan pengguna yang sudah terautentikasi
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    # Validasi parameter opsional `before` sebagai integer positif ID observasi
    public function rules(): array
    {
        return ['before' => ['nullable', 'integer', 'min:1', 'max:'.PHP_INT_MAX]];
    }
}
