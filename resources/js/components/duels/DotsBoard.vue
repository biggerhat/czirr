<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    /** 40 edges then 16 boxes */
    board: (number | null)[];
    n: number;
    mark: 1 | 2;
    myTurn: boolean;
}>();
const emit = defineEmits<{ move: [move: number] }>();

const size = computed(() => 2 * props.n + 1);
const verticals = computed(() => props.n * (props.n + 1));
const edges = computed(() => 2 * props.n * (props.n + 1));

type Cell =
    | { kind: 'dot' }
    | { kind: 'edge'; index: number; horizontal: boolean }
    | { kind: 'box'; index: number };

const cells = computed<Cell[]>(() => {
    const out: Cell[] = [];
    for (let r = 0; r < size.value; r++) {
        for (let c = 0; c < size.value; c++) {
            if (r % 2 === 0 && c % 2 === 0) out.push({ kind: 'dot' });
            else if (r % 2 === 0)
                out.push({
                    kind: 'edge',
                    horizontal: true,
                    index: (r / 2) * props.n + (c - 1) / 2,
                });
            else if (c % 2 === 0)
                out.push({
                    kind: 'edge',
                    horizontal: false,
                    index:
                        verticals.value + ((r - 1) / 2) * (props.n + 1) + c / 2,
                });
            else
                out.push({
                    kind: 'box',
                    index: edges.value + ((r - 1) / 2) * props.n + (c - 1) / 2,
                });
        }
    }
    return out;
});

const track = computed(() => `repeat(${props.n}, 0.9rem 1fr) 0.9rem`);
const colour = (m: number | null) =>
    m === 1 ? 'bg-red-500' : m === 2 ? 'bg-yellow-400' : '';
const edgeName = (e: { index: number; horizontal: boolean }) =>
    `${e.horizontal ? 'Horizontal' : 'Vertical'} line ${e.index + 1}`;
const score = (m: number) =>
    props.board.slice(edges.value).filter((b) => b === m).length;
defineExpose({ score });
</script>

<template>
    <div>
        <div
            class="grid rounded-xl bg-card p-3"
            :style="{ gridTemplateColumns: track, gridTemplateRows: track }"
            role="group"
            aria-label="Dots and boxes board"
        >
            <template v-for="(cell, k) in cells" :key="k">
                <span
                    v-if="cell.kind === 'dot'"
                    class="size-3.5 self-center justify-self-center rounded-full bg-foreground"
                    aria-hidden="true"
                />
                <button
                    v-else-if="cell.kind === 'edge'"
                    type="button"
                    class="group flex items-center justify-center disabled:cursor-default"
                    :disabled="!myTurn || board[cell.index] !== null"
                    :aria-label="`${edgeName(cell)}${board[cell.index] ? ', drawn' : ''}`"
                    @click="emit('move', cell.index)"
                >
                    <span
                        class="rounded-full transition-colors"
                        :class="[
                            cell.horizontal ? 'h-2 w-full' : 'h-full w-2',
                            board[cell.index] !== null
                                ? colour(board[cell.index])
                                : myTurn
                                  ? 'bg-muted group-hover:bg-primary/40'
                                  : 'bg-muted',
                        ]"
                    />
                </button>
                <span
                    v-else
                    class="m-0.5 flex min-h-10 items-center justify-center rounded text-lg font-bold"
                    :class="
                        board[cell.index] !== null
                            ? colour(board[cell.index]) + ' text-black/70'
                            : ''
                    "
                    >{{
                        board[cell.index] === 1
                            ? '1'
                            : board[cell.index] === 2
                              ? '2'
                              : ''
                    }}</span
                >
            </template>
        </div>
        <p class="mt-2 flex justify-between text-sm font-medium tabular-nums">
            <span
                ><span class="text-destructive">●</span>
                {{ score(1) }} boxes</span
            >
            <span
                ><span class="text-warning">●</span> {{ score(2) }} boxes</span
            >
        </p>
    </div>
</template>
