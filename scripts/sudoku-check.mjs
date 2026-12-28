// Guards the Sudoku engine (resources/js/lib/sudoku.ts): every generated puzzle must have exactly one solution that agrees with its
// clues, a level must mostly produce the difficulty it advertises, and a seed must always give the same puzzle (the daily puzzle).
// Run with: npm run check:sudoku   (needs Node 22.6+, which can run the TypeScript file directly)
import assert from 'node:assert/strict';
import {
    LEVELS,
    countSolutions,
    generate,
    geometry,
    grade,
    rng,
} from '../resources/js/lib/sudoku.ts';
import {
    dailyStreak,
    loadStats,
    recordSolve,
    recordStart,
    resetStats,
} from '../resources/js/lib/sudokuStats.ts';

const SEEDS = 10;
for (const level of LEVELS) {
    const g = geometry(level.n, level.br, level.bc);
    let matched = 0;
    for (let seed = 1; seed <= SEEDS; seed++) {
        const p = generate(level, rng(seed));
        assert.equal(
            countSolutions(g, p.puzzle),
            1,
            `${level.id} seed ${seed}: not exactly one solution`,
        );
        assert.ok(
            p.puzzle.every((v, i) => v === 0 || v === p.solution[i]),
            `${level.id} seed ${seed}: clues disagree with the solution`,
        );
        assert.equal(
            countSolutions(g, p.solution),
            1,
            `${level.id} seed ${seed}: solution is not a complete valid grid`,
        );
        assert.equal(
            grade(g, p.puzzle),
            p.graded,
            `${level.id} seed ${seed}: graded value is stale`,
        );
        if (p.graded === level.tier) matched++;
        if (seed <= 2)
            assert.deepEqual(
                generate(level, rng(seed)).puzzle,
                p.puzzle,
                `${level.id}: a seed must repeat`,
            );
    }
    assert.ok(
        matched >= SEEDS * 0.7,
        `${level.id}: only ${matched}/${SEEDS} puzzles graded as ${level.tier}`,
    );
    console.log(
        `${level.id.padEnd(7)} ${matched}/${SEEDS} graded as advertised`,
    );
}

// stats: records, averages, perfect streaks, the daily streak and a reset, against an in-memory store
const mem = new Map();
const store = {
    getItem: (k) => mem.get(k) ?? null,
    setItem: (k, v) => void mem.set(k, String(v)),
    removeItem: (k) => void mem.delete(k),
};
const ids = LEVELS.map((l) => l.id);
recordStart('easy', ids, store);
recordStart('easy', ids, store);
recordSolve('easy', ids, { seconds: 300, mistakes: 0, hints: 0 }, store);
let st = recordSolve(
    'easy',
    ids,
    { seconds: 240, mistakes: 1, hints: 0 },
    store,
);
assert.equal(st.levels.easy.started, 2);
assert.equal(st.levels.easy.solved, 2);
assert.equal(st.levels.easy.best, 240, 'best is the fastest hint-free solve');
assert.equal(st.levels.easy.perfect, 1);
assert.equal(st.perfectStreak, 0, 'a mistake ends the perfect streak');
assert.equal(st.bestPerfectStreak, 1);
st = recordSolve('easy', ids, { seconds: 100, mistakes: 0, hints: 2 }, store);
assert.equal(st.levels.easy.best, 240, 'a hinted solve never sets a record');
st = recordSolve('mini', ids, { seconds: 50, mistakes: 0, hints: 0 }, store);
assert.equal(st.perfectStreak, 1);
assert.equal(loadStats(ids, store).levels.easy.seconds, 640);
mem.set('sudoku-best-hard', '777');
assert.equal(
    loadStats(ids, store).levels.hard.best,
    777,
    "the first version's best time is carried over",
);
mem.set('sudoku-stats-v1', '{broken');
assert.equal(
    loadStats(ids, store).levels.easy.solved,
    0,
    'damaged data resets quietly',
);
mem.set('sudoku-daily-2027-03-02-easy', '10');
mem.set('sudoku-daily-2027-03-01-kids', '10');
mem.set('sudoku-daily-2027-02-28-easy', '10');
assert.deepEqual(dailyStreak('2027-03-02', ids, store), {
    current: 3,
    today: true,
});
assert.deepEqual(
    dailyStreak('2027-03-03', ids, store),
    { current: 3, today: false },
    'an unfinished today keeps the streak',
);
assert.deepEqual(
    dailyStreak('2027-03-04', ids, store),
    { current: 0, today: false },
    'a missed day ends it',
);
resetStats(ids, store);
assert.equal(loadStats(ids, store).levels.hard.best, null);
console.log('Sudoku stats OK');
console.log('Sudoku engine OK');
