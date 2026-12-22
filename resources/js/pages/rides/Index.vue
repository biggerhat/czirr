<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Car, Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import PageShell from '@/components/PageShell.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useConfirm } from '@/composables/useConfirm';
import { toast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';

const { confirm: ask } = useConfirm();

type Occurrence = {
    ride_id: number;
    date: string;
    time: string;
    title: string;
    kind: 'dropoff' | 'pickup';
    place: string | null;
    rider: string | null;
    driver_member_id: number | null;
    driver: string | null;
    overridden: boolean;
};
type RideDef = {
    id: number;
    title: string;
    kind: 'dropoff' | 'pickup';
    day_of_week: number;
    time: string;
    rider_member_id: number | null;
    driver_member_id: number | null;
    place: string | null;
    notes: string | null;
    starts_on: string;
    ends_on: string | null;
};

const props = defineProps<{
    upcoming: Occurrence[];
    tally: { member_id: number; name: string; drives: number }[];
    rides: RideDef[];
    members: { id: number; name: string }[];
    myMemberId: number | null;
    today: string;
    can: { create: boolean; edit: boolean; delete: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Rides' }];
const DAYS = [
    'Sunday',
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
];
const reload = () => router.reload({ only: ['upcoming', 'rides'] });

const clock = (t: string) => {
    const [h, m] = t.split(':').map(Number);

    return new Date(2000, 0, 1, h, m).toLocaleTimeString([], {
        hour: 'numeric',
        minute: '2-digit',
    });
};
const dayLabel = (iso: string) => {
    if (iso === props.today) return 'Today';
    const d = new Date(`${iso}T00:00:00`);
    const t = new Date(`${props.today}T00:00:00`);
    t.setDate(t.getDate() + 1);
    if (d.getTime() === t.getTime()) return 'Tomorrow';

    return d.toLocaleDateString(undefined, {
        weekday: 'long',
        month: 'short',
        day: 'numeric',
    });
};

const byDate = computed(() => {
    const groups: { date: string; items: Occurrence[] }[] = [];
    for (const o of props.upcoming) {
        const g = groups.find((x) => x.date === o.date);
        if (g) g.items.push(o);
        else groups.push({ date: o.date, items: [o] });
    }

    return groups;
});

async function setDriver(o: Occurrence, id: number | null, reset = false) {
    const res = await api('PUT', `/rides/${o.ride_id}/driver`, {
        date: o.date,
        driver_member_id: id,
        reset,
    });
    if (res.ok) reload();
}
const onSelect = (o: Occurrence, e: Event) => {
    const v = (e.target as HTMLSelectElement).value;
    void setDriver(o, v === '' ? null : Number(v));
};

// ── add / edit a weekly ride ───────────────────────────────────────────────
const open = ref(false);
const editingId = ref<number | null>(null);
const form = ref({
    title: '',
    kind: 'pickup',
    day_of_week: 1,
    time: '15:30',
    rider_member_id: '',
    driver_member_id: '',
    place: '',
    notes: '',
    starts_on: '',
    ends_on: '',
});
const error = ref('');
const saving = ref(false);

function openNew() {
    editingId.value = null;
    form.value = {
        title: '',
        kind: 'pickup',
        day_of_week: 1,
        time: '15:30',
        rider_member_id: '',
        driver_member_id: '',
        place: '',
        notes: '',
        starts_on: props.today,
        ends_on: '',
    };
    error.value = '';
    open.value = true;
}
function openEdit(r: RideDef) {
    editingId.value = r.id;
    form.value = {
        title: r.title,
        kind: r.kind,
        day_of_week: r.day_of_week,
        time: r.time,
        rider_member_id: r.rider_member_id ? String(r.rider_member_id) : '',
        driver_member_id: r.driver_member_id ? String(r.driver_member_id) : '',
        place: r.place ?? '',
        notes: r.notes ?? '',
        starts_on: r.starts_on,
        ends_on: r.ends_on ?? '',
    };
    error.value = '';
    open.value = true;
}
async function save() {
    saving.value = true;
    error.value = '';
    const f = form.value;
    const body = {
        ...f,
        rider_member_id: f.rider_member_id ? Number(f.rider_member_id) : null,
        driver_member_id: f.driver_member_id
            ? Number(f.driver_member_id)
            : null,
        place: f.place || null,
        notes: f.notes || null,
        ends_on: f.ends_on || null,
    };
    const res = editingId.value
        ? await api('PUT', `/rides/${editingId.value}`, body)
        : await api('POST', '/rides', body);
    saving.value = false;
    if (res.ok) {
        toast.success('Saved');
        open.value = false;
        reload();
    } else
        error.value =
            res.message ?? 'Could not save — check the time and dates.';
}
async function remove(r: RideDef) {
    if (!(await ask(`Delete "${r.title}" and all its future rides?`))) return;
    if (
        (await api('DELETE', `/rides/${r.id}`, undefined, { toast: 'Deleted' }))
            .ok
    )
        reload();
}
const memberName = (id: number | null) =>
    props.members.find((m) => m.id === id)?.name ?? null;
</script>

<template>
    <Head title="Rides" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">Rides</h1>
                    <p class="text-sm text-muted-foreground">
                        Who's driving whom, the next two weeks. Swap a single
                        day without changing the weekly plan.
                    </p>
                </div>
                <Button v-if="can.create" @click="openNew"
                    ><Plus class="mr-1 size-4" /> Add weekly ride</Button
                >
            </div>

            <section
                v-if="tally.some((t) => t.drives > 0)"
                class="rounded-2xl border bg-card p-4 shadow-card"
                aria-labelledby="tally-heading"
            >
                <h2 id="tally-heading" class="text-sm font-semibold">
                    Who's been driving
                </h2>
                <p class="mb-3 text-xs text-muted-foreground">
                    Drives in the last 8 weeks, swaps included.
                </p>
                <ul class="space-y-2">
                    <li
                        v-for="t in tally"
                        :key="t.member_id"
                        class="flex items-center gap-3 text-sm"
                    >
                        <span class="w-24 shrink-0 truncate">{{ t.name }}</span>
                        <span
                            class="h-2 rounded-full bg-primary"
                            :style="{
                                width: `${(t.drives / Math.max(...tally.map((x) => x.drives))) * 100}%`,
                                minWidth: t.drives ? '0.5rem' : '0',
                            }"
                            aria-hidden="true"
                        />
                        <span
                            class="shrink-0 text-muted-foreground tabular-nums"
                            >{{ t.drives }}</span
                        >
                    </li>
                </ul>
            </section>

            <p
                v-if="upcoming.length === 0"
                class="text-sm text-muted-foreground"
            >
                No rides in the next two weeks.
            </p>

            <section
                v-for="g in byDate"
                :key="g.date"
                :aria-label="dayLabel(g.date)"
                class="space-y-2"
            >
                <h2
                    class="text-sm font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    {{ dayLabel(g.date) }}
                </h2>
                <ul class="divide-y rounded-lg border">
                    <li
                        v-for="o in g.items"
                        :key="`${o.ride_id}-${o.date}`"
                        class="flex flex-wrap items-center gap-3 p-3"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <Car
                                    class="size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <span class="font-medium"
                                    >{{ clock(o.time) }} · {{ o.title }}</span
                                >
                                <Badge variant="secondary">{{
                                    o.kind === 'pickup' ? 'Pick up' : 'Drop off'
                                }}</Badge>
                            </div>
                            <div class="text-sm text-muted-foreground">
                                <span v-if="o.rider">{{ o.rider }}</span>
                                <span v-if="o.place"> · {{ o.place }}</span>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <template v-if="can.edit">
                                <label
                                    class="sr-only"
                                    :for="`drv-${o.ride_id}-${o.date}`"
                                    >Driver for {{ o.title }} on
                                    {{ dayLabel(o.date) }}</label
                                >
                                <select
                                    :id="`drv-${o.ride_id}-${o.date}`"
                                    class="h-9 rounded-md border bg-background px-2 text-sm"
                                    :class="
                                        o.driver_member_id === null
                                            ? 'border-destructive text-destructive'
                                            : ''
                                    "
                                    :value="o.driver_member_id ?? ''"
                                    @change="onSelect(o, $event)"
                                >
                                    <option value="">Nobody yet</option>
                                    <option
                                        v-for="m in members"
                                        :key="m.id"
                                        :value="m.id"
                                    >
                                        {{ m.name }}
                                    </option>
                                </select>
                            </template>
                            <template v-else>
                                <span
                                    v-if="o.driver"
                                    class="text-sm font-medium"
                                    >{{ o.driver }} drives</span
                                >
                                <span
                                    v-else
                                    class="text-sm font-medium text-destructive"
                                    >Nobody yet</span
                                >
                                <Button
                                    v-if="
                                        myMemberId &&
                                        o.driver_member_id === null
                                    "
                                    size="sm"
                                    @click="setDriver(o, myMemberId)"
                                >
                                    I'll take it
                                </Button>
                                <Button
                                    v-else-if="
                                        myMemberId &&
                                        o.driver_member_id === myMemberId
                                    "
                                    size="sm"
                                    variant="outline"
                                    @click="setDriver(o, null)"
                                >
                                    Hand back
                                </Button>
                            </template>
                            <Badge v-if="o.overridden" variant="outline"
                                >swapped</Badge
                            >
                        </div>
                    </li>
                </ul>
            </section>

            <section
                v-if="rides.length"
                aria-labelledby="weekly-h"
                class="space-y-2"
            >
                <h2 id="weekly-h" class="text-lg font-semibold">Weekly plan</h2>
                <ul class="divide-y rounded-lg border">
                    <li
                        v-for="r in rides"
                        :key="r.id"
                        class="flex items-start gap-3 p-3"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="font-medium">{{ r.title }}</div>
                            <div class="text-sm text-muted-foreground">
                                {{ DAYS[r.day_of_week] }}s {{ clock(r.time) }} ·
                                {{
                                    r.kind === 'pickup' ? 'Pick up' : 'Drop off'
                                }}
                                <template v-if="memberName(r.rider_member_id)">
                                    {{
                                        memberName(r.rider_member_id)
                                    }}</template
                                >
                                · usually
                                {{
                                    memberName(r.driver_member_id) ??
                                    'nobody assigned'
                                }}
                            </div>
                        </div>
                        <div class="flex shrink-0">
                            <Button
                                v-if="can.edit"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Edit ${r.title}`"
                                @click="openEdit(r)"
                            >
                                <Pencil class="size-4" />
                            </Button>
                            <Button
                                v-if="can.delete"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Delete ${r.title}`"
                                @click="remove(r)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                    </li>
                </ul>
            </section>
        </PageShell>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle
                        >{{ editingId ? 'Edit' : 'New' }} weekly
                        ride</DialogTitle
                    >
                    <DialogDescription
                        >Repeats every week. The usual driver gets a reminder 30
                        minutes before.</DialogDescription
                    >
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="save">
                    <div class="space-y-1">
                        <Label for="rd-title">What</Label>
                        <Input
                            id="rd-title"
                            v-model="form.title"
                            required
                            maxlength="120"
                            placeholder="Soccer practice"
                        />
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div class="space-y-1">
                            <Label for="rd-kind">Type</Label>
                            <select
                                id="rd-kind"
                                v-model="form.kind"
                                class="h-9 w-full rounded-md border bg-background px-2 text-sm"
                            >
                                <option value="pickup">Pick up</option>
                                <option value="dropoff">Drop off</option>
                            </select>
                        </div>
                        <div class="space-y-1">
                            <Label for="rd-day">Day</Label>
                            <select
                                id="rd-day"
                                v-model.number="form.day_of_week"
                                class="h-9 w-full rounded-md border bg-background px-2 text-sm"
                            >
                                <option
                                    v-for="(d, i) in DAYS"
                                    :key="i"
                                    :value="i"
                                >
                                    {{ d }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-1">
                            <Label for="rd-time">Time</Label>
                            <Input
                                id="rd-time"
                                v-model="form.time"
                                type="time"
                                required
                            />
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label for="rd-rider">Who</Label>
                            <select
                                id="rd-rider"
                                v-model="form.rider_member_id"
                                class="h-9 w-full rounded-md border bg-background px-2 text-sm"
                            >
                                <option value="">Everyone</option>
                                <option
                                    v-for="m in members"
                                    :key="m.id"
                                    :value="String(m.id)"
                                >
                                    {{ m.name }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-1">
                            <Label for="rd-driver">Usual driver</Label>
                            <select
                                id="rd-driver"
                                v-model="form.driver_member_id"
                                class="h-9 w-full rounded-md border bg-background px-2 text-sm"
                            >
                                <option value="">Nobody yet</option>
                                <option
                                    v-for="m in members"
                                    :key="m.id"
                                    :value="String(m.id)"
                                >
                                    {{ m.name }}
                                </option>
                            </select>
                        </div>
                    </div>
                    <div class="space-y-1">
                        <Label for="rd-place">Place</Label>
                        <Input
                            id="rd-place"
                            v-model="form.place"
                            maxlength="120"
                            placeholder="Rec center, 5th St"
                        />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label for="rd-start">From</Label>
                            <Input
                                id="rd-start"
                                v-model="form.starts_on"
                                type="date"
                                required
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="rd-end">Until (season end)</Label>
                            <Input
                                id="rd-end"
                                v-model="form.ends_on"
                                type="date"
                                :min="form.starts_on"
                            />
                        </div>
                    </div>
                    <p v-if="error" class="text-sm text-destructive">
                        {{ error }}
                    </p>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="open = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="saving">{{
                            saving ? 'Saving…' : 'Save'
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
