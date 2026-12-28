<?php

namespace App\Services;

/**
 * Rules for the richer two-player duels: checkers, dots & boxes and battleship.
 *
 * Every game keeps its whole state in the duel's JSON `board` and is advanced by one integer `move`, like the grid games in
 * GridGameRules. `play()` returns the next board and what happened, or null for an illegal move.
 *
 * - checkers:   board = 64 cells (null | 1 | 2 men, 3 | 4 kings of player one | two) + a 65th slot holding the index of a piece
 *               that must keep jumping (or null). move = from * 64 + to. Captures are compulsory; a piece that can jump again
 *               keeps the turn (one hop per move).
 * - dots:       4x4 boxes. board = 40 edges (null | 1 | 2 who drew it: 20 horizontal, then 20 vertical) + 16 boxes (owner).
 *               move = edge index. Closing a box scores it and gives another turn.
 * - battleship: 8x8. board = ['f1' => 64 cells (ship number or null), 'f2' => ..., 's1' => shots player one fired (null | 1 miss | 2 hit),
 *               's2' => ...]. move = a cell to fire at. A fleet is placed at random when the game starts, so nothing can be peeked
 *               at except through `viewFor()`, which is the only thing the controller sends out.
 */
class DuelRules
{
    public const KINDS = ['checkers', 'dots', 'battleship'];

    public const DOTS_BOXES = 4;

    public const SHIPS = [5 => 4, 4 => 3, 3 => 3, 2 => 2, 1 => 2]; // ship number => length

    public static function handles(string $kind): bool
    {
        return in_array($kind, self::KINDS, true);
    }

    /** @return array<mixed> */
    public static function emptyBoard(string $kind): array
    {
        return match ($kind) {
            'checkers' => self::checkersStart(),
            'dots' => array_fill(0, 2 * self::DOTS_BOXES * (self::DOTS_BOXES + 1) + self::DOTS_BOXES ** 2, null),
            'battleship' => ['f1' => self::randomFleet(), 'f2' => self::randomFleet(), 's1' => array_fill(0, 64, null), 's2' => array_fill(0, 64, null)],
            default => [],
        };
    }

    public static function cols(string $kind): int
    {
        return match ($kind) {
            'checkers', 'battleship' => 8,
            'dots' => self::DOTS_BOXES,
            default => 0,
        };
    }

    /**
     * @param  array<mixed>  $board
     * @return array{board: array<mixed>, winner: int|null, draw: bool, again: bool}|null
     */
    public static function play(string $kind, array $board, int $move, int $mark): ?array
    {
        return match ($kind) {
            'checkers' => self::playCheckers($board, $move, $mark),
            'dots' => self::playDots($board, $move, $mark),
            'battleship' => self::playBattleship($board, $move, $mark),
            default => null,
        };
    }

    // ───────────────────────────── Checkers ─────────────────────────────

    /** @return list<int|null> */
    private static function checkersStart(): array
    {
        $cells = array_fill(0, 65, null);
        for ($r = 0; $r < 8; $r++) {
            for ($c = 0; $c < 8; $c++) {
                if (($r + $c) % 2 !== 1) {
                    continue;
                }
                if ($r < 3) {
                    $cells[$r * 8 + $c] = 2;
                } elseif ($r > 4) {
                    $cells[$r * 8 + $c] = 1;
                }
            }
        }

        return $cells;
    }

    private static function owner(?int $v): ?int
    {
        return $v === null ? null : (($v - 1) % 2) + 1;
    }

    /** @return list<array{int, int}> row/column steps a piece may take */
    private static function directions(int $v): array
    {
        $up = [[-1, -1], [-1, 1]];
        $down = [[1, -1], [1, 1]];
        if ($v >= 3) {
            return [...$up, ...$down];
        }

        return $v === 1 ? $up : $down;
    }

