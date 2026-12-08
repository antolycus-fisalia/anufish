<?php

# [BACKEND] Definisi seluruh endpoint REST API versi 1 (/api/v1) menggunakan autentikasi token Sanctum

# Import seluruh controller yang melayani respons JSON REST API
use App\Http\Controllers\Admin\AdminArtikelListController;
use App\Http\Controllers\Admin\AdminArtikelModerationController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AdminUserEditController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\ArtikelController;
use App\Http\Controllers\ArtikelSayaNotificationController;
use App\Http\Controllers\FishController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicArticleController;
use App\Http\Controllers\PublicArticleDetailController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\ScanHistoryController;
use Illuminate\Support\Facades\Route;

# Grup utama seluruh endpoint API berawalan /api/v1
Route::prefix('v1')->name('api.v1.')->group(function () {
    # Endpoint health check publik (liveness & readiness database)
    Route::get('/up', [HealthController::class, 'live'])->name('health.live');
    Route::get('/ready', [HealthController::class, 'ready'])->name('health.ready');

    # Endpoint autentikasi publik untuk registrasi & login guna memperoleh token Sanctum
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:register')->name('auth.register');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('auth.login');

    # Grup endpoint terproteksi: wajib token Sanctum valid, akun aktif, dan terkena rate limit API
    Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
        # Informasi pengguna aktif saat ini & pencabutan token logout
        Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        # Data beranda & manajemen profil pengguna
        Route::get('/home', HomeController::class)->name('home');
        Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
        Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');

        # Grup endpoint ensiklopedia ikan (pencarian, detail taksonomi, extras, dan galeri foto)
        Route::prefix('fish')->name('fish.')->controller(FishController::class)
            ->where(['taxonId' => '[1-9][0-9]{0,9}'])->group(function () {
                # Daftar ikan default / jelajah awal
                Route::get('/', 'index')->name('index');
                # Cari ikan berdasarkan kata kunci dan bahasa
                Route::get('/search', 'search')->name('search');
                # Detail taksonomi satu spesies ikan
                Route::get('/taxa/{taxonId}', 'show')->name('show');
                # Data tambahan (deskripsi & info pendukung) spesies ikan
                Route::get('/taxa/{taxonId}/extras', 'extras')->name('extras');
                # Daftar foto observasi spesies ikan
                Route::get('/taxa/{taxonId}/photos', 'photos')->name('photos');
            });

        # Grup endpoint pemindaian ikan AI dan riwayat scan pengguna
        Route::prefix('scan')->name('scan.')->group(function () {
            # Upload foto ikan untuk diidentifikasi menggunakan 9Router Vision AI
            Route::post('/upload', [ScanController::class, 'upload'])->name('upload');
            # Resolusi nama spesies ke referensi iNaturalist
            Route::get('/reference', [ScanController::class, 'reference'])->middleware('throttle:30,1')->name('reference');
            # Daftar riwayat scan milik pengguna
            Route::get('/history', [ScanHistoryController::class, 'index'])->name('history.index');
            # Detail satu riwayat scan
            Route::get('/history/{history}', [ScanHistoryController::class, 'show'])->whereNumber('history')->name('history.show');
            # Ambil file gambar asli dari riwayat scan
            Route::get('/history/{history}/image', [ScanHistoryController::class, 'image'])->whereNumber('history')->name('history.image');
            # Cocokkan ulang kandidat riwayat scan ke data iNaturalist
            Route::post('/history/{history}/reference', [ScanHistoryController::class, 'reference'])
                ->whereNumber('history')->middleware('throttle:30,1')->name('history.reference');
        });

        # Endpoint artikel komunitas yang sudah disetujui (daftar & detail)
        Route::get('/articles', [PublicArticleController::class, 'index'])->name('public-articles.index');
        Route::get('/articles/{artikel}', [PublicArticleDetailController::class, 'show'])
            ->whereNumber('artikel')->name('public-articles.show');

        # Grup endpoint CRUD artikel milik pengguna sendiri
        Route::prefix('my/articles')->name('articles.')->controller(ArtikelController::class)->group(function () {
            # Daftar artikel milik pengguna
            Route::get('/', 'index')->name('index');
            # Buat artikel baru
            Route::post('/', 'store')->name('store');
            # Lihat detail satu artikel milik pengguna
            Route::get('/{artikel}', 'show')->whereNumber('artikel')->name('show');
            # Ubah artikel milik pengguna
            Route::put('/{artikel}', 'update')->whereNumber('artikel')->name('update');
            # Hapus artikel milik pengguna
            Route::delete('/{artikel}', 'destroy')->whereNumber('artikel')->name('destroy');
        });

        # Grup endpoint notifikasi status moderasi artikel pengguna
        Route::prefix('notifications')->name('notifications.')->controller(ArtikelSayaNotificationController::class)->group(function () {
            # Daftar notifikasi moderasi pengguna
            Route::get('/', 'index')->name('index');
            # Tandai seluruh notifikasi sudah dibaca
            Route::post('/read-all', 'markAllRead')->name('read-all');
            # Tandai satu notifikasi (UUID) sudah dibaca
            Route::post('/{notificationId}/read', 'markRead')->whereUuid('notificationId')->name('read');
        });

        # Grup endpoint khusus admin (dashboard, manajemen pengguna, dan moderasi artikel)
        Route::prefix('admin')->name('admin.')->middleware('admin')->group(function () {
            # Statistik ringkas dashboard admin
            Route::get('/dashboard', [AdminController::class, 'index'])->name('dashboard');
            # Daftar, detail, dan edit data pengguna oleh admin
            Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
            Route::get('/users/{user}', [AdminUserController::class, 'show'])->whereNumber('user')->name('users.show');
            Route::put('/users/{user}', [AdminUserEditController::class, 'update'])->whereNumber('user')->name('users.update');
            # Antrean daftar & detail artikel untuk moderasi admin
            Route::get('/articles', [AdminArtikelListController::class, 'index'])->name('articles.index');
            Route::get('/articles/{artikel}', [AdminArtikelListController::class, 'show'])->whereNumber('artikel')->name('articles.show');
            # Aksi moderasi admin: setujui, tolak, atau hapus artikel
            Route::post('/articles/{artikel}/approve', [AdminArtikelModerationController::class, 'approve'])->whereNumber('artikel')->name('articles.approve');
            Route::post('/articles/{artikel}/reject', [AdminArtikelModerationController::class, 'reject'])->whereNumber('artikel')->name('articles.reject');
            Route::post('/articles/{artikel}/delete', [AdminArtikelModerationController::class, 'delete'])->whereNumber('artikel')->name('articles.delete');
        });
    });
});
