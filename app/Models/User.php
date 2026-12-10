<?php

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

#[Fillable([
    'name',
    'email',
    'password',
    'role',
    'status',
    'profile_photo_path',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isActive(): bool
    {
        return $this->status === 'aktif';
    }

    public function profilePhotoUrl(): ?string
    {
        if (! UploadPath::isImage($this->profile_photo_path, 'profile-photos')) {
            return null;
        }

        $disk = Storage::disk('public');
        $dimensions = @getimagesize($disk->path($this->profile_photo_path));

        return $dimensions && $dimensions[0] >= 32 && $dimensions[1] >= 32
            ? $disk->url($this->profile_photo_path)
            : null;
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
