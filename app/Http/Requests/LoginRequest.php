<?php

# [BACKEND] Form Request validasi kredensial login (email dan password) untuk Web & REST API

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    # Endpoint login bersifat publik bagi tamu
    public function authorize(): bool
    {
        return true;
    }

    # Pastikan email berformat valid dan password wajib diisi
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ];
    }
}
