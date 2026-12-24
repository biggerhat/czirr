<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Check, Info, Pencil, Pill, Plus, Trash2, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import PageShell from '@/components/PageShell.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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

type Slot = {
    time: string;
    given: boolean;
    by: string | null;
    at: string | null;
};
type Med = {
    id: number;
    family_member_id: number;
    member: string;
    color: string;
    name: string;
    dose: string | null;
    times: string[];
    starts_on: string;
    ends_on: string | null;
    notes: string | null;
    is_active: boolean;
    due_today: boolean;
    today: Slot[];
};

const props = defineProps<{
    medications: Med[];
    members: { id: number; name: string }[];
    today: string;
    can: { create: boolean; edit: boolean; delete: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Family', href: '/family' },
    { title: 'Medications' },
];
const reload = () => router.reload({ only: ['medications'] });

const dueToday = computed(() => props.medications.filter((m) => m.due_today));
const others = computed(() => props.medications.filter((m) => !m.due_today));

const clock = (t: string) => {
    const [h, m] = t.split(':').map(Number);

    return new Date(2000, 0, 1, h, m).toLocaleTimeString([], {
        hour: 'numeric',
        minute: '2-digit',
    });
};
const fmt = (iso: string) =>
    new Date(`${iso}T00:00:00`).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
    });

async function setGiven(m: Med, s: Slot, given: boolean) {
    // Optimistic: two parents tapping at once is exactly what the shared log is for.
    s.given = given;
    const res = await api('POST', `/health/medications/${m.id}/dose`, {
        time: s.time,
        given,
    });
    reload();
    if (!res.ok) s.given = !given;
}

// ── about this medicine (MedlinePlus; only the medicine's name is sent) ─────
const aboutOpen = ref(false);
const aboutFor = ref('');
const aboutLoading = ref(false);
const about = ref<{ title: string; summary: string; url: string } | null>(null);
const aboutError = ref('');

async function openAbout(m: Med) {
    aboutFor.value = m.name;
    about.value = null;
    aboutError.value = '';
    aboutLoading.value = true;
    aboutOpen.value = true;
    const res = await fetch(`/health/medications/${m.id}/about`, {
        headers: { Accept: 'application/json' },
    }).catch(() => null);
    const data = res ? await res.json().catch(() => null) : null;
    aboutLoading.value = false;
    if (res?.ok && data?.url) about.value = data;
    else
        aboutError.value =
            data?.message ?? "Couldn't load that right now. Try again later.";
}

// ── add / edit ──────────────────────────────────────────────────────────────
const open = ref(false);
const editingId = ref<number | null>(null);
const form = ref({
    family_member_id: '' as string,
    name: '',
    dose: '',
    times: ['08:00'] as string[],
    starts_on: '',
    ends_on: '',
    notes: '',
    is_active: true,
});
const error = ref('');
const saving = ref(false);

// ── name suggestions (RxNorm; only the typed text is sent) ──────────────────
type Drug = { name: string; strengths: string[] };
const drugs = ref<Drug[]>([]);
let drugTimer: ReturnType<typeof setTimeout> | undefined;
const strengths = computed(
    () =>
        drugs.value.find(
            (d) =>
                d.name.toLowerCase() === form.value.name.trim().toLowerCase(),
        )?.strengths ?? [],
);
watch(
    () => form.value.name,
    (q) => {
        clearTimeout(drugTimer);
        const term = q.trim();
        if (!open.value || term.length < 3) {
            drugs.value = [];

            return;
        }
        drugTimer = setTimeout(async () => {
            // Suggestions are a nicety: any failure just means no list.
            const res = await fetch(
                `/health/medications/lookup?q=${encodeURIComponent(term)}`,
                { headers: { Accept: 'application/json' } },
            ).catch(() => null);
            const data = res?.ok
                ? ((await res.json().catch(() => null)) as {
                      drugs: Drug[];
                  } | null)
                : null;
            if (data && form.value.name.trim() === term) {
                drugs.value = data.drugs ?? [];
            }
        }, 300);
    },
);

function openNew() {
    editingId.value = null;
    form.value = {
        family_member_id: props.members[0] ? String(props.members[0].id) : '',
        name: '',
        dose: '',
        times: ['08:00'],
        starts_on: props.today,
        ends_on: '',
        notes: '',
        is_active: true,
    };
    error.value = '';
    open.value = true;
}

function openEdit(m: Med) {
    editingId.value = m.id;
    form.value = {
        family_member_id: String(m.family_member_id),
        name: m.name,
        dose: m.dose ?? '',
        times: [...m.times],
        starts_on: m.starts_on,
        ends_on: m.ends_on ?? '',
        notes: m.notes ?? '',
        is_active: m.is_active,
    };
    error.value = '';
    open.value = true;
}

