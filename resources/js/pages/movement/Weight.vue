<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Lock, Trash2 } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import { kgToLb, lbToKg } from '@/lib/growth';
import type { Units } from '@/lib/growth';
import type { BreadcrumbItem } from '@/types';

type Entry = { id: number; on: string; kg: number };

const props = defineProps<{ today: string; entries: Entry[] }>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Chores', href: '/chores' },
    { title: 'Movement', href: '/movement' },
    { title: 'My weight' },
];
const { confirm } = useConfirm();

// Same per-device choice the Growth page uses.
const units = ref<Units>('imperial');
onMounted(() => {
    if (localStorage.getItem('growth-units') === 'metric')
        units.value = 'metric';
});
function setUnits(u: Units) {
    units.value = u;
    localStorage.setItem('growth-units', u);
}
const unit = computed(() => (units.value === 'metric' ? 'kg' : 'lb'));
const show = (kg: number) =>
    Math.round((units.value === 'metric' ? kg : kgToLb(kg)) * 10) / 10;
const fmt = (d: string) =>
    new Date(`${d}T12:00:00`).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });

const date = ref(props.today);
const value = ref<number | string>('');
const message = ref<string | null>(null);
const busy = ref(false);

async function save() {
    if (!value.value) return;
    busy.value = true;
    message.value = null;
    const entered = Number(value.value);
    const kg = units.value === 'metric' ? entered : lbToKg(entered);
    const res = await api('POST', '/my-weight', {
        weighed_on: date.value,
        weight_kg: Math.round(kg * 100) / 100,
    });
    busy.value = false;
    if (!res.ok) {
        message.value = res.message ?? 'That did not save. Check the numbers.';

        return;
    }
    value.value = '';
    router.reload({ only: ['entries'] });
}

async function remove(e: Entry) {
    if (!(await confirm(`Delete the ${fmt(e.on)} entry?`))) return;
    const res = await api('DELETE', `/my-weight/${e.id}`, undefined, {
        toast: 'Deleted',
    });
    if (res.ok) router.reload({ only: ['entries'] });
}

// A plain trend line for the last 90 days of entries. No goal line, no colours that judge a direction.
const recent = computed(() =>
    props.entries
        .filter((e) => e.on >= daysAgo(90))
        .slice()
        .reverse(),
);
function daysAgo(n: number) {
    const d = new Date(`${props.today}T12:00:00`);
    d.setDate(d.getDate() - n);

    return d.toISOString().slice(0, 10);
}
const chart = computed(() => {
    const pts = recent.value;
    if (pts.length < 2) return null;
    const W = 320;
    const H = 120;
    const pad = 8;
    const t = (d: string) => new Date(`${d}T12:00:00`).getTime();
    const t0 = t(pts[0].on);
    const t1 = t(pts[pts.length - 1].on);
    const vals = pts.map((p) => show(p.kg));
    const lo = Math.min(...vals);
    const hi = Math.max(...vals);
    const span = hi - lo || 1;
    const path = pts
        .map((p, i) => {
            const x = pad + ((t(p.on) - t0) / (t1 - t0 || 1)) * (W - pad * 2);
            const y = H - pad - ((vals[i] - lo) / span) * (H - pad * 2);

            return `${i ? 'L' : 'M'}${x.toFixed(1)},${y.toFixed(1)}`;
        })
        .join(' ');

    return { W, H, path, lo, hi, from: pts[0].on, to: pts[pts.length - 1].on };
});
</script>

<template>
    <Head title="My weight" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="md" section="chores">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">My weight</h1>
                <p
                    class="mt-1 flex items-start gap-1.5 text-sm text-muted-foreground"
                >
                    <Lock class="mt-0.5 size-3.5 shrink-0" />
                    Only you can see this. It isn't shared with the family, the
                    recap or search, and the numbers are stored encrypted. There
                    are no goals or targets here, just your own log.
                </p>
            </div>

            <section
                class="space-y-3 rounded-2xl border bg-card p-4 shadow-card"
                aria-labelledby="add-weight"
            >
                <div class="flex items-center justify-between gap-2">
                    <h2 id="add-weight" class="font-semibold">Add an entry</h2>
                    <div
                        role="group"
                        aria-label="Units"
                        class="inline-flex rounded-lg border p-0.5 text-sm"
                    >
                        <button
                            v-for="u in ['imperial', 'metric'] as const"
                            :key="u"
                            type="button"
                            :aria-pressed="units === u"
                            class="rounded-md px-2.5 py-1"
                            :class="
                                units === u
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground'
                            "
                            @click="setUnits(u)"
                        >
                            {{ u === 'metric' ? 'kg' : 'lb' }}
                        </button>
                    </div>
                </div>
                <div class="flex flex-wrap items-end gap-3">
                    <div class="space-y-1.5">
                        <Label for="w-date">Date</Label>
                        <Input
                            id="w-date"
                            v-model="date"
                            type="date"
                            :max="today"
                        />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="w-val">Weight ({{ unit }})</Label>
                        <Input
                            id="w-val"
                            v-model.number="value"
                            type="number"
                            step="0.1"
                            min="1"
                            class="w-28"
                        />
                    </div>
                    <Button :disabled="busy || !value" @click="save"
                        >Save</Button
                    >
                </div>
                <p v-if="message" role="alert" class="text-sm text-destructive">
                    {{ message }}
                </p>
                <p class="text-xs text-muted-foreground">
                    One entry a day: saving again for the same day replaces it.
                </p>
            </section>

            <EmptyState
                v-if="!entries.length"
                :icon="Lock"
                title="Nothing logged yet"
                description="Add an entry whenever you like. Only you will ever see it."
            />
            <template v-else>
                <section
                    v-if="chart"
                    class="rounded-2xl border bg-card p-4 shadow-card"
                    aria-labelledby="trend"
                >
                    <h2 id="trend" class="mb-2 font-semibold">Last 90 days</h2>
                    <svg
                        :viewBox="`0 0 ${chart.W} ${chart.H}`"
                        class="h-32 w-full text-primary"
                        role="img"
                        :aria-label="`Weight from ${chart.lo} to ${chart.hi} ${unit} between ${fmt(chart.from)} and ${fmt(chart.to)}`"
                    >
                        <path
                            :d="chart.path"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        />
                    </svg>
                    <p class="text-xs text-muted-foreground">
                        {{ chart.lo }}–{{ chart.hi }} {{ unit }} ·
                        {{ fmt(chart.from) }} to {{ fmt(chart.to) }}
                    </p>
                </section>

                <ul class="space-y-2">
                    <li
                        v-for="e in entries.slice(0, 60)"
                        :key="e.id"
                        class="flex items-center justify-between gap-3 rounded-2xl border bg-card p-3 shadow-card"
                    >
                        <div>
                            <p class="font-medium">
                                {{ show(e.kg) }} {{ unit }}
                            </p>
                            <p class="text-sm text-muted-foreground">
                                {{ fmt(e.on) }}
                            </p>
                        </div>
                        <Button
                            variant="ghost"
                            size="icon"
                            :aria-label="`Delete ${fmt(e.on)} entry`"
                            @click="remove(e)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </li>
                </ul>
            </template>
        </PageShell>
    </AppLayout>
</template>
