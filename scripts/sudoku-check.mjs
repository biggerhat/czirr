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
console.log('Sudoku engine OK');
