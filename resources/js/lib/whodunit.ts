/**
 * Cold case: a seeded generator and solver for "who was where" grid mysteries. Pure functions, no DOM, no network.
 *
 * A floor is an n×n grid split into rooms. n people (n-1 suspects and the victim) stand one per row and one per column, never on
 * solid furniture. The killer is the only suspect in the same room as the victim. Settings and casts live in caperThemes.ts.
 *
 * Clues are added until `solve` (elimination only, never guessing) places everyone, so every puzzle has exactly one answer that a
 * person can reach by logic.
 */
import { themeById } from './caperThemes.ts';
import type { ThemeId } from './caperThemes.ts';
import { hashSeed, rng } from './sudoku.ts';

export type LevelId = 'junior' | 'easy' | 'medium' | 'hard' | 'expert';

export interface Level {
    id: LevelId;
    label: string;
    blurb: string;
    n: number;
    rooms: number;
    /** prefers statements about other people over ones that point at a square */
    vague?: boolean;
}

export const LEVELS: Level[] = [
    { id: 'junior', label: 'Junior', blurb: '5×5 house', n: 5, rooms: 4 },
    { id: 'easy', label: 'Easy', blurb: '6×6 house', n: 6, rooms: 4 },
    { id: 'medium', label: 'Medium', blurb: '7×7 house', n: 7, rooms: 5 },
    { id: 'hard', label: 'Hard', blurb: '9×9 house', n: 9, rooms: 7 },
    {
        id: 'expert',
        label: 'Expert',
        blurb: '9×9, slippery statements',
        n: 9,
        rooms: 7,
        vague: true,
    },
];

/** Solid things fill a square; the others can be stood or sat on. */
export const OBJECTS = {
    plant: { solid: true },
    shelf: { solid: true },
    table: { solid: true },
    chair: { solid: false },
    rug: { solid: false },
    bed: { solid: false },
} as const;
export type ObjectId = keyof typeof OBJECTS;

export type Side = 'north' | 'south' | 'east' | 'west';

export type Clue =
    | { kind: 'room'; room: number; not?: boolean }
    | { kind: 'on'; object: ObjectId }
    | { kind: 'beside'; object: ObjectId; not?: boolean }
    | { kind: 'window' }
    | { kind: 'feature'; not?: boolean }
    | { kind: 'corner' }
    | { kind: 'wall'; side: Side }
    | { kind: 'alone' }
    | { kind: 'direction'; side: Side; other: number }
    | { kind: 'sameRoom'; other: number; not?: boolean }
    | { kind: 'nextLine'; line: 'row' | 'column'; other: number };

export interface Puzzle {
    level: LevelId;
    theme: ThemeId;
    n: number;
    /** room index of each cell */
    room: number[];
    roomNames: string[];
    objects: (ObjectId | null)[];
    windows: boolean[];
    /** squares that have the setting's own feature */
    feature: boolean[];
    /** suspects first, the victim last */
    people: string[];
    clues: Clue[][];
    solution: number[];
    culprit: number;
    /** suspect jobs, same order as people */
    jobs: string[];
}

type Rand = () => number;

const pick = <T>(rand: Rand, list: T[]): T =>
    list[Math.floor(rand() * list.length)];

function shuffle<T>(rand: Rand, list: T[]): T[] {
    const out = [...list];
    for (let i = out.length - 1; i > 0; i--) {
        const j = Math.floor(rand() * (i + 1));
        [out[i], out[j]] = [out[j], out[i]];
    }
    return out;
}

export function neighbours(n: number, cell: number): number[] {
    const r = Math.floor(cell / n);
    const c = cell % n;
    const out: number[] = [];
    if (r > 0) out.push(cell - n);
    if (r < n - 1) out.push(cell + n);
    if (c > 0) out.push(cell - 1);
    if (c < n - 1) out.push(cell + 1);
    return out;
}

