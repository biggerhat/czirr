<?php

namespace App\Http\Controllers;

use App\Models\FamilyMember;
use App\Models\SpellingList;
use App\Services\WordLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/** Weekly spelling lists to practise: the device reads each word aloud, the child types it. Lists are family data. */
class SpellingController extends Controller
{
    public function index(Request $request): Response
    {
        $ownerId = $request->user()->familyOwnerId();

        return Inertia::render('games/Spelling', [
            'lists' => SpellingList::where('user_id', $ownerId)->latest()->get()
                ->map(fn (SpellingList $l) => ['id' => $l->id, 'title' => $l->title, 'family_member_id' => $l->family_member_id, 'words' => $l->words])->values(),
            'members' => FamilyMember::where('user_id', $ownerId)->orderBy('name')->get(['id', 'name'])->values(),
            'can' => ['create' => $request->user()->can('school.create'), 'delete' => $request->user()->can('school.delete')],
        ]);
    }

    /** The family's spelling lists as a word source for the word search game (read only). */
    public function wordSearch(Request $request): Response
    {
        return Inertia::render('games/WordSearch', [
            'lists' => SpellingList::where('user_id', $request->user()->familyOwnerId())->latest()->limit(50)->get()
                ->map(fn (SpellingList $l) => ['id' => $l->id, 'title' => $l->title, 'words' => $l->words])->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $ownerId = $request->user()->familyOwnerId();
        $d = $request->validate([
            'title' => ['required', 'string', 'max:80'],
            'family_member_id' => ['nullable', 'integer', Rule::exists('family_members', 'id')->where('user_id', $ownerId)],
            'words' => ['required', 'array', 'min:1', 'max:30'],
            'words.*' => ['nullable', 'string', 'max:40'],
        ]);
        $words = array_values(array_unique(array_filter(array_map([WordLookup::class, 'clean'], $d['words']))));
        abort_if($words === [], 422, 'Use words made of letters (apostrophes and hyphens are fine).');
        abort_if(SpellingList::where('user_id', $ownerId)->count() >= 50, 422, 'That is a lot of lists. Delete an old one first.');

        $list = new SpellingList(['title' => trim($d['title']), 'family_member_id' => $d['family_member_id'] ?? null, 'words' => $words]);
        $list->user_id = $ownerId;
        $list->save();

        return response()->json(['id' => $list->id], 201);
    }

    public function destroy(Request $request, SpellingList $list): JsonResponse
    {
        abort_unless($list->user_id === $request->user()->familyOwnerId(), 403);
        $list->delete();

        return response()->json(['deleted' => true]);
    }

    /** Words in a draft list that look misspelled, with a guess at what was meant (a hint, never blocking). */
    public function check(Request $request, WordLookup $words): JsonResponse
    {
        $d = $request->validate(['words' => ['required', 'array', 'min:1', 'max:30'], 'words.*' => ['nullable', 'string', 'max:40']]);

        return response()->json(['suggestions' => (object) $words->suggestions($d['words'])]);
    }

    public function define(Request $request, WordLookup $words): JsonResponse
    {
        $word = (string) $request->validate(['word' => ['required', 'string', 'max:40']])['word'];

        try {
            $hint = $words->define($word);
        } catch (RuntimeException) {
            return response()->json(['message' => 'The dictionary is busy right now.'], 503);
        }

        return $hint ? response()->json($hint) : response()->json(['message' => 'No hint for that word.'], 404);
    }
}
