<script setup lang="ts">
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    /** 64 cells + a 65th slot (the piece that must keep jumping) */
    board: (number | null)[];
    legal: number[];
    mark: 1 | 2;
    myTurn: boolean;
}>();
const emit = defineEmits<{ move: [move: number] }>();

const selected = ref<number | null>(null);
const flip = computed(() => props.mark === 2);
// player two sees the board turned round, so their pieces are nearest to them
const order = computed(() =>
    Array.from({ length: 64 }, (_, k) => (flip.value ? 63 - k : k)),
);

const fromSquares = computed(
    () => new Set(props.legal.map((m) => Math.floor(m / 64))),
);
const targets = computed(
    () =>
        new Set(
            props.legal
                .filter((m) => Math.floor(m / 64) === selected.value)
                .map((m) => m % 64),
        ),
);

watch(
    () => [props.board, props.legal],
    () => {
        const lock = props.board[64];
        selected.value = props.myTurn && lock != null ? lock : null;
    },
    { immediate: true },
);

function tap(i: number) {
    if (!props.myTurn) return;
    if (selected.value !== null && targets.value.has(i)) {
        emit('move', selected.value * 64 + i);
        selected.value = null;
    } else if (fromSquares.value.has(i) && props.board[64] == null) {
        selected.value = selected.value === i ? null : i;
    }
}

const owner = (v: number | null) => (v === null ? null : ((v - 1) % 2) + 1);
const label = (i: number) => {
    const v = props.board[i];
    const where = `row ${Math.floor(i / 8) + 1}, column ${(i % 8) + 1}`;
    if (v === null)
        return `${where}, empty${targets.value.has(i) ? ', you can move here' : ''}`;
    return `${where}, ${owner(v) === props.mark ? 'your' : 'their'} ${v >= 3 ? 'king' : 'piece'}${fromSquares.value.has(i) ? ', can move' : ''}`;
};
</script>

<template>
    <div
        class="grid grid-cols-8 overflow-hidden rounded-xl border-4 border-amber-900"
        role="group"
        aria-label="Checkers board"
    >
        <template v-for="i in order" :key="i">
            <button
                type="button"
                class="relative flex aspect-square items-center justify-center outline-offset-[-3px] focus-visible:outline-2 focus-visible:outline-primary"
                :class="[
                    (Math.floor(i / 8) + (i % 8)) % 2 === 1
                        ? 'bg-amber-800'
                        : 'bg-amber-100',
                    selected === i ? 'ring-4 ring-primary ring-inset' : '',
                ]"
                :disabled="
                    (Math.floor(i / 8) + (i % 8)) % 2 !== 1 ||
                    (!fromSquares.has(i) && !targets.has(i))
                "
                :aria-label="label(i)"
                @click="tap(i)"
            >
                <span
                    v-if="board[i] !== null"
                    class="flex size-4/5 items-center justify-center rounded-full border-2 text-sm font-bold shadow"
                    :class="
                        owner(board[i]) === 1
                            ? 'border-red-800 bg-red-500 text-white'
                            : 'border-neutral-950 bg-neutral-800 text-white'
                    "
                    aria-hidden="true"
                    >{{ (board[i] as number) >= 3 ? '♛' : '' }}</span
                >
                <span
                    v-else-if="targets.has(i)"
                    class="size-1/3 rounded-full bg-primary/70"
                    aria-hidden="true"
                />
            </button>
        </template>
    </div>
</template>
