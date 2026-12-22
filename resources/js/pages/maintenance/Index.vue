<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Check, Pencil, Plus, Trash2, Wrench } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import PageShell from '@/components/PageShell.vue';
import RichText from '@/components/RichText.vue';
import RichTextEditor from '@/components/RichTextEditor.vue';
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

type Log = {
    id: number;
    done_on: string;
    note: string | null;
    by: string | null;
};
type Task = {
    id: number;
    name: string;
    category: string;
    notes: string | null;
    interval_count: number;
    interval_unit: string;
    last_done_on: string | null;
    next_due_on: string;
    days_until: number;
    status: 'overdue' | 'soon' | 'later';
    family_member_id: number | null;
    assignee: string | null;
    logs: Log[];
};

const props = defineProps<{
    tasks: Task[];
    members: { id: number; name: string }[];
    today: string;
    can: { edit: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Maintenance' }];

const CATEGORIES = [
    ['home', 'Home'],
    ['car', 'Car'],
    ['pet', 'Pet'],
    ['health', 'Health'],
    ['other', 'Other'],
] as const;

const STARTERS: { name: string; category: string; n: number; unit: string }[] =
    [
        {
            name: 'Change furnace filter',
            category: 'home',
            n: 3,
            unit: 'months',
        },
        {
            name: 'Test smoke & CO detectors',
            category: 'home',
            n: 6,
            unit: 'months',
        },
        { name: 'Clean gutters', category: 'home', n: 6, unit: 'months' },
        { name: 'Flush water heater', category: 'home', n: 1, unit: 'years' },
        { name: 'Clean dryer vent', category: 'home', n: 1, unit: 'years' },
        { name: 'HVAC service', category: 'home', n: 1, unit: 'years' },
        { name: 'Oil change', category: 'car', n: 6, unit: 'months' },
        { name: 'Rotate tires', category: 'car', n: 6, unit: 'months' },
        { name: 'Dentist checkup', category: 'health', n: 6, unit: 'months' },
        { name: 'Eye exam', category: 'health', n: 1, unit: 'years' },
        { name: 'Annual physical', category: 'health', n: 1, unit: 'years' },
        { name: 'Flu shot', category: 'health', n: 1, unit: 'years' },
        { name: 'Vet checkup', category: 'pet', n: 1, unit: 'years' },
        {
            name: 'Flea & tick treatment',
            category: 'pet',
            n: 1,
            unit: 'months',
        },
    ];

const groups = computed(() => [
    {
        key: 'overdue',
        title: 'Overdue',
        tasks: props.tasks.filter((t) => t.status === 'overdue'),
    },
    {
        key: 'soon',
        title: 'Coming up (next 2 weeks)',
        tasks: props.tasks.filter((t) => t.status === 'soon'),
    },
    {
        key: 'later',
        title: 'Later',
        tasks: props.tasks.filter((t) => t.status === 'later'),
    },
]);

const reload = () => router.reload({ only: ['tasks'] });

function fmt(iso: string): string {
    return new Date(`${iso}T00:00:00`).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

function when(t: Task): string {
    const d = t.days_until;
    if (d < 0) return `${-d} day${d === -1 ? '' : 's'} overdue`;
    if (d === 0) return 'Due today';
    if (d === 1) return 'Due tomorrow';
    if (d < 14) return `Due in ${d} days`;

    return `Due ${fmt(t.next_due_on)}`;
}

function every(t: Task): string {
    const unit = t.interval_unit.replace(/s$/, '');

    return t.interval_count === 1
        ? `Every ${unit}`
        : `Every ${t.interval_count} ${t.interval_unit}`;
}

// ── add / edit ──────────────────────────────────────────────────────────────
const open = ref(false);
const editingId = ref<number | null>(null);
const form = ref({
    name: '',
    category: 'home',
    notes: '' as string | null,
    interval_count: 3,
    interval_unit: 'months',
    next_due_on: '',
    family_member_id: '',
});
const error = ref('');
const saving = ref(false);

function dueFrom(n: number, unit: string): string {
    const d = new Date(`${props.today}T00:00:00`);
    if (unit === 'days') d.setDate(d.getDate() + n);
    else if (unit === 'weeks') d.setDate(d.getDate() + n * 7);
    else if (unit === 'years') d.setFullYear(d.getFullYear() + n);
    else d.setMonth(d.getMonth() + n);

    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

function openNew(starter?: (typeof STARTERS)[number]) {
    editingId.value = null;
    const n = starter?.n ?? 3;
    const unit = starter?.unit ?? 'months';
    form.value = {
        name: starter?.name ?? '',
        category: starter?.category ?? 'home',
        notes: '',
        interval_count: n,
        interval_unit: unit,
        next_due_on: dueFrom(n, unit),
        family_member_id: '',
    };
    error.value = '';
    open.value = true;
}

function openEdit(t: Task) {
    editingId.value = t.id;
    form.value = {
        name: t.name,
        category: t.category,
        notes: t.notes ?? '',
        interval_count: t.interval_count,
        interval_unit: t.interval_unit,
        next_due_on: t.next_due_on,
        family_member_id: t.family_member_id ? String(t.family_member_id) : '',
    };
    error.value = '';
    open.value = true;
}

async function save() {
    saving.value = true;
    error.value = '';
    const body = {
        ...form.value,
        notes: form.value.notes || null,
        family_member_id: form.value.family_member_id
            ? Number(form.value.family_member_id)
            : null,
    };
    const res = editingId.value
        ? await api('PUT', `/maintenance/${editingId.value}`, body)
        : await api('POST', '/maintenance', body);
    saving.value = false;
    if (res.ok) {
        toast.success('Saved');
        open.value = false;
        reload();
    } else {
        error.value = res.message ?? 'Could not save.';
    }
}

async function remove(t: Task) {
    if (!(await ask(`Delete "${t.name}" and its history?`))) return;
    if (
        (
            await api('DELETE', `/maintenance/${t.id}`, undefined, {
                toast: 'Deleted',
            })
        ).ok
    )
        reload();
}

async function done(t: Task) {
    if (
        (
            await api(
                'POST',
                `/maintenance/${t.id}/done`,
                {},
                { toast: 'Marked done' },
            )
        ).ok
    )
        reload();
}

const expanded = ref<number | null>(null);
const existing = computed(
    () => new Set(props.tasks.map((t) => t.name.toLowerCase())),
);
const starters = computed(() =>
    STARTERS.filter((s) => !existing.value.has(s.name.toLowerCase())),
);
</script>

<template>
    <Head title="Maintenance" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Maintenance
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Furnace filters, oil changes, vet visits — we'll remind
                        you when they're due.
                    </p>
                </div>
                <Button v-if="can.edit" @click="openNew()">
                    <Plus class="mr-1 size-4" /> Add task
                </Button>
            </div>

            <div
                v-if="can.edit && starters.length"
                class="rounded-lg border border-dashed p-3"
            >
                <p class="mb-2 text-sm font-medium">Quick start</p>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="s in starters"
                        :key="s.name"
                        type="button"
                        class="rounded-full border px-3 py-1 text-sm hover:bg-accent"
                        @click="openNew(s)"
                    >
                        + {{ s.name }}
                    </button>
                </div>
            </div>

            <EmptyState
                v-if="tasks.length === 0"
                :icon="Wrench"
                title="Nothing tracked yet"
                description="Furnace filters, oil changes, vet visits, dentist recalls — pick a quick start above and we'll remind you when it's due."
            />

            <template v-for="g in groups" :key="g.key">
                <section
                    v-if="g.tasks.length"
                    :aria-label="g.title"
                    class="space-y-2"
                >
                    <h2
                        class="text-sm font-semibold tracking-wide uppercase"
                        :class="
                            g.key === 'overdue'
                                ? 'text-destructive'
                                : 'text-muted-foreground'
                        "
                    >
                        {{ g.title }}
                    </h2>
                    <ul class="space-y-2">
                        <li
                            v-for="t in g.tasks"
                            :key="t.id"
                            class="rounded-xl border bg-card p-3"
                        >
                            <div class="flex flex-wrap items-center gap-3">
                                <div class="min-w-0 flex-1">
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <span class="font-medium">{{
                                            t.name
                                        }}</span>
                                        <Badge
                                            variant="secondary"
                                            class="capitalize"
                                            >{{ t.category }}</Badge
                                        >
                                        <span
                                            v-if="t.assignee"
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ t.assignee }}
                                        </span>
                                    </div>
                                    <div
                                        class="text-sm"
                                        :class="
                                            t.status === 'overdue'
                                                ? 'font-medium text-destructive'
                                                : 'text-muted-foreground'
                                        "
                                    >
                                        {{ when(t) }} · {{ every(t) }}
                                        <span v-if="t.last_done_on">
                                            · last
                                            {{ fmt(t.last_done_on) }}</span
                                        >
                                    </div>
                                    <RichText
                                        v-if="t.notes"
                                        :value="t.notes"
                                        class="text-xs text-muted-foreground"
                                    />
                                </div>
                                <div
                                    v-if="can.edit"
                                    class="flex items-center gap-1"
                                >
                                    <Button size="sm" @click="done(t)">
                                        <Check class="mr-1 size-4" /> Done
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="`Edit ${t.name}`"
                                        @click="openEdit(t)"
                                    >
                                        <Pencil class="size-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="`Delete ${t.name}`"
                                        @click="remove(t)"
                                    >
                                        <Trash2 class="size-4" />
                                    </Button>
                                </div>
                            </div>
                            <button
                                v-if="t.logs.length"
                                type="button"
                                class="mt-1 text-xs text-muted-foreground underline-offset-2 hover:underline"
                                :aria-expanded="expanded === t.id"
                                @click="
                                    expanded = expanded === t.id ? null : t.id
                                "
                            >
                                History ({{ t.logs.length }})
                            </button>
                            <ul
                                v-if="expanded === t.id"
                                class="mt-1 space-y-0.5 text-xs text-muted-foreground"
                            >
                                <li v-for="l in t.logs" :key="l.id">
                                    {{ fmt(l.done_on)
                                    }}<span v-if="l.by"> · {{ l.by }}</span
                                    ><span v-if="l.note"> · {{ l.note }}</span>
                                </li>
                            </ul>
                        </li>
                    </ul>
                </section>
            </template>
        </PageShell>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{
                        editingId ? 'Edit task' : 'New task'
                    }}</DialogTitle>
                    <DialogDescription>
                        When you tap Done, the next due date moves out from that
                        day.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="save">
                    <div class="space-y-1">
                        <Label for="mt-name">What</Label>
                        <Input
                            id="mt-name"
                            v-model="form.name"
                            required
                            maxlength="120"
                        />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label for="mt-cat">Type</Label>
                            <select
                                id="mt-cat"
                                v-model="form.category"
                                class="h-9 w-full rounded-md border bg-background px-2 text-sm"
                            >
                                <option
                                    v-for="[v, l] in CATEGORIES"
                                    :key="v"
                                    :value="v"
                                >
                                    {{ l }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-1">
                            <Label for="mt-who">Who</Label>
                            <select
                                id="mt-who"
                                v-model="form.family_member_id"
                                class="h-9 w-full rounded-md border bg-background px-2 text-sm"
                            >
                                <option value="">Anyone</option>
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
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label for="mt-n">Repeat every</Label>
                            <Input
                                id="mt-n"
                                v-model.number="form.interval_count"
                                type="number"
                                min="1"
                                max="120"
                                required
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="mt-unit">Unit</Label>
                            <select
                                id="mt-unit"
                                v-model="form.interval_unit"
                                class="h-9 w-full rounded-md border bg-background px-2 text-sm"
                            >
                                <option value="days">days</option>
                                <option value="weeks">weeks</option>
                                <option value="months">months</option>
                                <option value="years">years</option>
                            </select>
                        </div>
                    </div>
                    <div class="space-y-1">
                        <Label for="mt-due">Next due</Label>
                        <Input
                            id="mt-due"
                            v-model="form.next_due_on"
                            type="date"
                            required
                        />
                    </div>
                    <div class="space-y-1">
                        <Label for="mt-notes">Notes</Label>
                        <RichTextEditor
                            id="mt-notes"
                            v-model="form.notes"
                            label="Notes"
                            placeholder="Filter size 16x25x1, brand…"
                            min-height="5rem"
                        />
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
