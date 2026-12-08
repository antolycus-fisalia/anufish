<?php

# [BACKEND] Model Eloquent tabel users untuk autentikasi, role, status akun, dan profil pengguna

namespace App\Models;

use App\Support\UploadPath;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

# Kolom yang diizinkan untuk mass-assignment saat create/update user
#[Fillable([
    'name',
    'email',
    'password',
    'role',
    'status',
    'profile_photo_path',
])]
# Kolom sensitif yang disembunyikan saat model diubah menjadi array atau JSON
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    # Aktifkan token API Sanctum, factory data dummy, dan fitur notifikasi Laravel
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    # Cek apakah pengguna memiliki hak akses sebagai administrator
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    # Cek apakah akun pengguna berada dalam status aktif dan boleh mengakses aplikasi
    public function isActive(): bool
    {
        return $this->status === 'aktif';
    }

    # Bangun URL publik foto profil jika file gambar valid dan berukuran minimal 32x32 piksel
    public function profilePhotoUrl(): ?string
    {
        # Tolak path yang tidak valid atau berada di luar folder profile-photos
        if (! UploadPath::isImage($this->profile_photo_path, 'profile-photos')) {
            return null;
        }

        # Baca dimensi gambar aktual dari disk public untuk mencegah file rusak/palsu
        $disk = Storage::disk('public');
        $dimensions = @getimagesize($disk->path($this->profile_photo_path));

        # Kembalikan URL gambar hanya jika ukuran minimal terpenuhi
        return $dimensions && $dimensions[0] >= 32 && $dimensions[1] >= 32
            ? $disk->url($this->profile_photo_path)
            : null;
    }

    # Konversi otomatis tipe data kolom (tanggal verifikasi & auto-hashing password)
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
