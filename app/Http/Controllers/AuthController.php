<?php

# [BACKEND] Controller autentikasi web (registrasi, login berbasis session, dan logout)

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    # Daftarkan akun pengguna baru dengan role bawaan `user` dan status `aktif`
    public function register(RegisterRequest $request): RedirectResponse
    {
        $data = $request->validated();

        User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => 'user',
            'status' => 'aktif',
            'profile_photo_path' => null,
        ]);

        return redirect()
            ->route('login')
            ->with('success', __('Registrasi berhasil. Silakan login.'));
    }

    # Verifikasi kredensial dan status aktif user, buat session login, lalu arahkan sesuai role
    public function login(LoginRequest $request): RedirectResponse
    {
        $credentials = $request->validated();

        # Verifikasi kecocokan email dan password tanpa membuat session terlebih dahulu
        if (! Auth::validate($credentials)) {
            return back()
                ->withErrors([
                    'email' => __('Email atau password salah.'),
                ])
                ->onlyInput('email');
        }

        # Pastikan akun masih ada dan berstatus aktif (tidak diblokir admin)
        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! $user->isActive()) {
            return back()
                ->withErrors([
                    'email' => __('Akun tidak aktif atau diblokir.'),
                ])
                ->onlyInput('email');
        }

        # Masuk ke sesi autentikasi dan regenerasi ID session untuk mencegah session fixation
        Auth::login($user);
        $request->session()->regenerate();

        # Arahkan admin ke dashboard admin, sedangkan pengguna biasa ke beranda
        if ($user->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }

        return redirect()->route('homepage');
    }

    # Akhiri sesi login web, hanguskan session lama, dan buat ulang token CSRF
    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
