<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { RotateCcw } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { confetti } from '@/lib/celebrate';
import {
    SIZE,
    canMove,
    move,
    newGame as makeGame,
    spawn,
} from '@/lib/game2048';
import type { Move } from '@/lib/game2048';
import { postScore, scoreNote } from '@/lib/gameScores';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Game night', href: '/games' },
    { title: '2048' },
];

const KEY = 'game2048-v1';

const board = ref<number[]>([]);
const score = ref(0);
const best = ref(0);
const note = ref('');
const posted = ref(false);
const reached2048 = ref(false);
const history = ref<{ board: number[]; score: number } | null>(null);

const over = computed(() => board.value.length > 0 && !canMove(board.value));
const biggest = computed(() => Math.max(0, ...board.value));

function save() {
    try {
        localStorage.setItem(
            KEY,
            JSON.stringify({
                board: board.value,
                score: score.value,
                best: best.value,
                posted: posted.value,
            }),
        );
    } catch {
        /* storage unavailable */
    }
}

async function submitScore() {
    if (posted.value || score.value < 4) return;
    posted.value = true;
    const r = await postScore('2048', 'classic', score.value);
    note.value = scoreNote(r);
    save();
}

async function newGame() {
    // a run in progress still counts on the family board when you start over
    await submitScore();
    board.value = makeGame();
    score.value = 0;
    posted.value = false;
    reached2048.value = false;
    history.value = null;
    note.value = '';
    save();
}

async function play(dir: Move) {
    if (over.value) return;
    const r = move(board.value, dir);
    if (!r.moved) return;
    history.value = { board: board.value, score: score.value };
    board.value = spawn(r.board);
    score.value += r.gained;
    if (score.value > best.value) best.value = score.value;
    if (!reached2048.value && board.value.includes(2048)) {
        reached2048.value = true;
        confetti();
    }
    save();
    if (!canMove(board.value)) await submitScore();
}

function undo() {
    if (!history.value || over.value) return;
    board.value = history.value.board;
    score.value = history.value.score;
    history.value = null;
    save();
}

const KEYS: Record<string, Move> = {
    ArrowLeft: 'left',
    ArrowRight: 'right',
    ArrowUp: 'up',
    ArrowDown: 'down',
    a: 'left',
    d: 'right',
    w: 'up',
    s: 'down',
};

function onKey(e: KeyboardEvent) {
    if (e.ctrlKey || e.metaKey || e.altKey) return;
    if ((e.target as HTMLElement).closest('button,input,select,textarea')) {
        if (!e.key.startsWith('Arrow')) return;
    }
    const dir = KEYS[e.key];
    if (dir) {
        e.preventDefault();
        void play(dir);
    }
}

let sx = 0;
let sy = 0;
function swipeStart(e: PointerEvent) {
    sx = e.clientX;
    sy = e.clientY;
}
function swipeEnd(e: PointerEvent) {
    const dx = e.clientX - sx;
    const dy = e.clientY - sy;
    if (Math.max(Math.abs(dx), Math.abs(dy)) < 24) return;
    void play(
        Math.abs(dx) > Math.abs(dy)
            ? dx > 0
                ? 'right'
                : 'left'
            : dy > 0
              ? 'down'
              : 'up',
    );
}

const tileClass = (v: number) => {
    if (!v) return 'bg-muted/60';
    const tiers = [
        'bg-card text-foreground',
        'bg-primary/15 text-foreground',
        'bg-primary/25 text-foreground',
        'bg-primary/40 text-foreground',
        'bg-primary/60 text-primary-foreground',
        'bg-primary/80 text-primary-foreground',
        'bg-primary text-primary-foreground',
    ];
    return tiers[Math.min(tiers.length - 1, Math.log2(v) - 1)];
};

onMounted(() => {
    try {
        const s = JSON.parse(localStorage.getItem(KEY) ?? 'null');
        if (s?.board?.length === SIZE * SIZE) {
            board.value = s.board;
            score.value = s.score ?? 0;
            best.value = s.best ?? 0;
            posted.value = !!s.posted;
        }
    } catch {
        /* a damaged save just means a new game */
    }
    if (!board.value.length) board.value = makeGame();
    window.addEventListener('keydown', onKey);
});
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));
</script>

<template>
    <Head title="2048" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="sm" section="games">
            <h1 class="text-2xl font-semibold tracking-tight">2048</h1>
            <p class="text-sm text-muted-foreground">
                Slide the tiles. Matching numbers merge. Can you reach 2048?
            </p>

            <div class="grid grid-cols-3 gap-2 text-center">
                <div class="rounded-lg border p-2">
                    <p class="text-xs text-muted-foreground">Score</p>
                    <p class="text-xl font-semibold tabular-nums">
                        {{ score.toLocaleString() }}
                    </p>
                </div>
                <div class="rounded-lg border p-2">
                    <p class="text-xs text-muted-foreground">Best</p>
                    <p class="text-xl font-semibold tabular-nums">
                        {{ best.toLocaleString() }}
                    </p>
                </div>
                <div class="rounded-lg border p-2">
                    <p class="text-xs text-muted-foreground">Biggest tile</p>
                    <p class="text-xl font-semibold tabular-nums">
                        {{ biggest }}
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-2">
                <Button variant="outline" size="sm" @click="newGame"
                    ><RotateCcw class="size-4" /> New game</Button
                >
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="!history || over"
                    @click="undo"
                    >Undo one move</Button
                >
            </div>

            <p class="min-h-6 text-center text-sm font-medium" role="status">
                <template v-if="over"
                    >No moves left, {{ score.toLocaleString() }} points.
                    {{ note }}</template
                >
                <template v-else-if="reached2048">You made 2048! 🎉</template>
            </p>

            <div
                class="touch-none rounded-xl bg-border p-2 select-none"
                role="group"
                aria-label="2048 board. Use the arrow keys or swipe."
                @pointerdown="swipeStart"
                @pointerup="swipeEnd"
            >
                <div class="grid grid-cols-4 gap-2">
                    <div
                        v-for="(v, i) in board"
                        :key="i"
                        class="flex aspect-square items-center justify-center rounded-lg font-bold transition-colors"
                        :class="[
                            tileClass(v),
                            v >= 1024
                                ? 'text-lg'
                                : v >= 128
                                  ? 'text-xl'
                                  : 'text-2xl',
                        ]"
                    >
                        <template v-if="v">{{ v }}</template>
                        <span v-else class="sr-only">empty</span>
                    </div>
                </div>
            </div>

            <div class="mx-auto grid w-44 grid-cols-3 gap-1.5">
                <span />
                <Button variant="secondary" aria-label="Up" @click="play('up')"
                    >↑</Button
                >
                <span />
                <Button
                    variant="secondary"
                    aria-label="Left"
                    @click="play('left')"
                    >←</Button
                >
                <Button
                    variant="secondary"
                    aria-label="Down"
                    @click="play('down')"
                    >↓</Button
                >
                <Button
                    variant="secondary"
                    aria-label="Right"
                    @click="play('right')"
                    >→</Button
                >
            </div>
            <p class="text-xs text-muted-foreground">
                Swipe on the board, use the arrow keys (or W A S D), or the
                buttons. Your score goes to the family leaderboard when the game
                ends or when you start a new one. Your game is saved on this
                device.
            </p>
        </PageShell>
    </AppLayout>
</template>
