<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { RotateCcw } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { confetti } from '@/lib/celebrate';
import { HUNTS, SIZES, bingos, card } from '@/lib/scavenger';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Game night', href: '/games' },
    { title: 'Scavenger bingo' },
];

// the card is the same for the whole family on a given (local) day
const today = new Date().toLocaleDateString('en-CA');
const huntId = ref(HUNTS[0].id);
const n = ref(4);
const found = ref<boolean[]>([]);
const celebrated = ref(0);
const key = computed(() => `scavenger-${today}-${huntId.value}-${n.value}`);
const items = computed(() => card(huntId.value, n.value, today));
const lineCount = computed(() => bingos(n.value, found.value).length);
const winning = computed(() => new Set(bingos(n.value, found.value).flat()));
const count = computed(() => found.value.filter(Boolean).length);
const blackout = computed(() => count.value === n.value * n.value);

function load() {
    try {
        const saved = JSON.parse(localStorage.getItem(key.value) ?? 'null');
        found.value =
            Array.isArray(saved) && saved.length === n.value * n.value
                ? saved
                : new Array(n.value * n.value).fill(false);
    } catch {
        found.value = new Array(n.value * n.value).fill(false);
    }
    celebrated.value = lineCount.value;
}
load();
watch(key, load);

function toggle(i: number) {
    found.value[i] = !found.value[i];
    try {
        localStorage.setItem(key.value, JSON.stringify(found.value));
    } catch {
        /* storage unavailable */
    }
    if (lineCount.value > celebrated.value) confetti();
    celebrated.value = lineCount.value;
}

function clear() {
    found.value = new Array(n.value * n.value).fill(false);
    celebrated.value = 0;
    try {
        localStorage.removeItem(key.value);
    } catch {
        /* storage unavailable */
    }
}
</script>

<template>
    <Head title="Scavenger bingo" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="md" section="games">
            <h1 class="text-2xl font-semibold tracking-tight">
                Scavenger bingo
            </h1>
            <p class="text-sm text-muted-foreground">
                Today's card is the same for everyone in the family. Tap each
                thing when you find it. Get a whole row, column or diagonal for
                a bingo.
            </p>

            <div class="grid grid-cols-2 gap-2" role="group" aria-label="Hunt">
                <Button
                    v-for="h in HUNTS"
                    :key="h.id"
                    size="sm"
                    :variant="huntId === h.id ? 'default' : 'outline'"
                    :aria-pressed="huntId === h.id"
                    @click="huntId = h.id"
                    >{{ h.label }}</Button
                >
            </div>
            <div class="grid grid-cols-3 gap-2" role="group" aria-label="Size">
                <Button
                    v-for="s in SIZES"
                    :key="s.n"
                    size="sm"
                    :variant="n === s.n ? 'default' : 'outline'"
                    :aria-pressed="n === s.n"
                    @click="n = s.n"
                    >{{ s.label }}</Button
                >
            </div>

            <p class="text-sm font-medium" role="status">
                <template v-if="blackout">Every square found. 🎉</template>
                <template v-else
                    >{{ count }} of {{ n * n }} found{{
                        lineCount
                            ? ` · ${lineCount} bingo${lineCount === 1 ? '' : 's'}!`
                            : ''
                    }}</template
                >
            </p>

            <div
                class="grid gap-1.5"
                :style="{ gridTemplateColumns: `repeat(${n}, minmax(0, 1fr))` }"
                role="group"
                aria-label="Bingo card"
            >
                <button
                    v-for="(item, i) in items"
                    :key="`${huntId}-${n}-${i}`"
                    type="button"
                    class="flex aspect-square items-center justify-center rounded-lg border p-1 text-center leading-tight outline-offset-2"
                    :class="[
                        n >= 5
                            ? 'text-[0.7rem]'
                            : n === 4
                              ? 'text-xs'
                              : 'text-sm',
                        found[i]
                            ? winning.has(i)
                                ? 'border-success bg-success/20 font-semibold'
                                : 'border-primary bg-primary/15 font-medium'
                            : 'bg-card hover:bg-muted',
                    ]"
                    :aria-pressed="!!found[i]"
                    @click="toggle(i)"
                >
                    <span
                        :class="found[i] ? 'line-through decoration-2' : ''"
                        >{{ item }}</span
                    >
                </button>
            </div>

            <Button
                variant="outline"
                size="sm"
                class="self-start"
                @click="clear"
                ><RotateCcw class="size-4" /> Clear this card</Button
            >
            <p class="text-xs text-muted-foreground">
                A new card appears each day. Your ticks are saved on this
                device.
            </p>
        </PageShell>
    </AppLayout>
</template>
