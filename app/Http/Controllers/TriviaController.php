<?php

namespace App\Http\Controllers;

use App\Models\FamilyMember;
use App\Services\FamilyTriviaService;
use App\Services\TriviaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/** Family trivia night: pass the phone round, one question per turn. Scores live in the browser for the game. */
class TriviaController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('games/Trivia', [
            'members' => FamilyMember::where('user_id', $request->user()->familyOwnerId())->orderBy('name')
                ->get(['id', 'name', 'color', 'avatar_path', 'updated_at'])
                ->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'color' => $m->color, 'avatar_url' => $m->avatar_url])->values(),
            'categories' => collect([FamilyTriviaService::CATEGORY => 'About our family'] + TriviaService::CATEGORIES)->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values(),
        ]);
    }

    public function questions(Request $request, TriviaService $trivia, FamilyTriviaService $family): JsonResponse
    {
        $d = $request->validate([
            'amount' => ['required', 'integer', 'min:3', 'max:20'],
            'category' => ['nullable', 'integer', 'in:'.implode(',', [FamilyTriviaService::CATEGORY, ...array_keys(TriviaService::CATEGORIES)])],
            'difficulty' => ['nullable', 'in:easy,medium,hard'],
        ]);

        // category 0 is the family's own questions: nothing leaves the server and the free service is never asked
        if (isset($d['category']) && (int) $d['category'] === FamilyTriviaService::CATEGORY) {
            try {
                return response()->json(['questions' => $family->questions($request->user(), $d['amount'])]);
            } catch (RuntimeException $e) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
        }

        try {
            return response()->json(['questions' => $trivia->questions($d['amount'], $d['category'] ?? null, $d['difficulty'] ?? null)]);
        } catch (RuntimeException) {
            return response()->json(['message' => "Couldn't get questions just now (the free trivia service allows one request every few seconds). Wait a moment and try again, or pick a different category."], 503);
        }
    }
}