async function save() {
    saving.value = true;
    error.value = '';
    const body = {
        ...form.value,
        family_member_id: Number(form.value.family_member_id),
        dose: form.value.dose || null,
        ends_on: form.value.ends_on || null,
        notes: form.value.notes || null,
    };
    const res = editingId.value
        ? await api('PUT', `/health/medications/${editingId.value}`, body)
        : await api('POST', '/health/medications', body);
    saving.value = false;
    if (res.ok) {
        toast.success('Saved');
        open.value = false;
        reload();
    } else {
        error.value =
            res.message ?? 'Could not save — check the times and dates.';
    }
}

async function remove(m: Med) {
    if (!(await ask(`Delete ${m.name} for ${m.member} and its dose history?`)))
        return;
    if (
        (
            await api('DELETE', `/health/medications/${m.id}`, undefined, {
                toast: 'Deleted',
            })
        ).ok
    )
        reload();
}
</script>

<template>
    <Head title="Medications" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg" section="family">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Medications
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Tick off each dose so nobody gives it twice. Reminders
                        go to the grown-ups.
                    </p>
                </div>
                <Button v-if="can.create" @click="openNew"
                    ><Plus class="mr-1 size-4" /> Add medication</Button
                >
            </div>

            <section
                v-if="dueToday.length"
                aria-labelledby="today-h"
                class="space-y-3"
            >
                <h2
                    id="today-h"
                    class="text-sm font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    Today
                </h2>
                <ul class="space-y-3">
                    <li
                        v-for="m in dueToday"
                        :key="m.id"
                        class="rounded-xl border bg-card p-3"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <Pill
                                class="size-4 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <span class="font-medium"
                                >{{ m.member }} · {{ m.name }}</span
                            >
                            <Badge v-if="m.dose" variant="secondary">{{
                                m.dose
                            }}</Badge>
                        </div>
                        <ul class="mt-2 flex flex-wrap gap-2">
                            <li v-for="s in m.today" :key="s.time">
                                <button
                                    type="button"
                                    class="flex min-h-11 items-center gap-2 rounded-md border px-3 py-1.5 text-sm transition-colors"
                                    :class="
                                        s.given
                                            ? 'border-emerald-500 bg-emerald-50 dark:bg-emerald-950/30'
                                            : 'hover:bg-accent'
                                    "
                                    :aria-pressed="s.given"
                                    :disabled="!can.create"
                                    @click="setGiven(m, s, !s.given)"
                                >
                                    <Check
                                        v-if="s.given"
                                        class="size-4 text-success"
                                    />
                                    <span
                                        v-else
                                        class="size-4 rounded-full border"
                                    />
                                    <span class="font-medium">{{
                                        clock(s.time)
                                    }}</span>
                                    <span
                                        v-if="s.given && s.by"
                                        class="text-xs text-muted-foreground"
                                    >
                                        given by {{ s.by }}
                                    </span>
                                </button>
                            </li>
                        </ul>
                    </li>
                </ul>
            </section>
            <p
                v-else-if="medications.length"
                class="text-sm text-muted-foreground"
            >
                Nothing due today.
            </p>

            <section
                v-if="medications.length"
                aria-labelledby="all-h"
                class="space-y-2"
            >
                <h2
                    id="all-h"
                    class="text-sm font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    All medications
                </h2>
                <ul class="divide-y rounded-lg border">
                    <li
                        v-for="m in [...dueToday, ...others]"
                        :key="m.id"
                        class="flex items-start gap-3 p-3"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="font-medium">
                                {{ m.member }} · {{ m.name }}
                                <Badge
                                    v-if="!m.is_active"
                                    variant="outline"
                                    class="ml-1"
                                    >paused</Badge
                                >
                            </div>
                            <div class="text-sm text-muted-foreground">
                                {{ m.dose ? `${m.dose} · ` : ''
                                }}{{ m.times.map(clock).join(', ') }} ·
                                {{ fmt(m.starts_on)
                                }}{{
                                    m.ends_on
                                        ? ` – ${fmt(m.ends_on)}`
                                        : ' onward'
                                }}
                            </div>
                            <p
                                v-if="m.notes"
                                class="text-xs text-muted-foreground"
                            >
                                {{ m.notes }}
                            </p>
                        </div>
                        <div class="flex shrink-0">
                            <Button
                                variant="ghost"
                                size="icon"
                                :aria-label="`About ${m.name}`"
                                @click="openAbout(m)"
                            >
                                <Info class="size-4" />
                            </Button>
                            <Button
                                v-if="can.edit"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Edit ${m.name}`"
                                @click="openEdit(m)"
                            >
                                <Pencil class="size-4" />
                            </Button>
                            <Button
                                v-if="can.delete"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Delete ${m.name}`"
                                @click="remove(m)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                    </li>
                </ul>
            </section>
            <EmptyState
                v-else
                :icon="Pill"
                title="No medications yet"
                description="Add a schedule and the grown-ups get a nudge at each dose — and can see when it's been given."
            >
                <Button v-if="can.create" @click="openNew"
                    >Add a medication</Button
                >
            </EmptyState>

            <p class="text-xs text-muted-foreground">
                This is a reminder and log only — follow your doctor's or
                pharmacist's instructions for doses. Checkups like dentist and
                eye exams live in
                <Link href="/maintenance" class="underline underline-offset-2"
                    >Maintenance</Link
                >.
            </p>
        </PageShell>

        <Dialog v-model:open="aboutOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>About {{ aboutFor }}</DialogTitle>
                    <DialogDescription>
                        General information from MedlinePlus (US National
                        Library of Medicine). It isn't medical advice: ask a
                        doctor or pharmacist about your own situation.
                    </DialogDescription>
                </DialogHeader>
                <p v-if="aboutLoading" class="text-sm text-muted-foreground">
                    Loading…
                </p>
                <p v-else-if="aboutError" class="text-sm" role="alert">
                    {{ aboutError }}
                </p>
                <div v-else-if="about" class="space-y-3 text-sm">
                    <h3 class="font-medium">{{ about.title }}</h3>
                    <p>{{ about.summary }}</p>
                    <a
                        :href="about.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="text-primary underline"
                        >Read the full page on MedlinePlus</a
                    >
                </div>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle
                        >{{
                            editingId ? 'Edit' : 'Add'
                        }}
                        medication</DialogTitle
                    >
                    <DialogDescription
                        >Times are in the family's local
                        time.</DialogDescription
                    >
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="save">
                    <div class="space-y-1">
                        <Label for="md-who">For</Label>
                        <select
                            id="md-who"
                            v-model="form.family_member_id"
                            required
                            class="h-9 w-full rounded-md border bg-background px-2 text-sm"
                        >
                            <option
                                v-for="m in members"
                                :key="m.id"
                                :value="String(m.id)"
                            >
                                {{ m.name }}
                            </option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label for="md-name">Medication</Label>
                            <Input
                                id="md-name"
                                v-model="form.name"
                                required
                                maxlength="120"
                                list="md-names"
                                autocomplete="off"
                            />
                            <datalist id="md-names">
                                <option
                                    v-for="d in drugs"
                                    :key="d.name"
                                    :value="d.name"
                                />
                            </datalist>
                        </div>
                        <div class="space-y-1">
                            <Label for="md-dose">Dose</Label>
                            <Input
                                id="md-dose"
                                v-model="form.dose"
                                maxlength="120"
                                placeholder="5 ml"
                                list="md-doses"
                                autocomplete="off"
                            />
                            <datalist id="md-doses">
                                <option
                                    v-for="x in strengths"
                                    :key="x"
                                    :value="x"
                                />
                            </datalist>
                        </div>
                    </div>
                    <fieldset class="space-y-2">
                        <legend class="text-sm font-medium">
                            Times each day
                        </legend>
                        <div
                            v-for="(_, i) in form.times"
                            :key="i"
                            class="flex items-center gap-2"
                        >
                            <Input
                                v-model="form.times[i]"
                                type="time"
                                required
                                :aria-label="`Time ${i + 1}`"
                                class="w-auto"
                            />
                            <Button
                                v-if="form.times.length > 1"
                                type="button"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Remove time ${i + 1}`"
                                @click="form.times.splice(i, 1)"
                            >
                                <X class="size-4" />
                            </Button>
                        </div>
                        <Button
                            v-if="form.times.length < 6"
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="form.times.push('12:00')"
                        >
                            <Plus class="mr-1 size-4" /> Add a time
                        </Button>
                    </fieldset>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label for="md-start">Starts</Label>
                            <Input
                                id="md-start"
                                v-model="form.starts_on"
                                type="date"
                                required
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="md-end">Ends (optional)</Label>
                            <Input
                                id="md-end"
                                v-model="form.ends_on"
                                type="date"
                                :min="form.starts_on"
                            />
                        </div>
                    </div>
                    <div class="space-y-1">
                        <Label for="md-notes">Notes</Label>
                        <Input
                            id="md-notes"
                            v-model="form.notes"
                            maxlength="500"
                            placeholder="With food, refrigerate…"
                        />
                    </div>
                    <div class="flex items-center gap-2">
                        <Checkbox
                            id="md-active"
                            :model-value="form.is_active"
                            @update:model-value="form.is_active = !!$event"
                        />
                        <Label for="md-active" class="cursor-pointer"
                            >Active (uncheck to pause reminders)</Label
                        >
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
