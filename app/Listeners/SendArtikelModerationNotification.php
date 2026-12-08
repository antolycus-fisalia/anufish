<?php

# [BACKEND] Listener event ArtikelModerated yang mengirimkan notifikasi database ke penulis artikel

namespace App\Listeners;

use App\Events\ArtikelModerated;
use App\Models\User;
use App\Notifications\ArtikelModerationNotification;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendArtikelModerationNotification
{
    # Tangani event pasca-commit moderasi: kirim 1 notifikasi ke pemilik artikel tanpa melempar error bila gagal
    public function handle(ArtikelModerated $event): void
    {
        try {
            # Cari akun pemilik artikel; catat peringatan jika pemilik sudah tidak ditemukan
            $owner = User::find($event->ownerId);

            if (! $owner) {
                $this->logFailure('article.notification.owner_missing', $event);

                return;
            }

            # Kirim notifikasi in-app (database) berisi aksi, status terbaru, ID, dan judul artikel
            $owner->notify(new ArtikelModerationNotification(
                $event->action,
                $event->status,
                $event->artikelId,
                $event->title,
            ));
        } catch (Throwable $exception) {
            # Catat kegagalan pengiriman tanpa membatalkan hasil moderasi yang sudah tersimpan di DB
            $this->logFailure('article.notification.delivery_failed', $event, $exception);
        }
    }

    # Tulis log peringatan minimal (hanya aksi, ID aktor/artikel, dan kelas exception tanpa konten sensitif)
    private function logFailure(string $message, ArtikelModerated $event, ?Throwable $exception = null): void
    {
        rescue(fn () => Log::warning($message, [
            'action' => $event->action,
            'actor_id' => $event->actorId,
            'artikel_id' => $event->artikelId,
            'exception' => $exception === null ? null : $exception::class,
        ]), report: false);
    }
}
