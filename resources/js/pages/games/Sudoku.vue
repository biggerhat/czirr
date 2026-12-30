<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    CalendarDays,
    Eraser,
    Lightbulb,
    Pencil,
    RotateCcw,
    Trophy,
    Undo2,
} from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import { confetti } from '@/lib/celebrate';
import { DAILY_SUDOKU, openedForToday, recordDaily } from '@/lib/dailyPuzzles';
import { postScore, scoreNote } from '@/lib/gameScores';
import {
    LEVELS,
    applyStep,
    generate,
    geometry,
    hashSeed,
    levelById,
    nextStep,
    rng,
    stateFrom,
} from '@/lib/sudoku';
import type { LevelId, Puzzle } from '@/lib/sudoku';
import {
    clockText,
    dailyStreak,
    loadStats,
    recordSolve,
    recordStart,
    resetStats,
} from '@/lib/sudokuStats';
import type { Stats } from '@/lib/sudokuStats';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Game night', href: '/games' },
    { title: 'Sudoku' },
];

const { confirm } = useConfirm();

interface Saved {
    puzzle: Puzzle;
    values: number[];
    notes: number[];
    seconds: number;
    mistakes: number;
    hints: number;
    daily: string | null;
    done: boolean;
}
interface Hint {
    text: string;
    cells: number[];
    place?: { cell: number; digit: number };
}

const SAVE_KEY = 'sudoku-game-v1';
const SETTINGS_KEY = 'sudoku-settings-v1';

const levelId = ref<LevelId>('easy');
const puzzle = ref<Puzzle | null>(null);
const values = ref<number[]>([]);
const notes = ref<number[]>([]);
const selected = ref<number | null>(null);
const noteMode = ref(false);
const history = ref<{ values: number[]; notes: number[] }[]>([]);
const seconds = ref(0);
const mistakes = ref(0);
const hints = ref(0);
const hint = ref<Hint | null>(null);
const daily = ref<string | null>(null);
const done = ref(false);
const loading = ref(false);
const showMistakes = ref(true);
const best = ref<number | null>(null);
const statsOpen = ref(false);
const boardNote = ref('');
const stats = ref<Stats | null>(null);
const streak = ref({ current: 0, today: false });
const levelIds = LEVELS.map((l) => l.id);
let ticker: ReturnType<typeof setInterval> | null = null;

const level = computed(() => levelById(levelId.value));
const g = computed(() =>
    puzzle.value
        ? geometry(puzzle.value.n, puzzle.value.br, puzzle.value.bc)
        : null,
);
const n = computed(() => puzzle.value?.n ?? 9);

const today = () => new Date().toLocaleDateString('en-CA');
const dailyDone = computed(() => {
    try {
        return (
            localStorage.getItem(`sudoku-daily-${today()}-${levelId.value}`) !==
            null
        );
    } catch {
        return false;
    }
});

function isGiven(i: number) {
    return !!puzzle.value && puzzle.value.puzzle[i] !== 0;
}
function isWrong(i: number) {
    return (
        !!puzzle.value &&
        values.value[i] !== 0 &&
        values.value[i] !== puzzle.value.solution[i]
    );
}

const remaining = computed(() => {
    const out: number[] = [];
    for (let d = 1; d <= n.value; d++) {
        out[d] = n.value - values.value.filter((v) => v === d).length;
    }
    return out;
});

const selectedDigit = computed(() =>
    selected.value !== null ? values.value[selected.value] : 0,
);

function relation(i: number): 'selected' | 'same' | 'peer' | null {
    if (selected.value === null || !g.value) return null;
    if (i === selected.value) return 'selected';
    if (selectedDigit.value && values.value[i] === selectedDigit.value)
        return 'same';
    if (g.value.peers[selected.value].includes(i)) return 'peer';
    return null;
}

