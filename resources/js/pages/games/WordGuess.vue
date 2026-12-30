<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CalendarDays, Delete, RotateCcw, Share2 } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import { toast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { confetti } from '@/lib/celebrate';
import { recordDaily } from '@/lib/dailyPuzzles';
import { postScore, scoreNote } from '@/lib/gameScores';
import { dailyWord, markGuess, randomWord } from '@/lib/wordguess';
import type { Mark } from '@/lib/wordguess';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Game night', href: '/games' },
    { title: 'Word guess' },
];

const TRIES = 6;
const ROWS = ['qwertyuiop', 'asdfghjkl', 'zxcvbnm'];

const mode = ref<'daily' | 'practice'>('daily');
const answer = ref('');
const guesses = ref<string[]>([]);
const current = ref('');
const message = ref('');
const note = ref('');
const today = () => new Date().toLocaleDateString('en-CA');
const dayKey = () => `wordguess-daily-${today()}`;

const won = computed(() => guesses.value.includes(answer.value));
const over = computed(() => won.value || guesses.value.length >= TRIES);
const marks = computed(() =>
    guesses.value.map((g) => markGuess(g, answer.value)),
);

const keyState = computed(() => {
    const rank: Record<Mark, number> = { miss: 1, near: 2, hit: 3 };
    const out: Record<string, Mark> = {};
    guesses.value.forEach((g, gi) =>
        [...g].forEach((ch, i) => {
            const m = marks.value[gi][i];
            if (!out[ch] || rank[m] > rank[out[ch]]) out[ch] = m;
        }),
    );
    return out;
});

function saveDaily() {
    if (mode.value !== 'daily') return;
    try {
        localStorage.setItem(
            dayKey(),
            JSON.stringify({ guesses: guesses.value, posted: !!note.value }),
        );
    } catch {
        /* storage unavailable */
    }
}

function start(m: 'daily' | 'practice') {
    mode.value = m;
    guesses.value = [];
    current.value = '';
    message.value = '';
    note.value = '';
    if (m === 'daily') {
        answer.value = dailyWord(today());
        try {
            const saved = JSON.parse(localStorage.getItem(dayKey()) ?? 'null');
            if (saved?.guesses) guesses.value = saved.guesses;
        } catch {
            /* a damaged save just means a fresh day */
        }
    } else {
        answer.value = randomWord();
    }
}

async function submit() {
    if (over.value) return;
    if (current.value.length < 5) {
        message.value = 'Five letters, please.';
        return;
    }
    const guess = current.value;
    guesses.value.push(guess);
    current.value = '';
    message.value = '';
    saveDaily();
    if (
        mode.value === 'daily' &&
        (guess === answer.value || guesses.value.length >= TRIES)
    ) {
        recordDaily(
            'wordguess',
            today(),
            guess === answer.value ? guesses.value.length : null,
        );
    }
    if (guess === answer.value) {
        confetti();
        const first = guesses.value.length;
        const result = await postScore(
            'wordguess',
            mode.value === 'daily' ? 'daily' : 'practice',
            first,
        );
        note.value = scoreNote(result);
        saveDaily();
    } else if (guesses.value.length >= TRIES) {
        message.value = `It was ${answer.value.toUpperCase()}.`;
    }
}

function press(key: string) {
    if (over.value) return;
    message.value = '';
    if (key === 'enter') void submit();
    else if (key === 'back') current.value = current.value.slice(0, -1);
    else if (current.value.length < 5) current.value += key;
}

function onKey(e: KeyboardEvent) {
    if (e.ctrlKey || e.metaKey || e.altKey) return;
    const target = e.target as HTMLElement;
    if (target.closest('button') && e.key === 'Enter') return;
    if (e.key === 'Enter') press('enter');
    else if (e.key === 'Backspace') press('back');
    else if (/^[a-zA-Z]$/.test(e.key)) press(e.key.toLowerCase());
}

async function share() {
    const grid = marks.value
        .map((row) =>
            row
                .map((m) => (m === 'hit' ? '🟩' : m === 'near' ? '🟨' : '⬛'))
                .join(''),
        )
        .join('\n');
    const text = `Word guess ${mode.value === 'daily' ? today() : '(practice)'} ${won.value ? guesses.value.length : 'X'}/${TRIES}\n${grid}`;
    try {
        await navigator.clipboard.writeText(text);
        toast.success('Copied your result');
    } catch {
        toast.error("Couldn't copy. Select and copy it by hand.");
    }
}

