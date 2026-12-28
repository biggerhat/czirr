/** Photo puzzle engines: a sliding puzzle (move tiles into the blank) and a swap puzzle (swap any two pieces). Boards are flat
 *  arrays where the value is the piece's home position; the last cell is the blank in a sliding puzzle. */

export type Mode = 'slide' | 'swap';

export function solved(n: number): number[] {
    return Array.from({ length: n * n }, (_, i) => i);
}

export function isSolved(board: number[]): boolean {
    return board.every((v, i) => v === i);
}

/** Tiles next to the blank (the ones that can move). */
export function movable(board: number[], n: number): number[] {
    const blank = board.indexOf(board.length - 1);
    const r = Math.floor(blank / n);
    const c = blank % n;
    const out: number[] = [];
    if (r > 0) out.push(blank - n);
    if (r < n - 1) out.push(blank + n);
    if (c > 0) out.push(blank - 1);
    if (c < n - 1) out.push(blank + 1);
    return out;
}

/** Slide the tile at `index` into the blank; null when it is not next to it. */
export function slide(
    board: number[],
    n: number,
    index: number,
): number[] | null {
    if (!movable(board, n).includes(index)) return null;
    const next = board.slice();
    const blank = board.indexOf(board.length - 1);
    [next[blank], next[index]] = [next[index], next[blank]];
    return next;
}

/** Shuffled by legal moves from the solved board, so it is always solvable (and never already solved). */
export function shuffleSlide(
    n: number,
    random: () => number = Math.random,
): number[] {
    let board = solved(n);
    let prevBlank = -1;
    for (let i = 0; i < n * n * 30 || isSolved(board); i++) {
        const blank = board.indexOf(board.length - 1);
        const options = movable(board, n).filter((t) => t !== prevBlank);
        const pick = options[Math.floor(random() * options.length)];
        prevBlank = blank;
        board = slide(board, n, pick) as number[];
    }
    return board;
}

/** Any arrangement can be solved by swaps, so just shuffle (and make sure at least a few pieces are out of place). */
export function shuffleSwap(
    n: number,
    random: () => number = Math.random,
): number[] {
    const board = solved(n);
    do {
        for (let i = board.length - 1; i > 0; i--) {
            const j = Math.floor(random() * (i + 1));
            [board[i], board[j]] = [board[j], board[i]];
        }
    } while (board.filter((v, i) => v === i).length > board.length / 2);
    return board;
}
