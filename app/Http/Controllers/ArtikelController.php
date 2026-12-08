<?php

# [BACKEND] Controller CRUD artikel milik pengguna (daftar, buat, lihat, ubah, dan hapus artikel)

namespace App\Http\Controllers;

use App\Http\Requests\ArticleRequest;
use App\Models\Artikel;
use App\Services\ArticleHtmlSanitizer;
use App\Support\UploadPath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class ArtikelController extends Controller
{
    # Ambil daftar artikel milik pengguna yang login dengan paginasi 10 item per halaman
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Artikel::class);
        $artikel = Artikel::query()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->orderByDesc('id')
            ->paginate(10);

        return response()->json($artikel);
    }

    # Buat artikel baru: sanitasi HTML, unggah gambar opsional, lalu simpan dengan status menunggu moderasi
    public function store(ArticleRequest $request): JsonResponse
    {
        # Ambil field tervalidasi lalu bersihkan isi HTML agar bebas tag berbahaya (XSS)
        $data = $request->safe()->only([
            'judul',
            'kategori',
            'isi',
        ]);

        $sanitizer = app(ArticleHtmlSanitizer::class);
        $data['isi'] = $sanitizer->sanitize($data['isi']);

        # Tolak artikel jika setelah sanitasi tidak tersisa teks nyata
        if (! $sanitizer->hasText($data['isi'])) {
            throw ValidationException::withMessages([
                'isi' => __('article.validation.content_required'),
            ]);
        }

        $path = null;

        try {
            # Simpan file gambar artikel ke disk public jika disertakan pengguna
            if ($request->hasFile('gambar')) {
                $path = $request->file('gambar')
                    ->store('artikel-images', 'public');

                if (! $path) {
                    throw new \RuntimeException(
                        __('article.messages.create_failed')
                    );
                }

                $data['gambar'] = $path;
            }

            # Simpan record artikel dalam transaksi DB dengan pemilik saat ini dan status awal menunggu
            $artikel = new Artikel($data);
            $artikel->user_id = $request->user()->id;
            $artikel->status = 'menunggu';
            DB::transaction(function () use ($artikel) {
                if (! $artikel->save()) {
                    throw new \RuntimeException('Article was not persisted.');
                }
            });

            return response()->json([
                'message' => __('article.messages.created'),
                'data' => $artikel,
            ], 201);
        } catch (Throwable $e) {
            # Hapus gambar yang terlanjur terunggah jika penyimpanan ke DB gagal
            report($e);

            if ($path) {
                $this->cleanupFile($path);
            }

            return response()->json([
                'message' => __('article.messages.create_failed'),
            ], 500);
        }
    }

    # Ambil detail satu artikel sesuai policy; tampilkan moderation_revision khusus bagi moderator/admin
    public function show(
        Request $request,
        Artikel $artikel
    ): JsonResponse {
        Gate::authorize('view', $artikel);

        if (Gate::allows('moderate', $artikel)) {
            $artikel->makeVisible('moderation_revision');
        }

        return response()->json([
            'data' => $artikel,
        ]);
    }

    # Perbarui artikel pengguna: sanitasi ulang, reset status ke menunggu, naikkan revisi, dan ganti gambar
    public function update(
        ArticleRequest $request,
        Artikel $artikel
    ): JsonResponse {
        # Otorisasi kepemilikan & validasi isi setelah sanitasi HTML
        Gate::authorize('update', $artikel);

        $data = $request->safe()->only([
            'judul',
            'kategori',
            'isi',
        ]);

        $sanitizer = app(ArticleHtmlSanitizer::class);
        $data['isi'] = $sanitizer->sanitize($data['isi']);

        if (! $sanitizer->hasText($data['isi'])) {
            throw ValidationException::withMessages([
                'isi' => __('article.validation.content_required'),
            ]);
        }

        $newPath = null;

        try {
            # Unggah gambar baru terlebih dahulu sebelum mengubah baris di database
            if ($request->hasFile('gambar')) {
                $newPath = $request->file('gambar')
                    ->store('artikel-images', 'public');

                if (! $newPath) {
                    throw new \RuntimeException(
                        __('article.messages.update_failed')
                    );
                }

                $data['gambar'] = $newPath;
            }

            # Kunci baris artikel (lockForUpdate), reset status ke menunggu, dan naikkan moderation_revision
            $oldPath = DB::transaction(function () use ($artikel, $data) {
                $locked = Artikel::query()->lockForUpdate()->findOrFail($artikel->getKey());
                $oldPath = $locked->gambar;
                $locked->fill($data);
                $locked->status = 'menunggu';
                $locked->moderation_revision++;

                if (! $locked->save()) {
                    throw new \RuntimeException('Article was not persisted.');
                }

                return $oldPath;
            });
        } catch (Throwable $e) {
            # Hapus gambar baru jika transaksi update gagal agar tidak meninggalkan file yatim
            report($e);

            if ($newPath) {
                $this->cleanupFile($newPath);
            }

            return response()->json([
                'message' => __('article.messages.update_failed'),
            ], 500);
        }

        # Hapus file gambar lama setelah transaksi database dipastikan berhasil commit
        if ($newPath && $oldPath && $newPath !== $oldPath) {
            $this->cleanupFile($oldPath);
        }

        return response()->json([
            'message' => __('article.messages.updated'),
            'data' => $artikel->fresh(),
        ]);
    }

    # Hapus (soft delete) artikel milik pengguna beserta pembersihan file gambar terkait
    public function destroy(
        Request $request,
        Artikel $artikel
    ): JsonResponse {
        Gate::authorize('delete', $artikel);

        $path = $artikel->gambar;

        # Jalankan penghapusan record artikel di dalam transaksi database
        try {
            DB::transaction(function () use ($artikel) {
                if (! $artikel->delete()) {
                    throw new \RuntimeException('Article was not deleted.');
                }
            });
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => __('article.messages.delete_failed'),
            ], 500);
        }

        # Hapus file gambar fisik setelah record berhasil dihapus dari database
        if ($path) {
            $this->cleanupFile($path);
        }

        return response()->json([
            'message' => __('article.messages.deleted'),
        ]);
    }

    # Hapus file gambar dari disk public secara aman tanpa menutupi exception utama
    private function cleanupFile(string $path): void
    {
        # Pastikan path benar-benar berada di dalam direktori artikel-images
        if (! UploadPath::isImage($path, 'artikel-images')) {
            return;
        }

        try {
            $deleted = Storage::disk('public')->delete($path);

            if (! $deleted) {
                report(new \RuntimeException(
                    'Article file cleanup failed.'
                ));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
