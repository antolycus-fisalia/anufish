<?php

# [BACKEND] Form Request validasi unggahan foto scan ikan (JPG/PNG/WebP maks 5 MB) dan operation_id UUID

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ScanUploadRequest extends FormRequest
{
    # Hanya pengguna yang login yang boleh mengunggah foto scan ikan
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    # Validasi ketat ekstensi, MIME type aktual, ukuran maks 5 MB, serta format UUID operation_id opsional
    public function rules(): array
    {
        return [
            'operation_id' => ['sometimes', 'required', 'uuid'],
            'fish_image' => [
                'required',
                'file',
                'image',
                'extensions:jpg,jpeg,png,webp',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:5120',
            ],
        ];
    }

    # Pesan error validasi terlokalisasi untuk unggahan foto scan
    public function messages(): array
    {
        return [
            'operation_id.required' => __('history.operation_invalid'),
            'operation_id.uuid' => __('history.operation_invalid'),
            'fish_image.required' => __('Foto ikan wajib diunggah.'),
            'fish_image.file' => __('File yang diunggah tidak valid.'),
            'fish_image.image' => __('File harus berupa gambar.'),
            'fish_image.extensions' => __('Format gambar harus JPG, JPEG, PNG, atau WebP.'),
            'fish_image.mimes' => __('Format gambar harus JPG, JPEG, PNG, atau WebP.'),
            'fish_image.mimetypes' => __('Tipe MIME gambar tidak valid.'),
            'fish_image.max' => __('Ukuran gambar maksimal adalah 5 MB.'),
        ];
    }
}