/** Grow rooms outwards from random seeds, always feeding the smallest room that can still grow. */
function makeRooms(rand: Rand, n: number, count: number): number[] {
    const room = new Array<number>(n * n).fill(-1);
    const size = new Array<number>(count).fill(1);
    shuffle(rand, [...room.keys()])
        .slice(0, count)
        .forEach((cell, i) => (room[cell] = i));
    let left = n * n - count;
    while (left > 0) {
        const open = [...size.keys()]
            .map((id) => ({
                id,
                cells: room.flatMap((v, cell) =>
                    v === -1 && neighbours(n, cell).some((m) => room[m] === id)
                        ? [cell]
                        : [],
                ),
            }))
            .filter((o) => o.cells.length);
        open.sort((a, b) => size[a.id] - size[b.id] || rand() - 0.5);
        const grow = open[rand() < 0.75 ? 0 : Math.floor(rand() * open.length)];
        // Prefer squares already hugged by the room, so rooms stay blocky.
        const hug = (cell: number) =>
            neighbours(n, cell).filter((m) => room[m] === grow.id).length;
        const best = Math.max(...grow.cells.map(hug));
        room[
            pick(
                rand,
                grow.cells.filter((cell) => hug(cell) === best),
            )
        ] = grow.id;
        size[grow.id]++;
        left--;
    }
    return room;
}

type Board = Pick<Puzzle, 'n' | 'room' | 'objects' | 'windows' | 'feature'>;

const row = (p: Board, cell: number) => Math.floor(cell / p.n);
const col = (p: Board, cell: number) => cell % p.n;

function beside(p: Board, cell: number, object: ObjectId): boolean {
    return neighbours(p.n, cell).some(
        (m) => p.objects[m] === object && p.room[m] === p.room[cell],
    );
}

function isCorner(p: Board, cell: number): boolean {
    const r = row(p, cell);
    const c = col(p, cell);
    const wall = (dr: number, dc: number) => {
        const y = r + dr;
        const x = c + dc;
        return (
            y < 0 ||
            x < 0 ||
            y >= p.n ||
            x >= p.n ||
            p.room[y * p.n + x] !== p.room[cell]
        );
    };
    return (wall(-1, 0) || wall(1, 0)) && (wall(0, -1) || wall(0, 1));
}

/** Whether a clue about where one person stands holds for a cell (clues about other people are handled by `relates`). */
function fits(p: Board, clue: Clue, cell: number): boolean {
    switch (clue.kind) {
        case 'room':
            return (p.room[cell] === clue.room) !== !!clue.not;
        case 'on':
            return p.objects[cell] === clue.object;
        case 'beside':
            return beside(p, cell, clue.object) !== !!clue.not;
        case 'window':
            return p.windows[cell];
        case 'feature':
            return p.feature[cell] !== !!clue.not;
        case 'corner':
            return isCorner(p, cell);
        case 'wall':
            return {
                north: row(p, cell) === 0,
                south: row(p, cell) === p.n - 1,
                west: col(p, cell) === 0,
                east: col(p, cell) === p.n - 1,
            }[clue.side];
        default:
            return true;
    }
}

type Relation = Extract<Clue, { other: number }>;

function relates(p: Board, clue: Relation, a: number, b: number): boolean {
    switch (clue.kind) {
        case 'direction':
            return {
                north: row(p, a) < row(p, b),
                south: row(p, a) > row(p, b),
                west: col(p, a) < col(p, b),
                east: col(p, a) > col(p, b),
            }[clue.side];
        case 'sameRoom':
            return (p.room[a] === p.room[b]) !== !!clue.not;
        case 'nextLine':
            return clue.line === 'row'
                ? Math.abs(row(p, a) - row(p, b)) === 1
                : Math.abs(col(p, a) - col(p, b)) === 1;
    }
}

const clash = (p: Board, a: number, b: number) =>
    row(p, a) === row(p, b) || col(p, a) === col(p, b);

/** Does a full placement satisfy every rule and clue? Used by the page to list broken clues and by the engine check. */
export function satisfies(p: Puzzle, at: number[]): boolean {
    const victim = p.n - 1;
    for (let a = 0; a < p.n; a++) {
        if (p.objects[at[a]] && OBJECTS[p.objects[at[a]]!].solid) return false;
        for (let b = a + 1; b < p.n; b++) {
            if (clash(p, at[a], at[b])) return false;
        }
        for (let i = 0; i < p.clues[a].length; i++) {
            if (!holds(p, a, p.clues[a][i], at)) return false;
        }
    }
    return (
        at.filter((c, i) => i !== victim && p.room[c] === p.room[at[victim]])
            .length === 1
    );
}

export function holds(
    p: Board,
    who: number,
    clue: Clue,
    at: number[],
): boolean {
    if (clue.kind === 'alone') {
        return at.every((c, i) => i === who || p.room[c] !== p.room[at[who]]);
    }
    if ('other' in clue) return relates(p, clue, at[who], at[clue.other]);
    return fits(p, clue, at[who]);
}

