/**
 * Sudoku engine: a seeded generator, a solution counter and a human-style solver that doubles as the difficulty grader and the hint
 * engine. Pure functions, no DOM, no network (the browser builds every puzzle itself).
 *
 * Boards are flat arrays of n*n numbers (0 = empty). A level fixes the size (4x4 and 6x6 for little ones, 9x9 otherwise) and the
 * hardest technique a person needs: tier 1 = singles, 2 = + locked candidates and pairs, 3 = + hidden pairs, triples and X-wing,
 * 4 = beyond those. Uniqueness is guaranteed, so a puzzle never needs guessing in principle, but Expert may need advanced logic.
 */

export type LevelId = 'mini' | 'kids' | 'easy' | 'medium' | 'hard' | 'expert';

export interface Level {
    id: LevelId;
    label: string;
    blurb: string;
    n: number;
    /** box height and width in cells */
    br: number;
    bc: number;
    tier: 1 | 2 | 3 | 4;
    /** how many clues to leave (min, max) */
    givens: [number, number];
}

export const LEVELS: Level[] = [
    {
        id: 'mini',
        label: 'Mini 4×4',
        blurb: 'Numbers 1 to 4',
        n: 4,
        br: 2,
        bc: 2,
        tier: 1,
        givens: [6, 8],
    },
    {
        id: 'kids',
        label: 'Kids 6×6',
        blurb: 'Numbers 1 to 6',
        n: 6,
        br: 2,
        bc: 3,
        tier: 1,
        givens: [16, 20],
    },
    {
        id: 'easy',
        label: 'Easy',
        blurb: 'Only "the one place it fits" moves',
        n: 9,
        br: 3,
        bc: 3,
        tier: 1,
        givens: [36, 42],
    },
    {
        id: 'medium',
        label: 'Medium',
        blurb: 'Needs pairs and pointing tricks',
        n: 9,
        br: 3,
        bc: 3,
        tier: 2,
        givens: [30, 35],
    },
    {
        id: 'hard',
        label: 'Hard',
        blurb: 'Hidden pairs, triples and X-wings',
        n: 9,
        br: 3,
        bc: 3,
        tier: 3,
        givens: [26, 31],
    },
    {
        id: 'expert',
        label: 'Expert',
        blurb: 'Beyond the usual tricks',
        n: 9,
        br: 3,
        bc: 3,
        tier: 4,
        givens: [22, 27],
    },
];

export function levelById(id: string): Level {
    return LEVELS.find((l) => l.id === id) ?? LEVELS[2];
}

