<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Check, Fingerprint, Flame, Grid3x3, Type } from '@lucide/vue';
import { computed } from 'vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { themeById } from '@/lib/caperThemes';
import { dailyTheme } from '@/lib/dailyPuzzles';
import { formatScore } from '@/lib/gameScores';
import type { BreadcrumbItem } from '@/types';

type Key = 'sudoku' | 'wordguess' | 'caper';
interface Finish {
    score: number | null;
    helped: boolean;
}
interface Player {
    id: number;
    name: string;
    streak: number;
    done: Partial<Record<Key, Finish>>;
}

const props = defineProps<{ date: string; players: Player[]; me: number }>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Game night', href: '/games' },
    { title: "Today's puzzles" },
];

const puzzles = computed(() => [
    {
        key: 'sudoku' as Key,
        title: 'Sudoku',
        detail: 'Easy',
        href: '/games/sudoku?today=1',
        icon: Grid3x3,
    },
    {
        key: 'wordguess' as Key,
        title: 'Word guess',
        detail: 'Five letters, six tries',
        href: '/games/wordguess',
        icon: Type,
    },
    {
        key: 'caper' as Key,
        title: 'Cold case',
        detail: themeById(dailyTheme(props.date)).label,
        href: '/games/caper?today=1',
        icon: Fingerprint,
    },
]);

const mine = computed(
    () => props.players.find((p) => p.id === props.me)?.done ?? {},
);

function result(key: Key, finish: Finish): string {
    if (finish.score === null) return 'missed it';
    const unit = key === 'wordguess' ? 'guesses' : 'time';
    const text = formatScore(unit, finish.score);
    return finish.helped ? `${text}, with help` : text;
}

const finishers = (key: Key) => props.players.filter((p) => p.done[key]);
</script>

<template>
    <Head title="Today's puzzles" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="sm" section="games">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    Today's puzzles
                </h1>
                <p class="text-sm text-muted-foreground">
                    The same three for the whole family, new every day.
                </p>
            </div>

            <ul class="space-y-3">
                <li
                    v-for="p in puzzles"
                    :key="p.key"
                    class="rounded-lg border bg-card p-4 shadow-card"
                >
                    <div class="flex items-center gap-3">
                        <component
                            :is="p.icon"
                            class="size-6 shrink-0 text-primary"
                            aria-hidden="true"
                        />
                        <div class="min-w-0 flex-1">
                            <h2 class="font-semibold">{{ p.title }}</h2>
                            <p class="text-sm text-muted-foreground">
                                {{ p.detail }}
                            </p>
                        </div>
                        <Button
                            as-child
                            class="h-10"
                            :variant="mine[p.key] ? 'outline' : 'default'"
                        >
                            <Link :href="p.href">
                                <Check v-if="mine[p.key]" class="size-4" />
                                {{ mine[p.key] ? 'Done' : 'Play' }}
                            </Link>
                        </Button>
                    </div>
                    <ul
                        v-if="finishers(p.key).length"
                        class="mt-3 space-y-1 border-t pt-2 text-sm"
                    >
                        <li
                            v-for="who in finishers(p.key)"
                            :key="who.id"
                            class="flex justify-between gap-2"
                        >
                            <span class="truncate">{{ who.name }}</span>
                            <span class="text-muted-foreground tabular-nums">{{
                                result(p.key, who.done[p.key]!)
                            }}</span>
                        </li>
                    </ul>
                    <p v-else class="mt-3 border-t pt-2 text-sm">
                        Nobody yet. Be the first.
                    </p>
                </li>
            </ul>

            <section>
                <h2 class="mb-2 font-display text-lg font-semibold">Streaks</h2>
                <ul class="space-y-1 text-sm">
                    <li
                        v-for="who in players"
                        :key="who.id"
                        class="flex items-center justify-between gap-2"
                    >
                        <span class="truncate">{{ who.name }}</span>
                        <span class="flex items-center gap-1 tabular-nums">
                            <Flame
                                v-if="who.streak"
                                class="size-4 text-warning"
                                aria-hidden="true"
                            />
                            {{ who.streak }}
                            {{ who.streak === 1 ? 'day' : 'days' }}
                        </span>
                    </li>
                </ul>
            </section>
        </PageShell>
    </AppLayout>
</template>