function cellClasses(i: number) {
    const gg = g.value;
    if (!gg) return '';
    const r = Math.floor(i / gg.n);
    const c = i % gg.n;
    const rel = relation(i);
    const wrong = showMistakes.value && isWrong(i);
    return [
        'relative flex aspect-square items-center justify-center border-b border-r text-[1.35rem] leading-none outline-none transition-colors focus-visible:z-10 focus-visible:ring-2 focus-visible:ring-ring',
        (c + 1) % gg.bc === 0 && c < gg.n - 1
            ? 'border-r-2 border-r-foreground/60'
            : 'border-r-border',
        (r + 1) % gg.br === 0 && r < gg.n - 1
            ? 'border-b-2 border-b-foreground/60'
            : 'border-b-border',
        hint.value?.cells.includes(i) ? 'bg-warning/25' : '',
        !hint.value?.cells.includes(i) && rel === 'selected'
            ? 'bg-primary/15'
            : '',
        !hint.value?.cells.includes(i) && rel === 'same' ? 'bg-primary/10' : '',
        !hint.value?.cells.includes(i) && rel === 'peer' ? 'bg-muted' : '',
        isGiven(i)
            ? 'font-semibold text-foreground'
            : wrong
              ? 'bg-destructive/10 font-medium text-destructive'
              : 'font-medium text-primary',
    ];
}

function cellLabel(i: number) {
    const gg = g.value;
    if (!gg) return '';
    const where = `Row ${Math.floor(i / gg.n) + 1}, column ${(i % gg.n) + 1}`;
    if (isGiven(i)) return `${where}: ${values.value[i]}, given`;
    if (values.value[i]) {
        return `${where}: ${values.value[i]}${showMistakes.value && isWrong(i) ? ', wrong' : ''}`;
    }
    const pencilled = digitsIn(notes.value[i]);
    return pencilled.length
        ? `${where}: empty, notes ${pencilled.join(' ')}`
        : `${where}: empty`;
}

function digitsIn(mask: number) {
    const out: number[] = [];
    for (let d = 1; mask; d++, mask >>= 1) if (mask & 1) out.push(d);
    return out;
}

/* ------------------------------ saving & timer ------------------------------ */

function save() {
    if (!puzzle.value) return;
    const data: Saved = {
        puzzle: puzzle.value,
        values: values.value,
        notes: notes.value,
        seconds: seconds.value,
        mistakes: mistakes.value,
        hints: hints.value,
        daily: daily.value,
        done: done.value,
    };
    try {
        localStorage.setItem(SAVE_KEY, JSON.stringify(data));
    } catch {
        /* storage unavailable */
    }
}

function saveSettings() {
    try {
        localStorage.setItem(
            SETTINGS_KEY,
            JSON.stringify({
                showMistakes: showMistakes.value,
                level: levelId.value,
            }),
        );
    } catch {
        /* storage unavailable */
    }
}

function readBest() {
    best.value = loadStats(levelIds).levels[levelId.value].best;
}

function tick() {
    if (done.value || loading.value || document.hidden || !puzzle.value) return;
    seconds.value++;
    if (seconds.value % 5 === 0) save();
}

const clock = computed(() => clockText(seconds.value));

/* --------------------------------- a new game -------------------------------- */

async function start(id: LevelId, dailyDate: string | null = null) {
    levelId.value = id;
    loading.value = true;
    hint.value = null;
    selected.value = null;
    await nextTick();
    // let the "making a puzzle" message paint before the (sometimes half-second) generator runs
    await new Promise((resolve) => setTimeout(resolve, 30));
    const random = dailyDate
        ? rng(hashSeed(`${dailyDate}:${id}`))
        : Math.random;
    const p = generate(levelById(id), random);
    puzzle.value = p;
    values.value = p.puzzle.slice();
    notes.value = new Array(p.puzzle.length).fill(0);
    history.value = [];
    seconds.value = 0;
    mistakes.value = 0;
    hints.value = 0;
    boardNote.value = '';
    daily.value = dailyDate;
    done.value = false;
    noteMode.value = false;
    loading.value = false;
    recordStart(id, levelIds);
    readBest();
    saveSettings();
    save();
}

async function startFresh(id: LevelId, dailyDate: string | null = null) {
    if (
        puzzle.value &&
        !done.value &&
        values.value.some((v, i) => v !== puzzle.value!.puzzle[i])
    ) {
        if (!(await confirm('Start a new puzzle and leave this one?'))) return;
    }
    await start(id, dailyDate);
}

function restart() {
    if (!puzzle.value) return;
    values.value = puzzle.value.puzzle.slice();
    notes.value = new Array(puzzle.value.puzzle.length).fill(0);
    history.value = [];
    seconds.value = 0;
    mistakes.value = 0;
    hints.value = 0;
    hint.value = null;
    done.value = false;
    save();
}

/* ---------------------------------- playing --------------------------------- */

function snapshot() {
    history.value.push({
        values: values.value.slice(),
        notes: notes.value.slice(),
    });
    if (history.value.length > 300) history.value.shift();
}

