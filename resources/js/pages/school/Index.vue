<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    BookOpen,
    CheckCircle2,
    Circle,
    FileSignature,
    GraduationCap,
    Plus,
    Star,
    Trash2,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import MemberAvatar from '@/components/MemberAvatar.vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';

type Member = {
    id: number;
    name: string;
    color: string | null;
    avatar_url: string | null;
};
type Item = {
    id: number;
    family_member_id: number;
    kind: 'assignment' | 'form';
    title: string;
    subject: string | null;
    due_on: string | null;
    notes: string | null;
    done: boolean;
    worth: number;
    points: number | null;
    waiting: boolean;
};
type Log = {
    id: number;
    family_member_id: number;
    title: string;
    read_on: string;
    minutes: number | null;
    notes: string | null;
    worth: number;
    points: number | null;
    waiting: boolean;
};

const props = defineProps<{
    today: string;
    members: Member[];
    items: Item[];
    reading: Log[];
    approvals: number;
    week_minutes: Record<string, number>;
    can: { create: boolean; edit: boolean; delete: boolean; points: boolean };
    rates: {
        assignment: number;
        form: number;
        reading_minutes_per_point: number;
        reading_max: number;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Family', href: '/family' },
    { title: 'School' },
];
const { confirm } = useConfirm();

const tab = ref<'assignment' | 'form' | 'reading'>('assignment');
const who = ref<number | ''>('');
const member = (id: number) => props.members.find((m) => m.id === id);

const shown = computed(() =>
    props.items.filter(
        (i) =>
            i.kind === tab.value &&
            (!who.value || i.family_member_id === who.value),
    ),
);
const shownReading = computed(() =>
    props.reading.filter((l) => !who.value || l.family_member_id === who.value),
);
const openCount = (kind: string) =>
    props.items.filter((i) => i.kind === kind && !i.done).length;

function dueLabel(i: Item): { text: string; late: boolean } | null {
    if (!i.due_on) return null;
    const d = new Date(`${i.due_on}T12:00:00`);
    const text = d.toLocaleDateString(undefined, {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
    });
    if (i.done) return { text, late: false };
    if (i.due_on < props.today)
        return { text: `Past due · ${text}`, late: true };
    if (i.due_on === props.today) return { text: 'Due today', late: false };

    return { text: `Due ${text}`, late: false };
}

async function toggle(i: Item) {
    const res = await api('POST', `/school/items/${i.id}/toggle`);
    if (res.ok) router.reload({ only: ['items', 'approvals'] });
}

// ── the family's point values ──
const pointsOpen = ref(false);
const rateForm = ref({ ...props.rates });
const rateError = ref<string | null>(null);

function openRates() {
    rateForm.value = { ...props.rates };
    rateError.value = null;
    pointsOpen.value = true;
}
async function saveRates() {
    const res = await api('PUT', '/school/points', rateForm.value, {
        quiet: true,
        toast: 'Points saved',
    });
    if (res.ok) {
        pointsOpen.value = false;
        router.reload({ only: ['items', 'reading', 'rates', 'approvals'] });
    } else {
        rateError.value = res.message ?? 'Check the numbers and try again.';
    }
}

async function approve(i: Item) {
    const res = await api('POST', `/school/items/${i.id}/approve`, undefined, {
        toast: 'Approved',
    });
    if (res.ok) router.reload({ only: ['items', 'approvals'] });
}

async function approveLog(l: Log) {
    const res = await api(
        'POST',
        `/school/reading/${l.id}/approve`,
        undefined,
        { toast: 'Approved' },
    );
    if (res.ok) router.reload({ only: ['reading', 'approvals'] });
}

async function remove(i: Item) {
    if (!(await confirm(`Delete "${i.title}"?`))) return;
    const res = await api('DELETE', `/school/items/${i.id}`, undefined, {
        toast: 'Deleted',
    });
    if (res.ok) router.reload({ only: ['items'] });
}

async function removeLog(l: Log) {
    if (!(await confirm(`Delete "${l.title}" from the reading log?`))) return;
    const res = await api('DELETE', `/school/reading/${l.id}`, undefined, {
        toast: 'Deleted',
    });
    if (res.ok)
        router.reload({ only: ['reading', 'week_minutes', 'approvals'] });
}

// ── add / edit dialog ──
const open = ref(false);
const editing = ref<Item | null>(null);
const saving = ref(false);
const error = ref<string | null>(null);
const form = ref({
    family_member_id: 0,
    title: '',
    subject: '',
    due_on: '',
    notes: '',
    read_on: props.today,
    minutes: '' as number | '',
});

// Book title suggestions (Open Library; only the typed text is sent).
type Book = { title: string; author: string | null; year: number | null };
const books = ref<Book[]>([]);
let bookTimer: ReturnType<typeof setTimeout> | undefined;
watch(
    () => form.value.title,
    (q) => {
        clearTimeout(bookTimer);
        const term = q.trim();
        if (!open.value || tab.value !== 'reading' || term.length < 3) {
            books.value = [];

            return;
        }
        bookTimer = setTimeout(async () => {
            const res = await fetch(
                `/school/books?q=${encodeURIComponent(term)}`,
                { headers: { Accept: 'application/json' } },
            ).catch(() => null);
            const data = res?.ok
                ? ((await res.json().catch(() => null)) as {
                      books: Book[];
                  } | null)
                : null;
            if (data && form.value.title.trim() === term) {
                books.value = data.books ?? [];
            }
        }, 300);
    },
);

function openAdd() {
    editing.value = null;
    error.value = null;
    form.value = {
        family_member_id: Number(who.value) || props.members[0]?.id || 0,
        title: '',
        subject: '',
        due_on: '',
        notes: '',
        read_on: props.today,
        minutes: '',
    };
    open.value = true;
}
function openEdit(i: Item) {
    editing.value = i;
    error.value = null;
    form.value = {
        ...form.value,
        family_member_id: i.family_member_id,
        title: i.title,
        subject: i.subject ?? '',
        due_on: i.due_on ?? '',
        notes: i.notes ?? '',
    };
    open.value = true;
}

async function save() {
    saving.value = true;
    error.value = null;
    const f = form.value;
    const res =
        tab.value === 'reading'
            ? await api('POST', '/school/reading', {
                  family_member_id: f.family_member_id,
                  title: f.title,
                  read_on: f.read_on,
                  minutes: f.minutes || null,
                  notes: f.notes || null,
              })
            : await api(
                  editing.value ? 'PUT' : 'POST',
                  editing.value
                      ? `/school/items/${editing.value.id}`
                      : '/school/items',
                  {
                      family_member_id: f.family_member_id,
                      kind: tab.value,
                      title: f.title,
                      subject: f.subject || null,
                      due_on: f.due_on || null,
                      notes: f.notes || null,
                  },
              );
    saving.value = false;
    if (!res.ok) {
        error.value = res.message ?? 'Could not save that.';
        return;
    }
    open.value = false;
    router.reload({
        only: ['items', 'reading', 'week_minutes', 'approvals'],
    });
}

const tabs = [
    { key: 'assignment', label: 'Homework', icon: GraduationCap },
    { key: 'form', label: 'Forms', icon: FileSignature },
    { key: 'reading', label: 'Reading', icon: BookOpen },
] as const;
const canEditRow = computed(() => props.can.edit);
</script>

<template>
    <Head title="School" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg" section="family">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        School
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Homework, permission slips and reading, with deadlines
                        you'll actually see.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        v-if="can.points"
                        variant="outline"
                        @click="openRates"
                    >
                        <Star class="mr-1 size-4" /> Points
                    </Button>
                    <Button v-if="can.create" @click="openAdd">
                        <Plus class="mr-1 size-4" />
                        {{
                            tab === 'reading'
                                ? 'Log reading'
                                : tab === 'form'
                                  ? 'Add a form'
                                  : 'Add homework'
                        }}
                    </Button>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div
                    role="tablist"
                    class="inline-flex rounded-xl border bg-card p-1 shadow-card"
                >
                    <button
                        v-for="t in tabs"
                        :key="t.key"
                        role="tab"
                        type="button"
                        :aria-selected="tab === t.key"
                        class="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm"
                        :class="
                            tab === t.key
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground'
                        "
                        @click="tab = t.key"
                    >
                        <component :is="t.icon" class="size-4" />
                        {{ t.label }}
                        <span
                            v-if="t.key !== 'reading' && openCount(t.key)"
                            class="rounded-full bg-background/20 px-1.5 text-xs"
                            >{{ openCount(t.key) }}</span
                        >
                    </button>
                </div>
                <select
                    v-model="who"
                    aria-label="Show one child"
                    class="h-9 rounded-md border bg-background px-2 text-sm"
                >
                    <option value="">Everyone</option>
                    <option v-for="m in members" :key="m.id" :value="m.id">
                        {{ m.name }}
                    </option>
                </select>
            </div>

            <p
                v-if="approvals"
                role="status"
                class="rounded-2xl border border-warning/30 bg-warning/10 px-4 py-2 text-sm"
            >
                {{
                    approvals === 1
                        ? '1 finished item is'
                        : `${approvals} finished items are`
                }}
                waiting for your approval. Approving gives the points.
            </p>

            <!-- Homework & forms -->
            <template v-if="tab !== 'reading'">
                <EmptyState
                    v-if="!shown.length"
                    :icon="tab === 'form' ? FileSignature : GraduationCap"
                    :title="
                        tab === 'form'
                            ? 'No forms to sign'
                            : 'No homework on the list'
                    "
                    :description="
                        tab === 'form'
                            ? 'Add permission slips and forms with their deadline, and tick them off once they are signed and back at school.'
                            : 'Add what is due and when. It shows up on the dashboard and you get a reminder in the morning.'
                    "
                >
                    <Button v-if="can.create" @click="openAdd">
                        <Plus class="mr-1 size-4" /> Add one
                    </Button>
                </EmptyState>
                <ul v-else class="space-y-2">
                    <li
                        v-for="i in shown"
                        :key="i.id"
                        class="flex items-start gap-3 rounded-2xl border bg-card p-3 shadow-card"
                    >
                        <button
                            v-if="can.create"
                            type="button"
                            class="mt-0.5 text-primary"
                            :aria-label="
                                i.done
                                    ? `Mark ${i.title} not done`
                                    : `Mark ${i.title} done`
                            "
                            :disabled="!!i.points && !can.edit"
                            @click="toggle(i)"
                        >
                            <CheckCircle2 v-if="i.done" class="size-6" />
                            <Circle v-else class="size-6" />
                        </button>
                        <div class="min-w-0 flex-1">
                            <p
                                class="font-medium"
                                :class="
                                    i.done
                                        ? 'text-muted-foreground line-through'
                                        : ''
                                "
                            >
                                {{ i.title }}
                            </p>
                            <p
                                class="flex flex-wrap items-center gap-x-2 text-sm"
                            >
                                <span
                                    v-if="member(i.family_member_id)"
                                    class="flex items-center gap-1 text-muted-foreground"
                                >
                                    <MemberAvatar
                                        :name="member(i.family_member_id)!.name"
                                        :color="
                                            member(i.family_member_id)!.color
                                        "
                                        :src="
                                            member(i.family_member_id)!
                                                .avatar_url
                                        "
                                        size="xs"
                                    />
                                    {{ member(i.family_member_id)!.name }}
                                </span>
                                <span
                                    v-if="i.subject"
                                    class="text-muted-foreground"
                                    >· {{ i.subject }}</span
                                >
                                <span
                                    v-if="dueLabel(i)"
                                    :class="
                                        dueLabel(i)!.late
                                            ? 'font-medium text-destructive'
                                            : 'text-muted-foreground'
                                    "
                                    >· {{ dueLabel(i)!.text }}</span
                                >
                            </p>
                            <p
                                v-if="
                                    i.points ||
                                    i.waiting ||
                                    (!i.done && i.worth)
                                "
                                class="mt-1 flex flex-wrap items-center gap-2 text-xs"
                            >
                                <span
                                    v-if="i.points"
                                    class="rounded-full bg-success/10 px-2 py-0.5 font-medium text-success"
                                    >+{{ i.points }} points</span
                                >
                                <span
                                    v-else-if="i.waiting"
                                    class="rounded-full bg-warning/10 px-2 py-0.5 font-medium text-warning"
                                    >Waiting for a parent</span
                                >
                                <span v-else class="text-muted-foreground"
                                    >Worth {{ i.worth }} points</span
                                >
                            </p>
                            <p
                                v-if="i.notes"
                                class="mt-1 text-sm whitespace-pre-line text-muted-foreground"
                            >
                                {{ i.notes }}
                            </p>
                        </div>
                        <div class="flex shrink-0 gap-1">
                            <Button
                                v-if="can.edit && i.waiting"
                                size="sm"
                                :aria-label="`Approve ${i.title}`"
                                @click="approve(i)"
                                >Approve</Button
                            >
                            <Button
                                v-if="canEditRow"
                                variant="ghost"
                                size="sm"
                                @click="openEdit(i)"
                                >Edit</Button
                            >
                            <Button
                                v-if="can.delete"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Delete ${i.title}`"
                                @click="remove(i)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                    </li>
                </ul>
            </template>

            <!-- Reading log -->
            <template v-else>
                <div
                    v-if="members.some((m) => week_minutes[m.id])"
                    class="flex flex-wrap gap-2"
                >
                    <span
                        v-for="m in members.filter((x) => week_minutes[x.id])"
                        :key="m.id"
                        class="flex items-center gap-1.5 rounded-full border bg-card px-3 py-1 text-sm shadow-card"
                    >
                        <MemberAvatar
                            :name="m.name"
                            :color="m.color"
                            :src="m.avatar_url"
                            size="xs"
                        />
                        {{ m.name }}: {{ week_minutes[m.id] }} min this week
                    </span>
                </div>
                <EmptyState
                    v-if="!shownReading.length"
                    :icon="BookOpen"
                    title="No reading logged yet"
                    description="Log what was read and for how long. The totals for the week show up here."
                >
                    <Button v-if="can.create" @click="openAdd">
                        <Plus class="mr-1 size-4" /> Log reading
                    </Button>
                </EmptyState>
                <ul v-else class="space-y-2">
                    <li
                        v-for="l in shownReading"
                        :key="l.id"
                        class="flex items-start gap-3 rounded-2xl border bg-card p-3 shadow-card"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">{{ l.title }}</p>
                            <p class="text-sm text-muted-foreground">
                                {{ member(l.family_member_id)?.name }} ·
                                {{
                                    new Date(
                                        `${l.read_on}T12:00:00`,
                                    ).toLocaleDateString(undefined, {
                                        weekday: 'short',
                                        month: 'short',
                                        day: 'numeric',
                                    })
                                }}<template v-if="l.minutes">
                                    · {{ l.minutes }} min</template
                                >
                            </p>
                            <p
                                v-if="l.points || l.waiting"
                                class="mt-1 flex flex-wrap items-center gap-2 text-xs"
                            >
                                <span
                                    v-if="l.points"
                                    class="rounded-full bg-success/10 px-2 py-0.5 font-medium text-success"
                                    >+{{ l.points }} points</span
                                >
                                <span
                                    v-else
                                    class="rounded-full bg-warning/10 px-2 py-0.5 font-medium text-warning"
                                    >Waiting for a parent</span
                                >
                            </p>
                            <p
                                v-if="l.notes"
                                class="mt-1 text-sm text-muted-foreground"
                            >
                                {{ l.notes }}
                            </p>
                        </div>
                        <Button
                            v-if="can.edit && l.waiting"
                            size="sm"
                            :aria-label="`Approve ${l.title}`"
                            @click="approveLog(l)"
                            >Approve</Button
                        >
                        <Button
                            v-if="can.delete"
                            variant="ghost"
                            size="icon"
                            :aria-label="`Delete ${l.title}`"
                            @click="removeLog(l)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </li>
                </ul>
            </template>
        </PageShell>

        <Dialog v-model:open="pointsOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Points for school work</DialogTitle>
                </DialogHeader>
                <p class="text-sm text-muted-foreground">
                    A parent approves finished work before it earns points. Set
                    a value to 0 to turn that kind off.
                </p>
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1.5">
                        <Label for="pt-hw">Homework</Label>
                        <Input
                            id="pt-hw"
                            v-model.number="rateForm.assignment"
                            type="number"
                            min="0"
                            max="50"
                        />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="pt-form">Form</Label>
                        <Input
                            id="pt-form"
                            v-model.number="rateForm.form"
                            type="number"
                            min="0"
                            max="50"
                        />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="pt-read">Minutes read per point</Label>
                        <Input
                            id="pt-read"
                            v-model.number="rateForm.reading_minutes_per_point"
                            type="number"
                            min="1"
                            max="120"
                        />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="pt-max">Most for one reading</Label>
                        <Input
                            id="pt-max"
                            v-model.number="rateForm.reading_max"
                            type="number"
                            min="0"
                            max="20"
                        />
                    </div>
                </div>
                <p
                    v-if="rateError"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ rateError }}
                </p>
                <DialogFooter>
                    <Button variant="outline" @click="pointsOpen = false"
                        >Cancel</Button
                    >
                    <Button @click="saveRates">Save</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            tab === 'reading'
                                ? 'Log reading'
                                : tab === 'form'
                                  ? editing
                                      ? 'Edit form'
                                      : 'Add a form'
                                  : editing
                                    ? 'Edit homework'
                                    : 'Add homework'
                        }}
                    </DialogTitle>
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="save">
                    <label class="block space-y-1 text-sm font-medium">
                        Who
                        <select
                            v-model="form.family_member_id"
                            class="w-full rounded-md border border-input bg-background px-3 py-2"
                        >
                            <option
                                v-for="m in members"
                                :key="m.id"
                                :value="m.id"
                            >
                                {{ m.name }}
                            </option>
                        </select>
                    </label>
                    <label class="block space-y-1 text-sm font-medium">
                        {{
                            tab === 'reading'
                                ? 'Book or story'
                                : tab === 'form'
                                  ? 'Form'
                                  : 'What is it?'
                        }}
                        <Input
                            v-model="form.title"
                            maxlength="150"
                            required
                            :list="tab === 'reading' ? 'rd-books' : undefined"
                            autocomplete="off"
                            :placeholder="
                                tab === 'form'
                                    ? 'Field trip permission slip'
                                    : tab === 'reading'
                                      ? 'Charlotte\'s Web'
                                      : 'Chapter 4 worksheet'
                            "
                        />
                    </label>
                    <datalist v-if="tab === 'reading'" id="rd-books">
                        <option
                            v-for="b in books"
                            :key="b.title"
                            :value="b.title"
                        >
                            {{ [b.author, b.year].filter(Boolean).join(', ') }}
                        </option>
                    </datalist>
                    <template v-if="tab !== 'reading'">
                        <label
                            v-if="tab === 'assignment'"
                            class="block space-y-1 text-sm font-medium"
                        >
                            Subject (optional)
                            <Input
                                v-model="form.subject"
                                maxlength="60"
                                placeholder="Math"
                            />
                        </label>
                        <label class="block space-y-1 text-sm font-medium">
                            {{
                                tab === 'form' ? 'Return by (optional)' : 'Due'
                            }}
                            <Input
                                v-model="form.due_on"
                                type="date"
                                :required="tab === 'assignment'"
                            />
                        </label>
                    </template>
                    <template v-else>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="block space-y-1 text-sm font-medium">
                                Day
                                <Input
                                    v-model="form.read_on"
                                    type="date"
                                    required
                                />
                            </label>
                            <label class="block space-y-1 text-sm font-medium">
                                Minutes
                                <Input
                                    v-model="form.minutes"
                                    type="number"
                                    min="1"
                                    max="600"
                                    inputmode="numeric"
                                />
                            </label>
                        </div>
                    </template>
                    <label class="block space-y-1 text-sm font-medium">
                        Notes (optional)
                        <Textarea
                            v-model="form.notes"
                            rows="2"
                            :maxlength="tab === 'reading' ? 500 : 2000"
                        />
                    </label>
                    <p
                        v-if="error"
                        class="text-sm text-destructive"
                        role="alert"
                    >
                        {{ error }}
                    </p>
                    <DialogFooter>
                        <Button type="submit" :disabled="saving">
                            {{ saving ? 'Saving…' : 'Save' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
