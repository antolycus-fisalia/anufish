<?php

# [BACKEND] Policy otorisasi model User untuk memastikan profil hanya bisa diubah pemiliknya sendiri

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    # Izinkan pembaruan profil hanya jika ID user yang login sama dengan ID profil target
    public function update(User $user, User $profile): bool
    {
        return $user->id === $profile->id;
    }
}