function undo() {
    const last = history.value.pop();
    if (!last || done.value) return;
    values.value = last.values;
    notes.value = last.notes;
    hint.value = null;
    save();
}

function enter(d: number) {
    const i = selected.value;
    if (i === null || !puzzle.value || done.value || isGiven(i)) return;
    hint.value = null;
    snapshot();
    if (noteMode.value) {
        if (values.value[i]) return void history.value.pop();
        notes.value[i] ^= 1 << (d - 1);
        save();
        return;
    }
    if (values.value[i] === d) {
        values.value[i] = 0;
        save();
        return;
    }
    values.value[i] = d;
    notes.value[i] = 0;
    for (const p of g.value!.peers[i]) notes.value[p] &= ~(1 << (d - 1));
    if (isWrong(i)) mistakes.value++;
    checkWin();
    save();
}

function erase() {
    const i = selected.value;
    if (i === null || done.value || isGiven(i)) return;
    if (!values.value[i] && !notes.value[i]) return;
    snapshot();
    values.value[i] = 0;
    notes.value[i] = 0;
    hint.value = null;
    save();
}

function checkWin() {
    const p = puzzle.value!;
    if (!values.value.every((v, i) => v === p.solution[i])) return;
    done.value = true;
    selected.value = null;
    hint.value = null;
    confetti();
    stats.value = recordSolve(levelId.value, levelIds, {
        seconds: seconds.value,
        mistakes: mistakes.value,
        hints: hints.value,
    });
    best.value = stats.value.levels[levelId.value].best;
    boardNote.value = '';
    // only a clean, hint-free solve counts on the family board
    if (hints.value === 0 && seconds.value >= 5) {
        void postScore('sudoku', levelId.value, seconds.value).then((r) => {
            boardNote.value = scoreNote(r);
        });
    }
    if (daily.value) {
        if (levelId.value === DAILY_SUDOKU) {
            recordDaily('sudoku', daily.value, seconds.value, hints.value > 0);
        }
        try {
            localStorage.setItem(
                `sudoku-daily-${daily.value}-${levelId.value}`,
                String(seconds.value),
            );
        } catch {
            /* storage unavailable */
        }
    }
}

function giveHint() {
    const p = puzzle.value;
    if (!p || !g.value || done.value) return;
    const bad = values.value.findIndex((v, i) => v && v !== p.solution[i]);
    if (bad >= 0) {
        hint.value = {
            text: "One of the numbers you've entered doesn't belong. Check the highlighted cell.",
            cells: [bad],
        };
        return;
    }
    const s = stateFrom(g.value, values.value);
    let lead = '';
    for (let guard = 0; guard < 500; guard++) {
        const step = nextStep(s);
        if (!step) break;
        if (step.place) {
            hint.value = {
                text: `${lead}${step.text}`,
                cells: step.cells,
                place: step.place,
            };
            hints.value++;
            return;
        }
        lead = `${step.text} `;
        applyStep(s, step);
    }
    // the solver's tricks ran out: be honest, and offer one cell from the real answer
    const empty = values.value.findIndex((v) => v === 0);
    if (empty < 0) return;
    hint.value = {
        text: 'This one needs some advanced logic, so here is a cell to fill in.',
        cells: [empty],
        place: { cell: empty, digit: p.solution[empty] },
    };
    hints.value++;
}

function applyHint() {
    const h = hint.value;
    if (!h?.place || done.value) return;
    snapshot();
    values.value[h.place.cell] = h.place.digit;
    notes.value[h.place.cell] = 0;
    for (const pr of g.value!.peers[h.place.cell]) {
        notes.value[pr] &= ~(1 << (h.place.digit - 1));
    }
    selected.value = h.place.cell;
    hint.value = null;
    checkWin();
    save();
}

function onKey(e: KeyboardEvent) {
    if (e.metaKey || e.altKey) return;
    const gg = g.value;
    if (!gg) return;
    const k = e.key;
    if ((e.ctrlKey || e.metaKey) && k.toLowerCase() === 'z') {
        e.preventDefault();
        undo();
        return;
    }
    if (e.ctrlKey) return;
    if (/^[1-9]$/.test(k) && Number(k) <= gg.n) {
        e.preventDefault();
        enter(Number(k));
    } else if (k === 'Backspace' || k === 'Delete' || k === '0') {
        e.preventDefault();
        erase();
    } else if (k === 'n' || k === 'N') {
        noteMode.value = !noteMode.value;
    } else if (k.startsWith('Arrow')) {
        e.preventDefault();
        const cur = selected.value ?? 0;
        const r = Math.floor(cur / gg.n);
        const c = cur % gg.n;
        const nr = Math.min(
            gg.n - 1,
            Math.max(0, r + (k === 'ArrowDown' ? 1 : k === 'ArrowUp' ? -1 : 0)),
        );
        const nc = Math.min(
            gg.n - 1,
            Math.max(
                0,
                c + (k === 'ArrowRight' ? 1 : k === 'ArrowLeft' ? -1 : 0),
            ),
        );
        selected.value = nr * gg.n + nc;
        hint.value = null;
    }
}

