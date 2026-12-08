<?php

# [BACKEND] Service logika moderasi artikel oleh admin dengan optimistic locking, audit log, dan event notifikasi

namespace App\Services;

use App\Events\ArtikelModerated;
use App\Models\Artikel;
use App\Models\User;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class ArticleModerationService
{
    # Peta transisi status yang sah: hanya menunggu -> disetujui atau menunggu -> ditolak
    private const ALLOWED_TRANSITIONS = [
        'menunggu' => ['disetujui', 'ditolak'],
    ];

    # Setujui artikel agar berstatus disetujui dan tampil di halaman publik
    public function approve(User $admin, Artikel $artikel, int $revision): array
    {
        return $this->transition($admin, $artikel, $revision, 'disetujui', 'approve');
    }

    # Tolak artikel agar berstatus ditolak dan tidak tampil di halaman publik
    public function reject(User $admin, Artikel $artikel, int $revision): array
    {
        return $this->transition($admin, $artikel, $revision, 'ditolak', 'reject');
    }

    # Hapus (soft delete) artikel lewat panel moderasi dengan verifikasi revisi agar aman dari konflik
    public function deleteArticle(User $admin, Artikel $artikel, int $revision): array
    {
        try {
            return DB::transaction(function () use ($admin, $artikel, $revision) {
                # Kunci baris artikel sesuai nomor revisi yang diharapkan; kembalikan conflict jika sudah berubah
                $locked = $this->lock($artikel, $revision);

                if (! $locked) {
                    return $this->conflict();
                }

                # Kebijakan hapus moderasi: lakukan soft delete tanpa mengubah nilai status
                if (! $locked->delete()) {
                    throw new RuntimeException('Article was not deleted.');
                }

                # Jadwalkan audit log dan dispatch event notifikasi setelah transaksi sukses commit
                $this->afterCommit('delete', $admin, $locked);

                return [
                    'success' => true,
                    'status' => 'ok',
                    'message' => __('article.moderation.deleted'),
                    'data' => $locked->fresh(),
                ];
            });
        } catch (Throwable $e) {
            report($e);

            return $this->failed();
        }
    }

    # Jalankan transisi status moderasi secara atomik dalam transaksi DB dan naikkan nomor revisi
    private function transition(User $admin, Artikel $artikel, int $revision, string $target, string $action): array
    {
        try {
            return DB::transaction(function () use ($admin, $artikel, $revision, $target, $action) {
                # Kunci baris artikel dan pastikan moderation_revision masih sama dengan yang dilihat admin
                $locked = $this->lock($artikel, $revision);

                if (! $locked) {
                    return $this->conflict();
                }

                # Cek apakah transisi dari status saat ini ke status tujuan diizinkan
                $allowed = self::ALLOWED_TRANSITIONS[$locked->status] ?? [];

                if (! in_array($target, $allowed, true)) {
                    return $this->conflict();
                }

                # Ubah status artikel, naikkan moderation_revision, lalu simpan ke database
                $locked->status = $target;
                $locked->moderation_revision++;

                if (! $locked->save()) {
                    throw new RuntimeException('Article was not persisted.');
                }

                # Jadwalkan audit log dan notifikasi penulis setelah transaksi commit
                $this->afterCommit($action, $admin, $locked);

                return [
                    'success' => true,
                    'status' => 'ok',
                    'message' => __($target === 'disetujui' ? 'article.moderation.approved' : 'article.moderation.rejected'),
                    'data' => $locked->fresh(),
                ];
            });
        } catch (Throwable $e) {
            report($e);

            return $this->failed();
        }
    }

    # Ambil dan kunci baris artikel (SELECT ... FOR UPDATE) hanya jika moderation_revision cocok
    private function lock(Artikel $artikel, int $revision): ?Artikel
    {
        return Artikel::query()
            ->whereKey($artikel->getKey())
            ->where('moderation_revision', $revision)
            ->lockForUpdate()
            ->first();
    }

    # Format hasil konflik saat artikel sudah diubah atau dimoderasi oleh aksi lain
    private function conflict(): array
    {
        return [
            'success' => false,
            'status' => 'conflict',
            'message' => __('article.moderation.conflict'),
            'data' => null,
        ];
    }

    # Format hasil kegagalan internal saat proses moderasi mengalami error tak terduga
    private function failed(): array
    {
        return [
            'success' => false,
            'status' => 'failed',
            'message' => __('article.moderation.failed'),
            'data' => null,
        ];
    }

    # Catat jejak audit moderasi ke log (hanya aksi, ID admin, dan ID artikel tanpa data sensitif)
    private function audit(string $action, User $admin, Artikel $artikel): void
    {
        Log::info('article.moderated', [
            'action' => $action,
            'actor_id' => $admin->id,
            'artikel_id' => $artikel->id,
        ]);
    }

    # Daftarkan callback DB::afterCommit untuk menulis audit log dan mengirim event ArtikelModerated
    private function afterCommit(string $action, User $admin, Artikel $artikel): void
    {
        $event = new ArtikelModerated(
            $action,
            $admin->id,
            (int) $artikel->getKey(),
            (int) $artikel->user_id,
            $artikel->status,
            $artikel->judul,
        );

        DB::afterCommit(function () use ($action, $admin, $artikel, $event) {
            # Tulis log audit tanpa menggagalkan dispatch event bila channel log bermasalah
            try {
                $this->audit($action, $admin, $artikel);
            } catch (Throwable $e) {
                $this->reportAfterCommitFailure($e);
            }

            # Kirim event ArtikelModerated agar listener membuat notifikasi untuk penulis artikel
            try {
                app(Dispatcher::class)->dispatch($event);
            } catch (Throwable $e) {
                $this->reportAfterCommitFailure($e);
            }
        });
    }

    # Laporkan error pasca-commit secara aman menggunakan rescue agar tidak melempar exception berantai
    private function reportAfterCommitFailure(Throwable $exception): void
    {
        rescue(fn () => report($exception), report: false);
    }
}
