/** 2048 engine on a 4x4 board (flat array, 0 = empty). */

export const SIZE = 4;
export type Move = 'left' | 'right' | 'up' | 'down';

export function emptyBoard(): number[] {
    return new Array(SIZE * SIZE).fill(0);
}

export function spawn(
    board: number[],
    random: () => number = Math.random,
): number[] {
    const empty = board.map((v, i) => (v ? -1 : i)).filter((i) => i >= 0);
    if (!empty.length) return board;
    const next = board.slice();
    next[empty[Math.floor(random() * empty.length)]] = random() < 0.9 ? 2 : 4;
    return next;
}

export function newGame(random: () => number = Math.random): number[] {
    return spawn(spawn(emptyBoard(), random), random);
}

/** Slide and merge one line towards its start. */
function slide(line: number[]): { line: number[]; gained: number } {
    const tiles = line.filter(Boolean);
    const out: number[] = [];
    let gained = 0;
    for (let i = 0; i < tiles.length; i++) {
        if (tiles[i] === tiles[i + 1]) {
            out.push(tiles[i] * 2);
            gained += tiles[i] * 2;
            i++;
        } else {
            out.push(tiles[i]);
        }
    }
    while (out.length < SIZE) out.push(0);
    return { line: out, gained };
}

export function move(
    board: number[],
    dir: Move,
): { board: number[]; gained: number; moved: boolean } {
    const next = board.slice();
    let gained = 0;
    for (let k = 0; k < SIZE; k++) {
        const idx: number[] = [];
        for (let j = 0; j < SIZE; j++) {
            const [r, c] =
                dir === 'left'
                    ? [k, j]
                    : dir === 'right'
                      ? [k, SIZE - 1 - j]
                      : dir === 'up'
                        ? [j, k]
                        : [SIZE - 1 - j, k];
            idx.push(r * SIZE + c);
        }
        const res = slide(idx.map((i) => board[i]));
        gained += res.gained;
        idx.forEach((cell, j) => (next[cell] = res.line[j]));
    }
    return { board: next, gained, moved: next.some((v, i) => v !== board[i]) };
}

export function canMove(board: number[]): boolean {
    return (['left', 'right', 'up', 'down'] as Move[]).some(
        (d) => move(board, d).moved,
    );
}