    /**
     * Every legal move for a player, as from * 64 + to. Captures are compulsory, and a piece in the middle of a multi-jump is the
     * only one that may move.
     *
     * @param  array<mixed>  $board
     * @return list<int>
     */
    public static function checkersMoves(array $board, int $mark): array
    {
        $lock = $board[64] ?? null;
        $jumps = [];
        $steps = [];
        for ($from = 0; $from < 64; $from++) {
            $v = $board[$from];
            if ($v === null || self::owner($v) !== $mark || ($lock !== null && $from !== $lock)) {
                continue;
            }
            $r = intdiv($from, 8);
            $c = $from % 8;
            foreach (self::directions($v) as [$dr, $dc]) {
                $r1 = $r + $dr;
                $c1 = $c + $dc;
                if ($r1 < 0 || $r1 > 7 || $c1 < 0 || $c1 > 7) {
                    continue;
                }
                $mid = $r1 * 8 + $c1;
                if ($board[$mid] === null) {
                    $steps[] = $from * 64 + $mid;

                    continue;
                }
                $r2 = $r + 2 * $dr;
                $c2 = $c + 2 * $dc;
                if (self::owner($board[$mid]) !== $mark && $r2 >= 0 && $r2 <= 7 && $c2 >= 0 && $c2 <= 7 && $board[$r2 * 8 + $c2] === null) {
                    $jumps[] = $from * 64 + $r2 * 8 + $c2;
                }
            }
        }

        return $jumps !== [] ? $jumps : ($lock !== null ? [] : $steps);
    }

    /**
     * @param  array<mixed>  $board
     * @return array{board: array<mixed>, winner: int|null, draw: bool, again: bool}|null
     */
    private static function playCheckers(array $board, int $move, int $mark): ?array
    {
        if (! in_array($move, self::checkersMoves($board, $mark), true)) {
            return null;
        }
        $from = intdiv($move, 64);
        $to = $move % 64;
        $piece = $board[$from];
        $board[$from] = null;
        $jumped = abs(intdiv($to, 8) - intdiv($from, 8)) === 2;
        if ($jumped) {
            $mid = (intdiv($from, 8) + intdiv($to, 8)) / 2 * 8 + ($from % 8 + $to % 8) / 2;
            $board[(int) $mid] = null;
        }
        $row = intdiv($to, 8);
        $promoted = false;
        if ($piece === 1 && $row === 0) {
            $piece = 3;
            $promoted = true;
        } elseif ($piece === 2 && $row === 7) {
            $piece = 4;
            $promoted = true;
        }
        $board[$to] = $piece;
        $board[64] = null;

        if ($jumped && ! $promoted) {
            $board[64] = $to;
            if (self::checkersMoves($board, $mark) !== []) {
                return ['board' => $board, 'winner' => null, 'draw' => false, 'again' => true];
            }
            $board[64] = null;
        }

        $other = $mark === 1 ? 2 : 1;
        $stuck = self::checkersMoves($board, $other) === [];

        return ['board' => $board, 'winner' => $stuck ? $mark : null, 'draw' => false, 'again' => false];
    }

    // ───────────────────────────── Dots & boxes ─────────────────────────────

    /** @return list<int> the four edges around box number $box */
    private static function boxEdges(int $box): array
    {
        $n = self::DOTS_BOXES;
        $r = intdiv($box, $n);
        $c = $box % $n;
        $verticals = $n * ($n + 1);

        return [$r * $n + $c, ($r + 1) * $n + $c, $verticals + $r * ($n + 1) + $c, $verticals + $r * ($n + 1) + $c + 1];
    }

