<?php

# [BACKEND] Controller penggantian bahasa antarmuka (ID / EN) dengan proteksi open-redirect

namespace App\Http\Controllers;

use App\Http\Requests\LocaleRequest;
use Illuminate\Http\RedirectResponse;

class LocaleController extends Controller
{
    # Simpan pilihan bahasa ke session lalu kembalikan pengguna ke halaman sebelumnya secara aman
    public function update(LocaleRequest $request): RedirectResponse
    {
        # Simpan kode locale tervalidasi (id/en) ke dalam session
        $data = $request->validated();
        $request->session()->put('locale', $data['locale']);

        # Validasi URL tujuan harus berupa path internal (cegah open-redirect dan header injection)
        $returnTo = $data['return_to'] ?? '/';
        if (! str_starts_with($returnTo, '/') || str_starts_with($returnTo, '//') || preg_match('/[\\\\\r\n]/', $returnTo)) {
            $returnTo = '/';
        }

        return redirect($returnTo);
    }
}
