// Guards the engines of the Game night puzzles (resources/js/lib/*.ts). Run with: npm run check:games (Node 22.6+ runs the .ts files).
import assert from 'node:assert/strict';
import { canMove, move, newGame } from '../resources/js/lib/game2048.ts';
import { KINDS, makeQuestion } from '../resources/js/lib/mathsprint.ts';
import {
    MS_LEVELS,
    chord,
    emptyBoard,
    layMines,
    neighbours,
    reveal,
    won,
} from '../resources/js/lib/minesweeper.ts';
import { rng } from '../resources/js/lib/sudoku.ts';
import {
    ANSWERS,
    dailyWord,
    markGuess,
} from '../resources/js/lib/wordguess.ts';
import {
    THEMES,
    WS_LEVELS,
    build,
    clean,
    lineBetween,
    matchSelection,
    pickWords,
} from '../resources/js/lib/wordsearch.ts';

// --- word guess
assert.ok(ANSWERS.length >= 400, `word list has ${ANSWERS.length} words`);
assert.ok(
    ANSWERS.every((w) => /^[a-z]{5}$/.test(w)),
    'every answer is five lower-case letters',
);
assert.equal(new Set(ANSWERS).size, ANSWERS.length, 'no duplicate answers');
assert.equal(
    dailyWord('2027-03-02'),
    dailyWord('2027-03-02'),
    'the daily word is stable',
);
assert.deepEqual(markGuess('crane', 'crane'), [
    'hit',
    'hit',
    'hit',
    'hit',
    'hit',
]);
assert.deepEqual(
    markGuess('eerie', 'there'),
    ['near', 'miss', 'near', 'miss', 'hit'],
    'duplicate letters are counted once',
);
assert.deepEqual(markGuess('allee', 'apple'), [
    'hit',
    'near',
    'miss',
    'miss',
    'hit',
]);
console.log('word guess OK');

// --- word search
for (const level of WS_LEVELS) {
    for (const theme of THEMES) {
        const random = rng(level.size * 31 + theme.id.length);
        const words = pickWords(theme.words, level.words, level.size, random);
        const puzzle = build(words, level.size, level.dirs, random);
        assert.ok(
            puzzle.placed.length >= Math.min(words.length, level.words) - 1,
            `${level.id}/${theme.id}: placed ${puzzle.placed.length} of ${words.length}`,
        );
        for (const p of puzzle.placed) {
            assert.equal(
                p.cells.map((i) => puzzle.letters[i]).join(''),
                p.word,
                'a placed word reads back from the grid',
            );
            const sel = lineBetween(
                level.size,
                p.cells[0],
                p.cells[p.cells.length - 1],
            );
            assert.deepEqual(
                sel,
                p.cells,
                'the line between its ends is the word',
            );
            assert.equal(
                matchSelection(puzzle, [...sel].reverse())?.word,
                p.word,
                'a backwards drag still matches',
            );
        }
        assert.ok(
            puzzle.letters.every((l) => /^[A-Z]$/.test(l)),
            'no blank cells',
        );
    }
}
assert.equal(lineBetween(10, 0, 21), null, 'a knight move is not a line');
assert.equal(clean('Ice-cream!'), 'ICECREAM');
console.log('word search OK');

// --- minesweeper: the first tap is safe, flood fill opens, mines are exactly as many as asked
for (const level of MS_LEVELS) {
    for (let seed = 1; seed <= 50; seed++) {
        const b = emptyBoard(level);
        const first = (seed * 7) % (level.rows * level.cols);
        layMines(b, level.mines, first, rng(seed));
        assert.equal(b.mines.filter(Boolean).length, level.mines);
        assert.ok(
            !b.mines[first] && neighbours(b, first).every((n) => !b.mines[n]),
            'the first tap and its ring are mine-free',
        );
        assert.equal(reveal(b, first), false);
        assert.equal(b.counts[first], 0, 'the first tap opens an area');
        assert.ok(b.revealed.filter(Boolean).length > 1);
    }
}
{
    const level = MS_LEVELS[0];
    const b = emptyBoard(level);
    layMines(b, level.mines, 0, rng(3));
    b.mines.forEach((m, i) => {
        if (!m) reveal(b, i);
    });
    assert.ok(won(b), 'revealing every safe cell wins');
    const c = emptyBoard(level);
    layMines(c, level.mines, 0, rng(4));
    reveal(c, 0);
    const numbered = c.counts.findIndex((n, i) => n > 0 && c.revealed[i]);
    neighbours(c, numbered)
        .filter((n) => c.mines[n])
        .forEach((n) => (c.flagged[n] = true));
    assert.equal(
        chord(c, numbered),
        false,
        'chording with the right flags is safe',
    );
}
console.log('minesweeper OK');

// --- 2048
assert.deepEqual(
    move([2, 2, 4, 4, ...new Array(12).fill(0)], 'left').board.slice(0, 4),
    [4, 8, 0, 0],
);
assert.equal(move([2, 2, 4, 4, ...new Array(12).fill(0)], 'left').gained, 12);
assert.deepEqual(
    move([2, 2, 2, 2, ...new Array(12).fill(0)], 'right').board.slice(0, 4),
    [0, 0, 4, 4],
);
assert.deepEqual(
    move([2, 0, 0, 0, 2, 0, 0, 0, 4, 0, 0, 0, 4, 0, 0, 0], 'up').board.filter(
        Boolean,
    ),
    [4, 8],
);
assert.equal(
    move([2, 4, 8, 16, ...new Array(12).fill(0)], 'left').moved,
    false,
    'a full line with no merges does not move',
);
const stuck = [2, 4, 2, 4, 4, 2, 4, 2, 2, 4, 2, 4, 4, 2, 4, 2];
assert.equal(canMove(stuck), false);
assert.equal(newGame(rng(1)).filter(Boolean).length, 2);
console.log('2048 OK');

// --- math sprint
for (const kind of KINDS) {
    for (let i = 0; i < 300; i++) {
        const q = makeQuestion(kind.id, rng(i));
        assert.ok(
            Number.isInteger(q.answer) && q.answer >= 0,
            `${kind.id}: ${q.text} = ${q.answer}`,
        );
        assert.ok(q.answer <= 300);
        if (kind.id === 'add') assert.ok(q.answer <= 160);
    }
}
console.log('math sprint OK');
console.log('Game engines OK');
