<?php

# [BACKEND] Controller autentikasi REST API v1 berbasis token Bearer Laravel Sanctum

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    # Daftarkan pengguna baru lewat API dan kembalikan data user dengan status HTTP 201
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => 'user',
            'status' => 'aktif',
        ]);

        return response()->json(['data' => $user], 201);
    }

    # Validasi login API, cek status aktif akun, lalu terbitkan Bearer token Sanctum berlaku 30 hari
    public function login(LoginRequest $request): JsonResponse
    {
        # Cek kredensial terhadap guard web tanpa membuat cookie session
        $credentials = $request->validated();
        $valid = Auth::guard('web')->validate($credentials);
        $user = $valid ? User::where('email', $credentials['email'])->first() : null;

        # Tolak dengan error validasi jika kredensial salah, atau 403 bila akun nonaktif
        if (! $user) {
            throw ValidationException::withMessages(['email' => __('Email atau password salah.')]);
        }
        abort_unless($user->isActive(), 403, __('Akun tidak aktif atau diblokir.'));

        # Terbitkan Personal Access Token dengan masa berlaku 30 hari dan header anti-cache
        $expiresAt = now()->addDays(30);
        $token = $user->createToken('anufish-api', ['*'], $expiresAt);

        return response()->json([
            'data' => $user,
            'token_type' => 'Bearer',
            'access_token' => $token->plainTextToken,
            'expires_at' => $expiresAt->toISOString(),
        ])->header('Cache-Control', 'no-store');
    }

    # Kembalikan data akun pengguna yang terautentikasi oleh token Sanctum saat ini
    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()]);
    }

    # Cabut (hapus) token Sanctum aktif yang dipakai pada request logout ini
    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(['message' => __('Keluar')]);
    }
}
