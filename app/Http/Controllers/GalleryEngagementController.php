<?php

namespace App\Http\Controllers;

use App\Models\MediaComment;
use App\Models\MediaItem;
use App\Models\MediaReaction;
use App\Notifications\PushAlert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Comments and emoji reactions on a photo or video. Anyone who can view the gallery can join in. */
class GalleryEngagementController extends Controller
{
    public function show(Request $request, MediaItem $mediaItem): JsonResponse
    {
        $this->authorizeItem($request, $mediaItem);

        return response()->json($this->payload($request, $mediaItem));
    }

    public function comment(Request $request, MediaItem $mediaItem): JsonResponse
    {
        $this->authorizeItem($request, $mediaItem);
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);

        $comment = new MediaComment(['body' => trim($data['body'])]);
        $comment->media_item_id = $mediaItem->id;
        $comment->author_id = $request->user()->id;
        $comment->save();

        // Tell whoever uploaded it (unless they wrote the comment themselves).
        $uploader = $mediaItem->uploader;
        if ($uploader && $uploader->id !== $request->user()->id) {
            $uploader->notify(new PushAlert(
                "{$request->user()->name} commented on your ".($mediaItem->type === 'video' ? 'video' : 'photo'),
                mb_strimwidth($comment->body, 0, 100, '…'),
                '/gallery',
                'gallery-comment-'.$mediaItem->id,
            ));
        }

        return response()->json($this->payload($request, $mediaItem), 201);
    }

    public function destroyComment(Request $request, MediaComment $comment): JsonResponse
    {
        $item = MediaItem::findOrFail($comment->media_item_id);
        $this->authorizeItem($request, $item);

        // Authors can remove their own comment; people who can delete gallery items can remove any.
        abort_unless($comment->author_id === $request->user()->id || $request->user()->can('gallery.delete'), 403);
        $comment->delete();

        return response()->json($this->payload($request, $item));
    }

    /** Toggle an emoji on/off for the current user. */
    public function react(Request $request, MediaItem $mediaItem): JsonResponse
    {
        $this->authorizeItem($request, $mediaItem);
        $data = $request->validate(['emoji' => ['required', Rule::in(MediaReaction::EMOJI)]]);

        $existing = MediaReaction::where('media_item_id', $mediaItem->id)->where('reactor_id', $request->user()->id)->where('emoji', $data['emoji']);
        if ($existing->exists()) {
            $existing->delete();
        } else {
            $reaction = new MediaReaction(['emoji' => $data['emoji']]);
            $reaction->media_item_id = $mediaItem->id;
            $reaction->reactor_id = $request->user()->id;
            $reaction->save();
        }

        return response()->json($this->payload($request, $mediaItem));
    }

    private function authorizeItem(Request $request, MediaItem $item): void
    {
        abort_unless($item->user_id === $request->user()->familyOwnerId() && $item->status === 'ready', 404);
    }

    /** @return array<string, mixed> */
    private function payload(Request $request, MediaItem $item): array
    {
        $me = $request->user();
        $reactions = MediaReaction::where('media_item_id', $item->id)->get(['emoji', 'reactor_id']);

        return [
            'comments' => MediaComment::where('media_item_id', $item->id)->with('author:id,name')->orderBy('id')->get()
                ->map(fn (MediaComment $c) => [
                    'id' => $c->id,
                    'body' => $c->body,
                    'author' => data_get($c, 'author.name', 'Someone'),
                    'mine' => $c->author_id === $me->id,
                    'can_delete' => $c->author_id === $me->id || $me->can('gallery.delete'),
                    'created_at' => $c->created_at?->toIso8601String(),
                ])->values(),
            'reactions' => collect(MediaReaction::EMOJI)->map(fn (string $e) => [
                'emoji' => $e,
                'count' => $reactions->where('emoji', $e)->count(),
                'mine' => $reactions->where('emoji', $e)->contains('reactor_id', $me->id),
            ])->values(),
        ];
    }
}
