<?php

namespace App\Http\Controllers;

use App\Models\FamilyMember;
use App\Models\GameScore;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** The family leaderboard: games post a finished result, the page shows each person's best per game and level. */
class GameScoreController extends Controller
{
    public function index(Request $request): Response
    {
        $ownerId = $request->user()->familyOwnerId();
        $games = config('games');

        $rows = DB::table('game_scores')->where('user_id', $ownerId)
            ->selectRaw('game, level, player_id, MIN(score) as low, MAX(score) as high, COUNT(*) as plays, MAX(played_on) as last_played')
            ->groupBy('game', 'level', 'player_id')
            ->get();

        $players = $this->names($ownerId, $rows->pluck('player_id')->unique()->all());

        $boards = [];
        foreach ($rows as $r) {
            $cfg = $games[$r->game] ?? null;
            if (! $cfg || ! isset($cfg['levels'][$r->level])) {
                continue;
            }
            $boards["{$r->game}|{$r->level}"][] = [
                'player_id' => $r->player_id,
                'name' => $players[$r->player_id] ?? 'Someone',
                'best' => (int) ($cfg['better'] === 'lower' ? $r->low : $r->high),
                'plays' => (int) $r->plays,
                'last_played' => substr((string) $r->last_played, 0, 10),
            ];
        }
        foreach ($boards as $key => $list) {
            $lower = $games[explode('|', $key)[0]]['better'] === 'lower';
            usort($list, fn ($a, $b) => $lower ? $a['best'] <=> $b['best'] : $b['best'] <=> $a['best']);
            $boards[$key] = $list;
        }

        return Inertia::render('games/Leaderboard', [
            'games' => collect($games)->map(fn ($g, $id) => [
                'id' => $id, 'label' => $g['label'], 'better' => $g['better'], 'unit' => $g['unit'],
                'levels' => collect($g['levels'])->map(fn ($label, $lid) => ['id' => $lid, 'label' => $label])->values(),
            ])->values(),
            'boards' => (object) $boards,
            'me' => $request->user()->id,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $games = config('games');

        $data = $request->validate([
            'game' => ['required', 'string', 'in:'.implode(',', array_keys($games))],
            'level' => ['required', 'string', 'max:30'],
            'score' => ['required', 'integer'],
        ]);
        $cfg = $games[$data['game']];
        abort_unless(isset($cfg['levels'][$data['level']]), 422, 'Unknown level.');
        abort_if($data['score'] < $cfg['min'] || $data['score'] > $cfg['max'], 422, 'That score is out of range.');

        $ownerId = $user->familyOwnerId();
        $lower = $cfg['better'] === 'lower';
        $base = GameScore::where('user_id', $ownerId)->where('game', $data['game'])->where('level', $data['level']);

        $previous = (clone $base)->where('player_id', $user->id)->{$lower ? 'min' : 'max'}('score');

        $row = new GameScore;
        $row->user_id = $ownerId;
        $row->player_id = $user->id;
        $row->family_member_id = $user->myFamilyMember()?->id;
        $row->game = $data['game'];
        $row->level = $data['level'];
        $row->score = $data['score'];
        $row->played_on = $user->localNow()->toDateString();
        $row->save();

        // where this result stands among everybody's best (this one included)
        $bests = (clone $base)->select('player_id', DB::raw($lower ? 'MIN(score) as best' : 'MAX(score) as best'))->groupBy('player_id')->pluck('best');
        $better = $bests->filter(fn ($b) => $lower ? $b < $data['score'] : $b > $data['score'])->count();

        return response()->json([
            'personal_best' => $previous === null || ($lower ? $data['score'] < $previous : $data['score'] > $previous),
            'first' => $previous === null,
            'previous' => $previous === null ? null : (int) $previous,
            'rank' => $better + 1,
            'players' => $bests->count(),
        ], 201);
    }

    /** @param  list<int>  $ids @return array<int, string> */
    private function names(int $ownerId, array $ids): array
    {
        $members = FamilyMember::where('user_id', $ownerId)->whereIn('linked_user_id', $ids)->get()->keyBy('linked_user_id');
        $out = [];
        foreach (User::whereIn('id', $ids)->get(['id', 'name']) as $u) {
            $out[$u->id] = $members[$u->id]->display_name ?? $u->name;
        }

        return $out;
    }
}
