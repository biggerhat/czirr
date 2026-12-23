<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Car, FileText, Plus, ShieldAlert, Trash2, Wrench } from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import PageShell from '@/components/PageShell.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';

type Rec = {
    id: number;
    title: string;
    occurred_on: string;
    odometer: number | null;
    cost: number | null;
    next_due_on: string | null;
    notes: string | null;
};
type Due = {
    id: number;
    title: string;
    next_due_on: string | null;
    overdue: boolean;
    next_due_odometer: number | null;
};
type Vehicle = {
    id: number;
    name: string;
    make: string | null;
    model: string | null;
    year: number | null;
    plate: string | null;
    vin: string | null;
    odometer: number | null;
    notes: string | null;
    is_active: boolean;
    documents: {
        id: number;
        title: string;
        expires_on: string | null;
        has_file: boolean;
    }[];
    due: Due[];
    records: Rec[];
    spent_year: number;
};

const props = defineProps<{
    today: string;
    vehicles: Vehicle[];
    can: { create: boolean; edit: boolean; delete: boolean };
    canDocuments: { view: boolean; create: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Vehicles' }];
const { confirm } = useConfirm();

const money = (n: number) =>
    n.toLocaleString(undefined, { style: 'currency', currency: 'USD' });
const day = (d: string) =>
    new Date(`${d}T12:00:00`).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
const reload = () => router.reload({ only: ['vehicles'] });
const subtitle = (v: Vehicle) =>
    [v.year, v.make, v.model].filter(Boolean).join(' ') || null;

// ── vehicle dialog ──
const vOpen = ref(false);
const vEditing = ref<Vehicle | null>(null);
const vForm = ref({
    name: '',
    make: '',
    model: '',
    year: '' as number | '',
    plate: '',
    vin: '',
    odometer: '' as number | '',
    notes: '',
});
const saving = ref(false);
const error = ref<string | null>(null);

function openVehicle(v?: Vehicle) {
    vEditing.value = v ?? null;
    error.value = null;
    vForm.value = {
        name: v?.name ?? '',
        make: v?.make ?? '',
        model: v?.model ?? '',
        year: v?.year ?? '',
        plate: v?.plate ?? '',
        vin: v?.vin ?? '',
        odometer: v?.odometer ?? '',
        notes: v?.notes ?? '',
    };
    vOpen.value = true;
}
// api() is for writes; these two NHTSA look-ups are plain GETs with their own inline messages.
async function getJson<T>(
    url: string,
): Promise<{ ok: boolean; data: T | null; message?: string }> {
    try {
        const res = await fetch(url, {
            headers: { Accept: 'application/json' },
        });
        const data = await res.json().catch(() => null);

        return res.ok
            ? { ok: true, data: data as T }
            : { ok: false, data: null, message: data?.message };
    } catch {
        return {
            ok: false,
            data: null,
            message: "Couldn't reach the server. Check your connection.",
        };
    }
}

// ── VIN lookup (NHTSA, free) ──
const vinBusy = ref(false);
const vinNote = ref<string | null>(null);
async function lookupVin() {
    const vin = vForm.value.vin.trim().toUpperCase();
    vinNote.value = null;
    if (vin.length !== 17) {
        vinNote.value = 'A VIN is 17 letters and numbers.';
        return;
    }
    vinBusy.value = true;
    const res = await getJson<{
        year: number | null;
        make: string;
        model: string | null;
        trim: string | null;
    }>(`/vehicles/vin/${encodeURIComponent(vin)}`);
    vinBusy.value = false;
    if (!res.ok || !res.data) {
        vinNote.value = res.message ?? 'Could not look that up.';
        return;
    }
    const d = res.data;
    vForm.value.vin = vin;
    vForm.value.make = d.make;
    if (d.model) vForm.value.model = d.model;
    if (d.year) vForm.value.year = d.year;
    if (!vForm.value.name.trim())
        vForm.value.name = [d.year, d.make, d.model].filter(Boolean).join(' ');
    vinNote.value = `Found: ${[d.year, d.make, d.model, d.trim].filter(Boolean).join(' ')}`;
}

// ── recalls (NHTSA, free) ──
type Recall = {
    id: string;
    date: string | null;
    component: string | null;
    summary: string | null;
    consequence: string | null;
    remedy: string | null;
    park_outside: boolean;
};
const recallState = ref<
    Record<number, { loading: boolean; list: Recall[] | null; error?: string }>
>({});
const recallsExpanded = ref<Record<number, boolean>>({});
const RECALLS_SHOWN = 3;
async function checkRecalls(v: Vehicle) {
    recallState.value[v.id] = { loading: true, list: null };
    const res = await getJson<{ recalls: Recall[] }>(
        `/vehicles/${v.id}/recalls`,
    );
    recallState.value[v.id] = res.ok
        ? { loading: false, list: res.data?.recalls ?? [] }
        : {
              loading: false,
              list: null,
              error: res.message ?? 'Could not check right now.',
          };
}

async function saveVehicle() {
    saving.value = true;
    error.value = null;
    const f = vForm.value;
    const body = {
        name: f.name,
        make: f.make || null,
        model: f.model || null,
        year: f.year === '' ? null : f.year,
        plate: f.plate || null,
        vin: f.vin || null,
        odometer: f.odometer === '' ? null : f.odometer,
        notes: f.notes || null,
    };
    const res = vEditing.value
        ? await api('PUT', `/vehicles/${vEditing.value.id}`, body)
        : await api('POST', '/vehicles', body);
    saving.value = false;
    if (!res.ok) {
        error.value = res.message ?? 'Could not save that.';
        return;
    }
    vOpen.value = false;
    reload();
}
async function removeVehicle(v: Vehicle) {
    if (
        !(await confirm(
            `Delete ${v.name} and its whole service history? This can't be undone.`,
        ))
    )
        return;
    if (
        (
            await api('DELETE', `/vehicles/${v.id}`, undefined, {
                toast: 'Deleted',
            })
        ).ok
    )
        reload();
}

// ── record dialog ──
const rOpen = ref(false);
const rVehicle = ref<Vehicle | null>(null);
const rForm = ref({
    title: '',
    occurred_on: props.today,
    odometer: '' as number | '',
    cost: '' as number | '',
    next_due_on: '',
    next_due_odometer: '' as number | '',
    notes: '',
});
const SUGGEST = [
    'Oil change',
    'Tires',
    'Brakes',
    'Inspection',
    'Registration',
    'Insurance',
    'Repair',
];

function openRecord(v: Vehicle, title = '') {
    rVehicle.value = v;
    error.value = null;
    rForm.value = {
        title,
        occurred_on: props.today,
        odometer: '',
        cost: '',
        next_due_on: '',
        next_due_odometer: '',
        notes: '',
    };
    rOpen.value = true;
}
async function saveRecord() {
    if (!rVehicle.value) return;
    saving.value = true;
    error.value = null;
    const f = rForm.value;
    const res = await api('POST', `/vehicles/${rVehicle.value.id}/records`, {
        title: f.title,
        occurred_on: f.occurred_on,
        odometer: f.odometer === '' ? null : f.odometer,
        cost: f.cost === '' ? null : f.cost,
        next_due_on: f.next_due_on || null,
        next_due_odometer:
            f.next_due_odometer === '' ? null : f.next_due_odometer,
        notes: f.notes || null,
    });
    saving.value = false;
    if (!res.ok) {
        error.value = res.message ?? 'Could not save that.';
        return;
    }
    rOpen.value = false;
    reload();
}
async function removeRecord(r: Rec) {
    if (!(await confirm(`Delete "${r.title}" from the history?`))) return;
    if (
        (
            await api('DELETE', `/vehicle-records/${r.id}`, undefined, {
                toast: 'Deleted',
            })
        ).ok
    )
        reload();
}
</script>

<template>
    <Head title="Vehicles" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Vehicles
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Service history and what's due next, for every car in
                        the family.
                    </p>
                </div>
                <Button v-if="can.create" @click="openVehicle()">
                    <Plus class="mr-1 size-4" /> Add a vehicle
                </Button>
            </div>

            <EmptyState
                v-if="!vehicles.length"
                :icon="Car"
                title="No vehicles yet"
                description="Add the car, then log oil changes, tires, registration and insurance. Set when each is due next and it shows up on the dashboard."
            >
                <Button v-if="can.create" @click="openVehicle()">
                    <Plus class="mr-1 size-4" /> Add the first one
                </Button>
            </EmptyState>

            <article
                v-for="v in vehicles"
                :key="v.id"
                class="space-y-3 rounded-2xl border bg-card p-4 shadow-card"
                :class="v.is_active ? '' : 'opacity-70'"
            >
                <div class="flex items-start gap-2">
                    <div class="min-w-0 flex-1">
                        <h2 class="font-display text-lg font-semibold">
                            {{ v.name }}
                            <Badge v-if="!v.is_active" variant="outline"
                                >Not in use</Badge
                            >
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            <template v-if="subtitle(v)">{{
                                subtitle(v)
                            }}</template>
                            <template v-if="v.plate"> · {{ v.plate }}</template>
                            <template v-if="v.odometer">
                                ·
                                {{ v.odometer.toLocaleString() }}
                                mi/km</template
                            >
                        </p>
                    </div>
                    <Button
                        v-if="can.edit"
                        variant="ghost"
                        size="sm"
                        @click="openVehicle(v)"
                        >Edit</Button
                    >
                    <Button
                        v-if="can.delete"
                        variant="ghost"
                        size="icon"
                        :aria-label="`Delete ${v.name}`"
                        @click="removeVehicle(v)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>

                <ul v-if="v.due.length" class="space-y-1 text-sm">
                    <li
                        v-for="d in v.due"
                        :key="d.id"
                        class="flex items-center justify-between gap-2 rounded-lg px-2 py-1"
                        :class="
                            d.overdue
                                ? 'bg-destructive/10 text-destructive'
                                : 'bg-muted/60'
                        "
                    >
                        <span class="font-medium">{{ d.title }}</span>
                        <span>
                            {{
                                d.next_due_on
                                    ? `${d.overdue ? 'Overdue · ' : 'Due '}${day(d.next_due_on)}`
                                    : ''
                            }}
                            <template v-if="d.next_due_odometer">
                                {{ d.next_due_on ? ' or ' : 'Due at '
                                }}{{ d.next_due_odometer.toLocaleString() }}
                            </template>
                        </span>
                    </li>
                </ul>

                <div v-if="can.create" class="flex flex-wrap gap-1.5">
                    <Button size="sm" @click="openRecord(v)">
                        <Wrench class="mr-1 size-4" /> Log service
                    </Button>
                    <Button
                        v-for="s in SUGGEST.slice(0, 3)"
                        :key="s"
                        size="sm"
                        variant="outline"
                        @click="openRecord(v, s)"
                        >{{ s }}</Button
                    >
                </div>

                <div v-if="v.make && v.model && v.year" class="text-sm">
                    <Button
                        size="sm"
                        variant="ghost"
                        :disabled="recallState[v.id]?.loading"
                        @click="checkRecalls(v)"
                    >
                        <ShieldAlert class="mr-1 size-4" />
                        {{
                            recallState[v.id]?.loading
                                ? 'Checking…'
                                : 'Check for safety recalls'
                        }}
                    </Button>
                    <p
                        v-if="recallState[v.id]?.error"
                        class="mt-1 text-destructive"
                        role="alert"
                    >
                        {{ recallState[v.id]?.error }}
                    </p>
                    <p
                        v-else-if="recallState[v.id]?.list?.length === 0"
                        class="mt-1 text-success"
                        role="status"
                    >
                        No open recalls found for this make, model and year.
                    </p>
                    <p
                        v-if="recallState[v.id]?.list?.length"
                        class="mt-2 font-medium"
                    >
                        {{ recallState[v.id]!.list!.length }}
                        {{
                            recallState[v.id]!.list!.length === 1
                                ? 'recall'
                                : 'recalls'
                        }}
                        on record for this model, newest first
                    </p>
                    <ul
                        v-if="recallState[v.id]?.list?.length"
                        class="mt-2 space-y-2"
                    >
                        <li
                            v-for="r in recallsExpanded[v.id]
                                ? recallState[v.id]!.list!
                                : recallState[v.id]!.list!.slice(
                                      0,
                                      RECALLS_SHOWN,
                                  )"
                            :key="r.id"
                            class="rounded-lg border border-destructive/30 bg-destructive/5 p-2"
                        >
                            <p class="font-medium">
                                {{ r.component ?? 'Safety recall' }}
                                <span
                                    v-if="r.park_outside"
                                    class="text-destructive"
                                >
                                    · park outside</span
                                >
                            </p>
                            <p
                                v-if="r.summary"
                                class="line-clamp-3 text-muted-foreground"
                            >
                                {{ r.summary }}
                            </p>
                            <p v-if="r.remedy" class="mt-1">
                                <span class="font-medium">Fix:</span>
                                {{ r.remedy }}
                            </p>
                            <p class="mt-1 text-xs text-muted-foreground">
                                Campaign {{ r.id
                                }}<template v-if="r.date">
                                    · {{ day(r.date) }}</template
                                >
                            </p>
                        </li>
                    </ul>
                    <Button
                        v-if="
                            (recallState[v.id]?.list?.length ?? 0) >
                            RECALLS_SHOWN
                        "
                        size="sm"
                        variant="ghost"
                        class="mt-1"
                        @click="recallsExpanded[v.id] = !recallsExpanded[v.id]"
                    >
                        {{
                            recallsExpanded[v.id]
                                ? 'Show fewer'
                                : `Show all ${recallState[v.id]!.list!.length}`
                        }}
                    </Button>
                    <p
                        v-if="recallState[v.id]?.list"
                        class="mt-1 text-xs text-muted-foreground"
                    >
                        Recalls apply to the model, not your exact car. Confirm
                        with the VIN at nhtsa.gov/recalls or a dealer.
                    </p>
                </div>

                <div v-if="canDocuments.view" class="text-sm">
                    <p class="mb-1 flex items-center gap-1 font-medium">
                        <FileText class="size-4" /> Documents
                    </p>
                    <ul v-if="v.documents.length" class="space-y-1">
                        <li
                            v-for="d in v.documents"
                            :key="d.id"
                            class="flex items-center justify-between gap-2"
                        >
                            <a
                                v-if="d.has_file"
                                :href="`/documents/${d.id}/file`"
                                target="_blank"
                                rel="noopener"
                                class="truncate text-primary underline-offset-2 hover:underline"
                                >{{ d.title }}</a
                            >
                            <span v-else class="truncate">{{ d.title }}</span>
                            <span
                                v-if="d.expires_on"
                                class="shrink-0 text-xs text-muted-foreground"
                                :class="{
                                    'text-destructive': d.expires_on < today,
                                }"
                                >{{
                                    d.expires_on < today
                                        ? 'Expired'
                                        : `Expires ${d.expires_on}`
                                }}</span
                            >
                        </li>
                    </ul>
                    <p v-else class="text-muted-foreground">
                        Insurance, registration… none filed yet.
                    </p>
                    <Link
                        v-if="canDocuments.create"
                        :href="`/documents?vehicle=${v.id}`"
                        class="mt-1 inline-block text-primary underline-offset-2 hover:underline"
                        >Add a document</Link
                    >
                </div>

                <details v-if="v.records.length" class="text-sm">
                    <summary class="cursor-pointer text-muted-foreground">
                        History ({{ v.records.length }}) · spent this year
                        {{ money(v.spent_year) }}
                    </summary>
                    <ul class="mt-2 divide-y">
                        <li
                            v-for="r in v.records"
                            :key="r.id"
                            class="flex items-start gap-2 py-2"
                        >
                            <div class="min-w-0 flex-1">
                                <p class="font-medium">{{ r.title }}</p>
                                <p class="text-muted-foreground">
                                    {{ day(r.occurred_on)
                                    }}<template v-if="r.odometer">
                                        ·
                                        {{
                                            r.odometer.toLocaleString()
                                        }}</template
                                    ><template v-if="r.cost !== null">
                                        · {{ money(r.cost) }}</template
                                    >
                                </p>
                                <p v-if="r.notes" class="text-muted-foreground">
                                    {{ r.notes }}
                                </p>
                            </div>
                            <Button
                                v-if="can.delete"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Delete ${r.title}`"
                                @click="removeRecord(r)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </li>
                    </ul>
                </details>
            </article>
        </PageShell>

        <Dialog v-model:open="vOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{
                        vEditing ? 'Edit vehicle' : 'Add a vehicle'
                    }}</DialogTitle>
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="saveVehicle">
                    <label class="block space-y-1 text-sm font-medium">
                        Name
                        <Input
                            v-model="vForm.name"
                            maxlength="80"
                            required
                            placeholder="Mom's van"
                        />
                    </label>
                    <div class="grid grid-cols-3 gap-3">
                        <label class="block space-y-1 text-sm font-medium">
                            Year
                            <Input
                                v-model="vForm.year"
                                type="number"
                                min="1900"
                                inputmode="numeric"
                            />
                        </label>
                        <label class="block space-y-1 text-sm font-medium">
                            Make
                            <Input v-model="vForm.make" maxlength="60" />
                        </label>
                        <label class="block space-y-1 text-sm font-medium">
                            Model
                            <Input v-model="vForm.model" maxlength="60" />
                        </label>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="block space-y-1 text-sm font-medium">
                            Plate
                            <Input v-model="vForm.plate" maxlength="20" />
                        </label>
                        <label class="block space-y-1 text-sm font-medium">
                            Odometer
                            <Input
                                v-model="vForm.odometer"
                                type="number"
                                min="0"
                                inputmode="numeric"
                            />
                        </label>
                    </div>
                    <div class="space-y-1">
                        <label class="block space-y-1 text-sm font-medium">
                            VIN (optional)
                            <div class="flex gap-2">
                                <Input
                                    v-model="vForm.vin"
                                    maxlength="17"
                                    class="uppercase"
                                    autocapitalize="characters"
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    :disabled="vinBusy"
                                    @click="lookupVin"
                                    >{{
                                        vinBusy ? 'Looking…' : 'Look up'
                                    }}</Button
                                >
                            </div>
                        </label>
                        <p
                            v-if="vinNote"
                            class="text-xs text-muted-foreground"
                            role="status"
                        >
                            {{ vinNote }}
                        </p>
                        <p v-else class="text-xs text-muted-foreground">
                            We'll fill in the year, make and model from the free
                            US NHTSA database. Only the VIN is sent.
                        </p>
                    </div>
                    <label class="block space-y-1 text-sm font-medium">
                        Notes
                        <Textarea
                            v-model="vForm.notes"
                            rows="2"
                            maxlength="1000"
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
                        <Button type="submit" :disabled="saving">{{
                            saving ? 'Saving…' : 'Save'
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="rOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle
                        >Log service · {{ rVehicle?.name }}</DialogTitle
                    >
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="saveRecord">
                    <label class="block space-y-1 text-sm font-medium">
                        What was done
                        <Input
                            v-model="rForm.title"
                            maxlength="100"
                            required
                            list="vehicle-jobs"
                            placeholder="Oil change"
                        />
                        <datalist id="vehicle-jobs">
                            <option v-for="s in SUGGEST" :key="s" :value="s" />
                        </datalist>
                    </label>
                    <div class="grid grid-cols-3 gap-3">
                        <label class="block space-y-1 text-sm font-medium">
                            Date
                            <Input
                                v-model="rForm.occurred_on"
                                type="date"
                                required
                            />
                        </label>
                        <label class="block space-y-1 text-sm font-medium">
                            Odometer
                            <Input
                                v-model="rForm.odometer"
                                type="number"
                                min="0"
                                inputmode="numeric"
                            />
                        </label>
                        <label class="block space-y-1 text-sm font-medium">
                            Cost
                            <Input
                                v-model="rForm.cost"
                                type="number"
                                min="0"
                                step="0.01"
                                inputmode="decimal"
                            />
                        </label>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="block space-y-1 text-sm font-medium">
                            Next due (date)
                            <Input v-model="rForm.next_due_on" type="date" />
                        </label>
                        <label class="block space-y-1 text-sm font-medium">
                            Next due (odometer)
                            <Input
                                v-model="rForm.next_due_odometer"
                                type="number"
                                min="0"
                                inputmode="numeric"
                            />
                        </label>
                    </div>
                    <label class="block space-y-1 text-sm font-medium">
                        Notes
                        <Textarea
                            v-model="rForm.notes"
                            rows="2"
                            maxlength="1000"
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
                        <Button type="submit" :disabled="saving">{{
                            saving ? 'Saving…' : 'Save'
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
