<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, Printer, X } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import CaperArt from '@/components/games/CaperArt.vue';
import CaperPortrait from '@/components/games/CaperPortrait.vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import { ART } from '@/lib/caperArt';
import { THEMES, themeById } from '@/lib/caperThemes';
import type { ThemeId } from '@/lib/caperThemes';
import { confetti } from '@/lib/celebrate';
import {
    DAILY_CASE,
    dailyTheme,
    openedForToday,
    recordDaily,
} from '@/lib/dailyPuzzles';
import { postScore, scoreNote } from '@/lib/gameScores';
import {
    LEVELS,
    OBJECTS,
    caseSeed,
    clueText,
    generate,
    holds,
    solve,
} from '@/lib/whodunit';
import type { LevelId, Puzzle } from '@/lib/whodunit';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Game night', href: '/games' },
    { title: 'Cold case' },
];

const { confirm } = useConfirm();

const SAVE_KEY = 'caper-game-v1';
const SOLVED_KEY = 'caper-solved-v1';

// Planks, tiles, dots and so on, so rooms differ by more than colour.
const INK = 'rgb(127 127 127 / 0.14)';
const FLOORS = [
    'none',
    `repeating-linear-gradient(0deg, ${INK} 0 1px, transparent 1px 8px)`,
    `repeating-linear-gradient(45deg, ${INK} 0 3px, transparent 3px 9px)`,
    `radial-gradient(${INK} 25%, transparent 27%)`,
    `repeating-conic-gradient(${INK} 0 25%, transparent 0 50%)`,
    `repeating-linear-gradient(90deg, ${INK} 0 1px, transparent 1px 7px)`,
    `repeating-linear-gradient(-45deg, ${INK} 0 1px, transparent 1px 6px)`,
];

const OUTDOOR = {
    snow: {
        backgroundColor: 'rgb(186 230 253 / 0.45)',
        backgroundImage: 'radial-gradient(white 18%, transparent 20%)',
        backgroundSize: '11px 11px',
    },
    deck: {
        backgroundColor: 'rgb(56 189 248 / 0.22)',
        backgroundImage: `repeating-linear-gradient(90deg, ${INK} 0 2px, transparent 2px 9px)`,
        backgroundSize: 'auto',
    },
};

// Dark enough for white initials in both themes.
const COLOURS = [
    '#9f2d20',
    '#1d4ed8',
    '#15703a',
    '#7e22ce',
    '#9a5b00',
    '#0f6b78',
    '#a21c6b',
    '#4d5a0f',
];

interface Saved {
    level: LevelId;
    theme: ThemeId;
    /** the case number, or null for the daily case */
    number: number | null;
    daily: string | null;
    at: (number | null)[];
    crossed: number[];
    seconds: number;
    helped: boolean;
    done: boolean;
}

const level = ref<LevelId>('easy');
const theme = ref<ThemeId>('manor');
const solved = ref<string[]>([]);
const puzzle = ref<Puzzle | null>(null);
const game = ref<Omit<Saved, 'level' | 'theme'> | null>(null);
const selected = ref(0);
const crossMode = ref(false);
const message = ref('');
const wrong = ref<number[]>([]);
const making = ref(false);

const today = () => new Date().toLocaleDateString('en-CA');

const victim = computed(() => (puzzle.value ? puzzle.value.n - 1 : 0));

function save() {
    if (!puzzle.value || !game.value) return;
    localStorage.setItem(
        SAVE_KEY,
        JSON.stringify({
            level: puzzle.value.level,
            theme: puzzle.value.theme,
            ...game.value,
        }),
    );
}

const caseKey = (n: number) => `${theme.value}:${level.value}:${n}`;

/** The first case in this setting and size that hasn't been closed yet. */
function nextOpen(): number {
    let n = 1;
    while (solved.value.includes(caseKey(n))) n++;
    return n;
}

async function open(number: number | null, saved?: Saved) {
    making.value = true;
    message.value = '';
    wrong.value = [];
    if (saved) {
        level.value = saved.level;
        theme.value = saved.theme;
    }
    const daily = saved ? saved.daily : number === null ? today() : null;
    await nextTick();
    // Let "Opening the file…" paint before the generator runs.
    await new Promise((resolve) => setTimeout(resolve, 30));
    const p = generate(
        level.value,
        caseSeed(theme.value, level.value, daily ?? number!),
        theme.value,
    );
    puzzle.value = p;
    game.value = saved ?? {
        number: daily ? null : number,
        daily,
        at: p.people.map(() => null),
        crossed: [],
        seconds: 0,
        helped: false,
        done: false,
    };
    selected.value = 0;
    crossMode.value = false;
    making.value = false;
    save();
}

