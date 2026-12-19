<?php

namespace App\Http\Controllers;

use App\Models\BoardPost;
use App\Models\FamilyMember;
use App\Models\User;
use App\Notifications\PushAlert;
use App\Support\RichText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A simple family message board: short notes, pin the important ones. Viewing/posting reuse lists.*; moderating (pin, delete others') needs family.edit, since kids hold lists.edit/delete. */
class BoardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $posts = BoardPost::where('user_id', $user->familyOwnerId())
            ->with(['author:id,name', 'votes.voter:id,name'])
            ->orderByDesc('is_pinned')
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(fn (BoardPost $p) => [
                'id' => $p->id,
                'body' => $p->body,
                'is_pinned' => $p->is_pinned,
                'author' => $p->author->name ?? 'Someone',
                'mine' => $p->author_id === $user->id,
                'created_at' => $p->created_at->toIso8601String(),
                'poll' => $this->poll($p, $user->id),
            ]);

        return Inertia::render('board/Index', [
            'posts' => $posts,
            'can' => [
                'post' => $user->can('lists.create'),
                'moderate' => $user->can('family.edit'),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:10000', fn ($a, $v, $fail) => RichText::text($v) === '' ? $fail('The post cannot be empty.') : null],
            'poll_options' => ['nullable', 'array', 'min:2', 'max:6'],
            'poll_options.*' => ['required', 'string', 'max:60', 'distinct'],
        ]);

        $user = $request->user();
        $ownerId = $user->familyOwnerId();

        $post = BoardPost::create([
            'user_id' => $ownerId,
            'author_id' => $user->id,
            'body' => trim($data['body']),
            'poll_options' => isset($data['poll_options']) ? array_values(array_map('trim', $data['poll_options'])) : null,
        ]);

        $recipientIds = FamilyMember::where('user_id', $ownerId)->whereNotNull('linked_user_id')
            ->pluck('linked_user_id')->push($ownerId)->unique()->reject(fn ($id) => $id === $user->id);

        User::whereIn('id', $recipientIds)->get()->each(fn (User $u) => $u->notify(new PushAlert(
            $post->poll_options ? "{$user->name} started a poll" : "{$user->name} posted on the board",
            RichText::excerpt($post->body, 120),
            '/board',
            'board',
        )));

        return response()->json(['id' => $post->id], 201);
    }

    /** Cast (or change, or withdraw with `option: null`) your vote. One vote per person. */
    public function vote(Request $request, BoardPost $post): JsonResponse
    {
        $this->authorizeFamily($request, $post);
        $options = $post->poll_options;
        if (! $options) {
            abort(404);
        }

        $data = $request->validate(['option' => ['present', 'nullable', 'integer', 'min:0', 'max:'.(count($options) - 1)]]);
        $user = $request->user();

        if ($data['option'] === null) {
            $post->votes()->where('user_id', $user->id)->delete();
        } else {
            $post->votes()->updateOrCreate(['user_id' => $user->id], ['option_index' => $data['option']]);
        }

        return response()->json($this->poll($post->load('votes.voter:id,name'), $user->id));
    }

    /**
     * @return array{options: list<array{label: string, votes: int, voters: list<string>}>, total: int, my_vote: int|null}|null
     */
    private function poll(BoardPost $post, int $userId): ?array
    {
        if (! $post->poll_options) {
            return null;
        }

        $votes = $post->votes;

        return [
            'options' => collect($post->poll_options)->map(fn (string $label, int $i) => [
                'label' => $label,
                'votes' => $votes->where('option_index', $i)->count(),
                'voters' => $votes->where('option_index', $i)->map(fn ($v) => $v->voter->name ?? 'Someone')->values()->all(),
            ])->values()->all(),
            'total' => $votes->count(),
            'my_vote' => $votes->firstWhere('user_id', $userId)?->option_index,
        ];
    }

    public function togglePin(Request $request, BoardPost $post): JsonResponse
    {
        $this->authorizeFamily($request, $post);
        abort_unless($request->user()->can('family.edit'), 403);

        $post->update(['is_pinned' => ! $post->is_pinned]);

        return response()->json(['is_pinned' => $post->is_pinned]);
    }

    public function destroy(Request $request, BoardPost $post): JsonResponse
    {
        $this->authorizeFamily($request, $post);

        $user = $request->user();
        abort_unless($post->author_id === $user->id || $user->can('family.edit'), 403);

        $post->delete();

        return response()->json(null, 204);
    }

    private function authorizeFamily(Request $request, BoardPost $post): void
    {
        abort_unless($post->user_id === $request->user()->familyOwnerId(), 403);
    }
}
