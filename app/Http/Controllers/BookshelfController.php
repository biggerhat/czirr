<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\FamilyMember;
use App\Models\ReadingGoal;
use App\Models\ShelfEntry;
use App\Services\BookLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * The family bookshelf: what each person wants to read, is reading and has finished, with ratings the family can see.
 * It reuses the school permissions: everyone with `school.view` can look, `school.create` (kids hold it) looks after
 * their own shelf, and `school.edit` (parents) can look after anybody's.
 */
class BookshelfController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $year = $user->localNow()->year;

        return Inertia::render('books/Index', [
            'members' => FamilyMember::where('user_id', $ownerId)->orderBy('name')->get(['id', 'name', 'nickname', 'color', 'avatar_path', 'updated_at'])
                ->map(fn (FamilyMember $m) => ['id' => $m->id, 'name' => $m->display_name, 'color' => $m->color, 'avatar_url' => $m->avatar_url]),
            'books' => Book::where('user_id', $ownerId)->where(fn ($q) => $q->where('owned', true)->orWhereHas('entries'))
                ->orderBy('title')->get(['id', 'title', 'author', 'year', 'cover_id', 'owned']),
            'entries' => ShelfEntry::where('user_id', $ownerId)->orderByDesc('updated_at')->orderByDesc('id')->get()
                ->map(fn (ShelfEntry $e) => [
                    'id' => $e->id,
                    'book_id' => $e->book_id,
                    'family_member_id' => $e->family_member_id,
                    'recommended_by' => $e->recommended_by,
                    'status' => $e->status,
                    'rating' => $e->rating,
                    'review' => $e->review,
                    'finished_on' => $e->finished_on?->toDateString(),
                ]),
            'goals' => (object) ReadingGoal::where('user_id', $ownerId)->where('year', $year)->pluck('target', 'family_member_id')->all(),
            'me' => $user->myFamilyMember()?->id,
            'today' => $user->localNow()->toDateString(),
            'can' => ['create' => $user->can('school.create'), 'edit' => $user->can('school.edit')],
        ]);
    }

    /** Looks a title, author or ISBN up in Open Library. Only the typed text leaves the server. */
    public function search(Request $request, BookLookup $lookup): JsonResponse
    {
        $q = (string) $request->validate(['q' => ['required', 'string', 'max:80']])['q'];

        try {
            return response()->json(['books' => $lookup->search($q)]);
        } catch (RuntimeException) {
            return response()->json(['message' => 'The book search is busy right now. You can add the book by hand.'], 503);
        }
    }

    /** Puts a book on someone's shelf, reusing the family's copy of the book if somebody already has it. */
    public function store(Request $request): JsonResponse
    {
        $ownerId = $request->user()->familyOwnerId();
        $d = $request->validate([
            'family_member_id' => $this->memberRule($ownerId),
            'title' => ['required', 'string', 'max:200'],
            'author' => ['nullable', 'string', 'max:150'],
            'year' => ['nullable', 'integer', 'between:1000,2100'],
            'isbn' => ['nullable', 'string', 'regex:/^(\d{9}[\dX]|\d{13})$/'],
            'cover_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['required', Rule::in(ShelfEntry::STATUSES)],
            'owned' => ['sometimes', 'boolean'],
        ]);
        $this->mayManage($request, (int) $d['family_member_id']);

        return DB::transaction(function () use ($request, $ownerId, $d) {
            $book = $this->familyBook($ownerId, $d);
            // Adding can say we have a copy; only the book's own switch says we no longer do.
            if ($d['owned'] ?? false) {
                $book->update(['owned' => true]);
            }
            abort_if($book->entries()->where('family_member_id', $d['family_member_id'])->exists(), 422, 'That book is already on this shelf.');

            $entry = $this->newEntry($book, [
                'family_member_id' => $d['family_member_id'],
                'status' => $d['status'],
                'finished_on' => $d['status'] === 'finished' ? $request->user()->localNow()->toDateString() : null,
            ]);

            return response()->json(['id' => $entry->id, 'book_id' => $book->id], 201);
        });
    }

    public function update(Request $request, ShelfEntry $entry): JsonResponse
    {
        $this->sameFamily($request, $entry->user_id);
        $this->mayManage($request, $entry->family_member_id);
        $d = $request->validate([
            'status' => ['sometimes', 'required', Rule::in(ShelfEntry::STATUSES)],
            'rating' => ['sometimes', 'nullable', 'integer', 'between:1,5'],
            'review' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'finished_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.$request->user()->localNow()->addDay()->toDateString()],
        ]);

        $entry->fill($d);
        if ($entry->status !== 'finished') {
            $entry->finished_on = null;
        } elseif ($entry->finished_on === null && $entry->isDirty('status')) {
            $entry->finished_on = \Carbon\Carbon::parse($request->user()->localNow()->toDateString());
        }
        $entry->save();

        return response()->json(null, 204);
    }

    public function destroy(Request $request, ShelfEntry $entry): JsonResponse
    {
        $this->sameFamily($request, $entry->user_id);
        $this->mayManage($request, $entry->family_member_id);

        DB::transaction(function () use ($entry) {
            $book = $entry->book;
            $entry->delete();
            // A book nobody has on a shelf any more is gone, unless there is a copy in the house.
            if ($book && ! $book->owned && ! $book->entries()->exists()) {
                $book->delete();
            }
        });

        return response()->json(null, 204);
    }

    /** Whether there is a copy at home. It's a fact about the house, so anyone who can add books may say. */
    public function owned(Request $request, Book $book): JsonResponse
    {
        $this->sameFamily($request, $book->user_id);
        $d = $request->validate(['owned' => ['required', 'boolean']]);

        $book->update(['owned' => $d['owned']]);
        if (! $book->owned && ! $book->entries()->exists()) {
            $book->delete();
        }

        return response()->json(null, 204);
    }

    /**
     * Suggest a book to someone else. It only ever adds to their "want to read" shelf, never changes where they are
     * with a book they already have, so anyone who can add books may do it.
     */
    public function recommend(Request $request, Book $book): JsonResponse
    {
        $this->sameFamily($request, $book->user_id);
        $ownerId = $request->user()->familyOwnerId();
        $d = $request->validate(['family_member_id' => $this->memberRule($ownerId)]);
        $from = $request->user()->myFamilyMember()?->id;
        abort_if($from === (int) $d['family_member_id'], 422, 'Pick someone other than yourself.');

        $entry = $book->entries()->where('family_member_id', $d['family_member_id'])->first();
        abort_if($entry && $entry->status !== 'want', 422, $entry?->status === 'finished' ? 'They have already read it.' : 'They are reading it now.');

        if (! $entry) {
            $this->newEntry($book, ['family_member_id' => $d['family_member_id'], 'status' => 'want', 'recommended_by' => $from]);
        } elseif ($entry->recommended_by === null) {
            $entry->update(['recommended_by' => $from]);
        }

        return response()->json(null, 204);
    }

    /** How many books someone hopes to finish this year. Zero takes the goal away. */
    public function goal(Request $request): JsonResponse
    {
        $ownerId = $request->user()->familyOwnerId();
        $d = $request->validate([
            'family_member_id' => $this->memberRule($ownerId),
            'target' => ['required', 'integer', 'between:0,500'],
        ]);
        $this->mayManage($request, (int) $d['family_member_id']);

        $year = $request->user()->localNow()->year;
        $goal = ReadingGoal::where('family_member_id', $d['family_member_id'])->where('year', $year)->first();
        if ((int) $d['target'] === 0) {
            $goal?->delete();
        } else {
            $goal ??= (new ReadingGoal(['family_member_id' => $d['family_member_id'], 'year' => $year]))->forceFill(['user_id' => $ownerId]);
            $goal->fill(['target' => $d['target']])->save();
        }

        return response()->json(null, 204);
    }

    /** @return list<mixed> */
    private function memberRule(int $ownerId): array
    {
        return ['required', 'integer', Rule::exists('family_members', 'id')->where('user_id', $ownerId)];
    }

    /** @param  array<string, mixed>  $d */
    private function familyBook(int $ownerId, array $d): Book
    {
        $title = trim($d['title']);
        $author = trim($d['author'] ?? '') ?: null;

        $existing = Book::where('user_id', $ownerId)->get(['id', 'title', 'author'])->first(
            fn (Book $b) => mb_strtolower($b->title) === mb_strtolower($title) && mb_strtolower((string) $b->author) === mb_strtolower((string) $author)
        );
        if ($existing) {
            return Book::findOrFail($existing->id);
        }

        $book = new Book(['title' => $title, 'author' => $author, 'year' => $d['year'] ?? null, 'isbn' => $d['isbn'] ?? null, 'cover_id' => $d['cover_id'] ?? null]);
        $book->user_id = $ownerId;
        $book->save();

        return $book;
    }

    /** @param  array<string, mixed>  $attributes */
    private function newEntry(Book $book, array $attributes): ShelfEntry
    {
        $entry = new ShelfEntry($attributes);
        $entry->user_id = $book->user_id;
        $entry->book_id = $book->id;
        $entry->save();

        return $entry;
    }

    private function sameFamily(Request $request, int $ownerId): void
    {
        abort_unless($ownerId === $request->user()->familyOwnerId(), 403);
    }

    private function mayManage(Request $request, int $memberId): void
    {
        abort_unless(
            $request->user()->can('school.edit') || $request->user()->myFamilyMember()?->id === $memberId,
            403,
            'You can only change your own shelf.',
        );
    }
}
