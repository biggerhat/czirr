import { api } from '@/lib/api';

/** What the server says about a posted result (see GameScoreController::store). */
export interface ScoreResult {
    personal_best: boolean;
    first: boolean;
    previous: number | null;
    /** 1 = best in the family */
    rank: number;
    players: number;
}

export type ScoreUnit = 'time' | 'guesses' | 'points';

/** Post a finished game to the family leaderboard; null when it could not be sent (the game itself never depends on it). */
export async function postScore(
    game: string,
    level: string,
    score: number,
): Promise<ScoreResult | null> {
    const res = await api<ScoreResult>(
        'POST',
        '/games/scores',
        { game, level, score: Math.round(score) },
        { quiet: true },
    );
    return res.ok ? res.data : null;
}

export function formatScore(unit: ScoreUnit | string, value: number): string {
    if (unit === 'time') {
        return `${Math.floor(value / 60)}:${String(value % 60).padStart(2, '0')}`;
    }
    if (unit === 'guesses') {
        return `${value} ${value === 1 ? 'guess' : 'guesses'}`;
    }
    return value.toLocaleString();
}

/** One line for under a finished game: a record, or where it landed in the family. */
export function scoreNote(r: ScoreResult | null): string {
    if (!r) return '';
    if (r.players > 1 && r.rank === 1 && r.personal_best) {
        return 'New family record! 🏆';
    }
    if (r.personal_best && !r.first) return 'A new personal best!';
    if (r.players > 1) return `#${r.rank} of ${r.players} in the family.`;
    return r.first ? 'Your first score on the family board.' : '';
}