async function mayLeave(): Promise<boolean> {
    const g = game.value;
    if (!g || g.done || g.at.every((c) => c === null)) return true;
    return confirm('Leave this case? Your progress on it will be lost.');
}

async function choose(event: Event, what: 'theme' | 'level') {
    const select = event.target as HTMLSelectElement;
    const before = what === 'theme' ? theme.value : level.value;
    if (!(await mayLeave())) {
        select.value = before;
        return;
    }
    if (what === 'theme') theme.value = select.value as ThemeId;
    else level.value = select.value as LevelId;
    await open(nextOpen());
}

async function go(number: number | null) {
    if (await mayLeave()) await open(number);
}

/** The case everyone shares today: its setting and size are fixed, whatever is picked above. */
async function goToday() {
    if (!(await mayLeave())) return;
    theme.value = dailyTheme(today());
    level.value = DAILY_CASE;
    await open(null);
}

function occupant(cell: number): number {
    return game.value?.at.indexOf(cell) ?? -1;
}

const solid = (cell: number) => {
    const o = puzzle.value?.objects[cell];
    return !!o && OBJECTS[o].solid;
};

/** Squares in a row or column that somebody already holds. */
const taken = computed(() => {
    const p = puzzle.value;
    const g = game.value;
    if (!p || !g) return new Set<number>();
    const placed = g.at.filter((c): c is number => c !== null);
    return new Set(
        [...p.room.keys()].filter((cell) =>
            placed.some(
                (c) =>
                    c !== cell &&
                    (Math.floor(c / p.n) === Math.floor(cell / p.n) ||
                        c % p.n === cell % p.n),
            ),
        ),
    );
});

let pressTimer: number | undefined;
let longPressed = false;

function cross(cell: number) {
    const g = game.value;
    if (!g || g.done || solid(cell) || occupant(cell) >= 0) return;
    g.crossed = g.crossed.includes(cell)
        ? g.crossed.filter((c) => c !== cell)
        : [...g.crossed, cell];
    save();
}

function press(cell: number, event: PointerEvent) {
    longPressed = false;
    if (event.pointerType === 'mouse') return;
    pressTimer = window.setTimeout(() => {
        longPressed = true;
        cross(cell);
        navigator.vibrate?.(20);
    }, 450);
}

const release = () => window.clearTimeout(pressTimer);

function tap(cell: number) {
    if (longPressed) {
        longPressed = false;
        return;
    }
    const p = puzzle.value;
    const g = game.value;
    if (!p || !g || g.done || solid(cell)) return;
    message.value = '';
    wrong.value = [];
    const here = occupant(cell);
    if (crossMode.value) {
        cross(cell);
    } else if (here >= 0) {
        g.at[here] = null;
        selected.value = here;
    } else {
        g.at[selected.value] = cell;
        g.crossed = g.crossed.filter((c) => c !== cell);
        const next = g.at.indexOf(null);
        if (next >= 0) selected.value = next;
        else finish();
    }
    save();
}

async function finish() {
    const p = puzzle.value!;
    const g = game.value!;
    if (g.at.some((c, i) => c !== p.solution[i])) {
        message.value =
            "Something doesn't add up. Check the statements again, or press Check.";
        return;
    }
    g.done = true;
    message.value = `Case closed! ${p.people[p.culprit]}, the ${p.jobs[p.culprit].toLowerCase()}, did it.`;
    if (g.number !== null && !solved.value.includes(caseKey(g.number))) {
        solved.value.push(caseKey(g.number));
        localStorage.setItem(SOLVED_KEY, JSON.stringify(solved.value));
    }
    confetti();
    save();
    if (g.daily && p.level === DAILY_CASE && p.theme === dailyTheme(g.daily)) {
        recordDaily('caper', g.daily, Math.max(1, g.seconds), g.helped);
    }
    if (!g.helped) {
        const note = scoreNote(
            await postScore('caper', p.level, Math.max(1, g.seconds)),
        );
        if (note) message.value += ` ${note}`;
    }
}

