<?php

# [BACKEND] Definisi seluruh rute halaman web Anufish (berbasis session & tampilan Blade)

# Import seluruh controller web yang dipakai pada definisi rute
use App\Http\Controllers\Admin\AdminArtikelListController;
use App\Http\Controllers\Admin\AdminArtikelModerationController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AdminUserEditController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\ArtikelController;
use App\Http\Controllers\ArtikelSayaNotificationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FishController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicArticleController;
use App\Http\Controllers\PublicArticleDetailController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\ScanHistoryController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Language
|--------------------------------------------------------------------------
*/

# Endpoint pengubah bahasa antarmuka aplikasi (ID / EN) yang tersimpan di session
Route::post('/language', [LocaleController::class, 'update'])
    ->name('locale.update');

/*
|--------------------------------------------------------------------------
| Authenticated Routes
|--------------------------------------------------------------------------
*/

# Grup rute yang hanya bisa diakses pengguna yang sudah login (session auth)
Route::middleware('auth')->group(function () {

    # Grup halaman admin untuk melihat daftar dan detail antrean artikel
    Route::prefix('admin/artikel')
        ->name('admin.artikel.')
        ->middleware('admin')
        ->controller(AdminArtikelListController::class)
        ->group(function () {
            # Daftar seluruh artikel yang masuk antrean moderasi admin
            Route::get('/', 'index')->name('index');

            # Detail satu artikel untuk ditinjau admin
            Route::get('/{artikel}', 'show')
                ->whereNumber('artikel')
                ->name('show');
        });

    # Grup halaman manajemen artikel pribadi milik pengguna yang sedang login
    Route::prefix('artikel-saya')->name('artikel-saya.')->group(function () {
        # Tampilkan halaman daftar Artikel Saya
        Route::view('/', 'pages.article.mine.index')->name('index');

        # Grup endpoint notifikasi status moderasi artikel (FSH-30)
        Route::prefix('notifikasi')
            ->name('notifikasi.')
            ->controller(ArtikelSayaNotificationController::class)
            ->group(function () {
                # Ambil daftar notifikasi moderasi milik pengguna
                Route::get('/', 'index')->name('index');

                # Tandai seluruh notifikasi pengguna sebagai sudah dibaca
                Route::post('/baca-semua', 'markAllRead')->name('baca_semua');

                # Tandai satu notifikasi (UUID) sebagai sudah dibaca
                Route::post('/{notificationId}/baca', 'markRead')
                    ->whereUuid('notificationId')
                    ->name('baca');
            });

        # Tampilkan form pembuatan artikel baru
        Route::view('/buat', 'pages.article.form')->name('create');
        # Tampilkan form penyuntingan artikel berdasarkan ID numerik
        Route::view('/{artikel}/edit', 'pages.article.form')->whereNumber('artikel')->name('edit');
    });

    # Halaman beranda utama (homepage) setelah pengguna login
    Route::get('/', HomeController::class)
        ->name('homepage');

    # Proses keluar (logout) dan penghapusan sesi pengguna
    Route::post('/logout', [AuthController::class, 'logout'])
        ->name('logout');

    /*
    |--------------------------------------------------------------------------
    | Scan
    |--------------------------------------------------------------------------
    */

    # Grup fitur scan ikan (upload foto, riwayat scan, dan resolusi referensi spesies)
    Route::prefix('scan')->name('scan.')->group(function () {

        # Tampilkan halaman utama scan foto/kamera ikan
        Route::view('/', 'pages.scan.index')
            ->name('index');

        # Tampilkan halaman transisi loading saat membuka detail referensi ikan
        Route::view('/detail-loading', 'pages.scan.detail-loading')
            ->name('detail-loading');

        # Daftar riwayat hasil scan milik pengguna
        Route::get('/history', [ScanHistoryController::class, 'index'])
            ->name('history.index');

        # Detail satu catatan riwayat scan
        Route::get('/history/{history}', [ScanHistoryController::class, 'show'])
            ->whereNumber('history')
            ->name('history.show');

        # Streaming file gambar scan privat milik pengguna
        Route::get('/history/{history}/image', [ScanHistoryController::class, 'image'])
            ->whereNumber('history')
            ->name('history.image');

        # Cocokkan ulang kandidat riwayat scan ke data iNaturalist (rate limit 30/menit)
        Route::post('/history/{history}/reference', [ScanHistoryController::class, 'reference'])
            ->whereNumber('history')
            ->middleware('throttle:30,1')
            ->name('history.reference');

        # Grup aksi scan aktif (upload foto ke AI & cari referensi cepat)
        Route::controller(ScanController::class)->group(function () {

            # Terima upload foto ikan lalu identifikasi lewat 9Router Vision AI
            Route::post('/upload', 'upload')
                ->name('upload');

            # Cari referensi iNaturalist berdasarkan nama spesies hasil scan (rate limit 30/menit)
            Route::get('/reference', 'reference')
                ->middleware('throttle:30,1')
                ->name('reference');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Profile
    |--------------------------------------------------------------------------
    */

    # Grup halaman profil untuk melihat dan memperbarui data akun pengguna
    Route::prefix('profile')
        ->name('profile.')
        ->controller(ProfileController::class)
        ->group(function () {

            # Tampilkan halaman profil pengguna
            Route::get('/', 'show')
                ->name('show');

            # Simpan perubahan nama, email, password, atau foto profil
            Route::put('/', 'update')
                ->name('update');
        });

    /*
    |--------------------------------------------------------------------------
    | Fish
    |--------------------------------------------------------------------------
    */

    # Grup ensiklopedia spesies ikan berbasis API iNaturalist
    Route::prefix('fish')
        ->name('fish.')
        ->controller(FishController::class)
        ->where(['taxonId' => '[1-9][0-9]{0,9}'])
        ->group(function () {

            # Halaman utama jelajah spesies ikan
            Route::get('/', 'index')
                ->name('index');

            # Endpoint pencarian spesies ikan berdasarkan kata kunci & bahasa
            Route::get('/search', 'search')
                ->name('search');

            # Halaman detail taksonomi satu spesies ikan
            Route::get('/taxa/{taxonId}', 'show')
                ->name('show');

            # Endpoint asinkron untuk memuat deskripsi & informasi tambahan spesies
            Route::get('/taxa/{taxonId}/extras', 'extras')
                ->name('extras');

            # Endpoint galeri foto spesies ikan
            Route::get('/taxa/{taxonId}/photos', 'photos')
                ->name('photos');
        });

    /*
    |--------------------------------------------------------------------------
    | Articles
    |--------------------------------------------------------------------------
    */

    # Daftar artikel komunitas yang sudah disetujui untuk dibaca publik
    Route::get('/artikel-publik', [PublicArticleController::class, 'index'])
        ->name('artikel-publik.index');

    # Detail satu artikel komunitas publik
    Route::get('/artikel-publik/{artikel}', [PublicArticleDetailController::class, 'show'])
        ->whereNumber('artikel')
        ->name('artikel-publik.show');

    # Grup endpoint CRUD artikel milik pengguna (dipanggil dari halaman Artikel Saya & form)
    Route::prefix('artikel')
        ->name('artikel.')
        ->controller(ArtikelController::class)
        ->group(function () {

            # Ambil daftar artikel milik pengguna
            Route::get('/', 'index')
                ->name('index');

            # Simpan artikel baru yang dibuat pengguna
            Route::post('/', 'store')
                ->name('store');

            # Ambil detail satu artikel milik pengguna
            Route::get('/{artikel}', 'show')
                ->name('show');

            # Perbarui isi atau gambar artikel milik pengguna
            Route::put('/{artikel}', 'update')
                ->name('update');

            # Hapus (soft delete) artikel milik pengguna
            Route::delete('/{artikel}', 'destroy')
                ->name('destroy');
        });

    /*
    |--------------------------------------------------------------------------
    | Admin
    |--------------------------------------------------------------------------
    */

    # Dashboard statistik khusus admin
    Route::get('/admin', [AdminController::class, 'index'])
        ->middleware('admin')
        ->name('admin.dashboard');

    /*
    |--------------------------------------------------------------------------
    | Admin Users - FSH-25
    |--------------------------------------------------------------------------
    */

    # Grup manajemen pengguna khusus admin
    Route::prefix('admin/users')
        ->name('admin.users.')
        ->middleware('admin')
        ->group(function () {

            # Daftar seluruh pengguna aplikasi
            Route::get('/', [AdminUserController::class, 'index'])
                ->name('index');

            # Detail informasi satu pengguna
            Route::get('/{user}', [AdminUserController::class, 'show'])
                ->whereNumber('user')
                ->name('show');

            # Form edit data, role, atau status pengguna
            Route::get('/{user}/edit', [AdminUserEditController::class, 'edit'])
                ->whereNumber('user')
                ->name('edit');

            # Simpan perubahan data pengguna dari admin
            Route::put('/{user}', [AdminUserEditController::class, 'update'])
                ->whereNumber('user')
                ->name('update');
        });

    /*
    |--------------------------------------------------------------------------
    | Admin Article Moderation - FSH-29
    |--------------------------------------------------------------------------
    */

    # Grup aksi moderasi artikel oleh admin
    Route::prefix('admin/artikel')
        ->name('admin.artikel.')
        ->middleware('admin')
        ->controller(AdminArtikelModerationController::class)
        ->group(function () {

            # Setujui artikel agar tampil di halaman publik
            Route::post('/{artikel}/approve', 'approve')
                ->whereNumber('artikel')
                ->name('approve');

            # Tolak artikel beserta alasan penolakan
            Route::post('/{artikel}/reject', 'reject')
                ->whereNumber('artikel')
                ->name('reject');

            # Hapus artikel melalui panel moderasi admin
            Route::post('/{artikel}/delete', 'delete')
                ->whereNumber('artikel')
                ->name('delete');
        });
});

/*
|--------------------------------------------------------------------------
| Guest Routes
|--------------------------------------------------------------------------
*/

# Grup rute khusus tamu (pengguna yang belum login)
Route::middleware('guest')->group(function () {

    # Tampilkan halaman form login
    Route::view('/login', 'pages.auth.login')
        ->name('login');

    # Proses autentikasi login dengan pembatasan rate limit
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login.store');

    # Tampilkan halaman form registrasi
    Route::view('/register', 'pages.auth.register')
        ->name('register');

    # Proses pendaftaran akun baru dengan pembatasan rate limit
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:register')
        ->name('register.store');
});
