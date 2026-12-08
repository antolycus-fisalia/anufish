<?php

# [BACKEND] Kelas notifikasi in-app (database) untuk memberi tahu penulis atas hasil moderasi artikelnya

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class ArtikelModerationNotification extends Notification
{
    # Simpan metadata ringkas moderasi (aksi, status, ID artikel, dan judul)
    /**
     * @param  string  $action  approve|reject|delete
     */
    public function __construct(
        private string $action,
        private string $status,
        private int $artikelId,
        private string $judul,
    ) {}

    # Gunakan channel `database` saja (notifikasi in-app tanpa kirim email/push eksternal)
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    # Payload JSON yang disimpan ke tabel notifications (teks pesan diterjemahkan saat ditampilkan di UI)
    public function toArray(object $notifiable): array
    {
        return [
            'action' => $this->action,
            'status' => $this->status,
            'artikel_id' => $this->artikelId,
            'judul' => $this->judul,
        ];
    }
}