function check() {
    const p = puzzle.value;
    const g = game.value;
    if (!p || !g) return;
    g.helped = true;
    wrong.value = g.at.flatMap((c, i) =>
        c !== null && c !== p.solution[i] ? [c] : [],
    );
    message.value = wrong.value.length
        ? `${wrong.value.length} in the wrong square (outlined in red).`
        : 'Everyone placed so far is right.';
    save();
}

function hint() {
    const p = puzzle.value;
    const g = game.value;
    if (!p || !g || g.done) return;
    g.helped = true;
    const bad = g.at.findIndex((c, i) => c !== null && c !== p.solution[i]);
    if (bad >= 0) {
        wrong.value = [g.at[bad]!];
        message.value = `${p.people[bad]} can't be there. Tap them to lift them off.`;
        save();
        return;
    }
    const fixed: Record<number, number> = {};
    g.at.forEach((c, i) => {
        if (c !== null) fixed[i] = c;
    });
    const domains = solve(p, fixed);
    let who = domains.findIndex((d, i) => g.at[i] === null && d.length === 1);
    const forced = who >= 0;
    if (!forced) who = g.at.indexOf(null);
    if (who < 0) return;
    const cell = p.solution[who];
    selected.value = who;
    const spot = `row ${Math.floor(cell / p.n) + 1}, column ${(cell % p.n) + 1}`;
    message.value = forced
        ? `Only one square is left for ${p.people[who]}: ${spot}.`
        : `Try ${p.people[who]} in ${spot}.`;
    save();
}

const clueState = (who: number, i: number) => {
    const p = puzzle.value!;
    const at = game.value!.at;
    const clue = p.clues[who][i];
    const needed =
        clue.kind === 'alone'
            ? at
            : 'other' in clue
              ? [at[who], at[clue.other]]
              : [at[who]];
    if (needed.some((c) => c === null)) return 'open';
    return holds(p, who, clue, at as number[]) ? 'met' : 'broken';
};

const sameRoomAs = (a: number, b: number) =>
    puzzle.value!.room[a] === puzzle.value!.room[b];

const outdoors = (cell: number) =>
    themeById(puzzle.value!.theme).feature.place === 'area' &&
    puzzle.value!.feature[cell];

function borders(cell: number) {
    const p = puzzle.value!;
    const r = Math.floor(cell / p.n);
    const c = cell % p.n;
    const hue = (themeById(p.theme).hue + p.room[cell] * 47) % 360;
    const side = (edge: boolean, other: number) =>
        edge || !sameRoomAs(cell, other) ? '3px' : '0.5px';
    return {
        borderTopWidth: side(r === 0, cell - p.n),
        borderBottomWidth: side(r === p.n - 1, cell + p.n),
        borderLeftWidth: side(c === 0, cell - 1),
        borderRightWidth: side(c === p.n - 1, cell + 1),
        ...(outdoors(cell)
            ? OUTDOOR[p.theme === 'lodge' ? 'snow' : 'deck']
            : {
                  backgroundColor: `hsl(${hue} 55% 50% / 0.2)`,
                  backgroundImage: FLOORS[p.room[cell] % FLOORS.length],
              }),
    };
}

/** One name tag per room, on its longest run of squares. */
const labels = computed(() => {
    const p = puzzle.value;
    if (!p) return new Map<number, { name: string; span: number }>();
    const out = new Map<number, { name: string; span: number }>();
    p.roomNames.forEach((name, id) => {
        let best = { cell: -1, span: 0 };
        for (let cell = 0; cell < p.n * p.n; cell++) {
            let span = 0;
            while ((cell % p.n) + span < p.n && p.room[cell + span] === id) {
                span++;
            }
            if (span > best.span) best = { cell, span };
        }
        out.set(best.cell, { name, span: best.span });
    });
    return out;
});

function windowSides(cell: number) {
    const p = puzzle.value!;
    if (!p.windows[cell]) return [];
    const r = Math.floor(cell / p.n);
    const c = cell % p.n;
    // One pane per window square, on its first outside wall.
    if (r === 0) return ['inset-x-1 top-0 h-1'];
    if (r === p.n - 1) return ['inset-x-1 bottom-0 h-1'];
    if (c === 0) return ['inset-y-1 left-0 w-1'];
    return ['inset-y-1 right-0 w-1'];
}

