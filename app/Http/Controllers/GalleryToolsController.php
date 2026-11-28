<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\GalleryAlbum;
use App\Models\MediaItem;
use App\Models\Recipe;
use App\Services\GalleryStorage;
use App\Services\GalleryZip;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Gallery extras: zip download, storage overview, auto-albums and link pickers. */
class GalleryToolsController extends Controller
{
    private const MAX_ZIP_ITEMS = 500;

    private const MAX_BACKUP_ITEMS = 20000;

    public function __construct(private readonly GalleryStorage $storage) {}

    /** Zip of an album or a selection of items. */
    public function download(Request $request, GalleryZip $zip): StreamedResponse
    {
        $owner = $request->user()->familyOwner();
        $data = $request->validate([
            'album' => ['nullable', 'integer', Rule::exists('gallery_albums', 'id')->where('user_id', $owner->id)],
            'ids' => ['nullable', 'array', 'max:'.self::MAX_ZIP_ITEMS],
            'ids.*' => ['integer'],
            'backup' => ['nullable', 'boolean'],
        ]);

        if (! empty($data['backup'])) {
            return $this->backup($request, $zip);
        }
        abort_if(empty($data['album']) && empty($data['ids']), 422, 'Choose an album or some items.');

        $query = MediaItem::where('user_id', $owner->id)->ready()->orderBy('taken_at')->orderBy('id')->limit(self::MAX_ZIP_ITEMS);
        $name = 'Gallery';
        if (! empty($data['album'])) {
            $query->where('album_id', $data['album']);
            $name = (string) GalleryAlbum::whereKey($data['album'])->value('name');
        } else {
            $query->whereIn('id', $data['ids']);
        }
        $items = $query->get();
        abort_if($items->isEmpty(), 404);

        return $zip->response($items, $name);
    }

