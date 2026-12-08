<?php

# [BACKEND] Service Provider utama aplikasi: singleton sanitizer, pendaftaran Policy, dan Rate Limiter

namespace App\Providers;

use App\Models\Artikel;
use App\Models\User;
use App\Policies\ArtikelPolicy;
use App\Policies\UserPolicy;
use App\Services\ArticleHtmlSanitizer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    # Daftarkan ArticleHtmlSanitizer sebagai singleton agar konfigurasi HTML sanitizer hanya dibangun sekali
    public function register(): void
    {
        $this->app->singleton(ArticleHtmlSanitizer::class);
    }

    # Inisialisasi policy otorisasi dan aturan pembatasan laju request (rate limiting)
    public function boot(): void
    {
        # Petakan model User dan Artikel ke masing-masing kelas Policy
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Artikel::class, ArtikelPolicy::class);

        # Batas rate limit API terautentikasi: maks 60 request per menit per pengguna
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by((string) $request->user()->id);
        });

        # Batas rate limit registrasi: maks 5 percobaan per menit per alamat IP
        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        # Batas rate limit login: maks 5 percobaan per menit per kombinasi email + alamat IP
        RateLimiter::for('login', function (Request $request) {
            $email = Str::lower((string) $request->input('email'));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });
    }
}