function select(i: number) {
    selected.value = i;
    hint.value = null;
}

function setShowMistakes(e: Event) {
    showMistakes.value = (e.target as HTMLInputElement).checked;
    saveSettings();
}

const status = computed(() => {
    if (loading.value) return 'Making your puzzle…';
    if (done.value) {
        const extras = [
            mistakes.value
                ? `${mistakes.value} mistake${mistakes.value === 1 ? '' : 's'}`
                : 'no mistakes',
            hints.value
                ? `${hints.value} hint${hints.value === 1 ? '' : 's'}`
                : 'no hints',
        ];
        return `Solved in ${clock.value} with ${extras.join(' and ')}! 🎉 ${boardNote.value}`.trim();
    }
    return '';
});

function openStats() {
    stats.value = loadStats(levelIds);
    streak.value = dailyStreak(today(), levelIds);
    statsOpen.value = true;
}

async function clearStats() {
    if (
        !(await confirm(
            'Delete all your Sudoku records and stats on this device?',
            { destructive: true },
        ))
    ) {
        return;
    }
    resetStats(levelIds);
    stats.value = loadStats(levelIds);
    streak.value = dailyStreak(today(), levelIds);
    readBest();
}

const average = (l: { solved: number; seconds: number }) =>
    l.solved ? clockText(Math.round(l.seconds / l.solved)) : '–';

onMounted(() => {
    let startLevel: LevelId = 'easy';
    try {
        const s = JSON.parse(localStorage.getItem(SETTINGS_KEY) ?? 'null');
        if (s) {
            showMistakes.value = s.showMistakes !== false;
            if (s.level) startLevel = levelById(s.level).id;
        }
        const raw = localStorage.getItem(SAVE_KEY);
        const saved: Saved | null = raw ? JSON.parse(raw) : null;
        if (
            saved &&
            saved.puzzle?.puzzle?.length === (saved.puzzle.n ?? 0) ** 2 &&
            saved.values?.length === saved.puzzle.puzzle.length
        ) {
            puzzle.value = saved.puzzle;
            levelId.value = levelById(saved.puzzle.level).id;
            values.value = saved.values;
            notes.value = saved.notes;
            seconds.value = saved.seconds;
            mistakes.value = saved.mistakes;
            hints.value = saved.hints;
            daily.value = saved.daily;
            done.value = saved.done;
            readBest();
        }
    } catch {
        /* a damaged save just means a new puzzle */
    }
    // From Today's puzzles: open the shared one unless it is already on screen.
    if (
        openedForToday() &&
        !(daily.value === today() && levelId.value === DAILY_SUDOKU)
    ) {
        void startFresh(DAILY_SUDOKU, today());
    } else if (!puzzle.value) void start(startLevel);
    ticker = setInterval(tick, 1000);
});

onBeforeUnmount(() => {
    if (ticker) clearInterval(ticker);
    save();
});
</script>

