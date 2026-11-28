<?php

namespace App\Http\Controllers;

use App\Models\FamilyMember;
use App\Models\GalleryAlbum;
use App\Models\GalleryPerson;
use App\Models\GalleryShare;
use App\Models\GalleryTag;
use App\Models\MediaItem;
use App\Rules\VisibleGalleryAlbum;
use App\Rules\VisibleMediaItem;
use App\Services\GalleryStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Family photo & video gallery: browse, filter, organise and upload (files live on Backblaze B2). */
class GalleryController extends Controller
{
    private const SORTS = ['taken_desc', 'taken_asc', 'added_desc', 'added_asc', 'name_asc', 'size_desc', 'manual'];

    private const EXTENSIONS = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp',
        'image/heic' => 'heic', 'image/heif' => 'heif', 'image/avif' => 'avif',
        'video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm', 'video/x-m4v' => 'm4v',
    ];

    public function __construct(private readonly GalleryStorage $storage) {}

    // ───────────────────────── Browse ─────────────────────────

    public function index(Request $request): Response
    {
        $owner = $request->user()->familyOwner();
        $filters = $this->filters($request);

        $page = $this->query($owner->id, $filters)->paginate(config('gallery.per_page'));

        $base = MediaItem::where('user_id', $owner->id)->ready();
        $counts = [
            'total' => (clone $base)->count(),
            'unsorted' => (clone $base)->whereNull('album_id')->count(),
            'favorites' => (clone $base)->where('is_favorite', true)->count(),
        ];

        return Inertia::render('gallery/Index', [
            'items' => $this->serialize($page->getCollection()),
            'total' => $page->total(),
            'hasMore' => $page->hasMorePages(),
            'filters' => $filters,
            'albums' => $this->albums($owner->id),
            'tags' => GalleryTag::where('user_id', $owner->id)
                ->withCount(['items' => fn ($q) => $q->where('status', 'ready')])
                ->orderBy('name')->get()->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'count' => $t->items_count]),
            'members' => FamilyMember::where('user_id', $owner->id)->orderBy('name')->get(['id', 'name', 'nickname', 'color'])
                ->map(fn (FamilyMember $m) => ['id' => $m->id, 'name' => $m->display_name, 'color' => $m->color]),
            'people' => GalleryPerson::where('user_id', $owner->id)
                ->withCount(['items' => fn ($q) => $q->where('status', 'ready')])
                ->orderBy('name')->get()->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'count' => $p->items_count]),
            'counts' => $counts,
            'shares' => $request->user()->can('gallery.edit')
                ? GalleryShare::where('user_id', $owner->id)->with('album:id,name')->withCount('items')->latest()->limit(50)->get()
                    ->map(fn (GalleryShare $sh) => [
                        'id' => $sh->id,
                        'name' => $sh->name,
                        'album_id' => $sh->album_id,
                        'item_count' => $sh->album_id ? null : $sh->items_count,
                        'expires_at' => $sh->expires_at?->toIso8601String(),
                        'expired' => $sh->expired(),
                        'allow_download' => $sh->allow_download,
                        'views' => $sh->view_count,
                    ])
                : [],
            'limits' => ['maxBytes' => config('gallery.max_bytes')],
            'can' => [
                'upload' => $request->user()->can('gallery.create'),
                'edit' => $request->user()->can('gallery.edit'),
                'delete' => $request->user()->can('gallery.delete'),
            ],
        ]);
    }

    /** Next pages of the grid for the current filters (infinite scroll). */
    public function items(Request $request): JsonResponse
    {
        $page = $this->query($request->user()->familyOwnerId(), $this->filters($request))->paginate(config('gallery.per_page'));

        return response()->json(['items' => $this->serialize($page->getCollection()), 'hasMore' => $page->hasMorePages()]);
    }

    // ───────────────────────── Uploads ─────────────────────────

    /** Step 1: register the file and hand back presigned upload URLs. */
    public function initUpload(Request $request): JsonResponse
    {
        $owner = $request->user()->familyOwner();
        $mimes = [...config('gallery.image_mimes'), ...config('gallery.video_mimes')];

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mime' => ['required', 'string', Rule::in($mimes)],
            'size' => ['required', 'integer', 'min:1', 'max:'.config('gallery.max_bytes')],
            'width' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'height' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'duration' => ['nullable', 'integer', 'min:0', 'max:864000'],
            'taken_at' => ['nullable', 'date'],
            'album_id' => ['nullable', 'integer', new VisibleGalleryAlbum($owner->id)],
            'has_thumb' => ['boolean'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'fingerprint' => ['nullable', 'string', 'size:64', 'regex:/^[a-f0-9]+$/'],
        ]);

        // The same file twice (matched by a hash the browser computes) isn't stored again.
        if (! empty($data['fingerprint'])) {
            $existing = MediaItem::where('user_id', $owner->id)->ready()->where('fingerprint', $data['fingerprint'])->first(['id', 'original_name']);
            if ($existing) {
                return response()->json(['message' => 'Already in the gallery.', 'duplicate' => ['id' => $existing->id, 'name' => $existing->original_name]], 409);
            }
        }

        $type = str_starts_with($data['mime'], 'video/') ? 'video' : 'image';
        $path = $this->storage->newPath($owner->id, self::EXTENSIONS[$data['mime']]);
        $albumId = $data['album_id'] ?? null;

        /** @var MediaItem $item */
        $item = $owner->mediaItems()->create([
            'uploaded_by' => $request->user()->id,
            'album_id' => $albumId,
            'type' => $type,
            'path' => $path,
            'thumb_path' => ($data['has_thumb'] ?? false) ? $this->storage->thumbPath($path) : null,
            'original_name' => Str::limit($data['name'], 250, ''),
            'mime' => $data['mime'],
            'size' => $data['size'],
            'width' => $data['width'] ?? null,
            'height' => $data['height'] ?? null,
            'duration' => $data['duration'] ?? null,
            'taken_at' => $data['taken_at'] ?? now(),
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'fingerprint' => $data['fingerprint'] ?? null,
            'sort_order' => $this->nextSortOrder($owner->id, $albumId),
            'status' => 'pending',
        ]);

        return response()->json([
            'id' => $item->id,
            'original' => $this->storage->uploadTarget($item, 'original'),
            'thumb' => $item->thumb_path ? $this->storage->uploadTarget($item, 'thumb') : null,
        ], 201);
    }

    /** Step 3: confirm the bytes arrived and publish the item. */
    public function completeUpload(Request $request, MediaItem $mediaItem): JsonResponse
    {
        $this->ownedBy($request, $mediaItem);
        abort_unless($mediaItem->uploaded_by === $request->user()->id && $mediaItem->status === 'pending', 403);

        if (! $this->storage->exists($mediaItem->path)) {
            abort(422, 'The file did not finish uploading.');
        }
        $size = $this->storage->disk()->size($mediaItem->path);
        if ($size > config('gallery.max_bytes')) {
            $this->storage->delete($mediaItem);
            $mediaItem->delete();
            abort(422, 'That file is too large.');
        }

        $mediaItem->fill([
            'size' => $size,
            'thumb_path' => $mediaItem->thumb_path && $this->storage->exists($mediaItem->thumb_path) ? $mediaItem->thumb_path : null,
            'status' => 'ready',
        ])->save();

        return response()->json(['id' => $mediaItem->id], 200);
    }

    /** Local-disk fallback for the presigned PUT (used when the gallery disk isn't S3). */
    public function localUpload(Request $request, MediaItem $mediaItem, string $kind): JsonResponse
    {
        abort_if($this->storage->isRemote() || ! in_array($kind, ['original', 'thumb'], true), 404);
        $this->ownedBy($request, $mediaItem);
        abort_unless($mediaItem->uploaded_by === $request->user()->id && $mediaItem->status === 'pending', 403);

        $path = $kind === 'thumb' ? $mediaItem->thumb_path : $mediaItem->path;
        abort_if($path === null, 404);
        abort_if((int) $request->header('Content-Length') > config('gallery.max_bytes'), 413);

        $this->storage->disk()->writeStream($path, $request->getContent(true));

        return response()->json(null, 200);
    }

    /** Local-disk fallback for the presigned GET. */
    public function localFile(Request $request, MediaItem $mediaItem, string $kind): StreamedResponse
    {
        abort_if($this->storage->isRemote() || ! in_array($kind, ['original', 'thumb'], true), 404);
        $this->ownedBy($request, $mediaItem);

        $path = $kind === 'thumb' ? $mediaItem->thumb_path : $mediaItem->path;
        abort_unless($path && $this->storage->exists($path), 404);

        return $this->storage->disk()->response(
            $path,
            $request->boolean('download') ? $mediaItem->original_name : null,
            ['Content-Type' => $kind === 'thumb' ? 'image/jpeg' : $mediaItem->mime],
            $request->boolean('download') ? 'attachment' : 'inline',
        );
    }

    // ───────────────────────── Organise ─────────────────────────

    public function update(Request $request, MediaItem $mediaItem): JsonResponse
    {
        $this->ownedBy($request, $mediaItem);
        $owner = $request->user()->familyOwner();

        $data = $request->validate([
            'caption' => ['nullable', 'string', 'max:1000'],
            'is_favorite' => ['boolean'],
            'taken_at' => ['nullable', 'date'],
            'album_id' => ['nullable', 'integer', new VisibleGalleryAlbum($owner->id)],
            'tags' => ['nullable', 'array', 'max:30'],
            'tags.*' => ['string', 'max:40'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', Rule::exists('family_members', 'id')->where('user_id', $owner->id)],
            'person_ids' => ['nullable', 'array'],
            'person_ids.*' => ['integer', Rule::exists('gallery_people', 'id')->where('user_id', $owner->id)],
            'event_id' => ['nullable', 'integer', Rule::exists('events', 'id')->where('user_id', $owner->id)],
            'recipe_id' => ['nullable', 'integer', Rule::exists('recipes', 'id')->where('user_id', $owner->id)],
        ]);

        if (array_key_exists('album_id', $data) && $data['album_id'] !== $mediaItem->album_id) {
            $mediaItem->sort_order = $this->nextSortOrder($owner->id, $data['album_id']);
        }
        $mediaItem->fill(Arr::only($data, ['caption', 'is_favorite', 'taken_at', 'album_id', 'event_id', 'recipe_id']))->save();

        if (array_key_exists('tags', $data)) {
            $mediaItem->tags()->sync($this->tagIds($owner->id, $data['tags'] ?? []));
        }
        if (array_key_exists('member_ids', $data)) {
            $mediaItem->members()->sync($data['member_ids'] ?? []);
        }
        if (array_key_exists('person_ids', $data)) {
            $mediaItem->people()->sync($data['person_ids'] ?? []);
        }

        return response()->json(null, 204);
    }

    /** Apply one action to many items at once (the multi-select toolbar and drag-to-album). */
    public function bulk(Request $request): JsonResponse
    {
        $user = $request->user();
        $owner = $user->familyOwner();

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['move', 'favorite', 'tag_add', 'tag_remove', 'people_add', 'people_remove', 'delete'])],
            'album_id' => ['nullable', 'integer', new VisibleGalleryAlbum($owner->id)],
            'value' => ['nullable', 'boolean'],
            'tags' => ['nullable', 'array', 'max:30'],
            'tags.*' => ['string', 'max:40'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', Rule::exists('family_members', 'id')->where('user_id', $owner->id)],
            'person_ids' => ['nullable', 'array'],
            'person_ids.*' => ['integer', Rule::exists('gallery_people', 'id')->where('user_id', $owner->id)],
        ]);

        if ($data['action'] === 'delete') {
            abort_unless($user->can('gallery.delete'), 403);
        }

        $items = MediaItem::where('user_id', $owner->id)->whereIn('id', $data['ids'])->get();

        DB::transaction(function () use ($data, $items, $owner) {
            switch ($data['action']) {
                case 'move':
                    $albumId = $data['album_id'] ?? null;
                    $next = $this->nextSortOrder($owner->id, $albumId);
                    // Keep the order the user selected them in.
                    foreach ($items->sortBy(fn ($i) => array_search($i->id, $data['ids'])) as $item) {
                        $item->update(['album_id' => $albumId, 'sort_order' => $next++]);
                    }
                    break;
                case 'favorite':
                    MediaItem::whereIn('id', $items->pluck('id'))->update(['is_favorite' => (bool) ($data['value'] ?? true)]);
                    break;
                case 'tag_add':
                    $ids = $this->tagIds($owner->id, $data['tags'] ?? []);
                    $items->each(fn (MediaItem $i) => $i->tags()->syncWithoutDetaching($ids));
                    break;
                case 'tag_remove':
                    $ids = GalleryTag::where('user_id', $owner->id)->whereIn(DB::raw('LOWER(name)'), array_map('mb_strtolower', $data['tags'] ?? []))->pluck('id');
                    $items->each(fn (MediaItem $i) => $i->tags()->detach($ids));
                    break;
                case 'people_add':
                    $items->each(function (MediaItem $i) use ($data) {
                        $i->members()->syncWithoutDetaching($data['member_ids'] ?? []);
                        $i->people()->syncWithoutDetaching($data['person_ids'] ?? []);
                    });
                    break;
                case 'people_remove':
                    $items->each(function (MediaItem $i) use ($data) {
                        $i->members()->detach($data['member_ids'] ?? []);
                        $i->people()->detach($data['person_ids'] ?? []);
                    });
                    break;
                case 'delete':
                    foreach ($items as $item) {
                        $this->storage->delete($item);
                        $item->delete();
                    }
                    break;
            }
        });

        return response()->json(['count' => $items->count()]);
    }

    /** Persist a manual drag-and-drop order within one album (or the unsorted pile). */
    public function reorder(Request $request): JsonResponse
    {
        $owner = $request->user()->familyOwner();

        $data = $request->validate([
            'album_id' => ['nullable', 'integer', new VisibleGalleryAlbum($owner->id)],
            'ids' => ['required', 'array', 'min:1', 'max:1000'],
            'ids.*' => ['integer'],
        ]);

        $items = MediaItem::where('user_id', $owner->id)->where('album_id', $data['album_id'] ?? null)
            ->whereIn('id', $data['ids'])->pluck('id')->flip();

        DB::transaction(function () use ($data, $items) {
            $position = 0;
            foreach ($data['ids'] as $id) {
                if ($items->has($id)) {
                    MediaItem::whereKey($id)->update(['sort_order' => $position++]);
                }
            }
        });

        return response()->json(null, 204);
    }

    public function destroy(Request $request, MediaItem $mediaItem): JsonResponse
    {
        $this->ownedBy($request, $mediaItem);
        $this->storage->delete($mediaItem);
        $mediaItem->delete();

        return response()->json(null, 204);
    }

    // ───────────────────────── Albums ─────────────────────────

    public function storeAlbum(Request $request): JsonResponse
    {
        $owner = $request->user()->familyOwner();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'restricted' => ['nullable', 'boolean'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', Rule::exists('family_members', 'id')->where('user_id', $owner->id)],
        ]);

        /** @var GalleryAlbum $album */
        $album = $owner->galleryAlbums()->create(Arr::only($data, ['name', 'description']) + [
            'sort_order' => (int) GalleryAlbum::where('user_id', $owner->id)->max('sort_order') + 1,
        ]);
        $album->created_by = $request->user()->id;
        $album->restricted = (bool) ($data['restricted'] ?? false);
        $album->save();
        if ($album->restricted) {
            $album->visibleMembers()->sync($data['member_ids'] ?? []);
        }

        return response()->json(['id' => $album->id], 201);
    }

    public function updateAlbum(Request $request, GalleryAlbum $album): JsonResponse
    {
        abort_unless($album->user_id === $request->user()->familyOwnerId(), 404);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'cover_item_id' => ['nullable', 'integer', new VisibleMediaItem($album->user_id)],
            'restricted' => ['sometimes', 'boolean'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', Rule::exists('family_members', 'id')->where('user_id', $album->user_id)],
        ]);
        $album->update(Arr::except($data, ['restricted', 'member_ids']));

        if (array_key_exists('restricted', $data) || array_key_exists('member_ids', $data)) {
            // Only the family owner or whoever made the album decides who sees it.
            abort_unless($this->canManagePrivacy($request->user(), $album), 403);
            $album->restricted = (bool) ($data['restricted'] ?? $album->restricted);
            $album->save();
            $album->visibleMembers()->sync($album->restricted ? ($data['member_ids'] ?? $album->visibleMembers()->pluck('family_members.id')->all()) : []);

            if ($album->restricted) {
                // A public link must not outlive the album going private.
                DB::table('gallery_share_media_item')->whereIn('media_item_id', DB::table('media_items')->where('album_id', $album->id)->select('id'))->delete();
                GalleryShare::where('album_id', $album->id)->delete();
            }
        }

        return response()->json(null, 204);
    }

    public function reorderAlbums(Request $request): JsonResponse
    {
        $owner = $request->user()->familyOwner();
        $data = $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer']]);

        $mine = GalleryAlbum::where('user_id', $owner->id)->whereIn('id', $data['ids'])->pluck('id')->flip();
        $position = 0;
        foreach ($data['ids'] as $id) {
            if ($mine->has($id)) {
                GalleryAlbum::whereKey($id)->update(['sort_order' => $position++]);
            }
        }

        return response()->json(null, 204);
    }

    /** Deleting an album keeps its photos (they fall back to "Unsorted"). */
    public function destroyAlbum(Request $request, GalleryAlbum $album): JsonResponse
    {
        abort_unless($album->user_id === $request->user()->familyOwnerId(), 404);
        $album->delete();

        return response()->json(null, 204);
    }

    // ───────────────────────── Internals ─────────────────────────

    private function ownedBy(Request $request, MediaItem $item): void
    {
        abort_unless($item->user_id === $request->user()->familyOwnerId(), 404);
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        $v = $request->validate([
            'album' => ['nullable', 'string', 'max:12'],
            'type' => ['nullable', Rule::in(['image', 'video'])],
            'tags' => ['nullable', 'string', 'max:100', 'regex:/^\d+(,\d+)*$/'],
            'tag_mode' => ['nullable', Rule::in(['any', 'all'])],
            'event' => ['nullable', 'integer'],
            'recipe' => ['nullable', 'integer'],
            'located' => ['nullable', 'boolean'],
            'person' => ['nullable', 'integer'],
            'guest' => ['nullable', 'integer'],
            'favorites' => ['nullable', 'boolean'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return [
            'album' => $v['album'] ?? null,
            'type' => $v['type'] ?? null,
            'tags' => array_map('intval', array_filter(explode(',', $v['tags'] ?? ''))),
            'tag_mode' => $v['tag_mode'] ?? 'any',
            'event' => $v['event'] ?? null,
            'recipe' => $v['recipe'] ?? null,
            'located' => (bool) ($v['located'] ?? false),
            'person' => $v['person'] ?? null,
            'guest' => $v['guest'] ?? null,
            'favorites' => (bool) ($v['favorites'] ?? false),
            'from' => $v['from'] ?? null,
            'to' => $v['to'] ?? null,
            'q' => $v['q'] ?? null,
            'sort' => $v['sort'] ?? 'taken_desc',
        ];
    }

    /**
     * @param  array<string, mixed>  $f
     * @return Builder<MediaItem>
     */
    private function query(int $ownerId, array $f): Builder
    {
        $q = MediaItem::where('user_id', $ownerId)->ready()
            ->with(['tags:id,name', 'members:id', 'people:id', 'uploader:id,name'])->withCount(['comments', 'reactions'])
            ->when($f['album'] === 'none', fn ($q) => $q->whereNull('album_id'))
            ->when(ctype_digit((string) $f['album']), fn ($q) => $q->where('album_id', (int) $f['album']))
            ->when($f['type'], fn ($q, $t) => $q->where('type', $t))
            ->when($f['favorites'], fn ($q) => $q->where('is_favorite', true))
            ->when($f['tags'], function ($q, array $ids) use ($f) {
                if ($f['tag_mode'] === 'all') {
                    foreach ($ids as $id) {
                        $q->whereHas('tags', fn ($w) => $w->where('gallery_tags.id', $id));
                    }
                } else {
                    $q->whereHas('tags', fn ($w) => $w->whereIn('gallery_tags.id', $ids));
                }
            })
            ->when($f['event'], fn ($q, $e) => $q->where('event_id', $e))
            ->when($f['recipe'], fn ($q, $r) => $q->where('recipe_id', $r))
            ->when($f['located'], fn ($q) => $q->whereNotNull('latitude'))
            ->when($f['person'], fn ($q, $p) => $q->whereHas('members', fn ($w) => $w->where('family_members.id', $p)))
            ->when($f['guest'], fn ($q, $g) => $q->whereHas('people', fn ($w) => $w->where('gallery_people.id', $g)))
            ->when($f['from'], fn ($q, $d) => $q->where('taken_at', '>=', $d.' 00:00:00'))
            ->when($f['to'], fn ($q, $d) => $q->where('taken_at', '<=', $d.' 23:59:59'))
            ->when($f['q'], function ($q, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('caption', 'like', $like)->orWhere('original_name', 'like', $like)
                    ->orWhereHas('people', fn ($p) => $p->where('name', 'like', $like)));
            });

        match ($f['sort']) {
            'taken_asc' => $q->orderBy('taken_at')->orderBy('id'),
            'added_desc' => $q->orderByDesc('id'),
            'added_asc' => $q->orderBy('id'),
            'name_asc' => $q->orderBy('original_name')->orderBy('id'),
            'size_desc' => $q->orderByDesc('size')->orderByDesc('id'),
            'manual' => $q->orderBy('sort_order')->orderBy('id'),
            default => $q->orderByDesc('taken_at')->orderByDesc('id'),
        };

        return $q;
    }

    /**
     * @param  iterable<MediaItem>  $items
     * @return list<array<string, mixed>>
     */
    private function serialize(iterable $items): array
    {
        $out = [];
        foreach ($items as $i) {
            $out[] = [
                'id' => $i->id,
                'type' => $i->type,
                'name' => $i->original_name,
                'caption' => $i->caption,
                'thumb_url' => $this->storage->url($i, 'thumb'),
                'url' => $this->storage->url($i),
                'download_url' => $this->storage->url($i, 'original', true),
                'mime' => $i->mime,
                'size' => $i->size,
                'width' => $i->width,
                'height' => $i->height,
                'duration' => $i->duration,
                'taken_at' => $i->taken_at?->toIso8601String(),
                'is_favorite' => $i->is_favorite,
                'album_id' => $i->album_id,
                'tags' => $i->tags->pluck('name')->values(),
                'member_ids' => $i->members->pluck('id')->values(),
                'person_ids' => $i->people->pluck('id')->values(),
                'uploader' => $i->uploader?->name,
                'sort_order' => $i->sort_order,
                'latitude' => $i->latitude !== null ? (float) $i->latitude : null,
                'longitude' => $i->longitude !== null ? (float) $i->longitude : null,
                'event_id' => $i->event_id,
                'recipe_id' => $i->recipe_id,
                'comment_count' => (int) $i->getAttribute('comments_count'),
                'reaction_count' => (int) $i->getAttribute('reactions_count'),
            ];
        }

        return $out;
    }

    private function canManagePrivacy(\App\Models\User $user, GalleryAlbum $album): bool
    {
        return $album->user_id === $user->id || $album->created_by === $user->id;
    }

    /** @return list<array<string, mixed>> */
    private function albums(int $ownerId): array
    {
        $me = request()->user();
        $albums = GalleryAlbum::where('user_id', $ownerId)->with('visibleMembers:id')
            ->withCount(['items' => fn ($q) => $q->where('status', 'ready')])
            ->orderBy('sort_order')->orderBy('name')->get();

        $latest = MediaItem::where('user_id', $ownerId)->ready()->whereNotNull('thumb_path')
            ->whereIn('id', MediaItem::selectRaw('MAX(id)')->where('user_id', $ownerId)->where('status', 'ready')->whereNotNull('thumb_path')->whereNotNull('album_id')->groupBy('album_id'))
            ->get()->keyBy('album_id');
        $covers = MediaItem::whereIn('id', $albums->pluck('cover_item_id')->filter())->get()->keyBy('id');

        return $albums->map(function (GalleryAlbum $a) use ($covers, $latest, $me) {
            $cover = $covers->get($a->cover_item_id) ?? $latest->get($a->id);

            return [
                'id' => $a->id,
                'name' => $a->name,
                'description' => $a->description,
                'count' => $a->items_count,
                'cover_url' => $cover ? $this->storage->url($cover, 'thumb') : null,
                'restricted' => $a->restricted,
                'can_manage_privacy' => $me ? $this->canManagePrivacy($me, $a) : false,
                'member_ids' => $a->restricted ? $a->visibleMembers->pluck('id')->values() : [],
            ];
        })->all();
    }

    /** @param  list<string>  $names */
    private function tagIds(int $ownerId, array $names): array
    {
        $ids = [];
        foreach (array_unique(array_filter(array_map(fn ($n) => trim($n), $names))) as $name) {
            $tag = GalleryTag::where('user_id', $ownerId)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
            if (! $tag) {
                $tag = new GalleryTag(['name' => $name]);
                $tag->user_id = $ownerId; // not mass-assignable on purpose
                $tag->save();
            }
            $ids[] = $tag->id;
        }

        return array_values(array_unique($ids));
    }

    private function nextSortOrder(int $ownerId, ?int $albumId): int
    {
        return (int) MediaItem::where('user_id', $ownerId)->where('album_id', $albumId)->max('sort_order') + 1;
    }
}
