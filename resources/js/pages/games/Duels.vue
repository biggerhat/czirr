<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Brain, Grid3x3, Swords } from '@lucide/vue';
import { ref } from 'vue';
import PageShell from '@/components/PageShell.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';

type Kind = 'tictactoe' | 'connect4' | 'checkers' | 'dots' | 'battleship';
const KINDS: { id: Kind; label: string }[] = [
    { id: 'connect4', label: 'Connect Four' },
    { id: 'tictactoe', label: 'Tic-tac-toe' },
    { id: 'checkers', label: 'Checkers' },
    { id: 'dots', label: 'Dots & boxes' },
    { id: 'battleship', label: 'Battleship' },
];

interface Duel {
    id: number;
    kind: Kind;
    status: 'active' | 'won' | 'draw';
    player_one: { id: number; name: string };
    player_two: { id: number; name: string };
    current_turn_user_id: number | null;
    winner_id: number | null;
}

const props = defineProps<{
    games: Duel[];
    opponents: { id: number; name: string }[];
    currentUserId: number;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Game night', href: '/games' },
    { title: 'Duels' },
];

const kind = ref<Kind>('connect4');
const opponent = ref<number | null>(props.opponents[0]?.id ?? null);
const error = ref<string | null>(null);

const label = (k: string) => KINDS.find((x) => x.id === k)?.label ?? k;
const other = (g: Duel) =>
    g.player_one.id === props.currentUserId ? g.player_two : g.player_one;
const state = (g: Duel) => {
    if (g.status === 'draw') return 'Draw';
    if (g.status === 'won')
        return g.winner_id === props.currentUserId ? 'You won' : 'You lost';
    return g.current_turn_user_id === props.currentUserId
        ? 'Your turn'
        : 'Their turn';
};

async function start() {
    if (!opponent.value) return;
    const res = await api<{ id: number }>('POST', '/games/duels', {
        kind: kind.value,
        opponent_id: opponent.value,
    });
    if (res.ok && res.data) router.visit(`/games/duels/${res.data.id}`);
    else error.value = res.message ?? 'Could not start the game.';
}
</script>

<template>
    <Head title="Duels" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg" section="games">
            <h1 class="text-2xl font-semibold tracking-tight">Duels</h1>
            <div class="flex flex-wrap gap-2 text-sm">
                <Link
                    href="/games"
                    class="rounded-md border px-3 py-1.5 hover:bg-muted"
                    ><Grid3x3 class="mr-1 inline size-4" />Scorekeeper</Link
                >
                <Link
                    href="/games/memory"
                    class="rounded-md border px-3 py-1.5 hover:bg-muted"
                    ><Brain class="mr-1 inline size-4" />Memory match</Link
                >
            </div>

            <Card>
                <CardHeader>
                    <CardTitle class="flex items-center gap-2 text-base"
                        ><Swords class="size-4" /> Challenge someone</CardTitle
                    >
                </CardHeader>
                <CardContent class="flex flex-col gap-3">
                    <div
                        class="flex flex-wrap gap-2"
                        role="group"
                        aria-label="Game"
                    >
                        <Button
                            v-for="k in KINDS"
                            :key="k.id"
                            size="sm"
                            :variant="kind === k.id ? 'default' : 'outline'"
                            :aria-pressed="kind === k.id"
                            @click="kind = k.id"
                            >{{ k.label }}</Button
                        >
                    </div>
                    <p
                        v-if="!opponents.length"
                        class="text-sm text-muted-foreground"
                    >
                        Link another family member to play against them.
                    </p>
                    <div v-else class="flex gap-2">
                        <select
                            v-model="opponent"
                            aria-label="Opponent"
                            class="h-9 flex-1 rounded-md border bg-background px-2 text-sm"
                        >
                            <option
                                v-for="o in opponents"
                                :key="o.id"
                                :value="o.id"
                            >
                                {{ o.name }}
                            </option>
                        </select>
                        <Button @click="start">Start</Button>
                    </div>
                    <p v-if="error" class="text-sm text-destructive">
                        {{ error }}
                    </p>
                </CardContent>
            </Card>

            <Link
                v-for="g in games"
                :key="g.id"
                :href="`/games/duels/${g.id}`"
                class="flex items-center justify-between rounded-xl border bg-card p-3 hover:bg-muted/50"
            >
                <span class="font-medium"
                    >{{ label(g.kind) }} vs {{ other(g).name }}</span
                >
                <Badge
                    :variant="g.status === 'active' ? 'default' : 'secondary'"
                    >{{ state(g) }}</Badge
                >
            </Link>
        </PageShell>
    </AppLayout>
</template>
