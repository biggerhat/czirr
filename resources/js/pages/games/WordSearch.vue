<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { RotateCcw } from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { confetti } from '@/lib/celebrate';
import { formatScore, postScore, scoreNote } from '@/lib/gameScores';
import {
    THEMES,
    WS_LEVELS,
    build,
    lineBetween,
    matchSelection,
    pickWords,
} from '@/lib/wordsearch';
import type { WordSearch } from '@/lib/wordsearch';
import type { BreadcrumbItem } from '@/types';

const props = defineProps<{
    lists: { id: number; title: string; words: string[] }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Game night', href: '/games' },
    { title: 'Word search' },
];

const levelId = ref<'easy' | 'medium' | 'hard'>('easy');
const source = ref('theme:animals');
const puzzle = ref<WordSearch | null>(null);
const found = ref<Set<string>>(new Set());
const foundCells = ref<Set<number>>(new Set());
const start = ref<number | null>(null);
const end = ref<number | null>(null);
const dragging = ref(false);
const seconds = ref(0);
const done = ref(false);
const note = ref('');
const gridEl = ref<HTMLElement | null>(null);
let ticker: ReturnType<typeof setInterval> | null = null;

const level = computed(() => WS_LEVELS.find((l) => l.id === levelId.value)!);
const size = computed(() => puzzle.value?.size ?? 10);
const selection = computed(() =>
    start.value !== null && end.value !== null
        ? (lineBetween(size.value, start.value, end.value) ?? [start.value])
        : start.value !== null
          ? [start.value]
          : [],
);
const words = computed(() => puzzle.value?.placed.map((p) => p.word) ?? []);
const sourceLabel = computed(() => {
    const [kind, id] = source.value.split(':');
    return kind === 'theme'
        ? (THEMES.find((t) => t.id === id)?.label ?? '')
        : (props.lists.find((l) => String(l.id) === id)?.title ?? '');
});

function pool(): string[] {
    const [kind, id] = source.value.split(':');
    if (kind === 'theme') return THEMES.find((t) => t.id === id)?.words ?? [];
    return props.lists.find((l) => String(l.id) === id)?.words ?? [];
}

function newPuzzle() {
    const l = level.value;
    const chosen = pickWords(pool(), l.words, l.size);
    puzzle.value = build(chosen, l.size, l.dirs);
    found.value = new Set();
    foundCells.value = new Set();
    start.value = end.value = null;
    seconds.value = 0;
    done.value = false;
    note.value = '';
}

const clock = computed(() => formatScore('time', seconds.value));

function cellAt(e: PointerEvent): number | null {
    const el = document
        .elementFromPoint(e.clientX, e.clientY)
        ?.closest('[data-cell]') as HTMLElement | null;
    return el ? Number(el.dataset.cell) : null;
}

function tapCell(i: number) {
    if (done.value) return;
    if (start.value === null) {
        start.value = end.value = i;
    } else {
        end.value = i;
        commit();
    }
}

function down(i: number, e: PointerEvent) {
    if (done.value) return;
    (e.target as HTMLElement).releasePointerCapture?.(e.pointerId);
    if (start.value !== null && !dragging.value) {
        // a first letter is already chosen: this tap is the other end of the word
        tapCell(i);
        return;
    }
    start.value = i;
    end.value = i;
    dragging.value = true;
}

function move(e: PointerEvent) {
    if (!dragging.value) return;
    const i = cellAt(e);
    if (i !== null) end.value = i;
}

function up() {
    if (!dragging.value) return;
    dragging.value = false;
    if (end.value !== null && end.value !== start.value) commit();
    // a single tap keeps its start so a second tap can finish the word
}

function commit() {
    const p = puzzle.value;
    const sel = selection.value;
    if (p && sel.length > 1) {
        const hit = matchSelection(p, sel);
        if (hit && !found.value.has(hit.word)) {
            found.value = new Set([...found.value, hit.word]);
            foundCells.value = new Set([...foundCells.value, ...hit.cells]);
            if (found.value.size === p.placed.length) void finish();
        }
    }
    start.value = end.value = null;
}

async function finish() {
    done.value = true;
    confetti();
    const result = await postScore(
        'wordsearch',
        levelId.value,
        Math.max(seconds.value, 3),
    );
    note.value = scoreNote(result);
}

function setLevel(id: 'easy' | 'medium' | 'hard') {
    levelId.value = id;
    newPuzzle();
}

