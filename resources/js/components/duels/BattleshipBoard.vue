<script setup lang="ts">
const props = defineProps<{
    view: {
        fleet: (number | null)[];
        incoming: (number | null)[];
        shots: (number | null)[];
        sunk: number[];
        enemy: (number | null)[] | null;
    };
    myTurn: boolean;
}>();
const emit = defineEmits<{ move: [move: number] }>();

const name = (i: number) =>
    `Row ${Math.floor(i / 8) + 1}, column ${(i % 8) + 1}`;

function enemyState(i: number) {
    const shot = props.view.shots[i];
    if (shot === 2) return 'hit';
    if (shot === 1) return 'miss';
    return props.view.enemy && props.view.enemy[i] !== null ? 'ship' : 'water';
}
function mineState(i: number) {
    const shot = props.view.incoming[i];
    const ship = props.view.fleet[i] !== null;
    if (shot === 2) return 'hit';
    if (shot === 1) return 'miss';
    return ship ? 'ship' : 'water';
}
const cell: Record<string, string> = {
    water: 'bg-sky-100 dark:bg-sky-950',
    miss: 'bg-sky-200 dark:bg-sky-900',
    ship: 'bg-slate-500',
    hit: 'bg-red-500',
};
const word: Record<string, string> = {
    water: 'water',
    miss: 'miss',
    ship: 'ship',
    hit: 'hit',
};
</script>

<template>
    <div class="space-y-4">
        <section>
            <h2 class="mb-1 text-sm font-semibold">
                Enemy waters
                <span class="font-normal text-muted-foreground">
                    · tap a square to fire
                </span>
            </h2>
            <div
                class="grid grid-cols-8 gap-0.5 rounded-lg bg-border p-0.5"
                role="group"
                aria-label="Enemy waters"
            >
                <button
                    v-for="i in 64"
                    :key="i"
                    type="button"
                    class="flex aspect-square items-center justify-center text-sm font-bold disabled:cursor-default"
                    :class="cell[enemyState(i - 1)]"
                    :disabled="!myTurn || view.shots[i - 1] !== null"
                    :aria-label="`${name(i - 1)}: ${word[enemyState(i - 1)]}`"
                    @click="emit('move', i - 1)"
                >
                    <span v-if="enemyState(i - 1) === 'hit'" aria-hidden="true"
                        >✕</span
                    >
                    <span
                        v-else-if="enemyState(i - 1) === 'miss'"
                        aria-hidden="true"
                        >•</span
                    >
                </button>
            </div>
            <p class="mt-1 text-xs text-muted-foreground">
                Ships sunk: {{ view.sunk.length }} of 5{{
                    view.sunk.length
                        ? ' (length ' + view.sunk.join(', ') + ')'
                        : ''
                }}
            </p>
        </section>
        <section>
            <h2 class="mb-1 text-sm font-semibold">Your fleet</h2>
            <div
                class="grid grid-cols-8 gap-0.5 rounded-lg bg-border p-0.5"
                role="group"
                aria-label="Your fleet"
            >
                <div
                    v-for="i in 64"
                    :key="i"
                    class="flex aspect-square items-center justify-center text-xs font-bold"
                    :class="cell[mineState(i - 1)]"
                    role="img"
                    :aria-label="`${name(i - 1)}: ${word[mineState(i - 1)]}`"
                >
                    <span v-if="mineState(i - 1) === 'hit'" aria-hidden="true"
                        >✕</span
                    >
                    <span
                        v-else-if="mineState(i - 1) === 'miss'"
                        aria-hidden="true"
                        >•</span
                    >
                </div>
            </div>
        </section>
    </div>
</template>
