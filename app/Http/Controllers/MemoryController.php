<?php

namespace App\Http\Controllers;

use App\Http\Requests\Memories\MemoryRequest;
use App\Models\FamilyMember;
use App\Models\MediaItem;
use App\Models\Memory;
use App\Services\GalleryStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MemoryController extends Controller
{
    private const PAGE = 40;

    public function __construct(private GalleryStorage $storage) {}

    private function canSeePhotos(): bool
    {
        return (bool) request()->user()?->can('gallery.view');
    }

    /** Attach gallery items (only people who can see the gallery may change them). */
    private function syncPhotos(MemoryRequest $request, Memory $memory, array $data): void
    {
        if ($request->user()->can('gallery.view') && array_key_exists('photos', $data)) {
            $memory->photos()->sync($data['photos'] ?? []);
        }
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();

        $members = FamilyMember::where('user_id', $ownerId)->orderBy('name')->get();

        $kind = in_array($request->query('kind'), Memory::KINDS, true) ? $request->query('kind') : null;
        $member = $members->firstWhere('id', (int) $request->query('member'));
        $year = (int) $request->query('year') ?: null;
        $q = trim((string) $request->query('q', ''));
        $limit = min(400, max(self::PAGE, (int) $request->query('limit', self::PAGE)));

        $query = Memory::where('user_id', $ownerId)
            ->when($kind, fn ($b) => $b->where('kind', $kind))
            ->when($member, fn ($b) => $b->where(fn ($w) => $w
                ->where('family_member_id', $member->id)
                ->orWhereHas('people', fn ($p) => $p->where('family_members.id', $member->id))))
            ->when($year, fn ($b) => $b->whereBetween('happened_on', ["{$year}-01-01", "{$year}-12-31"]))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w
                ->where('body', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('title', 'like', '%'.addcslashes($q, '%_\\').'%')));

        $total = (clone $query)->count();
        $memories = $query->with(['speaker:id,name,nickname,color,avatar_path,updated_at,birthdate', 'people:id', 'photos'])
            ->orderByDesc('happened_on')->orderByDesc('id')->limit($limit)->get();

        $years = Memory::where('user_id', $ownerId)->get(['happened_on'])
            ->map(fn (Memory $m) => $m->happened_on->year)->unique()->sortDesc()->values();

        return Inertia::render('memories/Index', [
            'memories' => $memories->map(fn (Memory $m) => $this->present($m))->values(),
            'total' => $total,
            'limit' => $limit,
            'members' => $members->map(fn (FamilyMember $m) => [
                'id' => $m->id,
                'name' => $m->display_name,
                'color' => $m->color,
                'avatar_url' => $m->avatar_url,
            ])->values(),
            'years' => $years,
            'filters' => ['kind' => $kind, 'member' => $member?->id, 'year' => $year, 'q' => $q],
            'today' => $user->localNow()->toDateString(),
            'maxPhotos' => Memory::MAX_PHOTOS,
            'canPickPhotos' => $user->can('gallery.view'),
            'myMemberId' => $user->myFamilyMember()?->id,
            'can' => [
                'create' => $user->can('memories.create'),
                'edit' => $user->can('memories.edit'),
                'delete' => $user->can('memories.delete'),
            ],
        ]);
    }

    public function store(MemoryRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        /** @var Memory $memory */
        $memory = $user->familyOwner()->memories()->make(collect($data)->except(['people', 'photos'])->all());
        $memory->author_id = $user->id;
        $memory->save();
        $memory->people()->sync($data['people'] ?? []);
        $this->syncPhotos($request, $memory, $data);

        return response()->json($this->present($memory->load(['speaker', 'people:id', 'photos'])), 201);
    }

    public function update(MemoryRequest $request, Memory $memory): JsonResponse
    {
        abort_unless($memory->user_id === $request->user()->familyOwnerId(), 403);
        $data = $request->validated();

        $memory->update(collect($data)->except(['people', 'photos'])->all());
        $memory->people()->sync($data['people'] ?? []);
        $this->syncPhotos($request, $memory, $data);

        return response()->json($this->present($memory->refresh()->load(['speaker', 'people:id', 'photos'])));
    }

    public function destroy(Request $request, Memory $memory): JsonResponse
    {
        abort_unless($memory->user_id === $request->user()->familyOwnerId(), 403);
        $memory->delete();

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> */
    private function present(Memory $m): array
    {
        return [
            'id' => $m->id,
            'kind' => $m->kind,
            'title' => $m->title,
            'body' => $m->body,
            'happened_on' => $m->happened_on->toDateString(),
            'family_member_id' => $m->family_member_id,
            'speaker' => $m->speaker ? [
                'id' => $m->speaker->id,
                'name' => $m->speaker->display_name,
                'color' => $m->speaker->color,
                'avatar_url' => $m->speaker->avatar_url,
            ] : null,
            'age' => $m->speakerAge(),
            'people' => $m->people->pluck('id')->values(),
            'photos' => $this->canSeePhotos() ? $m->photos->map(fn (MediaItem $i) => [
                'id' => $i->id,
                'type' => $i->type,
                'thumb_url' => $this->storage->url($i, 'thumb'),
                'url' => $this->storage->url($i),
            ])->values() : [],
        ];
    }
}
