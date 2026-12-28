/**
 * Sudoku records and stats, kept on the device (localStorage; nothing is sent anywhere). Pure functions over a storage object so
 * `npm run check:sudoku` can exercise them without a browser.
 *
 * A solve is "perfect" when it had no mistakes and no hints. Best times only count solves made without hints.
 */

export interface LevelStats {
    started: number;
    solved: number;
    /** total seconds across solved games (for the average) */
    seconds: number;
    best: number | null;
    perfect: number;
    mistakes: number;
    hints: number;
}

export interface Stats {
    levels: Record<string, LevelStats>;
    perfectStreak: number;
    bestPerfectStreak: number;
}

export type Store = Pick<Storage, 'getItem' | 'setItem' | 'removeItem'>;

const KEY = 'sudoku-stats-v1';

const blank = (): LevelStats => ({
    started: 0,
    solved: 0,
    seconds: 0,
    best: null,
    perfect: 0,
    mistakes: 0,
    hints: 0,
});

const num = (v: unknown, fallback = 0) =>
    typeof v === 'number' && Number.isFinite(v) && v >= 0 ? v : fallback;

function defaultStore(): Store | null {
    try {
        return localStorage;
    } catch {
        return null;
    }
}

export function loadStats(
    levelIds: string[],
    store: Store | null = defaultStore(),
): Stats {
    let raw: Partial<Stats> | null = null;
    try {
        raw = store ? JSON.parse(store.getItem(KEY) ?? 'null') : null;
    } catch {
        raw = null;
    }
    const levels: Record<string, LevelStats> = {};
    for (const id of levelIds) {
        const s = raw?.levels?.[id];
        const l = blank();
        if (s) {
            l.started = num(s.started);
            l.solved = num(s.solved);
            l.seconds = num(s.seconds);
            l.best = s.best === null ? null : num(s.best, 0) || null;
            l.perfect = num(s.perfect);
            l.mistakes = num(s.mistakes);
            l.hints = num(s.hints);
        }
        if (l.best === null && store) {
            // the first version kept just a best time per level
            const old = Number(store.getItem(`sudoku-best-${id}`) ?? 0);
            if (old > 0) l.best = old;
        }
        levels[id] = l;
    }
    return {
        levels,
        perfectStreak: num(raw?.perfectStreak),
        bestPerfectStreak: num(raw?.bestPerfectStreak),
    };
}

function write(stats: Stats, store: Store | null) {
    try {
        store?.setItem(KEY, JSON.stringify(stats));
    } catch {
        /* storage unavailable */
    }
}

export function recordStart(
    level: string,
    levelIds: string[],
    store: Store | null = defaultStore(),
) {
    const stats = loadStats(levelIds, store);
    stats.levels[level].started++;
    write(stats, store);
}

export function recordSolve(
    level: string,
    levelIds: string[],
    result: { seconds: number; mistakes: number; hints: number },
    store: Store | null = defaultStore(),
): Stats {
    const stats = loadStats(levelIds, store);
    const l = stats.levels[level];
    l.solved++;
    l.seconds += result.seconds;
    l.mistakes += result.mistakes;
    l.hints += result.hints;
    if (
        result.hints === 0 &&
        result.seconds > 0 &&
        (l.best === null || result.seconds < l.best)
    ) {
        l.best = result.seconds;
    }
    if (result.mistakes === 0 && result.hints === 0) {
        l.perfect++;
        stats.perfectStreak++;
        stats.bestPerfectStreak = Math.max(
            stats.bestPerfectStreak,
            stats.perfectStreak,
        );
    } else {
        stats.perfectStreak = 0;
    }
    write(stats, store);
    return stats;
}

export function resetStats(
    levelIds: string[],
    store: Store | null = defaultStore(),
) {
    try {
        store?.removeItem(KEY);
        for (const id of levelIds) store?.removeItem(`sudoku-best-${id}`);
    } catch {
        /* storage unavailable */
    }
}

const dayBefore = (iso: string) => {
    const d = new Date(`${iso}T12:00:00`);
    d.setDate(d.getDate() - 1);
    return d.toLocaleDateString('en-CA');
};

/**
 * Days in a row on which today's puzzle was finished at any level (the page stores `sudoku-daily-{date}-{level}` when it is).
 * Today not being done yet does not break the streak; it simply isn't counted until it is.
 */
export function dailyStreak(
    todayIso: string,
    levelIds: string[],
    store: Store | null = defaultStore(),
): { current: number; today: boolean } {
    if (!store) return { current: 0, today: false };
    const done = (iso: string) =>
        levelIds.some(
            (id) => store.getItem(`sudoku-daily-${iso}-${id}`) !== null,
        );
    const today = done(todayIso);
    let day = today ? todayIso : dayBefore(todayIso);
    let current = 0;
    while (current < 1000 && done(day)) {
        current++;
        day = dayBefore(day);
    }
    return { current, today };
}

export function clockText(total: number): string {
    const m = Math.floor(total / 60);
    return `${m}:${String(total % 60).padStart(2, '0')}`;
}
