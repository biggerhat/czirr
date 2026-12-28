<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Trophy } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatScore } from '@/lib/gameScores';
import type { BreadcrumbItem } from '@/types';

interface Game {
    id: string;
    label: string;
    better: 'lower' | 'higher';
    unit: string;
    levels: { id: string; label: string }[];
}
interface Row {
    player_id: number;
    name: string;
    best: number;
    plays: number;
    last_played: string;
}

const props = defineProps<{
    games: Game[];
    boards: Record<string, Row[]>;
    me: number;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Game night', href: '/games' },
    { title: 'Leaderboard' },
];

const withScores = (g: Game) =>
    g.levels.some((l) => props.boards[`${g.id}|${l.id}`]?.length);
const firstWithScores = props.games.find(withScores) ?? props.games[0];
const gameId = ref(firstWithScores.id);
const game = computed(() => props.games.find((g) => g.id === gameId.value)!);
const levelId = ref(
    firstWithScores.levels.find(
        (l) => props.boards[`${firstWithScores.id}|${l.id}`]?.length,
    )?.id ?? firstWithScores.levels[0].id,
);

function pick(id: string) {
    gameId.value = id;
    const g = game.value;
    levelId.value =
        g.levels.find((l) => props.boards[`${g.id}|${l.id}`]?.length)?.id ??
        g.levels[0].id;
}

const rows = computed(
    () => props.boards[`${gameId.value}|${levelId.value}`] ?? [],
);
const medal = (i: number) => ['🥇', '🥈', '🥉'][i] ?? `${i + 1}`;
</script>

<template>
    <Head title="Leaderboard" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="sm" section="games">
            <h1 class="text-2xl font-semibold tracking-tight">Leaderboard</h1>
            <p class="text-sm text-muted-foreground">
                Everyone's best in the family. Finish a game and your result
                lands here by itself.
            </p>

            <div class="grid grid-cols-3 gap-2" role="group" aria-label="Game">
                <Button
                    v-for="g in games"
                    :key="g.id"
                    size="sm"
                    :variant="gameId === g.id ? 'default' : 'outline'"
                    :aria-pressed="gameId === g.id"
                    @click="pick(g.id)"
                    >{{ g.label }}</Button
                >
            </div>
            <div
                v-if="game.levels.length > 1"
                class="flex flex-wrap gap-2"
                role="group"
                aria-label="Level"
            >
                <Button
                    v-for="l in game.levels"
                    :key="l.id"
                    size="sm"
                    :variant="levelId === l.id ? 'secondary' : 'ghost'"
                    :aria-pressed="levelId === l.id"
                    @click="levelId = l.id"
                    >{{ l.label }}</Button
                >
            </div>

            <ol v-if="rows.length" class="divide-y rounded-lg border">
                <li
                    v-for="(r, i) in rows"
                    :key="r.player_id"
                    class="flex items-center gap-3 px-3 py-3"
                    :class="r.player_id === me ? 'bg-primary/10' : ''"
                >
                    <span
                        class="w-8 text-center text-lg tabular-nums"
                        :aria-label="`Place ${i + 1}`"
                        >{{ medal(i) }}</span
                    >
                    <span class="min-w-0 flex-1">
                        <span class="block truncate font-medium"
                            >{{ r.name
                            }}<span
                                v-if="r.player_id === me"
                                class="text-muted-foreground"
                            >
                                (you)</span
                            ></span
                        >
                        <span class="text-xs text-muted-foreground"
                            >{{ r.plays }}
                            {{ r.plays === 1 ? 'game' : 'games' }} · last
                            {{ r.last_played }}</span
                        >
                    </span>
                    <span class="text-lg font-semibold tabular-nums">{{
                        formatScore(game.unit, r.best)
                    }}</span>
                </li>
            </ol>
            <EmptyState
                v-else
                :icon="Trophy"
                title="No scores yet"
                description="Be the first: finish a game and your result shows up here."
            />
            <p class="text-xs text-muted-foreground">
                {{
                    game.better === 'lower'
                        ? 'Lower is better.'
                        : 'Higher is better.'
                }}
                Only each person's best counts.
            </p>
        </PageShell>
    </AppLayout>
</template>
