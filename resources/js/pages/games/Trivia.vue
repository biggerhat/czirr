<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CircleHelp, RotateCcw, Trophy } from '@lucide/vue';
import { computed, ref } from 'vue';
import MemberAvatar from '@/components/MemberAvatar.vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { confetti } from '@/lib/celebrate';
import type { BreadcrumbItem } from '@/types';

type Member = {
    id: number;
    name: string;
    color: string | null;
    avatar_url: string | null;
};
type Question = {
    question: string;
    category: string;
    difficulty: 'easy' | 'medium' | 'hard';
    answers: string[];
    correct: number;
};

defineProps<{
    members: Member[];
    categories: { id: number; name: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Game night', href: '/games' },
    { title: 'Trivia' },
];

const POINTS = { easy: 1, medium: 2, hard: 3 } as const;

// ── setup ───────────────────────────────────────────────────────────────────
const picked = ref<number[]>([]);
const category = ref<number | ''>('');
const difficulty = ref<'' | 'easy' | 'medium' | 'hard'>('');
const amount = ref(10);
const loading = ref(false);
const error = ref('');

// ── the game ────────────────────────────────────────────────────────────────
const questions = ref<Question[]>([]);
const players = ref<{ name: string; member: Member | null; score: number }[]>(
    [],
);
const index = ref(0);
const chosen = ref<number | null>(null);
const finished = ref(false);

const current = computed(() => questions.value[index.value]);
const player = computed(
    () => players.value[index.value % players.value.length],
);
const ranking = computed(() =>
    [...players.value].sort((a, b) => b.score - a.score),
);
const winners = computed(() => {
    const top = ranking.value[0]?.score ?? 0;

    return ranking.value.filter((p) => p.score === top);
});

function toggle(id: number) {
    picked.value = picked.value.includes(id)
        ? picked.value.filter((x) => x !== id)
        : [...picked.value, id];
}

async function start(allMembers: Member[]) {
    loading.value = true;
    error.value = '';
    const q = new URLSearchParams({ amount: String(amount.value) });
    if (category.value !== '') q.set('category', String(category.value));
    if (difficulty.value) q.set('difficulty', difficulty.value);
    const res = await fetch(`/games/trivia/questions?${q}`, {
        headers: { Accept: 'application/json' },
    }).catch(() => null);
    const data = res ? await res.json().catch(() => null) : null;
    loading.value = false;
    if (!res?.ok || !data?.questions?.length) {
        error.value =
            data?.message ??
            "Couldn't get questions. Check your connection and try again.";

        return;
    }
    const chosenMembers = allMembers.filter((m) => picked.value.includes(m.id));
    players.value = chosenMembers.length
        ? chosenMembers.map((m) => ({ name: m.name, member: m, score: 0 }))
        : [{ name: 'Family', member: null, score: 0 }];
    questions.value = data.questions;
    index.value = 0;
    chosen.value = null;
    finished.value = false;
}

function answer(i: number) {
    if (chosen.value !== null || !current.value) return;
    chosen.value = i;
    if (i === current.value.correct) {
        player.value.score += POINTS[current.value.difficulty];
    }
}

function next() {
    if (index.value + 1 >= questions.value.length) {
        finished.value = true;
        if (ranking.value[0]?.score) confetti();

        return;
    }
    index.value++;
    chosen.value = null;
}

function reset() {
    questions.value = [];
    finished.value = false;
}

const playing = computed(() => questions.value.length > 0 && !finished.value);
</script>

<template>
    <Head title="Trivia" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="sm" section="games">
            <h1
                class="flex items-center gap-2 text-2xl font-semibold tracking-tight"
            >
                <CircleHelp class="size-6 text-primary" /> Trivia
            </h1>

            <!-- Setup -->
            <form
                v-if="!questions.length"
                class="mt-4 space-y-4 rounded-2xl border bg-card p-4 shadow-card"
                @submit.prevent="start(members)"
            >
                <fieldset v-if="members.length" class="space-y-2">
                    <legend class="text-sm font-medium">
                        Who's playing?
                        <span class="font-normal text-muted-foreground"
                            >(none picked = everyone together)</span
                        >
                    </legend>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="m in members"
                            :key="m.id"
                            type="button"
                            class="flex items-center gap-2 rounded-full border px-3 py-1.5 text-sm"
                            :class="
                                picked.includes(m.id)
                                    ? 'border-primary bg-primary/10 font-medium text-primary'
                                    : 'bg-background'
                            "
                            :aria-pressed="picked.includes(m.id)"
                            @click="toggle(m.id)"
                        >
                            <MemberAvatar
                                :name="m.name"
                                :color="m.color"
                                :src="m.avatar_url"
                                size="sm"
                            />
                            {{ m.name }}
                        </button>
                    </div>
                </fieldset>

                <div class="grid grid-cols-2 gap-3">
                    <label
                        class="col-span-2 block space-y-1 text-sm font-medium"
                    >
                        Topic
                        <select
                            v-model="category"
                            class="block h-10 w-full rounded-md border bg-background px-2"
                        >
                            <option value="">Anything</option>
                            <option
                                v-for="c in categories"
                                :key="c.id"
                                :value="c.id"
                            >
                                {{ c.name }}
                            </option>
                        </select>
                    </label>
                    <label class="block space-y-1 text-sm font-medium">
                        Difficulty
                        <select
                            v-model="difficulty"
                            class="block h-10 w-full rounded-md border bg-background px-2"
                        >
                            <option value="">Mixed</option>
                            <option value="easy">Easy</option>
                            <option value="medium">Medium</option>
                            <option value="hard">Hard</option>
                        </select>
                    </label>
                    <label class="block space-y-1 text-sm font-medium">
                        Questions
                        <select
                            v-model.number="amount"
                            class="block h-10 w-full rounded-md border bg-background px-2"
                        >
                            <option :value="5">5</option>
                            <option :value="10">10</option>
                            <option :value="15">15</option>
                            <option :value="20">20</option>
                        </select>
                    </label>
                </div>

                <p v-if="error" class="text-sm text-destructive" role="alert">
                    {{ error }}
                </p>
                <Button type="submit" class="w-full" :disabled="loading">
                    {{ loading ? 'Getting questions…' : 'Start the quiz' }}
                </Button>
                <p class="text-xs text-muted-foreground">
                    Questions come from the free Open Trivia Database. Only your
                    topic choice is sent. Harder questions score more (1, 2 or 3
                    points).
                </p>
            </form>

            <!-- A question -->
            <section
                v-else-if="playing && current"
                class="mt-4 space-y-3"
                aria-label="Question"
            >
                <div
                    class="flex items-center justify-between text-sm text-muted-foreground"
                >
                    <span
                        >Question {{ index + 1 }} of
                        {{ questions.length }}</span
                    >
                    <span class="capitalize"
                        >{{ current.difficulty }} ·
                        {{ POINTS[current.difficulty] }} pt</span
                    >
                </div>
                <p class="flex items-center gap-2 text-sm font-medium">
                    <MemberAvatar
                        v-if="player.member"
                        :name="player.member.name"
                        :color="player.member.color"
                        :src="player.member.avatar_url"
                        size="sm"
                    />
                    {{ player.name }}'s turn
                </p>
                <div class="rounded-2xl border bg-card p-4 shadow-card">
                    <p class="text-xs text-muted-foreground">
                        {{ current.category }}
                    </p>
                    <h2 class="mt-1 text-lg font-semibold">
                        {{ current.question }}
                    </h2>
                </div>
                <ul class="space-y-2">
                    <li v-for="(a, i) in current.answers" :key="i">
                        <button
                            type="button"
                            class="flex min-h-12 w-full items-center rounded-xl border px-4 py-2 text-left text-base"
                            :class="[
                                chosen === null
                                    ? 'bg-card hover:bg-muted/50'
                                    : i === current.correct
                                      ? 'border-success bg-success/10 font-medium'
                                      : i === chosen
                                        ? 'border-destructive bg-destructive/10'
                                        : 'bg-card opacity-60',
                            ]"
                            :disabled="chosen !== null"
                            @click="answer(i)"
                        >
                            {{ a }}
                            <span
                                v-if="chosen !== null && i === current.correct"
                                class="sr-only"
                                >(correct answer)</span
                            >
                        </button>
                    </li>
                </ul>
                <div
                    v-if="chosen !== null"
                    class="space-y-2"
                    aria-live="polite"
                >
                    <p
                        class="text-sm font-medium"
                        :class="
                            chosen === current.correct
                                ? 'text-success'
                                : 'text-destructive'
                        "
                    >
                        {{
                            chosen === current.correct
                                ? `Correct! +${POINTS[current.difficulty]}`
                                : 'Not quite.'
                        }}
                    </p>
                    <Button class="w-full" @click="next">
                        {{
                            index + 1 >= questions.length
                                ? 'See the results'
                                : 'Next question'
                        }}
                    </Button>
                </div>
                <ul
                    v-if="players.length > 1"
                    class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground"
                    aria-label="Scores so far"
                >
                    <li v-for="p in players" :key="p.name">
                        {{ p.name }}: {{ p.score }}
                    </li>
                </ul>
            </section>

            <!-- Results -->
            <section
                v-else
                class="mt-4 space-y-3 rounded-2xl border bg-card p-4 shadow-card"
                aria-label="Results"
            >
                <h2 class="flex items-center gap-2 text-lg font-semibold">
                    <Trophy class="size-5 text-primary" />
                    {{
                        players.length === 1
                            ? `You scored ${players[0].score}`
                            : winners.length > 1
                              ? "It's a tie!"
                              : `${winners[0].name} wins!`
                    }}
                </h2>
                <ol v-if="players.length > 1" class="space-y-1">
                    <li
                        v-for="(p, i) in ranking"
                        :key="p.name"
                        class="flex items-center justify-between rounded-lg bg-muted/40 px-3 py-2"
                    >
                        <span class="flex items-center gap-2">
                            {{ i + 1 }}.
                            <MemberAvatar
                                v-if="p.member"
                                :name="p.member.name"
                                :color="p.member.color"
                                :src="p.member.avatar_url"
                                size="sm"
                            />
                            {{ p.name }}
                        </span>
                        <span class="font-semibold">{{ p.score }}</span>
                    </li>
                </ol>
                <div class="flex gap-2">
                    <Button class="flex-1" @click="start(members)">
                        <RotateCcw class="mr-1 size-4" /> Play again
                    </Button>
                    <Button variant="outline" class="flex-1" @click="reset">
                        Change settings
                    </Button>
                </div>
                <p v-if="error" class="text-sm text-destructive" role="alert">
                    {{ error }}
                </p>
            </section>
        </PageShell>
    </AppLayout>
</template>