watch(source, newPuzzle);

onMounted(async () => {
    newPuzzle();
    await nextTick();
    ticker = setInterval(() => {
        if (!done.value && !document.hidden) seconds.value++;
    }, 1000);
});
onBeforeUnmount(() => ticker && clearInterval(ticker));

function cellClass(i: number) {
    return [
        'flex aspect-square select-none items-center justify-center rounded-md text-base font-semibold uppercase leading-none transition-colors',
        foundCells.value.has(i)
            ? 'bg-success/20 text-success'
            : selection.value.includes(i)
              ? 'bg-primary text-primary-foreground'
              : 'text-foreground',
    ];
}
</script>

<template>
    <Head title="Word search" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="sm" section="games">
            <h1 class="text-2xl font-semibold tracking-tight">Word search</h1>

            <div class="grid grid-cols-3 gap-2" role="group" aria-label="Level">
                <Button
                    v-for="l in WS_LEVELS"
                    :key="l.id"
                    size="sm"
                    :variant="levelId === l.id ? 'default' : 'outline'"
                    :aria-pressed="levelId === l.id"
                    @click="setLevel(l.id)"
                    >{{ l.label }}</Button
                >
            </div>
            <p class="text-sm text-muted-foreground">{{ level.blurb }}</p>

            <div class="flex items-center gap-2">
                <label for="ws-source" class="sr-only">Words from</label>
                <select
                    id="ws-source"
                    v-model="source"
                    class="block h-10 min-w-0 flex-1 rounded-md border bg-background px-2"
                >
                    <optgroup label="Themes">
                        <option
                            v-for="t in THEMES"
                            :key="t.id"
                            :value="`theme:${t.id}`"
                        >
                            {{ t.label }}
                        </option>
                    </optgroup>
                    <optgroup v-if="lists.length" label="Our spelling lists">
                        <option
                            v-for="l in lists"
                            :key="l.id"
                            :value="`list:${l.id}`"
                        >
                            {{ l.title }}
                        </option>
                    </optgroup>
                </select>
                <Button variant="outline" size="sm" @click="newPuzzle"
                    ><RotateCcw class="size-4" /> New</Button
                >
            </div>

            <div class="flex items-center justify-between text-sm tabular-nums">
                <span class="font-medium">{{ clock }}</span>
                <span class="text-muted-foreground"
                    >{{ found.size }} of {{ words.length }} found ·
                    {{ sourceLabel }}</span
                >
            </div>
            <p
                v-if="done"
                class="text-center text-sm font-medium"
                role="status"
            >
                You found them all in {{ clock }}! 🎉 {{ note }}
            </p>

            <div
                v-if="puzzle"
                ref="gridEl"
                class="touch-none rounded-lg border bg-card p-1 select-none"
                role="group"
                aria-label="Letter grid. Drag across letters, or tap the first and last letter of a word."
                @pointermove="move"
                @pointerup="up"
                @pointercancel="up"
            >
                <div
                    class="grid"
                    :style="{
                        gridTemplateColumns: `repeat(${puzzle.size}, 1fr)`,
                    }"
                >
                    <button
                        v-for="(letter, i) in puzzle.letters"
                        :key="i"
                        type="button"
                        :data-cell="i"
                        :class="cellClass(i)"
                        :style="{
                            fontSize: puzzle.size > 12 ? '0.85rem' : '1.05rem',
                        }"
                        :aria-label="`Row ${Math.floor(i / puzzle.size) + 1}, column ${(i % puzzle.size) + 1}: ${letter}`"
                        @pointerdown.prevent="down(i, $event)"
                        @keydown.enter.prevent="tapCell(i)"
                    >
                        {{ letter }}
                    </button>
                </div>
            </div>

            <ul
                class="flex flex-wrap gap-x-4 gap-y-1 text-sm"
                aria-label="Words to find"
            >
                <li
                    v-for="w in words"
                    :key="w"
                    :class="
                        found.has(w)
                            ? 'text-muted-foreground line-through'
                            : 'font-medium'
                    "
                >
                    {{ w
                    }}<span v-if="found.has(w)" class="sr-only"> (found)</span>
                </li>
            </ul>
            <p class="text-xs text-muted-foreground">
                Drag across the letters, or tap the first and last letter of a
                word. Words can be made from your family's spelling lists too.
            </p>
        </PageShell>
    </AppLayout>
</template>
