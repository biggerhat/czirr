<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The bell in the header: recent alerts (reward approvals, comments, board posts…) and read state. */
class NotificationCenterController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'items' => $user->notifications()->limit(20)->get()->map(fn ($n) => [
                'id' => $n->id,
                'title' => (string) data_get($n->data, 'title', ''),
                'body' => (string) data_get($n->data, 'body', ''),
                'url' => (string) data_get($n->data, 'url', '/dashboard'),
                'read' => $n->read_at !== null,
                'at' => $n->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $request->user()->notifications()->whereKey($id)->first()?->markAsRead();

        return response()->json(null, 204);
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(null, 204);
    }
}