/**
 * Elimination solver. Returns the cells still possible for each person; `fixed` seeds placements already known. It only ever removes
 * a square that cannot be right, so a result with one square each is the single answer.
 */
export function solve(
    p: Board & Pick<Puzzle, 'clues'>,
    fixed: Record<number, number> = {},
): number[][] {
    const { n, room, objects } = p;
    const victim = n - 1;
    const open = [...room.keys()].filter(
        (c) => !objects[c] || !OBJECTS[objects[c]!].solid,
    );
    const d = p.clues.map((clues, who) =>
        fixed[who] !== undefined
            ? [fixed[who]]
            : open.filter((c) => clues.every((k) => fits(p, k, c))),
    );
    let changed = true;
    const keep = (who: number, test: (cell: number) => boolean) => {
        const next = d[who].filter(test);
        if (next.length !== d[who].length) {
            d[who] = next;
            changed = true;
        }
    };
    const others = (who: number) => [...d.keys()].filter((i) => i !== who);
    const onlyRoom = (who: number) =>
        d[who].length && d[who].every((c) => room[c] === room[d[who][0]])
            ? room[d[who][0]]
            : null;

    while (changed && d.every((cells) => cells.length)) {
        changed = false;
        for (let a = 0; a < n; a++) {
            // Somebody pinned to one row or column keeps everyone else out of it.
            for (const line of [row, col]) {
                const only = line(p, d[a][0] ?? 0);
                if (d[a].length && d[a].every((c) => line(p, c) === only)) {
                    for (const b of others(a)) {
                        keep(b, (c) => line(p, c) !== only);
                    }
                }
            }
        }
        // Every row and column holds exactly one person.
        for (const line of [row, col]) {
            for (let i = 0; i < n; i++) {
                const can = [...d.keys()].filter((a) =>
                    d[a].some((c) => line(p, c) === i),
                );
                if (can.length === 1) keep(can[0], (c) => line(p, c) === i);
            }
        }
        for (let a = 0; a < n; a++) {
            for (const clue of p.clues[a]) {
                if ('other' in clue) {
                    const b = clue.other;
                    keep(a, (x) =>
                        d[b].some(
                            (y) => !clash(p, x, y) && relates(p, clue, x, y),
                        ),
                    );
                    keep(b, (y) =>
                        d[a].some(
                            (x) => !clash(p, x, y) && relates(p, clue, x, y),
                        ),
                    );
                } else if (clue.kind === 'alone') {
                    const mine = onlyRoom(a);
                    for (const b of others(a)) {
                        if (mine !== null) keep(b, (c) => room[c] !== mine);
                        const theirs = onlyRoom(b);
                        if (theirs !== null) keep(a, (c) => room[c] !== theirs);
                    }
                }
            }
        }
        // The victim shares its room with exactly one suspect.
        keep(victim, (j) => {
            const sure = others(victim).filter((a) => onlyRoom(a) === room[j]);
            const can = others(victim).filter((a) =>
                d[a].some((c) => room[c] === room[j] && !clash(p, c, j)),
            );
            return sure.length <= 1 && can.length >= 1;
        });
        const victimRoom = onlyRoom(victim);
        if (victimRoom !== null) {
            const sure = others(victim).filter(
                (a) => onlyRoom(a) === victimRoom,
            );
            const can = others(victim).filter((a) =>
                d[a].some((c) => room[c] === victimRoom),
            );
            if (sure.length === 1) {
                for (const a of others(victim)) {
                    if (a !== sure[0]) keep(a, (c) => room[c] !== victimRoom);
                }
            } else if (can.length === 1) {
                keep(can[0], (c) => room[c] === victimRoom);
            }
        }
    }
    return d;
}

const solved = (domains: number[][]) => domains.every((d) => d.length === 1);

