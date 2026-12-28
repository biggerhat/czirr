<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Eye, RotateCcw, SpellCheck } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { confetti } from '@/lib/celebrate';
import { CW_LEVELS, entryCells, generate } from '@/lib/crossword';
import type { Crossword, Entry } from '@/lib/crossword';
import { formatScore, postScore, scoreNote } from '@/lib/gameScores';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Game night', href: '/games' },
    { title: 'Crossword' },
];

const levelId = ref<'small' | 'medium' | 'large'>('small');
const cw = ref<Crossword>(generate(6));
const entered = ref<string[]>([]);
const marked = ref<boolean[]>([]);
const cursor = ref(0);
const dir = ref<'across' | 'down'>('across');
const seconds = ref(0);
const helped = ref(false);
const won = ref(false);
const note = ref('');
const field = ref<HTMLInputElement | null>(null);
let ticker: ReturnType<typeof setInterval> | null = null;

const clock = computed(() => formatScore('time', seconds.value));

function entriesAt(i: number): Entry[] {
    return cw.value.entries.filter((e) => entryCells(cw.value, e).includes(i));
}
const current = computed<Entry | null>(() => {
    const here = entriesAt(cursor.value);
    return here.find((e) => e.dir === dir.value) ?? here[0] ?? null;
});
const currentCells = computed(() =>
    current.value ? entryCells(cw.value, current.value) : [],
);
const across = computed(() =>
    cw.value.entries.filter((e) => e.dir === 'across'),
);
const down = computed(() => cw.value.entries.filter((e) => e.dir === 'down'));

function newGame(id = levelId.value) {
    levelId.value = id;
    const words = CW_LEVELS.find((l) => l.id === id)!.words;
    cw.value = generate(words);
    entered.value = cw.value.cells.map(() => '');
    marked.value = cw.value.cells.map(() => false);
    seconds.value = 0;
    helped.value = false;
    won.value = false;
    note.value = '';
    const first = cw.value.entries[0];
    cursor.value = entryCells(cw.value, first)[0];
    dir.value = first.dir;
    if (ticker) clearInterval(ticker);
    ticker = setInterval(() => seconds.value++, 1000);
}
newGame();

function select(i: number) {
    if (!cw.value.cells[i]) return;
    if (i === cursor.value) {
        const here = entriesAt(i);
        if (here.length > 1)
            dir.value = dir.value === 'across' ? 'down' : 'across';
    } else {
        cursor.value = i;
        const here = entriesAt(i);
        if (!here.some((e) => e.dir === dir.value)) dir.value = here[0].dir;
    }
    void nextTick(() => field.value?.focus());
}

function pickEntry(e: Entry) {
    cursor.value =
        entryCells(cw.value, e).find((i) => !entered.value[i]) ??
        entryCells(cw.value, e)[0];
    dir.value = e.dir;
    void nextTick(() => field.value?.focus());
}

function step(by: 1 | -1) {
    const cells = currentCells.value;
    const at = cells.indexOf(cursor.value);
    const next = cells[at + by];
    if (next !== undefined) cursor.value = next;
}

async function checkWin() {
    if (won.value || cw.value.cells.some((c, i) => c && entered.value[i] !== c))
        return;
    won.value = true;
    if (ticker) clearInterval(ticker);
    ticker = null;
    confetti();
    if (!helped.value && seconds.value >= 10) {
        note.value = scoreNote(
            await postScore('crossword', levelId.value, seconds.value),
        );
    }
}

function type(letter: string) {
    if (won.value || !cw.value.cells[cursor.value]) return;
    entered.value[cursor.value] = letter;
    marked.value[cursor.value] = false;
    step(1);
    void checkWin();
}

function erase() {
    if (won.value) return;
    if (entered.value[cursor.value]) {
        entered.value[cursor.value] = '';
    } else {
        step(-1);
        entered.value[cursor.value] = '';
    }
}

function onInput(e: Event) {
    const el = e.target as HTMLInputElement;
    const letters = el.value.toUpperCase().replace(/[^A-Z]/g, '');
    el.value = '';
    for (const ch of letters) type(ch);
}

function onKeydown(e: KeyboardEvent) {
    if (e.key === 'Backspace') {
        e.preventDefault();
        erase();
    } else if (e.key === 'Tab') {
        e.preventDefault();
        const list = [...across.value, ...down.value];
        const at = list.findIndex((x) => x === current.value);
        pickEntry(
            list[(at + (e.shiftKey ? list.length - 1 : 1)) % list.length],
        );
    } else if (e.key.startsWith('Arrow')) {
        e.preventDefault();
        const horizontal = e.key === 'ArrowLeft' || e.key === 'ArrowRight';
        const delta = e.key === 'ArrowLeft' || e.key === 'ArrowUp' ? -1 : 1;
        const { cols, rows, cells } = cw.value;
        let i = cursor.value;
        for (;;) {
            const r = Math.floor(i / cols) + (horizontal ? 0 : delta);
            const c = (i % cols) + (horizontal ? delta : 0);
            if (r < 0 || c < 0 || r >= rows || c >= cols) return;
            i = r * cols + c;
            if (cells[i]) break;
        }
        cursor.value = i;
        const here = entriesAt(i);
        if (!here.some((x) => x.dir === dir.value)) dir.value = here[0].dir;
    }
}

function checkAnswers() {
    helped.value = true;
    marked.value = cw.value.cells.map(
        (c, i) => !!entered.value[i] && entered.value[i] !== c,
    );
}