<template>
    <Head title="Sudoku" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="sm" section="games">
            <h1 class="text-2xl font-semibold tracking-tight">Sudoku</h1>

            <div class="grid grid-cols-3 gap-2" role="group" aria-label="Level">
                <Button
                    v-for="l in LEVELS"
                    :key="l.id"
                    size="sm"
                    :variant="levelId === l.id ? 'default' : 'outline'"
                    :aria-pressed="levelId === l.id"
                    :disabled="loading"
                    @click="startFresh(l.id)"
                    >{{ l.label }}</Button
                >
            </div>
            <p class="text-sm text-muted-foreground">{{ level.blurb }}</p>

            <div class="grid grid-cols-2 gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="loading"
                    @click="startFresh(levelId, today())"
                    ><CalendarDays class="size-4" /> Today's puzzle<span
                        v-if="dailyDone"
                        class="sr-only"
                    >
                        (finished)</span
                    ><span v-if="dailyDone" aria-hidden="true">✓</span></Button
                >
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="loading"
                    @click="startFresh(levelId)"
                    ><RotateCcw class="size-4" /> New puzzle</Button
                >
            </div>

            <div
                class="flex items-center justify-between text-sm tabular-nums"
                aria-live="off"
            >
                <span class="font-medium"
                    >{{ clock
                    }}<span v-if="daily" class="text-muted-foreground">
                        · today's</span
                    ></span
                >
                <span class="text-muted-foreground">
                    <template v-if="showMistakes"
                        >Mistakes {{ mistakes }} ·
                    </template>
                    Hints {{ hints
                    }}<template v-if="best !== null">
                        · Best {{ clockText(best) }}</template
                    >
                </span>
            </div>

            <p
                v-if="status"
                class="text-center text-sm font-medium"
                role="status"
            >
                {{ status }}
            </p>

            <div
                v-if="puzzle && g"
                class="overflow-hidden rounded-lg border-2 border-foreground/60 bg-card select-none"
                :class="loading ? 'opacity-40' : ''"
                role="group"
                aria-label="Sudoku board"
                @keydown="onKey"
            >
                <div
                    class="grid"
                    :style="{ gridTemplateColumns: `repeat(${g.n}, 1fr)` }"
                >
                    <button
                        v-for="(_, i) in values"
                        :key="i"
                        type="button"
                        :class="cellClasses(i)"
                        :aria-label="cellLabel(i)"
                        :tabindex="
                            selected === i || (selected === null && i === 0)
                                ? 0
                                : -1
                        "
                        @click="select(i)"
                    >
                        <span v-if="values[i]">{{ values[i] }}</span>
                        <span
                            v-else-if="notes[i]"
                            class="grid h-full w-full p-px text-[10px] leading-none text-muted-foreground"
                            :style="{
                                gridTemplateColumns: `repeat(${puzzle.bc}, 1fr)`,
                            }"
                            aria-hidden="true"
                        >
                            <span
                                v-for="d in g.n"
                                :key="d"
                                class="flex items-center justify-center"
                                >{{ notes[i] & (1 << (d - 1)) ? d : '' }}</span
                            >
                        </span>
                    </button>
                </div>
            </div>
            <div
                v-else
                class="flex aspect-square items-center justify-center rounded-lg border text-sm text-muted-foreground"
            >
                Making your puzzle…
            </div>

            <div
                v-if="hint"
                class="rounded-lg border border-warning/40 bg-warning/10 p-3 text-sm"
                role="status"
            >
                {{ hint.text }}
                <Button
                    v-if="hint.place"
                    size="sm"
                    class="mt-2 w-full"
                    @click="applyHint"
                    >Fill it in</Button
                >
            </div>

            <div class="grid grid-cols-4 gap-2">
                <Button
                    variant="outline"
                    class="h-auto flex-col gap-1 py-2 text-xs"
                    :class="noteMode ? 'border-primary bg-primary/10' : ''"
                    :aria-pressed="noteMode"
                    :disabled="done"
                    @click="noteMode = !noteMode"
                    ><Pencil class="size-5" />Notes
                    {{ noteMode ? 'on' : 'off' }}
                </Button>
                <Button
                    variant="outline"
                    class="h-auto flex-col gap-1 py-2 text-xs"
                    :disabled="done || !history.length"
                    @click="undo"
                    ><Undo2 class="size-5" />Undo
                </Button>
                <Button
                    variant="outline"
                    class="h-auto flex-col gap-1 py-2 text-xs"
                    :disabled="done || loading"
                    @click="giveHint"
                    ><Lightbulb class="size-5" />Hint
                </Button>
                <Button
                    variant="outline"
                    class="h-auto flex-col gap-1 py-2 text-xs"
                    :disabled="done || selected === null"
                    @click="erase"
                    ><Eraser class="size-5" />Erase
                </Button>
            </div>

            <div
                class="grid gap-1.5"
                :style="{
                    gridTemplateColumns: `repeat(${n > 6 ? 5 : n}, 1fr)`,
                }"
                role="group"
                aria-label="Number pad"
            >
                <Button
                    v-for="d in n"
                    :key="d"
                    variant="secondary"
                    class="h-14 flex-col gap-0 px-0 text-xl font-semibold"
                    :disabled="done || selected === null || remaining[d] <= 0"
                    :aria-label="`Enter ${d}, ${Math.max(remaining[d], 0)} left`"
                    @click="enter(d)"
                >
                    {{ d }}
                    <span
                        class="text-xs font-normal text-muted-foreground"
                        aria-hidden="true"
                        >{{ Math.max(remaining[d], 0) }}</span
                    >
                </Button>
            </div>

            <div class="flex items-center justify-between gap-3">
                <label class="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        class="size-4 accent-primary"
                        :checked="showMistakes"
                        @change="setShowMistakes"
                    />
                    Show mistakes
                </label>
                <div class="flex gap-1">
                    <Button variant="ghost" size="sm" @click="openStats"
                        ><Trophy class="size-4" /> Stats</Button
                    >
                    <Button variant="ghost" size="sm" @click="restart"
                        >Start over</Button
                    >
                </div>
            </div>
            <p class="text-xs text-muted-foreground">
                Tap a square, then a number. Keyboard: arrows move, 1–9 enter, N
                toggles notes. Puzzles are made on your device and your progress
                is saved here.
            </p>

            <Dialog v-model:open="statsOpen">
                <DialogContent class="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Your Sudoku stats</DialogTitle>
                        <DialogDescription
                            >Kept on this device. A best time only counts when
                            you didn't use a hint; a perfect game has no
                            mistakes and no hints.</DialogDescription
                        >
                    </DialogHeader>
                    <div v-if="stats" class="space-y-4">
                        <div class="grid grid-cols-3 gap-2 text-center">
                            <div class="rounded-lg border p-2">
                                <p class="text-xl font-semibold tabular-nums">
                                    {{ streak.current }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    day streak, today's puzzle
                                </p>
                            </div>
                            <div class="rounded-lg border p-2">
                                <p class="text-xl font-semibold tabular-nums">
                                    {{ stats.perfectStreak }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    perfect games in a row
                                </p>
                            </div>
                            <div class="rounded-lg border p-2">
                                <p class="text-xl font-semibold tabular-nums">
                                    {{ stats.bestPerfectStreak }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    best perfect run
                                </p>
                            </div>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm tabular-nums">
                                <caption class="sr-only">
                                    Records by level
                                </caption>
                                <thead>
                                    <tr
                                        class="text-left text-xs text-muted-foreground"
                                    >
                                        <th
                                            scope="col"
                                            class="py-1 pr-2 font-medium"
                                        >
                                            Level
                                        </th>
                                        <th
                                            scope="col"
                                            class="px-1 font-medium"
                                        >
                                            Solved
                                        </th>
                                        <th
                                            scope="col"
                                            class="px-1 font-medium"
                                        >
                                            Best
                                        </th>
                                        <th
                                            scope="col"
                                            class="px-1 font-medium"
                                        >
                                            Average
                                        </th>
                                        <th
                                            scope="col"
                                            class="px-1 font-medium"
                                        >
                                            Perfect
                                        </th>
                                        <th
                                            scope="col"
                                            class="pl-1 font-medium"
                                        >
                                            Mistakes
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="l in LEVELS"
                                        :key="l.id"
                                        class="border-t"
                                    >
                                        <th
                                            scope="row"
                                            class="py-1.5 pr-2 text-left font-medium"
                                        >
                                            {{ l.label }}
                                        </th>
                                        <td class="px-1">
                                            {{ stats.levels[l.id].solved
                                            }}<span
                                                class="text-muted-foreground"
                                            >
                                                /
                                                {{
                                                    stats.levels[l.id].started
                                                }}</span
                                            >
                                        </td>
                                        <td class="px-1">
                                            {{
                                                stats.levels[l.id].best !== null
                                                    ? clockText(
                                                          stats.levels[l.id]
                                                              .best as number,
                                                      )
                                                    : '–'
                                            }}
                                        </td>
                                        <td class="px-1">
                                            {{ average(stats.levels[l.id]) }}
                                        </td>
                                        <td class="px-1">
                                            {{ stats.levels[l.id].perfect }}
                                        </td>
                                        <td class="pl-1">
                                            {{ stats.levels[l.id].mistakes }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p class="text-xs text-muted-foreground">
                            "Solved" shows puzzles finished out of puzzles
                            started, so a puzzle you left for a new one counts
                            as started only.
                        </p>
                        <Button variant="outline" size="sm" @click="clearStats"
                            >Reset my stats</Button
                        >
                    </div>
                </DialogContent>
            </Dialog>
        </PageShell>
    </AppLayout>
</template>