    /**
     * @param  array<mixed>  $board
     * @return array{board: array<mixed>, winner: int|null, draw: bool, again: bool}|null
     */
    private static function playDots(array $board, int $move, int $mark): ?array
    {
        $n = self::DOTS_BOXES;
        $edges = 2 * $n * ($n + 1);
        if ($move < 0 || $move >= $edges || $board[$move] !== null) {
            return null;
        }
        $board[$move] = $mark;
        $closed = 0;
        for ($box = 0; $box < $n * $n; $box++) {
            if ($board[$edges + $box] !== null) {
                continue;
            }
            $sides = self::boxEdges($box);
            if (in_array($move, $sides, true) && collect($sides)->every(fn (int $e) => $board[$e] !== null)) {
                $board[$edges + $box] = $mark;
                $closed++;
            }
        }
        $boxes = array_slice($board, $edges);
        if (in_array(null, $boxes, true)) {
            return ['board' => $board, 'winner' => null, 'draw' => false, 'again' => $closed > 0];
        }
        $mine = count(array_filter($boxes, fn ($b) => $b === $mark));
        $theirs = count($boxes) - $mine;

        return ['board' => $board, 'winner' => $mine === $theirs ? null : ($mine > $theirs ? $mark : ($mark === 1 ? 2 : 1)), 'draw' => $mine === $theirs, 'again' => false];
    }

    // ───────────────────────────── Battleship ─────────────────────────────

    /** @return list<int|null> */
    public static function randomFleet(): array
    {
        for (; ;) {
            $cells = array_fill(0, 64, null);
            $ok = true;
            foreach (self::SHIPS as $ship => $length) {
                $placed = false;
                for ($try = 0; $try < 200 && ! $placed; $try++) {
                    $horizontal = random_int(0, 1) === 1;
                    $r = random_int(0, $horizontal ? 7 : 8 - $length);
                    $c = random_int(0, $horizontal ? 8 - $length : 7);
                    $spots = [];
                    for ($k = 0; $k < $length; $k++) {
                        $spots[] = ($r + ($horizontal ? 0 : $k)) * 8 + $c + ($horizontal ? $k : 0);
                    }
                    if (collect($spots)->every(fn (int $i) => $cells[$i] === null)) {
                        foreach ($spots as $i) {
                            $cells[$i] = $ship;
                        }
                        $placed = true;
                    }
                }
                $ok = $ok && $placed;
            }
            if ($ok) {
                return $cells;
            }
        }
    }

    /**
     * @param  array<mixed>  $board
     * @return array{board: array<mixed>, winner: int|null, draw: bool, again: bool}|null
     */
    private static function playBattleship(array $board, int $move, int $mark): ?array
    {
        if ($move < 0 || $move > 63) {
            return null;
        }
        $shots = 's'.$mark;
        $target = 'f'.($mark === 1 ? 2 : 1);
        if ($board[$shots][$move] !== null) {
            return null;
        }
        $board[$shots][$move] = $board[$target][$move] === null ? 1 : 2;
        $remaining = collect($board[$target])->keys()->filter(fn ($i) => $board[$target][$i] !== null && $board[$shots][$i] !== 2)->count();

        return ['board' => $board, 'winner' => $remaining === 0 ? $mark : null, 'draw' => false, 'again' => false];
    }

    /**
     * What one player is allowed to see of a battleship board: their own fleet with the hits taken, the shots they fired, which
     * enemy ships are sunk, and (only once the game is over) the enemy fleet.
     *
     * @param  array<mixed>  $board
     * @return array<string, mixed>
     */
    public static function viewFor(array $board, int $mark, bool $over): array
    {
        $other = $mark === 1 ? 2 : 1;
        $enemy = $board['f'.$other];
        $mine = $board['s'.$mark];
        $sunk = [];
        foreach (self::SHIPS as $ship => $length) {
            $cells = array_keys(array_filter($enemy, fn ($s) => $s === $ship));
            if ($cells !== [] && collect($cells)->every(fn ($i) => $mine[$i] === 2)) {
                $sunk[] = $length;
            }
        }

        return [
            'fleet' => $board['f'.$mark],
            'incoming' => $board['s'.$other],
            'shots' => $mine,
            'sunk' => $sunk,
            'enemy' => $over ? $enemy : null,
        ];
    }
}