/** Every true statement about one suspect, tagged with how much we like it (lower is offered first). */
function facts(
    rand: Rand,
    p: Puzzle,
    who: number,
    vague: boolean,
): { clue: Clue; rank: number }[] {
    const me = p.solution[who];
    const out: { clue: Clue; rank: number }[] = [];
    const add = (clue: Clue, rank: number) => {
        if (holds(p, who, clue, p.solution)) {
            const direct = ['on', 'room', 'beside'].includes(clue.kind);
            const skew = vague && direct && !('not' in clue && clue.not);
            out.push({ clue, rank: rank + (skew ? 2 : 0) + rand() * 3 });
        }
    };
    const object = p.objects[me];
    if (object) add({ kind: 'on', object }, 0);
    for (const id of Object.keys(OBJECTS) as ObjectId[]) {
        if (!p.objects.includes(id)) continue;
        add({ kind: 'beside', object: id }, 0.5);
        add({ kind: 'beside', object: id, not: true }, 4);
    }
    add({ kind: 'room', room: p.room[me] }, 1.5);
    p.roomNames.forEach((_, room) =>
        add({ kind: 'room', room, not: true }, 4.5),
    );
    add({ kind: 'window' }, 1);
    add({ kind: 'feature' }, 0.3);
    add({ kind: 'feature', not: true }, 4.5);
    add({ kind: 'corner' }, 1.5);
    add({ kind: 'alone' }, 1.5);
    for (const side of ['north', 'south', 'east', 'west'] as const) {
        add({ kind: 'wall', side }, 1.5);
    }
    for (let other = 0; other < p.n - 1; other++) {
        if (other === who) continue;
        for (const side of ['north', 'south', 'east', 'west'] as const) {
            add({ kind: 'direction', side, other }, 2.5);
        }
        add({ kind: 'sameRoom', other }, 2);
        add({ kind: 'sameRoom', other, not: true }, 4);
        add({ kind: 'nextLine', line: 'row', other }, 2);
        add({ kind: 'nextLine', line: 'column', other }, 2);
    }
    return out.sort((a, b) => a.rank - b.rank);
}

function attempt(rand: Rand, level: Level, themeId: ThemeId): Puzzle | null {
    const { n } = level;
    const theme = themeById(themeId);
    const room = makeRooms(rand, n, level.rooms);
    const objects = new Array<ObjectId | null>(n * n).fill(null);
    const ids = Object.keys(OBJECTS) as ObjectId[];
    shuffle(rand, [...room.keys()])
        .slice(0, Math.round(n * n * 0.28))
        .forEach(
            (cell, i) =>
                (objects[cell] = i < ids.length ? ids[i] : pick(rand, ids)),
        );
    const windows = room.map((_, cell) => {
        const edge =
            cell < n ||
            cell >= n * (n - 1) ||
            cell % n === 0 ||
            cell % n === n - 1;
        return edge && rand() < 0.25;
    });

    const roomNames = shuffle(rand, theme.rooms).slice(0, level.rooms);
    const feature = new Array<boolean>(n * n).fill(false);
    const onEdge = (cell: number) =>
        cell < n || cell >= n * (n - 1) || cell % n === 0 || cell % n === n - 1;
    if (theme.feature.place === 'area') {
        const names = shuffle(rand, theme.feature.outdoor!);
        shuffle(rand, [...Array(level.rooms).keys()])
            .slice(0, n > 7 ? 2 : 1)
            .forEach((id, i) => {
                roomNames[id] = names[i];
                room.forEach((r, cell) => {
                    if (r !== id) return;
                    feature[cell] = true;
                    windows[cell] = false;
                });
            });
    } else {
        const edge = theme.feature.place === 'edge';
        shuffle(rand, [...room.keys()])
            .filter((cell) =>
                edge
                    ? onEdge(cell) && !windows[cell]
                    : !objects[cell] || !OBJECTS[objects[cell]!].solid,
            )
            .slice(0, Math.round(n * 0.7))
            .forEach((cell) => (feature[cell] = true));
    }

    // One per row and column, off the solid furniture.
    const free = (cell: number) =>
        !objects[cell] || !OBJECTS[objects[cell]!].solid;
    const columns = shuffle(rand, [...Array(n).keys()]);
    const spots = columns.map((c, r) => r * n + c);
    if (!spots.every(free)) return null;
    const pairs = shuffle(
        rand,
        [...Array(level.rooms).keys()].filter(
            (id) => spots.filter((c) => room[c] === id).length === 2,
        ),
    );
    if (!pairs.length) return null;
    const [victimSpot, culpritSpot] = shuffle(
        rand,
        spots.filter((c) => room[c] === pairs[0]),
    );
    const rest = shuffle(
        rand,
        spots.filter((c) => c !== victimSpot && c !== culpritSpot),
    );
    const culprit = Math.floor(rand() * (n - 1));
    rest.splice(culprit, 0, culpritSpot);

    const suspects = shuffle(rand, theme.cast)
        .filter(
            ([name], i, all) =>
                all.findIndex(([other]) => other[0] === name[0]) === i,
        )
        .slice(0, n - 1)
        .sort(([a], [b]) => a.localeCompare(b));
    const p: Puzzle = {
        level: level.id,
        theme: theme.id,
        n,
        room,
        roomNames,
        objects,
        windows,
        feature,
        people: [...suspects.map(([name]) => name), theme.victim],
        jobs: [...suspects.map(([, job]) => job), 'Victim'],
        clues: Array.from({ length: n }, () => []),
        solution: [...rest, victimSpot],
        culprit,
    };

    // Everyone says one thing, then people who are still unplaced get pinned down further.
    const pool = suspects.map((_, who) => facts(rand, p, who, !!level.vague));
    pool.forEach((list, who) => p.clues[who].push(list[0].clue));
    let domains = solve(p);
    while (!solved(domains)) {
        const size = () => domains.reduce((sum, d) => sum + d.length, 0);
        const before = size();
        let added = false;
        const order = [...pool.keys()].sort(
            (a, b) =>
                p.clues[a].length - p.clues[b].length ||
                domains[b].length - domains[a].length,
        );
        for (const who of order) {
            if (p.clues[who].length >= (level.vague ? 3 : 2)) continue;
            for (const { clue } of pool[who]) {
                p.clues[who].push(clue);
                const next = solve(p);
                if (next.reduce((sum, d) => sum + d.length, 0) < before) {
                    domains = next;
                    added = true;
                    break;
                }
                p.clues[who].pop();
            }
            if (added) break;
        }
        if (!added) return null;
    }

    // Drop whatever turned out not to be needed, keeping one statement each.
    for (let who = 0; who < n - 1; who++) {
        for (let i = p.clues[who].length - 1; i >= 0; i--) {
            if (p.clues[who].length === 1) break;
            const [gone] = p.clues[who].splice(i, 1);
            if (!solved(solve(p))) p.clues[who].splice(i, 0, gone);
        }
    }
    return p;
}

