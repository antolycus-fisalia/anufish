<?php

# [BACKEND] Policy otorisasi hak akses atas model Artikel (lihat, buat, ubah, hapus, dan moderasi)

namespace App\Policies;

use App\Models\Artikel;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ArtikelPolicy
{
    # Izinkan pengguna melihat daftar artikel pribadinya jika akun berstatus aktif
    public function viewAny(User $user): Response
    {
        return $this->create($user);
    }

    # Izinkan pembuatan artikel baru hanya bagi pengguna dengan status akun `aktif`
    public function create(User $user): Response
    {
        return $user->status === 'aktif' ? Response::allow() : $this->denied();
    }

    # Izinkan melihat detail artikel hanya jika user aktif dan merupakan pemilik artikel atau admin
    public function view(User $user, Artikel $artikel): Response
    {
        return $user->status === 'aktif' && ($user->id === $artikel->user_id || $user->isAdmin())
            ? Response::allow() : $this->denied();
    }

    # Izinkan penyuntingan artikel hanya bagi pemilik asli yang akunnya masih aktif
    public function update(User $user, Artikel $artikel): Response
    {
        return $user->status === 'aktif' && $user->id === $artikel->user_id
            ? Response::allow() : $this->denied();
    }

    # Izinkan penghapusan artikel dengan syarat sama seperti hak ubah (pemilik aktif)
    public function delete(User $user, Artikel $artikel): Response
    {
        return $this->update($user, $artikel);
    }

    # Izinkan aksi moderasi (approve/reject/delete admin) hanya untuk admin berstatus aktif
    public function moderate(User $user, Artikel $artikel): Response
    {
        return $user->status === 'aktif' && $user->isAdmin() ? Response::allow() : $this->denied();
    }

    # Bangun respons penolakan otorisasi (403) dengan pesan terlokalisasi
    private function denied(): Response
    {
        return Response::deny(__('article.messages.forbidden'));
    }
}