/** A small seedable generator (mulberry32) so a daily puzzle is the same for everyone. */
export function rng(seed: number): () => number {
    let a = seed >>> 0;
    return () => {
        a = (a + 0x6d2b79f5) >>> 0;
        let t = a;
        t = Math.imul(t ^ (t >>> 15), t | 1);
        t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

export function hashSeed(text: string): number {
    let h = 2166136261;
    for (let i = 0; i < text.length; i++) {
        h ^= text.charCodeAt(i);
        h = Math.imul(h, 16777619);
    }
    return h >>> 0;
}

function shuffle<T>(items: T[], random: () => number): T[] {
    const a = items.slice();
    for (let i = a.length - 1; i > 0; i--) {
        const j = Math.floor(random() * (i + 1));
        [a[i], a[j]] = [a[j], a[i]];
    }
    return a;
}

/** Row, column and box index lists plus each cell's peers, for one board shape. */
export interface Geometry {
    n: number;
    br: number;
    bc: number;
    rows: number[][];
    cols: number[][];
    boxes: number[][];
    units: number[][];
    peers: number[][];
    boxOf: number[];
}

const geometryCache = new Map<string, Geometry>();

export function geometry(n: number, br: number, bc: number): Geometry {
    const key = `${n}:${br}:${bc}`;
    const hit = geometryCache.get(key);
    if (hit) return hit;
    const rows: number[][] = [];
    const cols: number[][] = [];
    const boxes: number[][] = [];
    for (let i = 0; i < n; i++) {
        rows.push(Array.from({ length: n }, (_, c) => i * n + c));
        cols.push(Array.from({ length: n }, (_, r) => r * n + i));
        boxes.push([]);
    }
    const boxOf: number[] = [];
    for (let r = 0; r < n; r++) {
        for (let c = 0; c < n; c++) {
            const b = Math.floor(r / br) * (n / bc) + Math.floor(c / bc);
            boxes[b].push(r * n + c);
            boxOf[r * n + c] = b;
        }
    }
    const peers = Array.from({ length: n * n }, (_, i) => {
        const r = Math.floor(i / n);
        const c = i % n;
        const set = new Set<number>([
            ...rows[r],
            ...cols[c],
            ...boxes[boxOf[i]],
        ]);
        set.delete(i);
        return [...set];
    });
    const g = {
        n,
        br,
        bc,
        rows,
        cols,
        boxes,
        units: [...rows, ...cols, ...boxes],
        peers,
        boxOf,
    };
    geometryCache.set(key, g);
    return g;
}

const bit = (d: number) => 1 << (d - 1);
const count = (m: number) => {
    let c = 0;
    for (; m; m &= m - 1) c++;
    return c;
};
const digitsOf = (m: number) => {
    const out: number[] = [];
    for (let d = 1; m; d++, m >>= 1) if (m & 1) out.push(d);
    return out;
};

/** How many solutions a board has, stopping at `limit` (2 is enough to prove uniqueness). */
export function countSolutions(
    g: Geometry,
    board: number[],
    limit = 2,
): number {
    const full = (1 << g.n) - 1;
    const b = board.slice();
    const cand = (i: number) => {
        let used = 0;
        for (const p of g.peers[i]) if (b[p]) used |= bit(b[p]);
        return full & ~used;
    };
    let found = 0;
    const go = (): void => {
        if (found >= limit) return;
        let best = -1;
        let bestMask = 0;
        let bestCount = 99;
        for (let i = 0; i < b.length; i++) {
            if (b[i]) continue;
            const m = cand(i);
            const c = count(m);
            if (c === 0) return;
            if (c < bestCount) {
                best = i;
                bestMask = m;
                bestCount = c;
                if (c === 1) break;
            }
        }
        if (best < 0) {
            found++;
            return;
        }
        for (const d of digitsOf(bestMask)) {
            b[best] = d;
            go();
            if (found >= limit) break;
        }
        b[best] = 0;
    };
    go();
    return found;
}

/** A complete valid grid, randomised. */
export function randomSolution(g: Geometry, random: () => number): number[] {
    const full = (1 << g.n) - 1;
    const b = new Array<number>(g.n * g.n).fill(0);
    const go = (): boolean => {
        let best = -1;
        let bestMask = 0;
        let bestCount = 99;
        for (let i = 0; i < b.length; i++) {
            if (b[i]) continue;
            let used = 0;
            for (const p of g.peers[i]) if (b[p]) used |= bit(b[p]);
            const m = full & ~used;
            const c = count(m);
            if (c === 0) return false;
            if (c < bestCount) {
                best = i;
                bestMask = m;
                bestCount = c;
            }
        }
        if (best < 0) return true;
        for (const d of shuffle(digitsOf(bestMask), random)) {
            b[best] = d;
            if (go()) return true;
        }
        b[best] = 0;
        return false;
    };
    go();
    return b;
}

/* ---------------------------- the human-style solver ---------------------------- */

export interface Step {
    tier: 1 | 2 | 3;
    technique: string;
    text: string;
    /** cells to highlight */
    cells: number[];
    place?: { cell: number; digit: number };
    eliminate?: { cell: number; digit: number }[];
}

export interface SolverState {
    g: Geometry;
    values: number[];
    cand: number[];
}

export function stateFrom(g: Geometry, board: number[]): SolverState {
    const full = (1 << g.n) - 1;
    const cand = board.map((v, i) => {
        if (v) return 0;
        let used = 0;
        for (const p of g.peers[i]) if (board[p]) used |= bit(board[p]);
        return full & ~used;
    });
    return { g, values: board.slice(), cand };
}

function place(s: SolverState, cell: number, digit: number) {
    s.values[cell] = digit;
    s.cand[cell] = 0;
    for (const p of s.g.peers[cell]) s.cand[p] &= ~bit(digit);
}

export function applyStep(s: SolverState, step: Step) {
    if (step.place) place(s, step.place.cell, step.place.digit);
    for (const e of step.eliminate ?? []) s.cand[e.cell] &= ~bit(e.digit);
}

const rc = (g: Geometry, i: number) =>
    `row ${Math.floor(i / g.n) + 1}, column ${(i % g.n) + 1}`;

function unitName(g: Geometry, u: number): string {
    if (u < g.n) return `row ${u + 1}`;
    if (u < 2 * g.n) return `column ${u - g.n + 1}`;
    return `the ${boxName(g, u - 2 * g.n)} box`;
}

function boxName(g: Geometry, b: number): string {
    const perRow = g.n / g.bc;
    const r = Math.floor(b / perRow);
    const c = b % perRow;
    const rows = g.n / g.br;
    const v =
        rows === 1
            ? ''
            : r === 0
              ? 'top'
              : r === rows - 1
                ? 'bottom'
                : 'middle';
    const h =
        perRow === 1
            ? ''
            : c === 0
              ? 'left'
              : c === perRow - 1
                ? 'right'
                : 'middle';
    return [v, h].filter(Boolean).join('-') || 'only';
}

function nakedSingle(s: SolverState): Step | null {
    for (let i = 0; i < s.cand.length; i++) {
        if (!s.values[i] && count(s.cand[i]) === 1) {
            const d = digitsOf(s.cand[i])[0];
            return {
                tier: 1,
                technique: 'Only one fits',
                text: `Every other number is already used by this cell's row, column or box, so ${rc(s.g, i)} can only be ${d}.`,
                cells: [i],
                place: { cell: i, digit: d },
            };
        }
    }
    return null;
}

function hiddenSingle(s: SolverState): Step | null {
    const { g } = s;
    for (let u = 0; u < g.units.length; u++) {
        for (let d = 1; d <= g.n; d++) {
            if (g.units[u].some((i) => s.values[i] === d)) continue;
            const spots = g.units[u].filter((i) => s.cand[i] & bit(d));
            if (spots.length === 1) {
                return {
                    tier: 1,
                    technique: 'Only place left',
                    text: `In ${unitName(g, u)}, the ${d} has only one place left to go: ${rc(g, spots[0])}.`,
                    cells: [spots[0]],
                    place: { cell: spots[0], digit: d },
                };
            }
        }
    }
    return null;
}

function lockedCandidates(s: SolverState): Step | null {
    const { g } = s;
    for (let d = 1; d <= g.n; d++) {
        // pointing: a digit in a box confined to one row/column clears the rest of that line
        for (let b = 0; b < g.n; b++) {
            const spots = g.boxes[b].filter((i) => s.cand[i] & bit(d));
            if (spots.length < 2) continue;
            for (const lines of [g.rows, g.cols]) {
                const li = lines.findIndex((line) =>
                    spots.every((i) => line.includes(i)),
                );
                if (li < 0) continue;
                const elim = lines[li]
                    .filter((i) => g.boxOf[i] !== b && s.cand[i] & bit(d))
                    .map((cell) => ({ cell, digit: d }));
                if (elim.length) {
                    return {
                        tier: 2,
                        technique: 'Pointing',
                        text: `In ${unitName(g, 2 * g.n + b)}, the ${d} must go in ${unitName(g, (lines === g.rows ? 0 : g.n) + li)}, so it can't be anywhere else in that line.`,
                        cells: spots,
                        eliminate: elim,
                    };
                }
            }
        }
        // claiming: a digit in a row/column confined to one box clears the rest of the box
        for (const lines of [g.rows, g.cols]) {
            for (let li = 0; li < g.n; li++) {
                const spots = lines[li].filter((i) => s.cand[i] & bit(d));
                if (spots.length < 2) continue;
                const b = g.boxOf[spots[0]];
                if (!spots.every((i) => g.boxOf[i] === b)) continue;
                const elim = g.boxes[b]
                    .filter((i) => !lines[li].includes(i) && s.cand[i] & bit(d))
                    .map((cell) => ({ cell, digit: d }));
                if (elim.length) {
                    return {
                        tier: 2,
                        technique: 'Claiming',
                        text: `In ${unitName(g, (lines === g.rows ? 0 : g.n) + li)}, the ${d} has to be inside ${unitName(g, 2 * g.n + b)}, so it can't be anywhere else in that box.`,
                        cells: spots,
                        eliminate: elim,
                    };
                }
            }
        }
    }
    return null;
}

/** Naked subsets of `size` cells in a unit (pairs are tier 2, triples tier 3). */
function nakedSubset(s: SolverState, size: 2 | 3): Step | null {
    const { g } = s;
    for (let u = 0; u < g.units.length; u++) {
        const cells = g.units[u].filter((i) => {
            const c = count(s.cand[i]);
            return c >= 2 && c <= size;
        });
        const combos = combinations(cells, size);
        for (const combo of combos) {
            const union = combo.reduce((m, i) => m | s.cand[i], 0);
            if (count(union) !== size) continue;
            const elim: { cell: number; digit: number }[] = [];
            for (const i of g.units[u]) {
                if (combo.includes(i) || s.values[i]) continue;
                for (const d of digitsOf(s.cand[i] & union))
                    elim.push({ cell: i, digit: d });
            }
            if (elim.length) {
                const ds = digitsOf(union).join(', ');
                return {
                    tier: size === 2 ? 2 : 3,
                    technique: size === 2 ? 'Naked pair' : 'Naked triple',
                    text: `In ${unitName(g, u)}, ${size} cells can only hold ${ds} between them, so those numbers can't go anywhere else in it.`,
                    cells: combo,
                    eliminate: elim,
                };
            }
        }
    }
    return null;
}

function hiddenPair(s: SolverState): Step | null {
    const { g } = s;
    for (let u = 0; u < g.units.length; u++) {
        const spotsOf = new Map<number, number[]>();
        for (let d = 1; d <= g.n; d++) {
            if (g.units[u].some((i) => s.values[i] === d)) continue;
            spotsOf.set(
                d,
                g.units[u].filter((i) => s.cand[i] & bit(d)),
            );
        }
        const two = [...spotsOf].filter(([, sp]) => sp.length === 2);
        for (let a = 0; a < two.length; a++) {
            for (let b = a + 1; b < two.length; b++) {
                const [d1, s1] = two[a];
                const [d2, s2] = two[b];
                if (s1[0] !== s2[0] || s1[1] !== s2[1]) continue;
                const keep = bit(d1) | bit(d2);
                const elim: { cell: number; digit: number }[] = [];
                for (const cell of s1) {
                    for (const d of digitsOf(s.cand[cell] & ~keep))
                        elim.push({ cell, digit: d });
                }
                if (elim.length) {
                    return {
                        tier: 3,
                        technique: 'Hidden pair',
                        text: `In ${unitName(g, u)}, ${d1} and ${d2} can only go in the same two cells, so those cells can't hold anything else.`,
                        cells: s1,
                        eliminate: elim,
                    };
                }
            }
        }
    }
    return null;
}

function xWing(s: SolverState): Step | null {
    const { g } = s;
    for (let d = 1; d <= g.n; d++) {
        for (const [lines, others, byRow] of [
            [g.rows, g.cols, true],
            [g.cols, g.rows, false],
        ] as const) {
            const twos = lines
                .map((line, li) => ({
                    li,
                    spots: line.filter((i) => s.cand[i] & bit(d)),
                }))
                .filter((x) => x.spots.length === 2);
            for (let a = 0; a < twos.length; a++) {
                for (let b = a + 1; b < twos.length; b++) {
                    const idx = (i: number) =>
                        byRow ? i % g.n : Math.floor(i / g.n);
                    const ca = twos[a].spots.map(idx);
                    const cb = twos[b].spots.map(idx);
                    if (ca[0] !== cb[0] || ca[1] !== cb[1]) continue;
                    const elim: { cell: number; digit: number }[] = [];
                    for (const oi of ca) {
                        for (const i of others[oi]) {
                            const line = byRow ? Math.floor(i / g.n) : i % g.n;
                            if (line === twos[a].li || line === twos[b].li)
                                continue;
                            if (s.cand[i] & bit(d))
                                elim.push({ cell: i, digit: d });
                        }
                    }
                    if (elim.length) {
                        return {
                            tier: 3,
                            technique: 'X-wing',
                            text: `The ${d} forms a rectangle: it must take two opposite corners, so it can't appear elsewhere in those two ${byRow ? 'columns' : 'rows'}.`,
                            cells: [...twos[a].spots, ...twos[b].spots],
                            eliminate: elim,
                        };
                    }
                }
            }
        }
    }
    return null;
}

function combinations<T>(items: T[], k: number): T[][] {
    const out: T[][] = [];
    const go = (start: number, cur: T[]) => {
        if (cur.length === k) {
            out.push(cur.slice());
            return;
        }
        for (let i = start; i < items.length; i++) {
            cur.push(items[i]);
            go(i + 1, cur);
            cur.pop();
        }
    };
    go(0, []);
    return out;
}

const TECHNIQUES: ((s: SolverState) => Step | null)[] = [
    nakedSingle,
    hiddenSingle,
    lockedCandidates,
    (s) => nakedSubset(s, 2),
    hiddenPair,
    (s) => nakedSubset(s, 3),
    xWing,
];

/** The easiest logical move available, or null when this solver is stuck. */
export function nextStep(s: SolverState): Step | null {
    for (const t of TECHNIQUES) {
        const step = t(s);
        if (step) return step;
    }
    return null;
}

/** 1-3 = the hardest tier a person needs, 4 = this solver gets stuck (more advanced logic needed). */
export function grade(g: Geometry, board: number[]): 1 | 2 | 3 | 4 {
    const s = stateFrom(g, board);
    let hardest: 1 | 2 | 3 = 1;
    for (let guard = 0; guard < 2000; guard++) {
        if (s.values.every((v) => v)) return hardest;
        const step = nextStep(s);
        if (!step) return 4;
        if (step.tier > hardest) hardest = step.tier;
        applyStep(s, step);
    }
    return 4;
}

/* ------------------------------- the generator -------------------------------- */

export interface Puzzle {
    level: LevelId;
    n: number;
    br: number;
    bc: number;
    /** clues, 0 = empty */
    puzzle: number[];
    solution: number[];
    /** the tier this puzzle actually graded at */
    graded: 1 | 2 | 3 | 4;
}

export function generate(
    level: Level,
    random: () => number = Math.random,
    maxAttempts = 60,
): Puzzle {
    const g = geometry(level.n, level.br, level.bc);
    let fallback: Puzzle | null = null;
    let fallbackGap = 99;
    for (let attempt = 0; attempt < maxAttempts; attempt++) {
        const solution = randomSolution(g, random);
        const puzzle = solution.slice();
        const target =
            level.givens[0] +
            Math.floor(random() * (level.givens[1] - level.givens[0] + 1));
        let givens = puzzle.length;
        for (const cell of shuffle(
            Array.from({ length: puzzle.length }, (_, i) => i),
            random,
        )) {
            if (givens <= target) break;
            const keep = puzzle[cell];
            puzzle[cell] = 0;
            if (countSolutions(g, puzzle) !== 1) puzzle[cell] = keep;
            else givens--;
        }
        let graded = grade(g, puzzle);
        // nudge toward the asked level: too hard gets a clue back, too easy loses one (staying unique)
        for (let step = 0; step < 40 && graded !== level.tier; step++) {
            if (graded > level.tier) {
                const blanks = puzzle
                    .map((v, i) => (v ? -1 : i))
                    .filter((i) => i >= 0);
                const back = blanks[Math.floor(random() * blanks.length)];
                puzzle[back] = solution[back];
            } else {
                const filled = shuffle(
                    puzzle.map((v, i) => (v ? i : -1)).filter((i) => i >= 0),
                    random,
                );
                const dropped = filled.find((i) => {
                    const keep = puzzle[i];
                    puzzle[i] = 0;
                    const unique = countSolutions(g, puzzle) === 1;
                    puzzle[i] = keep;
                    return unique;
                });
                if (dropped === undefined) break;
                puzzle[dropped] = 0;
            }
            graded = grade(g, puzzle);
        }
        const result: Puzzle = {
            level: level.id,
            n: level.n,
            br: level.br,
            bc: level.bc,
            puzzle,
            solution,
            graded,
        };
        if (graded === level.tier) return result;
        // an easier-than-asked puzzle is a worse miss than a harder one only for the small levels, so just keep the closest
        const gap = Math.abs(graded - level.tier);
        if (gap < fallbackGap) {
            fallback = result;
            fallbackGap = gap;
        }
    }
    return fallback as Puzzle;
}