const tileClass = (m: Mark | undefined, filled: boolean) => [
    'flex aspect-square items-center justify-center rounded-md border-2 text-2xl font-bold uppercase',
    m === 'hit'
        ? 'border-success bg-success text-white'
        : m === 'near'
          ? 'border-warning bg-warning text-black'
          : m === 'miss'
            ? 'border-muted-foreground/50 bg-muted-foreground/30 text-foreground'
            : filled
              ? 'border-foreground/60'
              : 'border-border',
];

const keyClass = (k: string) => {
    const m = keyState.value[k];
    return m === 'hit'
        ? 'bg-success text-white hover:bg-success'
        : m === 'near'
          ? 'bg-warning text-black hover:bg-warning'
          : m === 'miss'
            ? 'bg-muted-foreground/30 text-foreground'
            : 'bg-secondary';
};

onMounted(() => {
    start('daily');
    window.addEventListener('keydown', onKey);
});
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));
</script>

<template>
    <Head title="Word guess" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="sm" section="games">
            <h1 class="text-2xl font-semibold tracking-tight">Word guess</h1>
            <p class="text-sm text-muted-foreground">
                Find the five-letter word in six tries. Green: right letter,
                right place. Yellow: in the word, wrong place.
            </p>

            <div class="grid grid-cols-2 gap-2">
                <Button
                    size="sm"
                    :variant="mode === 'daily' ? 'default' : 'outline'"
                    :aria-pressed="mode === 'daily'"
                    @click="start('daily')"
                    ><CalendarDays class="size-4" /> Today's word</Button
                >
                <Button
                    size="sm"
                    :variant="mode === 'practice' ? 'default' : 'outline'"
                    :aria-pressed="mode === 'practice'"
                    @click="start('practice')"
                    ><RotateCcw class="size-4" /> Practice</Button
                >
            </div>

            <div
                class="mx-auto grid w-full max-w-xs gap-1.5"
                aria-label="Guesses"
            >
                <div
                    v-for="r in TRIES"
                    :key="r"
                    class="grid grid-cols-5 gap-1.5"
                    role="group"
                    :aria-label="`Guess ${r}`"
                >
                    <div
                        v-for="c in 5"
                        :key="c"
                        :class="
                            tileClass(
                                marks[r - 1]?.[c - 1],
                                r - 1 === guesses.length && !!current[c - 1],
                            )
                        "
                    >
                        <span aria-hidden="true">{{
                            guesses[r - 1]?.[c - 1] ??
                            (r - 1 === guesses.length
                                ? (current[c - 1] ?? '')
                                : '')
                        }}</span>
                        <span class="sr-only">{{
                            guesses[r - 1]
                                ? `${guesses[r - 1][c - 1]}, ${marks[r - 1][c - 1] === 'hit' ? 'correct' : marks[r - 1][c - 1] === 'near' ? 'in the word' : 'not in the word'}`
                                : r - 1 === guesses.length && current[c - 1]
                                  ? current[c - 1]
                                  : 'empty'
                        }}</span>
                    </div>
                </div>
            </div>

            <p class="min-h-6 text-center text-sm font-medium" role="status">
                <template v-if="won"
                    >Got it in {{ guesses.length }}
                    {{ guesses.length === 1 ? 'guess' : 'guesses' }}! 🎉
                    {{ note }}</template
                >
                <template v-else>{{ message }}</template>
            </p>

            <div v-if="over" class="flex justify-center gap-2">
                <Button size="sm" variant="outline" @click="share"
                    ><Share2 class="size-4" /> Copy result</Button
                >
                <Button
                    v-if="mode === 'practice'"
                    size="sm"
                    @click="start('practice')"
                    >Another word</Button
                >
            </div>

            <div class="space-y-1.5" role="group" aria-label="Keyboard">
                <div
                    v-for="(row, ri) in ROWS"
                    :key="row"
                    class="flex justify-center gap-1"
                >
                    <Button
                        v-if="ri === 2"
                        variant="secondary"
                        class="h-12 px-2 text-xs"
                        :disabled="over"
                        @click="press('enter')"
                        >Enter</Button
                    >
                    <Button
                        v-for="k in row"
                        :key="k"
                        variant="ghost"
                        class="h-12 min-w-0 flex-1 px-0 text-base font-semibold uppercase"
                        :class="keyClass(k)"
                        :disabled="over"
                        :aria-label="k"
                        @click="press(k)"
                        >{{ k }}</Button
                    >
                    <Button
                        v-if="ri === 2"
                        variant="secondary"
                        class="h-12 px-2"
                        :disabled="over"
                        aria-label="Delete"
                        @click="press('back')"
                        ><Delete class="size-5"
                    /></Button>
                </div>
            </div>
            <p class="text-xs text-muted-foreground">
                Any five letters count as a guess. Today's word is the same for
                the whole family.
            </p>
        </PageShell>
    </AppLayout>
</template>
