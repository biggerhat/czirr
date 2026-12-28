/** Minesweeper engine: mines are laid out after the first reveal, so the first tap is always safe (and opens up a little). */

export interface MsLevel {
    id: 'easy' | 'medium' | 'hard';
    label: string;
    rows: number;
    cols: number;
    mines: number;
}

export const MS_LEVELS: MsLevel[] = [
    { id: 'easy', label: 'Easy', rows: 8, cols: 8, mines: 9 },
    { id: 'medium', label: 'Medium', rows: 12, cols: 9, mines: 20 },
    { id: 'hard', label: 'Hard', rows: 16, cols: 10, mines: 36 },
];

export interface MsBoard {
    rows: number;
    cols: number;
    mines: boolean[];
    /** neighbouring mine counts */
    counts: number[];
    revealed: boolean[];
    flagged: boolean[];
    laid: boolean;
}

export function neighbours(
    b: { rows: number; cols: number },
    i: number,
): number[] {
    const r = Math.floor(i / b.cols);
    const c = i % b.cols;
    const out: number[] = [];
    for (let dr = -1; dr <= 1; dr++) {
        for (let dc = -1; dc <= 1; dc++) {
            if (!dr && !dc) continue;
            const nr = r + dr;
            const nc = c + dc;
            if (nr >= 0 && nr < b.rows && nc >= 0 && nc < b.cols) {
                out.push(nr * b.cols + nc);
            }
        }
    }
    return out;
}

export function emptyBoard(level: MsLevel): MsBoard {
    const n = level.rows * level.cols;
    return {
        rows: level.rows,
        cols: level.cols,
        mines: new Array(n).fill(false),
        counts: new Array(n).fill(0),
        revealed: new Array(n).fill(false),
        flagged: new Array(n).fill(false),
        laid: false,
    };
}

/** Lay the mines anywhere except the tapped cell and its neighbours. */
export function layMines(
    b: MsBoard,
    total: number,
    safe: number,
    random: () => number = Math.random,
) {
    const banned = new Set([safe, ...neighbours(b, safe)]);
    const free = b.mines.map((_, i) => i).filter((i) => !banned.has(i));
    for (let k = 0; k < total && free.length; k++) {
        const j = Math.floor(random() * free.length);
        b.mines[free[j]] = true;
        free.splice(j, 1);
    }
    b.mines.forEach((_, i) => {
        b.counts[i] = neighbours(b, i).filter((n) => b.mines[n]).length;
    });
    b.laid = true;
}

/** Reveal a cell; a zero opens its neighbours too. Returns true when a mine was hit. */
export function reveal(b: MsBoard, i: number): boolean {
    if (b.revealed[i] || b.flagged[i]) return false;
    if (b.mines[i]) {
        b.revealed[i] = true;
        return true;
    }
    const stack = [i];
    while (stack.length) {
        const cur = stack.pop()!;
        if (b.revealed[cur] || b.flagged[cur]) continue;
        b.revealed[cur] = true;
        if (b.counts[cur] === 0) {
            for (const n of neighbours(b, cur)) {
                if (!b.revealed[n] && !b.mines[n]) stack.push(n);
            }
        }
    }
    return false;
}

/** "Chord": on a number whose flags match its count, open the other neighbours. Returns true when that hit a mine. */
export function chord(b: MsBoard, i: number): boolean {
    if (!b.revealed[i] || b.counts[i] === 0) return false;
    const around = neighbours(b, i);
    if (around.filter((n) => b.flagged[n]).length !== b.counts[i]) return false;
    let hit = false;
    for (const n of around) if (reveal(b, n)) hit = true;
    return hit;
}

export function won(b: MsBoard): boolean {
    return b.laid && b.mines.every((m, i) => m || b.revealed[i]);
}
