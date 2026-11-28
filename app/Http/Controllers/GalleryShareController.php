<?php

namespace App\Http\Controllers;

use App\Models\GalleryAlbum;
use App\Models\GalleryShare;
use App\Models\MediaItem;
use App\Services\GalleryStorage;
use App\Services\GalleryZip;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Unguessable public links to an album or a hand-picked set (for relatives without an account). */
class GalleryShareController extends Controller
{
    private const MAX_ITEMS = 1000;

    public function __construct(private readonly GalleryStorage $storage) {}

    public function store(Request $request): JsonResponse
    {
        $owner = $request->user()->familyOwner();

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:80'],
            'album_id' => ['nullable', 'integer', Rule::exists('gallery_albums', 'id')->where('user_id', $owner->id)],
            'ids' => ['nullable', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'ids.*' => ['integer'],
            'expires_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'allow_download' => ['boolean'],
        ]);
        abort_if(empty($data['album_id']) && empty($data['ids']), 422, 'Choose an album or some items to share.');

        $itemIds = empty($data['album_id'])
            ? MediaItem::where('user_id', $owner->id)->ready()->whereIn('id', $data['ids'])->pluck('id')
            : collect();
        abort_if(empty($data['album_id']) && $itemIds->isEmpty(), 422, 'None of those items can be shared.');

        /** @var GalleryAlbum|null $album */
        $album = ! empty($data['album_id']) ? $owner->galleryAlbums()->find($data['album_id']) : null;

        [$share, $token] = GalleryShare::issue($owner->id, [
            'created_by' => $request->user()->id,
            'album_id' => $album?->id,
            'name' => ! empty($data['name']) ? $data['name'] : (data_get($album, 'name', 'Shared photos')),
            'expires_at' => ! empty($data['expires_days']) ? now()->addDays($data['expires_days']) : null,
            'allow_download' => $data['allow_download'] ?? true,
        ]);
        if ($itemIds->isNotEmpty()) {
            $share->items()->sync($itemIds);
        }

        return response()->json(['id' => $share->id, 'url' => route('gallery.shared.show', $token)], 201);
    }

    public function destroy(Request $request, GalleryShare $share): JsonResponse
    {
        abort_unless($share->user_id === $request->user()->familyOwnerId(), 404);
        $share->delete();

        return response()->json(null, 204);
    }

    // ───────────── Public side (no login) ─────────────

    public function show(Request $request, string $token): mixed
    {
        $share = $this->resolve($token);
        $share->increment('view_count');
        $share->forceFill(['last_viewed_at' => now()])->saveQuietly();

        $items = $share->media()->orderBy('taken_at')->orderBy('id')->limit(self::MAX_ITEMS)->get()
            ->map(fn (MediaItem $i) => [
                'id' => $i->id,
                'type' => $i->type,
                'name' => $i->original_name,
                'caption' => $i->caption,
                'thumb_url' => $this->storage->url($i, 'thumb', false, $share->id),
                'url' => $this->storage->url($i, 'original', false, $share->id),
                'download_url' => $share->allow_download ? $this->storage->url($i, 'original', true, $share->id) : null,
                'width' => $i->width,
                'height' => $i->height,
                'duration' => $i->duration,
                'taken_at' => $i->taken_at?->toIso8601String(),
            ])->values();

        $response = Inertia::render('gallery/Shared', [
            'share' => [
                'name' => $share->name,
                'allow_download' => $share->allow_download,
                'expires_at' => $share->expires_at?->toIso8601String(),
                'zip_url' => $share->allow_download ? route('gallery.shared.zip', $token) : null,
            ],
            'items' => $items,
        ])->toResponse($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function zip(string $token, GalleryZip $zip): StreamedResponse
    {
        $share = $this->resolve($token);
        abort_unless($share->allow_download, 403);

        return $zip->response($share->media()->orderBy('taken_at')->limit(self::MAX_ITEMS)->get(), $share->name);
    }

    /** Local-disk fallback for signed file URLs on a shared page. */
    public function file(Request $request, GalleryShare $share, MediaItem $mediaItem, string $kind): StreamedResponse
    {
        abort_if($this->storage->isRemote() || ! in_array($kind, ['original', 'thumb'], true) || $share->expired(), 404);
        abort_unless($share->media()->whereKey($mediaItem->id)->exists(), 404);
        abort_if($request->boolean('download') && ! $share->allow_download, 403);

        $path = $kind === 'thumb' ? $mediaItem->thumb_path : $mediaItem->path;
        abort_unless($path && $this->storage->exists($path), 404);

        return $this->storage->disk()->response(
            $path,
            $request->boolean('download') ? $mediaItem->original_name : null,
            ['Content-Type' => $kind === 'thumb' ? 'image/jpeg' : $mediaItem->mime],
            $request->boolean('download') ? 'attachment' : 'inline',
        );
    }

    private function resolve(string $token): GalleryShare
    {
        $share = GalleryShare::findByToken($token);
        abort_if($share === null, 404);

        return $share;
    }
}
