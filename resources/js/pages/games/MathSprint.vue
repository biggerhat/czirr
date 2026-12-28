<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Timer } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { confetti } from '@/lib/celebrate';
import { postScore, scoreNote } from '@/lib/gameScores';
import { KINDS, makeQuestion } from '@/lib/mathsprint';
import type { Kind, Question } from '@/lib/mathsprint';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Game night', href: '/games' },
    { title: 'Math sprint' },
];

const SECONDS = 60;
const kind = ref<Kind>('add');
const phase = ref<'ready' | 'playing' | 'done'>('ready');
const left = ref(SECONDS);
const question = ref<Question>(makeQuestion('add'));
const answer = ref('');
const correct = ref(0);
const wrong = ref(0);
const streak = ref(0);
const bestStreak = ref(0);
const flash = ref<'ok' | 'bad' | ''>('');
const note = ref('');
let timer: ReturnType<typeof setInterval> | null = null;
let flashTimer: ReturnType<typeof setTimeout> | null = null;

const bestKey = computed(() => `mathsprint-best-${kind.value}`);
const best = ref(0);

function readBest() {
    try {
        best.value = Number(localStorage.getItem(bestKey.value) ?? 0);
    } catch {
        best.value = 0;
    }
}
readBest();

function setKind(k: Kind) {
    kind.value = k;
    readBest();
}

function begin() {
    correct.value = wrong.value = streak.value = bestStreak.value = 0;
    left.value = SECONDS;
    note.value = '';
    question.value = makeQuestion(kind.value);
    answer.value = '';
    phase.value = 'playing';
    timer = setInterval(() => {
        left.value--;
        if (left.value <= 0) void finish();
    }, 1000);
}

async function finish() {
    if (timer) clearInterval(timer);
    timer = null;
    phase.value = 'done';
    if (correct.value > best.value) {
        best.value = correct.value;
        try {
            localStorage.setItem(bestKey.value, String(correct.value));
        } catch {
            /* storage unavailable */
        }
    }
    if (correct.value >= 1) {
        if (correct.value >= 20) confetti();
        note.value = scoreNote(
            await postScore('math', kind.value, correct.value),
        );
    }
}

function submit() {
    if (phase.value !== 'playing' || answer.value.trim() === '') return;
    const ok = Number(answer.value) === question.value.answer;
    if (ok) {
        correct.value++;
        streak.value++;
        bestStreak.value = Math.max(bestStreak.value, streak.value);
    } else {
        wrong.value++;
        streak.value = 0;
    }
    flash.value = ok ? 'ok' : 'bad';
    if (flashTimer) clearTimeout(flashTimer);
    flashTimer = setTimeout(() => (flash.value = ''), 350);
    answer.value = '';
    question.value = makeQuestion(kind.value);
}

function key(d: string) {
    if (d === 'back') answer.value = answer.value.slice(0, -1);
    else if (answer.value.length < 4) answer.value += d;
}

function onKey(e: KeyboardEvent) {
    if (phase.value !== 'playing' || e.ctrlKey || e.metaKey || e.altKey) return;
    if (/^[0-9]$/.test(e.key)) key(e.key);
    else if (e.key === 'Backspace') key('back');
    else if (e.key === 'Enter') {
        if ((e.target as HTMLElement).closest('button')) return;
        e.preventDefault();
        submit();
    }
}

onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey);
    if (timer) clearInterval(timer);
    if (flashTimer) clearTimeout(flashTimer);
});
</script>

<template>
    <Head title="Math sprint" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="sm" section="games">
            <h1 class="text-2xl font-semibold tracking-tight">Math sprint</h1>
            <p class="text-sm text-muted-foreground">
                One minute. As many right answers as you can.
            </p>

            <div class="grid grid-cols-2 gap-2" role="group" aria-label="Kind">
                <Button
                    v-for="k in KINDS"
                    :key="k.id"
                    size="sm"
                    :variant="kind === k.id ? 'default' : 'outline'"
                    :aria-pressed="kind === k.id"
                    :disabled="phase === 'playing'"
                    @click="setKind(k.id)"
                    >{{ k.label }}</Button
                >
            </div>
            <p class="text-sm text-muted-foreground">
                {{ KINDS.find((k) => k.id === kind)?.blurb }}
                <template v-if="best"> · Your best: {{ best }}</template>
            </p>

            <div v-if="phase === 'ready'" class="space-y-3 text-center">
                <Button size="lg" class="w-full" @click="begin"
                    ><Timer class="size-5" /> Start the minute</Button
                >
            </div>

            <template v-else>
                <div
                    class="flex items-center justify-between text-sm tabular-nums"
                >
                    <span class="font-medium">{{ left }}s left</span>
                    <span class="text-muted-foreground"
                        >{{ correct }} right · {{ wrong }} missed</span
                    >
                </div>
                <div
                    class="h-2 overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    :aria-valuenow="left"
                    aria-valuemin="0"
                    :aria-valuemax="SECONDS"
                    aria-label="Time left"
                >
                    <div
                        class="h-full bg-primary transition-all"
                        :style="{ width: `${(left / SECONDS) * 100}%` }"
                    />
                </div>

                <template v-if="phase === 'playing'">
                    <form
                        class="space-y-3 text-center"
                        @submit.prevent="submit"
                    >
                        <p
                            class="rounded-xl border py-6 text-4xl font-bold tabular-nums transition-colors"
                            :class="
                                flash === 'ok'
                                    ? 'border-success bg-success/15'
                                    : flash === 'bad'
                                      ? 'border-destructive bg-destructive/15'
                                      : ''
                            "
                            aria-live="polite"
                        >
                            {{ question.text }} =
                            <span class="text-primary">{{
                                answer || '?'
                            }}</span>
                        </p>
                        <div class="grid grid-cols-3 gap-2">
                            <Button
                                v-for="d in [
                                    '1',
                                    '2',
                                    '3',
                                    '4',
                                    '5',
                                    '6',
                                    '7',
                                    '8',
                                    '9',
                                ]"
                                :key="d"
                                type="button"
                                variant="secondary"
                                class="h-14 text-xl font-semibold"
                                @click="key(d)"
                                >{{ d }}</Button
                            >
                            <Button
                                type="button"
                                variant="outline"
                                class="h-14"
                                aria-label="Delete"
                                @click="key('back')"
                                >⌫</Button
                            >
                            <Button
                                type="button"
                                variant="secondary"
                                class="h-14 text-xl font-semibold"
                                @click="key('0')"
                                >0</Button
                            >
                            <Button type="submit" class="h-14">Go</Button>
                        </div>
                    </form>
                </template>
                <div v-else class="space-y-3 text-center" role="status">
                    <p class="text-3xl font-bold">{{ correct }} right!</p>
                    <p class="text-sm text-muted-foreground">
                        {{ wrong }} missed · longest streak {{ bestStreak }}
                    </p>
                    <p v-if="note" class="text-sm font-medium">{{ note }}</p>
                    <Button class="w-full" @click="begin">Go again</Button>
                </div>
            </template>
        </PageShell>
    </AppLayout>
</template>