function describe(cell: number) {
    const p = puzzle.value!;
    const who = occupant(cell);
    const object = p.objects[cell];
    return [
        `Row ${Math.floor(cell / p.n) + 1}, column ${(cell % p.n) + 1}`,
        p.roomNames[p.room[cell]],
        object ? themeById(p.theme).objects[object] : null,
        p.windows[cell] ? themeById(p.theme).window : null,
        p.feature[cell] ? themeById(p.theme).feature.label : null,
        who >= 0 ? p.people[who] : null,
        game.value?.crossed.includes(cell) ? 'crossed out' : null,
    ]
        .filter(Boolean)
        .join(', ');
}

const clock = computed(() => {
    const s = game.value?.seconds ?? 0;
    return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
});

const colour = (who: number) =>
    puzzle.value && who === puzzle.value.n - 1
        ? '#3f3f46'
        : COLOURS[who % COLOURS.length];

const printPage = () => window.print();

let timer: number | undefined;
onMounted(() => {
    timer = window.setInterval(() => {
        const g = game.value;
        if (g && !g.done && !making.value && !document.hidden) {
            g.seconds++;
            save();
        }
    }, 1000);
    let saved: Saved | null = null;
    try {
        saved = JSON.parse(localStorage.getItem(SAVE_KEY) ?? 'null');
    } catch {
        saved = null;
    }
    try {
        solved.value = JSON.parse(localStorage.getItem(SOLVED_KEY) ?? '[]');
    } catch {
        solved.value = [];
    }
    const onToday =
        saved?.daily === today() &&
        saved.level === DAILY_CASE &&
        saved.theme === dailyTheme(today());
    if (saved?.theme && (!openedForToday() || onToday)) {
        open(saved.number, saved);
    } else if (openedForToday()) {
        // Put the case in progress on screen first, so leaving it is asked about.
        if (saved?.theme) open(saved.number, saved).then(goToday);
        else goToday();
    } else open(nextOpen());
});
onBeforeUnmount(() => {
    window.clearInterval(timer);
    release();
});
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Cold case" />
        <PageShell section="games" width="lg">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">Cold case</h1>
                <p class="text-sm text-muted-foreground">
                    {{ themeById(theme).intro }} Put everyone where they were,
                    one per row and one per column. The killer is the only
                    person in the room with the victim.
                </p>
            </div>

            <div class="grid grid-cols-2 gap-2 print:hidden">
                <label class="text-sm font-medium">
                    Setting
                    <select
                        class="mt-1 h-10 w-full rounded-md border bg-background px-2"
                        :value="theme"
                        :disabled="making"
                        @change="choose($event, 'theme')"
                    >
                        <option v-for="t in THEMES" :key="t.id" :value="t.id">
                            {{ t.label }}
                        </option>
                    </select>
                </label>
                <label class="text-sm font-medium">
                    Difficulty
                    <select
                        class="mt-1 h-10 w-full rounded-md border bg-background px-2"
                        :value="level"
                        :disabled="making"
                        @change="choose($event, 'level')"
                    >
                        <option v-for="l in LEVELS" :key="l.id" :value="l.id">
                            {{ l.label }} · {{ l.blurb }}
                        </option>
                    </select>
                </label>
            </div>
            <div class="flex items-center gap-1 print:hidden">
                <Button
                    variant="outline"
                    size="icon"
                    class="size-10"
                    aria-label="Previous case"
                    :disabled="making || !game?.number || game.number <= 1"
                    @click="go(game!.number! - 1)"
                >
                    <ChevronLeft class="size-4" />
                </Button>
                <span class="min-w-20 text-center text-sm font-semibold">
                    {{ game?.daily ? 'Daily' : `Case ${game?.number ?? 1}` }}
                    <span
                        v-if="
                            game?.number &&
                            solved.includes(caseKey(game.number))
                        "
                        class="block text-xs text-success"
                        >solved</span
                    >
                </span>
                <Button
                    variant="outline"
                    size="icon"
                    class="size-10"
                    aria-label="Next case"
                    :disabled="making"
                    @click="go(game?.number ? game.number + 1 : nextOpen())"
                >
                    <ChevronRight class="size-4" />
                </Button>
                <Button
                    variant="outline"
                    class="h-10"
                    :disabled="making"
                    @click="goToday"
                    >Today's</Button
                >
                <span
                    class="ml-auto text-sm text-muted-foreground tabular-nums"
                >
                    {{ clock }}
                </span>
                <Button
                    variant="ghost"
                    size="icon"
                    class="hidden size-10 sm:inline-flex"
                    aria-label="Print this case"
                    @click="printPage"
                >
                    <Printer class="size-4" />
                </Button>
            </div>

            <p v-if="making" role="status">Opening the file…</p>

            <div
                v-else-if="puzzle && game"
                class="grid gap-4 lg:grid-cols-2 lg:items-start"
            >
                <div class="min-w-0 space-y-3">
                    <div
                        class="mx-auto grid w-full max-w-md touch-manipulation select-none"
                        :style="{
                            gridTemplateColumns: `repeat(${puzzle.n}, minmax(0, 1fr))`,
                        }"
                    >
                        <button
                            v-for="(_, cell) in puzzle.room"
                            :key="cell"
                            type="button"
                            class="relative flex aspect-square items-center justify-center border-solid border-foreground/60 [-webkit-touch-callout:none]"
                            :class="{
                                'outline-3 -outline-offset-4 outline-destructive':
                                    wrong.includes(cell),
                            }"
                            :style="borders(cell)"
                            :aria-label="describe(cell)"
                            :aria-disabled="solid(cell)"
                            @click="tap(cell)"
                            @pointerdown="press(cell, $event)"
                            @pointerup="release"
                            @pointercancel="release"
                            @pointerleave="release"
                            @contextmenu.prevent="
                                ($event as PointerEvent).pointerType ===
                                    'mouse' && cross(cell)
                            "
                        >
                            <CaperArt
                                v-if="puzzle.feature[cell] && !outdoors(cell)"
                                class="absolute"
                                :class="
                                    puzzle.objects[cell]
                                        ? 'top-0 right-0 size-2/5'
                                        : 'size-3/5 opacity-70'
                                "
                                :shapes="ART[puzzle.theme].feature"
                            />
                            <CaperArt
                                v-if="puzzle.objects[cell]"
                                class="size-4/5"
                                :shapes="
                                    ART[puzzle.theme][puzzle.objects[cell]!]
                                "
                            />
                            <span
                                v-for="pane in windowSides(cell)"
                                :key="pane"
                                class="absolute rounded bg-sky-500"
                                :class="pane"
                            />
                            <span
                                v-if="labels.get(cell)"
                                class="pointer-events-none absolute top-0 left-0.5 z-10 truncate text-[10px] leading-tight font-semibold"
                                :style="{
                                    maxWidth: `${labels.get(cell)!.span * 100}%`,
                                }"
                                aria-hidden="true"
                                >{{ labels.get(cell)!.name }}</span
                            >
                            <template v-if="occupant(cell) >= 0">
                                <CaperPortrait
                                    class="absolute inset-[8%] size-[84%]"
                                    :name="puzzle.people[occupant(cell)]"
                                    :colour="colour(occupant(cell))"
                                    :victim="occupant(cell) === victim"
                                />
                                <span
                                    class="absolute right-0 bottom-0 rounded bg-foreground px-1 text-[10px] leading-tight font-bold text-background"
                                    aria-hidden="true"
                                    >{{
                                        puzzle.people[occupant(cell)][0]
                                    }}</span
                                >
                            </template>
                            <X
                                v-else-if="game.crossed.includes(cell)"
                                class="absolute size-4/5 text-destructive"
                                aria-hidden="true"
                            />
                            <span
                                v-else-if="taken.has(cell) && !solid(cell)"
                                class="absolute size-1.5 rounded-full bg-foreground/30"
                                aria-hidden="true"
                            />
                        </button>
                    </div>

                    <!-- Choose who to place without scrolling away from the floor plan. -->
                    <div
                        class="flex flex-wrap justify-center gap-1 print:hidden"
                        role="group"
                        aria-label="Who to place"
                    >
                        <button
                            v-for="(name, who) in puzzle.people"
                            :key="who"
                            type="button"
                            class="relative size-11 rounded-full p-0.5"
                            :class="{
                                'ring-3 ring-primary':
                                    selected === who && !game.done,
                                'opacity-45': game.at[who] !== null,
                            }"
                            :aria-pressed="selected === who"
                            :aria-label="`${name}${game.at[who] !== null ? ', placed' : ''}`"
                            @click="
                                selected = who;
                                crossMode = false;
                            "
                        >
                            <CaperPortrait
                                class="size-full"
                                :name="name"
                                :colour="colour(who)"
                                :victim="who === victim"
                            />
                        </button>
                    </div>
                    <div
                        v-if="!game.done"
                        class="min-h-20 rounded-lg border bg-card p-3 text-sm lg:hidden print:hidden"
                        aria-live="polite"
                    >
                        <p class="font-semibold">
                            {{ puzzle.people[selected] }}
                            <span class="font-normal text-muted-foreground"
                                >· {{ puzzle.jobs[selected] }}</span
                            >
                        </p>
                        <p v-if="selected === victim">
                            No statement. Shared a room with exactly one person.
                        </p>
                        <p
                            v-for="(clue, i) in puzzle.clues[selected]"
                            :key="i"
                            :class="{
                                'text-destructive':
                                    clueState(selected, i) === 'broken',
                            }"
                        >
                            “{{ clueText(puzzle, clue) }}”
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2 print:hidden">
                        <Button
                            variant="outline"
                            class="h-10 flex-1"
                            :aria-pressed="crossMode"
                            :class="{ 'bg-primary/10': crossMode }"
                            @click="crossMode = !crossMode"
                            ><X class="size-4" /> Cross out</Button
                        >
                        <Button
                            variant="outline"
                            class="h-10 flex-1"
                            @click="check"
                            >Check</Button
                        >
                        <Button
                            variant="outline"
                            class="h-10 flex-1"
                            @click="hint"
                            >Hint</Button
                        >
                    </div>
                    <p
                        role="status"
                        class="font-medium"
                        :class="{ 'text-success': game.done }"
                    >
                        {{ message }}
                    </p>

                    <ul class="flex flex-wrap gap-x-3 gap-y-1 text-xs">
                        <li
                            v-for="(label, id) in themeById(puzzle.theme)
                                .objects"
                            :key="id"
                            class="flex items-center gap-1"
                        >
                            <CaperArt
                                class="size-5"
                                :shapes="ART[puzzle.theme][id]"
                            />
                            {{ label }}{{ OBJECTS[id].solid ? ' (solid)' : '' }}
                        </li>
                        <li class="flex items-center gap-1">
                            <CaperArt
                                class="size-5"
                                :shapes="ART[puzzle.theme].feature"
                            />
                            {{ themeById(puzzle.theme).feature.label }}
                        </li>
                    </ul>
                    <p class="text-xs text-muted-foreground">
                        Blue bars are {{ themeById(puzzle.theme).window }}s.
                        Nobody can stand on a solid thing. "Beside" means next
                        door in the same room. Hold a square to cross it out.
                    </p>
                </div>

                <section class="min-w-0">
                    <h2 class="mb-2 font-display text-lg font-semibold">
                        Statements
                    </h2>
                    <ul class="space-y-2">
                        <li v-for="(name, who) in puzzle.people" :key="who">
                            <button
                                type="button"
                                class="flex w-full items-start gap-3 rounded-lg border bg-card p-3 text-left"
                                :class="{
                                    'border-primary ring-1 ring-primary':
                                        selected === who && !game.done,
                                }"
                                @click="
                                    selected = who;
                                    crossMode = false;
                                "
                            >
                                <CaperPortrait
                                    class="size-10 shrink-0"
                                    :name="name"
                                    :colour="colour(who)"
                                    :victim="who === victim"
                                />
                                <span class="min-w-0 text-sm">
                                    <span class="block font-semibold"
                                        >{{ name }}
                                        <span
                                            class="font-normal text-muted-foreground"
                                            >· {{ puzzle.jobs[who]
                                            }}{{
                                                game.at[who] !== null
                                                    ? ' · placed'
                                                    : ''
                                            }}</span
                                        ></span
                                    >
                                    <span v-if="who === victim" class="block">
                                        No statement. Shared a room with exactly
                                        one person.
                                    </span>
                                    <span
                                        v-for="(clue, i) in puzzle.clues[who]"
                                        :key="i"
                                        class="block"
                                        :class="{
                                            'text-destructive':
                                                clueState(who, i) === 'broken',
                                        }"
                                    >
                                        {{ clueText(puzzle, clue) }}
                                        <span
                                            v-if="
                                                clueState(who, i) === 'broken'
                                            "
                                            class="font-semibold"
                                            >(not true yet)</span
                                        >
                                    </span>
                                </span>
                            </button>
                        </li>
                    </ul>
                </section>
            </div>
        </PageShell>
    </AppLayout>
</template>
