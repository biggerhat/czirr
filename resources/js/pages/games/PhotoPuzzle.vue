<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { Image as ImageIcon, RotateCcw, Shuffle } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import GalleryPicker from '@/components/memories/GalleryPicker.vue';
import type { PickedPhoto } from '@/components/memories/GalleryPicker.vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { confetti } from '@/lib/celebrate';
import { formatScore, postScore, scoreNote } from '@/lib/gameScores';
import {
    isSolved,
    shuffleSlide,
    shuffleSwap,
    slide,
    solved,
} from '@/lib/slidepuzzle';
import type { Mode } from '@/lib/slidepuzzle';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Game night', href: '/games' },
    { title: 'Photo puzzle' },
];

const page = usePage();
const canGallery = computed(() =>
    ((page.props.permissions as string[]) ?? []).includes('gallery.view'),
);

// A built-in picture so the game works without the gallery: a colourful pattern drawn as an SVG.
const sample = `data:image/svg+xml;utf8,${encodeURIComponent(
    `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 300"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#f59e0b"/><stop offset="0.5" stop-color="#ef4444"/><stop offset="1" stop-color="#6366f1"/></linearGradient></defs><rect width="300" height="300" fill="url(#g)"/><circle cx="220" cy="80" r="40" fill="#fde68a"/><path d="M0 300 L90 150 L150 230 L210 130 L300 300Z" fill="#14532d"/><path d="M0 300 L60 220 L120 300Z" fill="#166534"/></svg>`,
)}`;

const image = ref<string>(sample);
const photo = ref<PickedPhoto[]>([]);
const pickerOpen = ref(false);
const mode = ref<Mode>('slide');
const n = ref(3);
const board = ref<number[]>([]);
const moves = ref(0);
const seconds = ref(0);
const state = ref<'ready' | 'playing' | 'won'>('ready');
const peek = ref(false);
const picked = ref<number | null>(null);
const note = ref('');
let ticker: ReturnType<typeof setInterval> | null = null;

const clock = computed(() => formatScore('time', seconds.value));
const blank = computed(() => n.value * n.value - 1);

function stop() {
    if (ticker) clearInterval(ticker);
    ticker = null;
}

function start() {
    stop();
    board.value =
        mode.value === 'slide' ? shuffleSlide(n.value) : shuffleSwap(n.value);
    moves.value = 0;
    seconds.value = 0;
    picked.value = null;
    note.value = '';
    state.value = 'playing';
    ticker = setInterval(() => seconds.value++, 1000);
}

async function check() {
    if (!isSolved(board.value)) return;
    stop();
    state.value = 'won';
    confetti();
    const r = await postScore(
        'photopuzzle',
        `${mode.value}${n.value}`,
        Math.max(seconds.value, 3),
    );
    note.value = scoreNote(r);
}

function tap(i: number) {
    if (state.value !== 'playing') return;
    if (mode.value === 'slide') {
        const next = slide(board.value, n.value, i);
        if (!next) return;
        board.value = next;
        moves.value++;
        void check();
        return;
    }
    if (picked.value === null) {
        picked.value = i;
    } else if (picked.value === i) {
        picked.value = null;
    } else {
        const next = board.value.slice();
        [next[i], next[picked.value]] = [next[picked.value], next[i]];
        board.value = next;
        picked.value = null;
        moves.value++;
        void check();
    }
}

function setup(m: Mode, size: number) {
    mode.value = m;
    n.value = size;
    stop();
    board.value = solved(size);
    state.value = 'ready';
    seconds.value = 0;
    moves.value = 0;
    note.value = '';
}
setup('slide', 3);

function pickPhoto(list: PickedPhoto[]) {
    photo.value = list.slice(-1);
    const p = photo.value[0];
    image.value = p?.url ?? p?.thumb_url ?? sample;
    setup(mode.value, n.value);
}

function tileStyle(piece: number) {
    const r = Math.floor(piece / n.value);
    const c = piece % n.value;
    const step = n.value > 1 ? 100 / (n.value - 1) : 0;
    return {
        backgroundImage: `url("${image.value}")`,
        backgroundSize: `${n.value * 100}% ${n.value * 100}%`,
        backgroundPosition: `${c * step}% ${r * step}%`,
    };
}

onBeforeUnmount(stop);
</script>

