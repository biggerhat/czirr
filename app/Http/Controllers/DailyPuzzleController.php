<?php

namespace App\Http\Controllers;

use App\Models\FamilyMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Today's puzzles: the same Sudoku, word and Cold case for the whole family, and who has finished them. The puzzles themselves
 * are made in the browser from the date (resources/js/lib/dailyPuzzles.ts says which); only finishes are stored.
 */
class DailyPuzzleController extends Controller
{
    private const PUZZLES = ['sudoku', 'wordguess', 'caper'];

    /** How far back a streak is counted. */
    private const STREAK_DAYS = 120;

    public function index(Request $request): \Inertia\Response
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $today = CarbonImmutable::parse($user->localNow()->toDateString());

        $rows = DB::table('daily_finishes')->where('user_id', $ownerId)
            ->where('played_on', '>=', $today->subDays(self::STREAK_DAYS)->toDateString())
            ->get(['player_id', 'puzzle', 'played_on', 'score', 'helped']);

        $days = $rows->groupBy('player_id')
            ->map(fn ($list) => $list->map(fn ($r) => substr((string) $r->played_on, 0, 10))->flip());
        $todays = $rows->filter(fn ($r) => substr((string) $r->played_on, 0, 10) === $today->toDateString());

        $members = FamilyMember::where('user_id', $ownerId)->whereNotNull('linked_user_id')->get()->keyBy('linked_user_id');
        $players = User::whereIn('id', $members->keys()->push($ownerId)->unique())->get(['id', 'name'])
            ->map(function (User $u) use ($members, $days, $todays, $today) {
                $played = $days->get($u->id);
                // an unfinished today doesn't break yesterday's streak
                $day = $played?->has($today->toDateString()) ? $today : $today->subDay();
                $streak = 0;
                while ($played?->has($day->toDateString())) {
                    $streak++;
                    $day = $day->subDay();
                }

                return [
                    'id' => $u->id,
                    'name' => $members->get($u->id)->display_name ?? $u->name,
                    'streak' => $streak,
                    'done' => (object) $todays->where('player_id', $u->id)->mapWithKeys(fn ($r) => [
                        $r->puzzle => ['score' => $r->score === null ? null : (int) $r->score, 'helped' => (bool) $r->helped],
                    ])->all(),
                ];
            })
            ->sortBy('name')->values();

        return Inertia::render('games/Today', [
            'date' => $today->toDateString(),
            'players' => $players,
            'me' => $user->id,
        ]);
    }

    public function store(Request $request): Response
    {
        $user = $request->user();
        $data = $request->validate([
            'puzzle' => ['required', 'in:'.implode(',', self::PUZZLES)],
            'date' => ['required', 'date_format:Y-m-d'],
            'score' => ['nullable', 'integer', 'min:1', 'max:86400'],
            'helped' => ['required', 'boolean'],
        ]);

        // the browser names the day it built the puzzle for; allow for a clock either side of midnight, nothing older
        $now = CarbonImmutable::parse($user->localNow()->toDateString());
        abort_unless(
            $data['date'] >= $now->subDay()->toDateString() && $data['date'] <= $now->addDay()->toDateString(),
            422,
            'That puzzle is not from today.',
        );

        DB::table('daily_finishes')->insertOrIgnore([
            'user_id' => $user->familyOwnerId(),
            'player_id' => $user->id,
            'puzzle' => $data['puzzle'],
            'played_on' => $data['date'],
            'score' => $data['score'] ?? null,
            'helped' => $data['helped'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->noContent();
    }
}
