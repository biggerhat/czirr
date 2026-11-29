const UNICODE: Record<string, number> = {
    '½': 1 / 2,
    '⅓': 1 / 3,
    '⅔': 2 / 3,
    '¼': 1 / 4,
    '¾': 3 / 4,
    '⅛': 1 / 8,
    '⅜': 3 / 8,
    '⅝': 5 / 8,
    '⅞': 7 / 8,
};

const GLYPH: [number, string][] = [
    [1 / 8, '⅛'],
    [1 / 4, '¼'],
    [1 / 3, '⅓'],
    [3 / 8, '⅜'],
    [1 / 2, '½'],
    [5 / 8, '⅝'],
    [2 / 3, '⅔'],
    [3 / 4, '¾'],
    [7 / 8, '⅞'],
];

// "1 1/2", "1/2", "1½", "0.5", "2", "½"
const NUMBER =
    /(\d+\s*[½⅓⅔¼¾⅛⅜⅝⅞]|\d+\s+\d+\/\d+|\d+\/\d+|\d+(?:\.\d+)?|[½⅓⅔¼¾⅛⅜⅝⅞])/g;

function parseToken(token: string): number {
    const t = token.trim();
    const uni = t.match(/^(\d+)?\s*([½⅓⅔¼¾⅛⅜⅝⅞])$/);
    if (uni) return Number(uni[1] ?? 0) + UNICODE[uni[2]];
    const mixed = t.match(/^(\d+)\s+(\d+)\/(\d+)$/);
    if (mixed) return Number(mixed[1]) + Number(mixed[2]) / Number(mixed[3]);
    const frac = t.match(/^(\d+)\/(\d+)$/);
    if (frac) return Number(frac[1]) / Number(frac[2]);

    return Number(t);
}

/** 1.5 → "1½", 0.333 → "⅓", 2.07 → "2", 7.3 → "7.3". */
export function formatQuantity(n: number): string {
    if (!Number.isFinite(n) || n <= 0) return String(n);
    const whole = Math.floor(n + 1e-9);
    const frac = n - whole;

    if (frac < 0.04) return String(whole);
    if (frac > 0.96) return String(whole + 1);

    const best = GLYPH.reduce((a, b) =>
        Math.abs(b[0] - frac) < Math.abs(a[0] - frac) ? b : a,
    );
    if (Math.abs(best[0] - frac) <= 0.04) {
        return `${whole || ''}${best[1]}`;
    }

    return String(Math.round(n * 100) / 100);
}

/** Scale every number in a quantity string ("1 1/2", "2-3", "1 (14 oz) can"). */
export function scaleText(text: string | null, factor: number): string {
    if (!text || factor === 1) return text ?? '';

    return text.replace(NUMBER, (m) => formatQuantity(parseToken(m) * factor));
}

export type FoundTimer = { label: string; seconds: number };

const DURATION =
    /(\d+(?:\.\d+)?)(?:\s*(?:-|–|to)\s*\d+(?:\.\d+)?)?\s*(hours?|hrs?|minutes?|mins?|seconds?|secs?)\b/gi;

/** Durations mentioned in a step. Ranges use the shorter time ("20–25 min" → 20). */
export function findTimers(text: string): FoundTimer[] {
    const out: FoundTimer[] = [];
    for (const m of text.matchAll(DURATION)) {
        const n = Number(m[1]);
        const unit = m[2].toLowerCase();
        const seconds = Math.round(
            n * (unit.startsWith('h') ? 3600 : unit.startsWith('m') ? 60 : 1),
        );
        if (seconds >= 10 && seconds <= 12 * 3600) {
            out.push({ label: m[0], seconds });
        }
    }

    return out;
}

export function clock(seconds: number): string {
    const s = Math.max(0, Math.round(seconds));
    const h = Math.floor(s / 3600);
    const m = Math.floor((s % 3600) / 60);
    const sec = s % 60;
    const mm = String(m).padStart(h ? 2 : 1, '0');

    return `${h ? `${h}:` : ''}${mm}:${String(sec).padStart(2, '0')}`;
}
