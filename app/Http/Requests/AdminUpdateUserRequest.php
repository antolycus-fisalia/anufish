<?php

# [BACKEND] Form Request validasi pembaruan nama dan email pengguna oleh admin

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminUpdateUserRequest extends FormRequest
{
    # Hanya pengguna ber-role `admin` yang diizinkan menjalankan request ini
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    # Aturan validasi nama & email unik (kecualikan email milik user target itu sendiri)
    public function rules(): array
    {
        $targetUser = $this->route('user');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')
                    ->ignore($targetUser),
            ],
        ];
    }

    # Pesan error validasi terlokalisasi untuk form edit pengguna admin
    public function messages(): array
    {
        return [
            'name.required' => __('admin_users.validation.name_required'),
            'name.string' => __('admin_users.validation.name_string'),
            'name.max' => __('admin_users.validation.name_max'),
            'email.required' => __('admin_users.validation.email_required'),
            'email.email' => __('admin_users.validation.email_invalid'),
            'email.max' => __('admin_users.validation.email_max'),
            'email.unique' => __('admin_users.validation.email_unique'),
        ];
    }
}
