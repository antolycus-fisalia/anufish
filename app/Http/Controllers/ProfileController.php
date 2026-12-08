<?php

# [BACKEND] Controller profil pengguna untuk melihat dan memperbarui data akun serta foto profil (Web & API)

namespace App\Http\Controllers;

use App\Http\Requests\ProfileRequest;
use App\Support\UploadPath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class ProfileController extends Controller
{
    # Tampilkan informasi profil dan URL foto profil pengguna yang sedang login
    public function show(Request $request): View|JsonResponse
    {
        $user = $request->user();
        $photoUrl = $user->profilePhotoUrl();

        # Kembalikan JSON beserta photo_url jika diakses lewat API
        if ($request->expectsJson()) {
            return response()->json(['data' => [...$user->toArray(), 'photo_url' => $photoUrl]]);
        }

        return view('pages.profile.show', [
            'user' => $user,
            'photoUrl' => $photoUrl,
        ]);
    }

    # Perbarui data profil pengguna, unggah foto profil baru, dan bersihkan foto lama bila berhasil
    public function update(ProfileRequest $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();

        # Ambil field profil tervalidasi tanpa file mentah profile_photo
        $data = $request->safe()->except('profile_photo');

        $oldPhotoPath = $user->profile_photo_path;
        $newPhotoPath = null;

        # Simpan foto profil baru ke disk public jika pengguna mengunggah file
        if ($request->hasFile('profile_photo')) {
            $newPhotoPath = $request
                ->file('profile_photo')
                ->store('profile-photos', 'public');

            $data['profile_photo_path'] = $newPhotoPath;
        }

        # Simpan perubahan profil ke database; hapus foto baru jika update gagal
        try {
            $user->update($data);
        } catch (Throwable $exception) {
            if ($newPhotoPath !== null) {
                Storage::disk('public')->delete($newPhotoPath);
            }

            throw $exception;
        }

        # Hapus foto profil lama setelah database berhasil diperbarui
        if ($newPhotoPath !== null && UploadPath::isImage($oldPhotoPath, 'profile-photos')) {
            Storage::disk('public')->delete($oldPhotoPath);
        }

        # Kembalikan JSON terbaru untuk API atau redirect ke halaman profil dengan pesan sukses
        if ($request->expectsJson()) {
            return $this->show($request);
        }

        return to_route('profile.show')
            ->with('success', __('Profil berhasil diperbarui.'));
    }
}