    /** Everything, filed into one folder per album, with an index.csv of captions, tags and people. */
    private function backup(Request $request, GalleryZip $zip): StreamedResponse
    {
        abort_unless($request->user()->can('gallery.edit'), 403);
        $owner = $request->user()->familyOwner();

        $items = MediaItem::where('user_id', $owner->id)->ready()->with(['album:id,name', 'tags:id,name', 'people:id,name', 'members:id,name,nickname'])
            ->orderBy('taken_at')->orderBy('id')->limit(self::MAX_BACKUP_ITEMS)->get();
        abort_if($items->isEmpty(), 404);

        // Cells that start with = + - @ would run as formulas in a spreadsheet.
        $cell = fn (?string $v) => $v !== null && $v !== '' && str_contains('=+-@', $v[0]) ? "'".$v : (string) $v;
        $folder = fn (MediaItem $i) => $i->album ? $cell($i->album->name) : 'Unsorted';

        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['file', 'folder', 'taken', 'caption', 'tags', 'family', 'people', 'favorite'], ',', '"', '');
        foreach ($items as $i) {
            fputcsv($out, [
                $cell($i->original_name), $folder($i), $i->taken_at?->toDateString(), $cell($i->caption),
                $cell($i->tags->pluck('name')->implode('; ')), $cell($i->members->map(fn ($m) => $m->display_name)->implode('; ')),
                $cell($i->people->pluck('name')->implode('; ')), $i->is_favorite ? 'yes' : '',
            ], ',', '"', '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $zip->response($items, 'Family gallery backup '.now()->toDateString(), $folder, $csv);
    }

    public function storage(Request $request): Response
    {
        $owner = $request->user()->familyOwner();
        $base = MediaItem::where('user_id', $owner->id);

        $byType = (clone $base)->ready()->selectRaw('type, COUNT(*) as n, SUM(size) as bytes')->groupBy('type')->get()
            ->mapWithKeys(fn ($r) => [$r->type => ['count' => (int) $r->getAttribute('n'), 'bytes' => (int) $r->getAttribute('bytes')]]);

        $byPerson = (clone $base)->ready()->with('uploader:id,name')
            ->selectRaw('uploaded_by, COUNT(*) as n, SUM(size) as bytes')->groupBy('uploaded_by')->orderByDesc('bytes')->get()
            ->map(fn (MediaItem $r) => [
                'name' => data_get($r, 'uploader.name', 'Unknown'),
                'count' => (int) $r->getAttribute('n'),
                'bytes' => (int) $r->getAttribute('bytes'),
            ]);

        $largest = (clone $base)->ready()->orderByDesc('size')->limit(24)->get()->map(fn (MediaItem $i) => [
            'id' => $i->id,
            'name' => $i->original_name,
            'type' => $i->type,
            'size' => $i->size,
            'taken_at' => $i->taken_at?->toIso8601String(),
            'thumb_url' => $this->storage->url($i, 'thumb'),
        ]);

        return Inertia::render('gallery/Storage', [
            'totalBytes' => (int) $byType->sum('bytes'),
            'totalCount' => (int) $byType->sum('count'),
            'byType' => $byType,
            'byPerson' => $byPerson,
            'largest' => $largest,
            'unfinished' => (clone $base)->where('status', 'pending')->count(),
            'can' => ['delete' => $request->user()->can('gallery.delete'), 'edit' => $request->user()->can('gallery.edit')],
        ]);
    }

    /** File every unsorted item into a "June 2026"-style album for the month it was taken. */
    public function autoAlbums(Request $request): JsonResponse
    {
        $owner = $request->user()->familyOwner();
        $tz = $request->user()->timezone ?: 'UTC';

        $items = MediaItem::where('user_id', $owner->id)->ready()->whereNull('album_id')->orderBy('taken_at')->get(['id', 'taken_at']);
        $created = 0;
        $moved = 0;

        DB::transaction(function () use ($items, $owner, $tz, &$created, &$moved) {
            $order = (int) GalleryAlbum::where('user_id', $owner->id)->max('sort_order');
            foreach ($items->groupBy(fn ($i) => $i->taken_at?->copy()->setTimezone($tz)->format('Y-m') ?? 'undated') as $month => $group) {
                $name = $month === 'undated' ? 'Undated' : \Carbon\Carbon::createFromFormat('Y-m', $month)->format('F Y');
                /** @var GalleryAlbum|null $album */
                $album = GalleryAlbum::where('user_id', $owner->id)->where('name', $name)->first();
                if (! $album) {
                    /** @var GalleryAlbum $album */
                    $album = $owner->galleryAlbums()->create(['name' => $name, 'sort_order' => ++$order]);
                    $created++;
                }
                $next = (int) MediaItem::where('user_id', $owner->id)->where('album_id', $album->id)->max('sort_order');
                foreach ($group as $item) {
                    MediaItem::whereKey($item->id)->update(['album_id' => $album->id, 'sort_order' => ++$next]);
                    $moved++;
                }
            }
        });

        return response()->json(['albums_created' => $created, 'items_moved' => $moved]);
    }

    /** Events and recipes a photo can be attached to (loaded when the viewer's details panel opens). */
    public function linkables(Request $request): JsonResponse
    {
        $ownerId = $request->user()->familyOwnerId();

        return response()->json([
            'events' => Event::where('user_id', $ownerId)
                ->whereBetween('starts_at', [now()->subDays(365), now()->addDays(30)])
                ->orderByDesc('starts_at')->limit(150)->get(['id', 'title', 'starts_at'])
                ->map(fn (Event $e) => ['id' => $e->id, 'title' => $e->title, 'date' => $e->starts_at->toDateString()]),
            'recipes' => Recipe::where('user_id', $ownerId)->orderBy('name')->limit(500)->get(['id', 'name'])
                ->map(fn (Recipe $r) => ['id' => $r->id, 'title' => $r->name]),
        ]);
    }
}
