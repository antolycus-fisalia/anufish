<?php

# [BACKEND] Controller admin untuk melihat daftar pengguna (dengan pencarian) dan detail satu akun user

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AdminUserController extends Controller
{
    # Jumlah baris pengguna per halaman paginasi
    private const PER_PAGE = 10;

    # Daftar kolom user non-sensitif yang diizinkan tampil di daftar dan detail admin
    private const USER_FIELDS = [
        'id',
        'name',
        'email',
        'role',
        'status',
        'created_at',
    ];

    # Tampilkan daftar pengguna dengan fitur pencarian nama/email dan paginasi (Web & API)
    public function index(Request $request): View|JsonResponse
    {
        # Validasi parameter query opsional search (maks 100 karakter) dan nomor halaman
        $validated = Validator::make($request->query(), [
            'search' => ['sometimes', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ])->validate();

        $search = trim($validated['search'] ?? '');

        # Ambil daftar pengguna terbaru; escape karakter wildcard LIKE (!, %, _) agar pencarian aman
        $users = User::query()
            ->select(self::USER_FIELDS)
            ->when($search !== '', function ($query) use ($search) {
                $term = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

                $query->where(function ($query) use ($term) {
                    $query->whereRaw("name LIKE ? ESCAPE '!'", [$term])
                        ->orWhereRaw("email LIKE ? ESCAPE '!'", [$term]);
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        # Kembalikan JSON untuk klien API atau render Blade daftar pengguna
        if ($request->expectsJson()) {
            return response()->json($users);
        }

        return view('pages.admin.users.index', [
            'users' => $users,
            'search' => $search,
        ]);
    }

    # Tampilkan informasi detail satu akun pengguna (Web & API)
    public function show(
        Request $request,
        User $user
    ): View|JsonResponse {
        $data = $user->only(self::USER_FIELDS);

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $data,
            ]);
        }

        return view('pages.admin.users.show', [
            'user' => $user,
        ]);
    }
}
