/**
 * The family's three puzzles of the day. Everybody gets the same ones because each is seeded by the viewer's local date; this file
 * says which level (and for Cold case which setting) counts, and posts a finish to Today's puzzles.
 */
import { api } from '@/lib/api';
import { THEMES } from '@/lib/caperThemes';
import type { ThemeId } from '@/lib/caperThemes';

// Easy, so the children can join in. Change these to make the daily set harder.
export const DAILY_SUDOKU = 'easy';
export const DAILY_CASE = 'easy';

export const todayKey = () => new Date().toLocaleDateString('en-CA');

/** A different setting each day, in turn. */
export function dailyTheme(date: string): ThemeId {
    const day = Math.floor(Date.parse(`${date}T00:00:00Z`) / 86_400_000);
    return THEMES[day % THEMES.length].id;
}

/** True when the page was opened from Today's puzzles. */
export const openedForToday = () =>
    new URLSearchParams(window.location.search).has('today');

/** Quiet on failure: a game never depends on this. The first finish of the day stands. */
export function recordDaily(
    puzzle: 'sudoku' | 'wordguess' | 'caper',
    date: string,
    score: number | null,
    helped = false,
): void {
    void api(
        'POST',
        '/games/today',
        { puzzle, date, score, helped },
        { quiet: true },
    );
}
