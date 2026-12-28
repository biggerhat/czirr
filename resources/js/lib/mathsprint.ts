/** Math sprint questions: one minute, as many right answers as possible. */

export type Kind = 'add' | 'subtract' | 'times' | 'mixed';

export interface Question {
    text: string;
    answer: number;
}

export const KINDS: { id: Kind; label: string; blurb: string }[] = [
    { id: 'add', label: 'Adding', blurb: 'Sums up to 100' },
    { id: 'subtract', label: 'Subtracting', blurb: 'Differences within 100' },
    { id: 'times', label: 'Times tables', blurb: '2 to 12 times 2 to 12' },
    { id: 'mixed', label: 'Mixed', blurb: 'All three, a bit bigger' },
];

const int = (random: () => number, lo: number, hi: number) =>
    lo + Math.floor(random() * (hi - lo + 1));

export function makeQuestion(
    kind: Kind,
    random: () => number = Math.random,
): Question {
    const k: Exclude<Kind, 'mixed'> =
        kind === 'mixed'
            ? (['add', 'subtract', 'times'] as const)[int(random, 0, 2)]
            : kind;
    const big = kind === 'mixed';
    if (k === 'add') {
        const a = int(random, 2, big ? 90 : 60);
        const b = int(random, 2, big ? 90 : 100 - a);
        return { text: `${a} + ${b}`, answer: a + b };
    }
    if (k === 'subtract') {
        const a = int(random, 5, big ? 150 : 100);
        const b = int(random, 1, a - 1);
        return { text: `${a} − ${b}`, answer: a - b };
    }
    const a = int(random, 2, 12);
    const b = int(random, 2, 12);
    return { text: `${a} × ${b}`, answer: a * b };
}
