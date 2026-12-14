<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Notifications dans l'app de l'utilisateur connecté : liste, nombre de non lues, lecture.
 */
class NotificationController extends Controller
{
    /** Nombre de notifications rendues par la liste. */
    public const LIMIT = 50;

    public function index(Request $request): JsonResponse
    {
        $notifications = $request->user()->notifications()->limit(self::LIMIT)->get();

        return response()->json([
            'nonLues' => $request->user()->unreadNotifications()->count(),
            'notifications' => $notifications->map(fn (DatabaseNotification $notification): array => $this->format($notification))->values(),
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['nonLues' => $request->user()->unreadNotifications()->count()]);
    }

    public function markAsRead(Request $request, string $notification): JsonResponse
    {
        $request->user()->notifications()->whereKey($notification)->firstOrFail()->markAsRead();

        return $this->unreadCount($request);
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['nonLues' => 0]);
    }

    /**
     * @return array{id: string, type: string, texte: string, demande: array{id: string, numero: string, titre: string|null}|null, lue: bool, le: string|null}
     */
    private function format(DatabaseNotification $notification): array
    {
        $data = $notification->data;

        return [
            'id' => $notification->id,
            'type' => $data['kind'] ?? 'demande',
            'texte' => $data['text'] ?? '',
            'demande' => isset($data['request_id']) ? [
                'id' => $data['request_id'],
                'numero' => $data['number'] ?? '',
                'titre' => $data['title'] ?? null,
            ] : null,
            'lue' => $notification->read_at !== null,
            'le' => $notification->created_at?->toIso8601String(),
        ];
    }
}
