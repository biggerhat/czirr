// Guards the engines of the Game night puzzles (resources/js/lib/*.ts). Run with: npm run check:games (Node 22.6+ runs the .ts files).
import assert from 'node:assert/strict';
import { THEMES as CASE_THEMES } from '../resources/js/lib/caperThemes.ts';
import {
    BANK,
    CW_LEVELS,
    entryCells,
    generate as crossword,
} from '../resources/js/lib/crossword.ts';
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
import {
    HUNTS,
    SIZES,
    bingos,
    card,
    lines,
} from '../resources/js/lib/scavenger.ts';
import {
    isSolved,
    movable,
    shuffleSlide,
    shuffleSwap,
    slide,
    solved,
} from '../resources/js/lib/slidepuzzle.ts';
import { rng } from '../resources/js/lib/sudoku.ts';
import {
    LEVELS as CAPER_LEVELS,
    OBJECTS,
    generate as caper,
    holds,
    satisfies,
} from '../resources/js/lib/whodunit.ts';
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
// --- photo puzzles
for (const n of [3, 4, 5]) {
    for (let seed = 1; seed <= 20; seed++) {
        const board = shuffleSlide(n, rng(seed));
        assert.ok(
            !isSolved(board),
            'a shuffled sliding puzzle is not already solved',
        );
        assert.deepEqual(
            [...board].sort((a, b) => a - b),
            solved(n),
            'every piece is still there',
        );
        const swapped = shuffleSwap(n, rng(seed));
        assert.ok(!isSolved(swapped));
        assert.deepEqual(
            [...swapped].sort((a, b) => a - b),
            solved(n),
        );
    }
}
{
    const n = 3;
    const key = (b) => b.join(',');
    const target = key(solved(n));
    const start = shuffleSlide(n, rng(9));
    const seen = new Set([key(start)]);
    let frontier = [start];
    let reached = false;
    for (let depth = 0; depth < 40 && !reached && frontier.length; depth++) {
        const next = [];
        for (const b of frontier) {
            for (const t of movable(b, n)) {
                const m = slide(b, n, t);
                const k = key(m);
                if (k === target) reached = true;
                if (!seen.has(k)) {
                    seen.add(k);
                    next.push(m);
                }
            }
        }
        frontier = next;
    }
    assert.ok(reached, 'the shuffled 3x3 can be solved');
}
assert.equal(
    slide(solved(3), 3, 0),
    null,
    'a tile away from the blank does not move',
);
console.log('photo puzzles OK');

// --- crossword: words read back, each crosses another, no stray runs
assert.equal(
    new Set(BANK.map(([w]) => w)).size,
    BANK.length,
    'no duplicate crossword words',
);
assert.ok(
    BANK.every(([w, c]) => /^[A-Z]{3,8}$/.test(w) && c.length > 5),
    'bank entries are well formed',
);
for (const level of CW_LEVELS) {
    for (let seed = 1; seed <= 25; seed++) {
        const cw = crossword(level.words, rng(seed * 13));
        assert.ok(
            cw.entries.length >= level.words - 2,
            `${level.id} seed ${seed}: only ${cw.entries.length} words`,
        );
        for (const e of cw.entries) {
            const cells = entryCells(cw, e);
            assert.equal(cells.map((i) => cw.cells[i]).join(''), e.answer);
            assert.equal(cw.numbers[cells[0]], e.number);
            assert.ok(
                cells.some((i) =>
                    cw.entries.some(
                        (o) => o !== e && entryCells(cw, o).includes(i),
                    ),
                ),
                `${e.answer} crosses another word`,
            );
        }
        const runs = [];
        for (let r = 0; r < cw.rows; r++) {
            let run = '';
            for (let c = 0; c <= cw.cols; c++) {
                const ch = c < cw.cols ? cw.cells[r * cw.cols + c] : '';
                if (ch) run += ch;
                else {
                    if (run.length > 1) runs.push(['across', run]);
                    run = '';
                }
            }
        }
        for (let c = 0; c < cw.cols; c++) {
            let run = '';
            for (let r = 0; r <= cw.rows; r++) {
                const ch = r < cw.rows ? cw.cells[r * cw.cols + c] : '';
                if (ch) run += ch;
                else {
                    if (run.length > 1) runs.push(['down', run]);
                    run = '';
                }
            }
        }
        for (const [dir, run] of runs)
            assert.ok(
                cw.entries.some((e) => e.dir === dir && e.answer === run),
                `${level.id} seed ${seed}: stray ${dir} run ${run}`,
            );
        assert.equal(runs.length, cw.entries.length);
    }
}
console.log('crossword OK');
// --- scavenger bingo
for (const h of HUNTS) {
    assert.equal(
        new Set(h.items).size,
        h.items.length,
        `${h.id}: no duplicate items`,
    );
    for (const { n } of SIZES) {
        assert.ok(
            h.items.length >= n * n,
            `${h.id} has enough items for ${n}x${n}`,
        );
        const a = card(h.id, n, '2027-03-02');
        assert.equal(a.length, n * n);
        assert.equal(new Set(a).size, n * n, 'no repeats on a card');
        assert.deepEqual(
            a,
            card(h.id, n, '2027-03-02'),
            'the same day gives the same card',
        );
        assert.notDeepEqual(
            a,
            card(h.id, n, '2027-03-03'),
            'another day gives another card',
        );
        assert.equal(lines(n).length, 2 * n + 2);
        const found = new Array(n * n).fill(false);
        assert.equal(bingos(n, found).length, 0);
        for (let k = 0; k < n; k++) found[k * n + k] = true;
        assert.equal(bingos(n, found).length, 1, 'a diagonal is a bingo');
    }
}
console.log('scavenger OK');
console.log('Game engines OK');

// Cold case: every case has exactly one answer, found here by brute force rather than by the solver that built it.
function answers(p) {
    const victim = p.n - 1;
    const at = [];
    let found = 0;
    const place = (who) => {
        if (found > 1) return;
        if (who === p.n) {
            if (satisfies(p, at)) found++;
            return;
        }
        for (let c = 0; c < p.n * p.n; c++) {
            if (p.objects[c] && OBJECTS[p.objects[c]].solid) continue;
            if (
                at.some(
                    (o) =>
                        o % p.n === c % p.n ||
                        Math.floor(o / p.n) === Math.floor(c / p.n),
                )
            )
                continue;
            at.push(c);
            // Prune on clues about one person only; the rest are judged on the full house.
            const own =
                who === victim ||
                p.clues[who].every(
                    (k) =>
                        'other' in k ||
                        k.kind === 'alone' ||
                        holds(p, who, k, at),
                );
            if (own) place(who + 1);
            at.pop();
        }
    };
    place(0);
    return found;
}
for (const { id, n } of CAPER_LEVELS) {
    for (let seed = 1; seed <= (n > 7 ? 3 : 25); seed++) {
        const p = caper(id, seed, CASE_THEMES[seed % CASE_THEMES.length].id);
        assert.ok(
            satisfies(p, p.solution),
            `cold case ${id} ${seed}: the answer breaks a rule`,
        );
        assert.equal(
            answers(p),
            1,
            `cold case ${id} ${seed}: not exactly one answer`,
        );
        assert.ok(
            p.clues.slice(0, -1).every((c) => c.length >= 1 && c.length <= 3),
        );
        assert.equal(p.room[p.solution[p.culprit]], p.room[p.solution[n - 1]]);
    }
    assert.deepEqual(
        caper(id, 7),
        caper(id, 7),
        `cold case ${id}: a seed must repeat`,
    );
}
console.log('cold case ok');
