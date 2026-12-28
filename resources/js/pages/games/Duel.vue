<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import BattleshipBoard from '@/components/duels/BattleshipBoard.vue';
import CheckersBoard from '@/components/duels/CheckersBoard.vue';
import DotsBoard from '@/components/duels/DotsBoard.vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';

const { confirm: ask } = useConfirm();

type Kind = 'tictactoe' | 'connect4' | 'checkers' | 'dots' | 'battleship';
const TITLES: Record<Kind, string> = {
    tictactoe: 'Tic-tac-toe',
    connect4: 'Connect Four',
    checkers: 'Checkers',
    dots: 'Dots & boxes',
    battleship: 'Battleship',
};

const props = defineProps<{
    game: {
        id: number;
        kind: Kind;
        board: (number | null)[];
        view: {
            fleet: (number | null)[];
            incoming: (number | null)[];
            shots: (number | null)[];
            sunk: number[];
            enemy: (number | null)[] | null;
        } | null;
        legal: number[];
        my_mark: 1 | 2;
        cols: number;
        status: 'active' | 'won' | 'draw';
        player_one: { id: number; name: string };
        player_two: { id: number; name: string };
        current_turn_user_id: number | null;
        winner_id: number | null;
    };
    currentUserId: number;
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Game night', href: '/games' },
    { title: 'Duels', href: '/games/duels' },
    { title: TITLES[props.game.kind] },
]);

const page = usePage();
const error = ref<string | null>(null);
const myTurn = computed(
    () =>
        props.game.status === 'active' &&
        props.game.current_turn_user_id === props.currentUserId,
);

const status = computed(() => {
    const g = props.game;
    if (g.status === 'draw') return "It's a draw";
    if (g.status === 'won')
        return g.winner_id === props.currentUserId
            ? 'You won! 🎉'
            : `${g.winner_id === g.player_one.id ? g.player_one.name : g.player_two.name} won`;
    return myTurn.value ? 'Your turn' : 'Waiting for the other player…';
});

const markClass = (m: number | null) =>
    m === 1
        ? 'bg-red-500 text-white'
        : m === 2
          ? 'bg-yellow-400 text-black'
          : 'bg-muted';
const mark = (m: number | null) =>
    props.game.kind === 'tictactoe' ? (m === 1 ? 'X' : m === 2 ? 'O' : '') : '';

async function play(index: number) {
    if (!myTurn.value) return;
    error.value = null;
    const move =
        props.game.kind === 'connect4' ? index % props.game.cols : index;
    await send(move);
}

async function send(move: number) {
    if (!myTurn.value) return;
    error.value = null;
    const res = await api('POST', `/games/duels/${props.game.id}/move`, {
        move,
    });
    if (res.ok) router.reload({ only: ['game'] });
    else error.value = res.message ?? 'That move is not allowed.';
}

async function remove() {
    if (!(await ask('Delete this game?'))) return;
    if (
        (
            await api('DELETE', `/games/duels/${props.game.id}`, undefined, {
                toast: 'Deleted',
            })
        ).ok
    )
        router.visit('/games/duels');
}

let timer: ReturnType<typeof setInterval> | null = null;
onMounted(() => {
    timer = setInterval(() => {
        if (
            !page.props.realtime &&
            !myTurn.value &&
            props.game.status === 'active' &&
            !document.hidden
        )
            router.reload({ only: ['game'] });
    }, 4000);
});
onBeforeUnmount(() => timer && clearInterval(timer));
</script>

<template>
    <Head :title="TITLES[game.kind]" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="sm">
            <h1 class="text-2xl font-semibold tracking-tight">
                {{ game.player_one.name }}
                <span class="text-destructive">●</span> vs
                {{ game.player_two.name }}
                <span class="text-warning">●</span>
            </h1>
            <p class="text-sm font-medium" role="status">{{ status }}</p>
            <CheckersBoard
                v-if="game.kind === 'checkers'"
                :board="game.board"
                :legal="game.legal"
                :mark="game.my_mark"
                :my-turn="myTurn"
                @move="send"
            />
            <DotsBoard
                v-else-if="game.kind === 'dots'"
                :board="game.board"
                :n="game.cols"
                :mark="game.my_mark"
                :my-turn="myTurn"
                @move="send"
            />
            <BattleshipBoard
                v-else-if="game.kind === 'battleship' && game.view"
                :view="game.view"
                :my-turn="myTurn"
                @move="send"
            />
            <div
                v-else
                class="grid gap-1.5 rounded-xl bg-blue-700 p-2"
                :class="game.kind === 'tictactoe' ? 'bg-slate-700' : ''"
                :style="{
                    gridTemplateColumns: `repeat(${game.cols}, minmax(0, 1fr))`,
                }"
            >
                <button
                    v-for="(m, i) in game.board"
                    :key="i"
                    type="button"
                    class="flex aspect-square items-center justify-center text-2xl font-bold disabled:cursor-default"
                    :class="[
                        markClass(m),
                        game.kind === 'connect4'
                            ? 'rounded-full'
                            : 'rounded-md',
                    ]"
                    :disabled="!myTurn"
                    :aria-label="
                        game.kind === 'connect4'
                            ? `Drop in column ${(i % game.cols) + 1}`
                            : `Square ${i + 1}${m ? ' taken' : ''}`
                    "
                    @click="play(i)"
                >
                    {{ mark(m) }}
                </button>
            </div>
            <p v-if="error" class="text-sm text-destructive">
                {{ error }}
            </p>
            <Button
                variant="ghost"
                size="sm"
                class="self-start text-muted-foreground hover:text-destructive"
                @click="remove"
                ><Trash2 class="size-4" /> Delete game</Button
            >
        </PageShell>
    </AppLayout>
</template>
