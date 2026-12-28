<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Bomb, Flag, RotateCcw } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { confetti } from '@/lib/celebrate';
import { formatScore, postScore, scoreNote } from '@/lib/gameScores';
import {
    MS_LEVELS,
    chord,
    emptyBoard,
    layMines,
    reveal,
    won,
} from '@/lib/minesweeper';
import type { MsBoard } from '@/lib/minesweeper';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Game night', href: '/games' },
    { title: 'Minesweeper' },
];

const levelId = ref<'easy' | 'medium' | 'hard'>('easy');
const level = computed(() => MS_LEVELS.find((l) => l.id === levelId.value)!);
const board = ref<MsBoard>(emptyBoard(MS_LEVELS[0]));
const state = ref<'ready' | 'playing' | 'won' | 'lost'>('ready');
const flagMode = ref(false);
const seconds = ref(0);
const note = ref('');
let ticker: ReturnType<typeof setInterval> | null = null;
let pressTimer: ReturnType<typeof setTimeout> | null = null;
let longPressed = false;

const flags = computed(() => board.value.flagged.filter(Boolean).length);
const minesLeft = computed(() => level.value.mines - flags.value);
const clock = computed(() => formatScore('time', seconds.value));
const over = computed(() => state.value === 'won' || state.value === 'lost');

function newGame(id = levelId.value) {
    levelId.value = id;
    board.value = emptyBoard(level.value);
    state.value = 'ready';
    seconds.value = 0;
    note.value = '';
}

function toggleFlag(i: number) {
    const b = board.value;
    if (over.value || b.revealed[i]) return;
    b.flagged[i] = !b.flagged[i];
}

async function finish(result: 'won' | 'lost') {
    state.value = result;
    if (result === 'lost') {
        board.value.mines.forEach((m, i) => {
            if (m && !board.value.flagged[i]) board.value.revealed[i] = true;
        });
        return;
    }
    confetti();
    const r = await postScore(
        'minesweeper',
        levelId.value,
        Math.max(seconds.value, 2),
    );
    note.value = scoreNote(r);
}

function open(i: number) {
    const b = board.value;
    if (over.value) return;
    if (flagMode.value && !b.revealed[i]) {
        toggleFlag(i);
        return;
    }
    if (!b.laid) {
        layMines(b, level.value.mines, i);
        state.value = 'playing';
    }
    const hit = b.revealed[i] ? chord(b, i) : reveal(b, i);
    if (hit) void finish('lost');
    else if (won(b)) void finish('won');
}

function pointerDown(i: number) {
    longPressed = false;
    pressTimer = setTimeout(() => {
        longPressed = true;
        toggleFlag(i);
        navigator.vibrate?.(20);
    }, 450);
}
function pointerUp() {
    if (pressTimer) clearTimeout(pressTimer);
}
function click(i: number) {
    if (longPressed) {
        longPressed = false;
        return;
    }
    open(i);
}

const COLORS = [
    '',
    'text-blue-600 dark:text-blue-400',
    'text-green-700 dark:text-green-400',
    'text-red-600 dark:text-red-400',
    'text-purple-700 dark:text-purple-400',
    'text-amber-800 dark:text-amber-400',
    'text-teal-700 dark:text-teal-400',
    'text-foreground',
    'text-muted-foreground',
];

function label(i: number) {
    const b = board.value;
    const where = `Row ${Math.floor(i / b.cols) + 1}, column ${(i % b.cols) + 1}`;
    if (b.flagged[i]) return `${where}: flagged`;
    if (!b.revealed[i]) return `${where}: hidden`;
    if (b.mines[i]) return `${where}: mine`;
    return `${where}: ${b.counts[i] || 'empty'}`;
}

onMounted(() => {
    ticker = setInterval(() => {
        if (state.value === 'playing' && !document.hidden) seconds.value++;
    }, 1000);
});
onBeforeUnmount(() => {
    if (ticker) clearInterval(ticker);
    if (pressTimer) clearTimeout(pressTimer);
});
</script>

<template>
    <Head title="Minesweeper" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="sm" section="games">
            <h1 class="text-2xl font-semibold tracking-tight">Minesweeper</h1>

            <div class="grid grid-cols-3 gap-2" role="group" aria-label="Level">
                <Button
                    v-for="l in MS_LEVELS"
                    :key="l.id"
                    size="sm"
                    :variant="levelId === l.id ? 'default' : 'outline'"
                    :aria-pressed="levelId === l.id"
                    @click="newGame(l.id)"
                    >{{ l.label }}</Button
                >
            </div>

            <div class="flex items-center justify-between text-sm tabular-nums">
                <span class="flex items-center gap-1 font-medium"
                    ><Bomb class="size-4" /> {{ minesLeft }}
                    <span class="sr-only">mines left</span></span
                >
                <span class="font-medium">{{ clock }}</span>
                <span class="flex gap-1">
                    <Button
                        size="sm"
                        :variant="flagMode ? 'default' : 'outline'"
                        :aria-pressed="flagMode"
                        @click="flagMode = !flagMode"
                        ><Flag class="size-4" /> Flag</Button
                    >
                    <Button size="sm" variant="outline" @click="newGame()"
                        ><RotateCcw class="size-4" /> New</Button
                    >
                </span>
            </div>

            <p
                v-if="over"
                class="text-center text-sm font-medium"
                role="status"
            >
                <template v-if="state === 'won'"
                    >Cleared in {{ clock }}! 🎉 {{ note }}</template
                >
                <template v-else>Boom! 💥 Try again.</template>
            </p>

            <div
                class="overflow-hidden rounded-lg border bg-card p-1 select-none"
                role="group"
                aria-label="Minefield"
                @contextmenu.prevent
            >
                <div
                    class="grid gap-0.5"
                    :style="{
                        gridTemplateColumns: `repeat(${board.cols}, 1fr)`,
                    }"
                >
                    <button
                        v-for="(_, i) in board.mines"
                        :key="i"
                        type="button"
                        class="flex aspect-square items-center justify-center rounded text-base leading-none font-bold"
                        :class="
                            board.revealed[i]
                                ? board.mines[i]
                                    ? 'bg-destructive/20'
                                    : 'bg-muted'
                                : 'bg-primary/25 hover:bg-primary/35'
                        "
                        :aria-label="label(i)"
                        @pointerdown="pointerDown(i)"
                        @pointerup="pointerUp"
                        @pointerleave="pointerUp"
                        @contextmenu.prevent="toggleFlag(i)"
                        @click="click(i)"
                    >
                        <template v-if="board.revealed[i]">
                            <Bomb v-if="board.mines[i]" class="size-4" />
                            <span
                                v-else-if="board.counts[i]"
                                :class="COLORS[board.counts[i]]"
                                >{{ board.counts[i] }}</span
                            >
                        </template>
                        <Flag
                            v-else-if="board.flagged[i]"
                            class="size-4 text-destructive"
                        />
                    </button>
                </div>
            </div>
            <p class="text-xs text-muted-foreground">
                Tap to open. Press and hold (or use the Flag button, or right
                click) to flag a mine. Tap a number whose flags are all placed
                to open the rest around it. Your first tap is always safe.
            </p>
        </PageShell>
    </AppLayout>
</template>