export function generate(
    levelId: LevelId,
    seed: number,
    themeId: ThemeId = 'manor',
): Puzzle {
    const level = LEVELS.find((l) => l.id === levelId) ?? LEVELS[1];
    const rand = rng(seed);
    for (let i = 0; i < 20000; i++) {
        const p = attempt(rand, level, themeId);
        if (p) return p;
    }
    throw new Error('Could not make a case');
}

/** Numbered and daily cases: the same key always gives the whole family the same case. */
export function caseSeed(
    theme: ThemeId,
    level: LevelId,
    key: number | string,
): number {
    return hashSeed(`case:${theme}:${level}:${key}`);
}

const article = (word: string) => (/^[aeiou]/.test(word) ? 'an' : 'a');

export function clueText(p: Puzzle, clue: Clue): string {
    const name = (i: number) => p.people[i];
    switch (clue.kind) {
        case 'room':
            return `I was ${clue.not ? 'not ' : ''}in the ${p.roomNames[clue.room]}.`;
        case 'on': {
            const label = themeById(p.theme).objects[clue.object];
            const verb = {
                chair: 'sitting on',
                bed: 'lying on',
                rug: 'standing on',
            }[clue.object as 'chair' | 'bed' | 'rug'];
            return `I was ${verb} ${article(label)} ${label}.`;
        }
        case 'beside': {
            const label = themeById(p.theme).objects[clue.object];
            return clue.not
                ? `I was not beside any ${label}.`
                : `I was beside ${article(label)} ${label}.`;
        }
        case 'window':
            return `I was by a ${themeById(p.theme).window}.`;
        case 'feature': {
            const { yes, no } = themeById(p.theme).feature;
            return `I was ${clue.not ? no : yes}.`;
        }
        case 'corner':
            return 'I was in a corner of a room.';
        case 'wall':
            return `I was against the ${clue.side} outer wall.`;
        case 'alone':
            return 'I was the only one in my room.';
        case 'direction':
            return `I was somewhere ${clue.side} of ${name(clue.other)}.`;
        case 'sameRoom':
            return clue.not
                ? `I was not in the same room as ${name(clue.other)}.`
                : `I was in the same room as ${name(clue.other)}.`;
        case 'nextLine':
            return `I was in a ${clue.line} right next to ${name(clue.other)}'s.`;
    }
}
