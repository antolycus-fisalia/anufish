<?php

# [BACKEND] Controller notifikasi status moderasi artikel milik pengguna (daftar & tandai dibaca)

namespace App\Http\Controllers;

use App\Models\Artikel;
use App\Models\User;
use App\Notifications\ArtikelModerationNotification;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class ArtikelSayaNotificationController extends Controller
{
    # Batas maksimal notifikasi moderasi terbaru yang ditampilkan sekaligus
    private const LIMIT = 20;

    # Ambil daftar notifikasi moderasi terbaru milik user yang login beserta jumlah yang belum dibaca
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        # Baca notifikasi dari relasi notifiable milik user (bukan query global) hingga batas LIMIT
        $notifications = $this->moderationNotifications($user)
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get();

        # Muat artikel terkait secara batch (cegah N+1) untuk membangun tautan edit bila masih ada
        $articles = Artikel::findMany($notifications->pluck('data.artikel_id')->filter()->unique()->all())
            ->keyBy('id');

        # Kembalikan daftar notifikasi terformat dan total notifikasi belum dibaca
        return response()->json([
            'data' => $notifications->map(
                fn (DatabaseNotification $notification) => $this->present(
                    $user, $notification, $articles->get($notification->data['artikel_id'] ?? 0),
                )
            )->all(),
            'unread_count' => $this->moderationNotifications($user)->unread()->count(),
        ]);
    }

    # Tandai satu notifikasi milik pengguna (berdasarkan UUID) sebagai sudah dibaca
    public function markRead(Request $request, string $notificationId): JsonResponse
    {
        $user = $request->user();
        $notification = $this->moderationNotifications($user)
            ->whereKey($notificationId)
            ->first();

        # Kembalikan 404 jika notifikasi tidak ditemukan atau bukan milik pengguna ini
        if (! $notification instanceof DatabaseNotification) {
            return response()->json([
                'message' => __('article.notification.not_found'),
            ], 404);
        }

        $notification->markAsRead();

        return response()->json([
            'message' => __('article.notification.marked'),
            'data' => $this->present(
                $user, $notification, Artikel::find((int) ($notification->data['artikel_id'] ?? 0)),
            ),
            'unread_count' => $this->moderationNotifications($user)->unread()->count(),
        ]);
    }

    # Tandai seluruh notifikasi moderasi pengguna yang belum dibaca sekaligus
    public function markAllRead(Request $request): JsonResponse
    {
        $this->moderationNotifications($request->user())
            ->unread()
            ->reorder()
            ->update(['read_at' => now()]);

        return response()->json([
            'message' => __('article.notification.marked_all'),
        ]);
    }

    # Relasi query khusus notifikasi bertipe ArtikelModerationNotification milik user
    private function moderationNotifications(User $user): MorphMany
    {
        return $user->notifications()->where('type', ArtikelModerationNotification::class);
    }

    # Format satu notifikasi ke JSON; sertakan link edit/detail hanya jika artikel masih ada dan boleh diubah user
    private function present(User $user, DatabaseNotification $notification, ?Artikel $artikel): array
    {
        $payload = (array) $notification->data;

        $link = null;

        # Bangun URL tujuan sesuai konteks rute (Web vs API v1) bila artikel masih bisa diakses user
        if ($artikel && $user->can('update', $artikel)) {
            $link = route(
                request()->routeIs('api.v1.*') ? 'api.v1.articles.show' : 'artikel-saya.edit',
                ['artikel' => $artikel->getKey()],
            );
        }

        return [
            'id' => $notification->id,
            'action' => (string) ($payload['action'] ?? ''),
            'status' => (string) ($payload['status'] ?? ''),
            'judul' => (string) ($payload['judul'] ?? ''),
            'read' => $notification->read_at !== null,
            'read_at' => $notification->read_at?->toISOString(),
            'created_at' => $notification->created_at?->toISOString(),
            'link' => $link,
        ];
    }
}