<template>
    <Head title="Photo puzzle" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="sm" section="games">
            <h1 class="text-2xl font-semibold tracking-tight">Photo puzzle</h1>
            <p class="text-sm text-muted-foreground">
                Put a family photo back together.
            </p>

            <div class="grid grid-cols-2 gap-2" role="group" aria-label="Style">
                <Button
                    size="sm"
                    :variant="mode === 'slide' ? 'default' : 'outline'"
                    :aria-pressed="mode === 'slide'"
                    @click="setup('slide', n)"
                    >Slide tiles</Button
                >
                <Button
                    size="sm"
                    :variant="mode === 'swap' ? 'default' : 'outline'"
                    :aria-pressed="mode === 'swap'"
                    @click="setup('swap', n)"
                    >Swap pieces</Button
                >
            </div>
            <div class="grid grid-cols-3 gap-2" role="group" aria-label="Size">
                <Button
                    v-for="s in [3, 4, 5]"
                    :key="s"
                    size="sm"
                    :variant="n === s ? 'default' : 'outline'"
                    :aria-pressed="n === s"
                    @click="setup(mode, s)"
                    >{{ s }}×{{ s }}</Button
                >
            </div>
            <p class="text-sm text-muted-foreground">
                {{
                    mode === 'slide'
                        ? 'Tap a tile next to the gap to slide it in.'
                        : 'Tap one piece, then another, to swap them.'
                }}
            </p>

            <div class="flex items-center justify-between text-sm tabular-nums">
                <span class="font-medium">{{ clock }}</span>
                <span class="text-muted-foreground">{{ moves }} moves</span>
            </div>

            <div
                class="mx-auto grid aspect-square w-full max-w-sm gap-0.5 overflow-hidden rounded-xl bg-border p-0.5"
                :style="{ gridTemplateColumns: `repeat(${n}, 1fr)` }"
                role="group"
                aria-label="Puzzle board"
            >
                <template v-for="(piece, i) in board" :key="i">
                    <button
                        v-if="
                            state === 'ready' ||
                            state === 'won' ||
                            peek ||
                            mode === 'swap' ||
                            piece !== blank
                        "
                        type="button"
                        class="relative aspect-square rounded-sm bg-no-repeat outline-offset-2 focus-visible:outline-2 focus-visible:outline-primary"
                        :class="
                            picked === i ? 'ring-4 ring-primary ring-inset' : ''
                        "
                        :style="
                            state === 'ready' || peek
                                ? tileStyle(i)
                                : tileStyle(piece)
                        "
                        :aria-label="`Piece ${piece + 1} of ${n * n}, in place ${i + 1}`"
                        @click="tap(i)"
                    >
                        <span
                            v-if="state === 'playing' && piece === i"
                            class="absolute top-1 right-1 size-2 rounded-full bg-success"
                            aria-hidden="true"
                        />
                    </button>
                    <span v-else class="bg-muted" aria-hidden="true" />
                </template>
            </div>

            <p class="min-h-6 text-center text-sm font-medium" role="status">
                <template v-if="state === 'won'"
                    >Done in {{ clock }} with {{ moves }} moves! 🎉
                    {{ note }}</template
                >
            </p>

            <div class="grid grid-cols-2 gap-2">
                <Button @click="start"
                    ><Shuffle class="size-4" />
                    {{
                        state === 'ready'
                            ? 'Shuffle and start'
                            : 'Shuffle again'
                    }}</Button
                >
                <Button
                    variant="outline"
                    :disabled="state !== 'playing'"
                    @mousedown="peek = true"
                    @mouseup="peek = false"
                    @mouseleave="peek = false"
                    @touchstart.passive="peek = true"
                    @touchend="peek = false"
                    @keydown.space.prevent="peek = true"
                    @keyup.space="peek = false"
                    >Hold to peek</Button
                >
            </div>
            <div class="grid grid-cols-2 gap-2">
                <Button
                    v-if="canGallery"
                    variant="outline"
                    size="sm"
                    @click="pickerOpen = true"
                    ><ImageIcon class="size-4" /> Choose a family photo</Button
                >
                <Button
                    v-if="photo.length"
                    variant="ghost"
                    size="sm"
                    @click="pickPhoto([])"
                    ><RotateCcw class="size-4" /> Use the built-in
                    picture</Button
                >
            </div>
            <p class="text-xs text-muted-foreground">
                The green dot shows a piece that is already home. Finished
                puzzles go on the family leaderboard.
            </p>
        </PageShell>
        <GalleryPicker
            v-if="canGallery"
            v-model:open="pickerOpen"
            :selected="[]"
            :max="1"
            @confirm="pickPhoto"
        />
    </AppLayout>
</template>