function revealWord() {
    if (!current.value || won.value) return;
    helped.value = true;
    for (const i of currentCells.value) {
        entered.value[i] = cw.value.cells[i];
        marked.value[i] = false;
    }
    void checkWin();
}

onBeforeUnmount(() => {
    if (ticker) clearInterval(ticker);
});
</script>

<template>
    <Head title="Crossword" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="md" section="games">
            <h1 class="text-2xl font-semibold tracking-tight">Crossword</h1>
            <p class="text-sm text-muted-foreground">
                A fresh mini crossword every time.
            </p>

            <div class="grid grid-cols-3 gap-2" role="group" aria-label="Size">
                <Button
                    v-for="l in CW_LEVELS"
                    :key="l.id"
                    size="sm"
                    :variant="levelId === l.id ? 'default' : 'outline'"
                    :aria-pressed="levelId === l.id"
                    @click="newGame(l.id)"
                    >{{ l.label }}</Button
                >
            </div>

            <div class="flex items-center justify-between text-sm tabular-nums">
                <span class="font-medium">{{ clock }}</span>
                <span v-if="helped" class="text-muted-foreground"
                    >Helped, so no leaderboard</span
                >
            </div>

            <p
                class="min-h-6 rounded-lg bg-muted px-3 py-2 text-sm"
                aria-live="polite"
            >
                <template v-if="won"
                    >Solved in {{ clock }}! 🎉 {{ note }}</template
                >
                <template v-else-if="current"
                    ><strong
                        >{{ current.number }}
                        {{
                            current.dir === 'across' ? 'Across' : 'Down'
                        }}:</strong
                    >
                    {{ current.clue }} ({{ current.answer.length }})</template
                >
            </p>

            <div class="overflow-x-auto">
                <div
                    class="mx-auto grid w-fit gap-0.5 rounded-lg bg-foreground/80 p-0.5"
                    :style="{
                        gridTemplateColumns: `repeat(${cw.cols}, 2.4rem)`,
                    }"
                    role="group"
                    aria-label="Crossword grid"
                >
                    <template v-for="(letter, i) in cw.cells" :key="i">
                        <button
                            v-if="letter"
                            type="button"
                            class="relative flex size-[2.4rem] items-center justify-center text-lg font-semibold uppercase"
                            :class="[
                                i === cursor
                                    ? 'bg-primary/30'
                                    : currentCells.includes(i)
                                      ? 'bg-primary/10'
                                      : 'bg-card',
                                marked[i] ? 'text-destructive' : '',
                            ]"
                            :aria-label="`Row ${Math.floor(i / cw.cols) + 1}, column ${(i % cw.cols) + 1}${cw.numbers[i] ? ', clue ' + cw.numbers[i] : ''}: ${entered[i] || 'empty'}`"
                            @click="select(i)"
                        >
                            <span
                                v-if="cw.numbers[i]"
                                class="absolute top-0 left-0.5 text-[0.6rem] font-medium text-muted-foreground"
                                aria-hidden="true"
                                >{{ cw.numbers[i] }}</span
                            >
                            {{ entered[i] }}
                        </button>
                        <span
                            v-else
                            class="size-[2.4rem] bg-foreground/80"
                            aria-hidden="true"
                        />
                    </template>
                </div>
            </div>

            <label for="cw-field" class="sr-only">Type letters here</label>
            <input
                id="cw-field"
                ref="field"
                class="fixed top-0 -left-96 w-8 opacity-0"
                type="text"
                autocomplete="off"
                autocapitalize="characters"
                autocorrect="off"
                spellcheck="false"
                @input="onInput"
                @keydown="onKeydown"
            />

            <div class="grid grid-cols-3 gap-2">
                <Button variant="outline" size="sm" @click="checkAnswers"
                    ><SpellCheck class="size-4" /> Check</Button
                >
                <Button variant="outline" size="sm" @click="revealWord"
                    ><Eye class="size-4" /> Reveal word</Button
                >
                <Button variant="outline" size="sm" @click="newGame()"
                    ><RotateCcw class="size-4" /> New</Button
                >
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <section>
                    <h2 class="mb-1 text-sm font-semibold">Across</h2>
                    <ul class="space-y-1 text-sm">
                        <li v-for="e in across" :key="`a${e.number}`">
                            <button
                                type="button"
                                class="w-full rounded px-2 py-1 text-left hover:bg-muted"
                                :class="current === e ? 'bg-primary/10' : ''"
                                @click="pickEntry(e)"
                            >
                                <strong>{{ e.number }}</strong> {{ e.clue }} ({{
                                    e.answer.length
                                }})
                            </button>
                        </li>
                    </ul>
                </section>
                <section>
                    <h2 class="mb-1 text-sm font-semibold">Down</h2>
                    <ul class="space-y-1 text-sm">
                        <li v-for="e in down" :key="`d${e.number}`">
                            <button
                                type="button"
                                class="w-full rounded px-2 py-1 text-left hover:bg-muted"
                                :class="current === e ? 'bg-primary/10' : ''"
                                @click="pickEntry(e)"
                            >
                                <strong>{{ e.number }}</strong> {{ e.clue }} ({{
                                    e.answer.length
                                }})
                            </button>
                        </li>
                    </ul>
                </section>
            </div>
            <p class="text-xs text-muted-foreground">
                Tap a square and type. Tap it again to switch between across and
                down. Using Check or Reveal means the time won't go on the
                leaderboard.
            </p>
        </PageShell>
    </AppLayout>
</template>
