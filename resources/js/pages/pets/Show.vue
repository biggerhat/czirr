<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    Camera,
    Check,
    Footprints,
    PawPrint,
    Pencil,
    Pill,
    Plus,
    Trash2,
    Utensils,
    X,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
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
import {
    clock,
    daysUntil,
    LOG_LABEL,
    money,
    petAge,
    RECORD_LABEL,
    shortDate,
    showWeight,
    SPECIES_LABEL,
    timeAgo,
    weightLabel,
    weightToKg,
    weightUnits,
} from '@/lib/pets';
import type { BreadcrumbItem } from '@/types';

type Pet = {
    id: number;
    name: string;
    species: string;
    breed: string | null;
    color: string | null;
    sex: string | null;
    neutered: boolean;
    birthdate: string | null;
    adopted_on: string | null;
    microchip: string | null;
    vet_name: string | null;
    vet_phone: string | null;
    insurance_provider: string | null;
    insurance_policy: string | null;
    food: string | null;
    feeding_times: string[] | null;
    allergies: string | null;
    notes: string | null;
    is_active: boolean;
    passed_on: string | null;
    photo_url: string | null;
    sire_name: string | null;
    dam_name: string | null;
    lineage_notes: string | null;
    source_name: string | null;
    source_business: string | null;
    source_phone: string | null;
    source_email: string | null;
    source_address: string | null;
    source_notes: string | null;
};
type PetRecord = {
    id: number;
    kind: string;
    title: string;
    occurred_on: string;
    next_due_on: string | null;
    provider: string | null;
    cost_cents: number | null;
    notes: string | null;
};
type Slot = { time: string; given: boolean; by: string | null };
type Med = {
    id: number;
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
type Log = {
    id: number;
    kind: string;
    at: string;
    minutes: number | null;
    notes: string | null;
    by: string | null;
};
type Weight = { id: number; on: string; kg: number };

const props = defineProps<{
    pet: Pet;
    records: PetRecord[];
    medications: Med[];
    logs: Log[];
    today_counts: Record<string, number>;
    weights: Weight[];
    spend: {
        year: number;
        year_cents: number;
        total_cents: number;
        by_kind: Record<string, number>;
    };
    kinds: { records: string[]; logs: string[] };
    documents: {
        id: number;
        title: string;
        name: string | null;
        size: number;
        mime: string | null;
        added: string;
    }[];
    categories: { id: number; name: string }[];
    species: string[];
    today: string;
    can: { create: boolean; edit: boolean; delete: boolean; chore: boolean };
}>();

const { confirm: ask } = useConfirm();
const canSeePhotos = computed(() =>
    ((usePage().props.permissions as string[]) ?? []).includes('gallery.view'),
);

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Pets', href: '/pets' },
    { title: props.pet.name },
]);
const reload = () => router.reload();

const tabs = [
    { key: 'care', label: 'Care' },
    { key: 'health', label: 'Health' },
    { key: 'meds', label: 'Medicine' },
    { key: 'weight', label: 'Weight' },
    { key: 'about', label: 'About' },
] as const;
type Tab = (typeof tabs)[number]['key'];
const tab = ref<Tab>('care');

const dueIn = (iso: string) => daysUntil(iso, props.today);

// ── care: quick logs ────────────────────────────────────────────────────────
const quickKinds = computed(() =>
    [
        'feeding',
        'water',
        'treat',
        'walk',
        'potty',
        'play',
        'groom',
        'bath',
        'litter',
    ].filter(
        (k) =>
            k !== 'litter' ||
            ['cat', 'rabbit', 'small_mammal'].includes(props.pet.species),
    ),
);
async function quickLog(kind: string) {
    const res = await api('POST', `/pets/${props.pet.id}/logs`, { kind });
    if (res.ok) {
        toast.success(`${LOG_LABEL[kind]} logged`);
        reload();
    }
}
const logOpen = ref(false);
const logForm = ref({ kind: 'walk', minutes: '', notes: '', logged_at: '' });
async function saveLog() {
    const res = await api('POST', `/pets/${props.pet.id}/logs`, {
        kind: logForm.value.kind,
        minutes: logForm.value.minutes ? Number(logForm.value.minutes) : null,
        notes: logForm.value.notes || null,
        logged_at: logForm.value.logged_at || null,
    });
    if (res.ok) {
        logOpen.value = false;
        logForm.value = { kind: 'walk', minutes: '', notes: '', logged_at: '' };
        reload();
    }
}
async function removeLog(l: Log) {
    if (!(await ask('Remove this entry?'))) return;
    if ((await api('DELETE', `/pet-logs/${l.id}`)).ok) reload();
}

// ── medicine ────────────────────────────────────────────────────────────────
async function setGiven(m: Med, s: Slot, given: boolean) {
    s.given = given;
    const res = await api('POST', `/pet-medications/${m.id}/dose`, {
        time: s.time,
        given,
    });
    reload();
    if (!res.ok) s.given = !given;
}
const medOpen = ref(false);
const medId = ref<number | null>(null);
const medForm = ref({
    name: '',
    dose: '',
    times: ['08:00'] as string[],
    starts_on: '',
    ends_on: '',
    notes: '',
    is_active: true,
});
const medError = ref('');
function openMed(m?: Med) {
    medId.value = m?.id ?? null;
    medForm.value = m
        ? {
              name: m.name,
              dose: m.dose ?? '',
              times: [...m.times],
              starts_on: m.starts_on,
              ends_on: m.ends_on ?? '',
              notes: m.notes ?? '',
              is_active: m.is_active,
          }
        : {
              name: '',
              dose: '',
              times: ['08:00'],
              starts_on: props.today,
              ends_on: '',
              notes: '',
              is_active: true,
          };
    medError.value = '';
    medOpen.value = true;
}
async function saveMed() {
    const body = {
        ...medForm.value,
        dose: medForm.value.dose || null,
        ends_on: medForm.value.ends_on || null,
        notes: medForm.value.notes || null,
    };
    const res = medId.value
        ? await api('PUT', `/pet-medications/${medId.value}`, body)
        : await api('POST', `/pets/${props.pet.id}/medications`, body);
    if (res.ok) {
        toast.success('Saved');
        medOpen.value = false;
        reload();
    } else medError.value = res.message ?? 'Check the times and dates.';
}
async function removeMed(m: Med) {
    if (!(await ask(`Delete ${m.name} and its dose history?`))) return;
    if (
        (
            await api('DELETE', `/pet-medications/${m.id}`, undefined, {
                toast: 'Deleted',
            })
        ).ok
    )
        reload();
}

// ── health file ─────────────────────────────────────────────────────────────
const recOpen = ref(false);
const recId = ref<number | null>(null);
const recForm = ref({
    kind: 'vet_visit',
    title: '',
    occurred_on: '',
    next_due_on: '',
    provider: '',
    cost: '',
    notes: '',
    budget_category_id: '',
});
const recError = ref('');
const recFilter = ref('all');
const shownRecords = computed(() =>
    props.records.filter(
        (r) => recFilter.value === 'all' || r.kind === recFilter.value,
    ),
);
const upcoming = computed(() => {
    // Only the newest record of each title counts: renewing a vaccine retires the old due date.
    const seen = new Set<string>();
    const out: PetRecord[] = [];
    for (const r of props.records) {
        if (seen.has(r.title)) continue;
        seen.add(r.title);
        if (r.next_due_on) out.push(r);
    }

    return out.sort((a, b) => a.next_due_on!.localeCompare(b.next_due_on!));
});
function openRec(r?: PetRecord, preset?: Partial<typeof recForm.value>) {
    recId.value = r?.id ?? null;
    recForm.value = r
        ? {
              kind: r.kind,
              title: r.title,
              occurred_on: r.occurred_on,
              next_due_on: r.next_due_on ?? '',
              provider: r.provider ?? '',
              cost: r.cost_cents !== null ? String(r.cost_cents / 100) : '',
              notes: r.notes ?? '',
              budget_category_id: '',
          }
        : {
              kind: 'vet_visit',
              title: '',
              occurred_on: props.today,
              next_due_on: '',
              provider: props.pet.vet_name ?? '',
              cost: '',
              notes: '',
              budget_category_id: '',
              ...preset,
          };
    recError.value = '';
    recOpen.value = true;
}
async function saveRec() {
    const f = recForm.value;
    const body = {
        kind: f.kind,
        title: f.title,
        occurred_on: f.occurred_on,
        next_due_on: f.next_due_on || null,
        provider: f.provider || null,
        cost: f.cost === '' ? null : Number(f.cost),
        budget_category_id: f.budget_category_id
            ? Number(f.budget_category_id)
            : null,
        notes: f.notes || null,
    };
    const res = recId.value
        ? await api('PUT', `/pet-records/${recId.value}`, body)
        : await api('POST', `/pets/${props.pet.id}/records`, body);
    if (res.ok) {
        toast.success('Saved');
        recOpen.value = false;
        reload();
    } else recError.value = res.message ?? 'Check the dates and amount.';
}
async function removeRec(r: PetRecord) {
    if (!(await ask(`Delete “${r.title}”?`))) return;
    if (
        (
            await api('DELETE', `/pet-records/${r.id}`, undefined, {
                toast: 'Deleted',
            })
        ).ok
    )
        reload();
}

// ── weight ──────────────────────────────────────────────────────────────────
const units = ref(weightUnits());
const wForm = ref({ measured_on: props.today, value: '' });
const wUnit = computed(() => weightLabel(units.value));
const shownWeights = computed(() =>
    props.weights.map((w) => ({ ...w, v: showWeight(w.kg, units.value) })),
);
async function saveWeight() {
    const res = await api('POST', `/pets/${props.pet.id}/weights`, {
        measured_on: wForm.value.measured_on,
        weight_kg: weightToKg(Number(wForm.value.value), units.value),
    });
    if (res.ok) {
        wForm.value.value = '';
        toast.success('Weight saved');
        reload();
    }
}
async function removeWeight(w: Weight) {
    if (!(await ask('Delete this weigh-in?'))) return;
    if ((await api('DELETE', `/pet-weights/${w.id}`)).ok) reload();
}
const chart = computed(() => {
    const pts = shownWeights.value;
    if (pts.length < 2) return null;
    const t0 = new Date(pts[0].on).getTime();
    const span = new Date(pts[pts.length - 1].on).getTime() - t0 || 1;
    const vs = pts.map((p) => p.v);
    const lo = Math.min(...vs);
    const hi = Math.max(...vs);
    const range = hi - lo || 1;
    const xy = pts.map((p) => [
        8 + ((new Date(p.on).getTime() - t0) / span) * 284,
        92 - ((p.v - lo) / range) * 76,
    ]);

    return { d: xy.map((p) => p.join(',')).join(' '), dots: xy, lo, hi };
});

// ── about / profile ─────────────────────────────────────────────────────────
const aboutOpen = ref(false);
const about = ref<Record<string, any>>({});
const aboutError = ref('');
function openAbout() {
    const p = props.pet;
    about.value = {
        name: p.name,
        species: p.species,
        breed: p.breed ?? '',
        color: p.color ?? '',
        sex: p.sex ?? '',
        neutered: p.neutered,
        birthdate: p.birthdate ?? '',
        adopted_on: p.adopted_on ?? '',
        microchip: p.microchip ?? '',
        vet_name: p.vet_name ?? '',
        vet_phone: p.vet_phone ?? '',
        insurance_provider: p.insurance_provider ?? '',
        insurance_policy: p.insurance_policy ?? '',
        food: p.food ?? '',
        feeding_times: [...(p.feeding_times ?? [])],
        allergies: p.allergies ?? '',
        notes: p.notes ?? '',
        is_active: p.is_active,
        passed_on: p.passed_on ?? '',
        sire_name: p.sire_name ?? '',
        dam_name: p.dam_name ?? '',
        lineage_notes: p.lineage_notes ?? '',
        source_name: p.source_name ?? '',
        source_business: p.source_business ?? '',
        source_phone: p.source_phone ?? '',
        source_email: p.source_email ?? '',
        source_address: p.source_address ?? '',
        source_notes: p.source_notes ?? '',
    };
    aboutError.value = '';
    aboutOpen.value = true;
}
async function saveAbout() {
    const body: Record<string, any> = {};
    for (const [k, v] of Object.entries(about.value))
        body[k] = v === '' ? null : v;
    if (!body.feeding_times?.length) body.feeding_times = null;
    const res = await api('PUT', `/pets/${props.pet.id}`, body);
    if (res.ok) {
        toast.success('Saved');
        aboutOpen.value = false;
        reload();
    } else
        aboutError.value = res.message ?? 'Could not save — check the details.';
}
async function removePet() {
    if (
        !(await ask(
            `Delete ${props.pet.name} and everything on file? This can't be undone.`,
        ))
    )
        return;
    if (
        (
            await api('DELETE', `/pets/${props.pet.id}`, undefined, {
                toast: 'Deleted',
            })
        ).ok
    )
        router.visit('/pets');
}

const fileInput = ref<HTMLInputElement | null>(null);
async function uploadPhoto(e: Event) {
    const file = (e.target as HTMLInputElement).files?.[0];
    if (!file) return;
    const fd = new FormData();
    fd.append('photo', file);
    const res = await fetch(`/pets/${props.pet.id}/photo`, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(
                document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
            ),
        },
        body: fd,
    });
    (e.target as HTMLInputElement).value = '';
    if (res.ok) {
        reload();
    } else {
        toast.error(
            'Could not upload that photo (JPG, PNG or WebP under 8 MB).',
        );
    }
}
const docInput = ref<HTMLInputElement | null>(null);
const kb = (n: number) =>
    n > 1048576
        ? `${(n / 1048576).toFixed(1)} MB`
        : `${Math.max(1, Math.round(n / 1024))} KB`;
async function uploadDoc(e: Event) {
    const file = (e.target as HTMLInputElement).files?.[0];
    if (!file) return;
    const fd = new FormData();
    fd.append('file', file);
    const res = await fetch(`/pets/${props.pet.id}/documents`, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(
                document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
            ),
        },
        body: fd,
    });
    (e.target as HTMLInputElement).value = '';
    if (res.ok) {
        toast.success('Uploaded');
        reload();
    } else {
        toast.error(
            'Could not upload that file (PDF, JPG, PNG or WebP under 10 MB).',
        );
    }
}
async function removeDoc(d: { id: number; title: string }) {
    if (!(await ask(`Delete “${d.title}”?`))) return;
    if (
        (
            await api('DELETE', `/pet-documents/${d.id}`, undefined, {
                toast: 'Deleted',
            })
        ).ok
    )
        reload();
}

const choreTasks = computed(() => {
    const t = [
        { key: 'feed', label: `Feed ${props.pet.name}` },
        { key: 'water', label: 'Fresh water' },
    ];
    if (['dog', 'other'].includes(props.pet.species))
        t.push({ key: 'walk', label: `Walk ${props.pet.name}` });
    if (['cat', 'rabbit', 'small_mammal'].includes(props.pet.species))
        t.push({ key: 'litter', label: 'Clean the litter' });
    t.push({ key: 'groom', label: 'Brush' });

    return t;
});
async function makeChore(task: string) {
    const res = await api<{ name: string }>(
        'POST',
        `/pets/${props.pet.id}/chore`,
        { task, points: 1 },
    );
    if (res.ok) {
        toast.success(
            `Added the chore “${res.data?.name}” — assign it on the Chores page.`,
        );
    }
}

async function removePhoto() {
    if ((await api('DELETE', `/pets/${props.pet.id}/photo`)).ok) reload();
}
</script>

<template>
    <Head :title="pet.name" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="xl">
            <div class="flex items-center gap-4">
                <div class="relative shrink-0">
                    <img
                        v-if="pet.photo_url"
                        :src="pet.photo_url"
                        :alt="pet.name"
                        class="size-20 rounded-full object-cover"
                    />
                    <span
                        v-else
                        class="flex size-20 items-center justify-center rounded-full bg-primary/10 text-primary"
                        aria-hidden="true"
                    >
                        <PawPrint class="size-10" />
                    </span>
                    <template v-if="can.edit">
                        <button
                            type="button"
                            class="absolute -right-1 -bottom-1 flex size-9 items-center justify-center rounded-full border bg-background shadow-sm"
                            aria-label="Change photo"
                            @click="fileInput?.click()"
                        >
                            <Camera class="size-4" />
                        </button>
                        <input
                            ref="fileInput"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="sr-only"
                            tabindex="-1"
                            aria-hidden="true"
                            @change="uploadPhoto"
                        />
                    </template>
                </div>
                <div class="min-w-0 flex-1">
                    <h1 class="truncate text-2xl font-semibold tracking-tight">
                        {{ pet.name }}
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        {{ pet.breed || SPECIES_LABEL[pet.species]
                        }}<template v-if="petAge(pet.birthdate)">
                            · {{ petAge(pet.birthdate) }}</template
                        ><template v-if="pet.sex">
                            · {{ pet.sex
                            }}{{ pet.neutered ? ', fixed' : '' }}</template
                        >
                    </p>
                    <Badge v-if="!pet.is_active" variant="outline">{{
                        pet.passed_on ? 'In loving memory' : 'Paused'
                    }}</Badge>
                    <Link
                        v-if="canSeePhotos"
                        :href="`/gallery?pet=${pet.id}`"
                        class="mt-1 inline-block text-sm text-primary underline underline-offset-2"
                    >
                        Photos of {{ pet.name }}
                    </Link>
                </div>
                <Button
                    v-if="can.edit"
                    variant="outline"
                    size="sm"
                    @click="openAbout"
                    ><Pencil class="mr-1 size-4" /> Edit</Button
                >
            </div>

            <div
                role="tablist"
                aria-label="Pet sections"
                class="flex gap-1 overflow-x-auto rounded-lg border p-1"
            >
                <button
                    v-for="t in tabs"
                    :id="`tab-${t.key}`"
                    :key="t.key"
                    type="button"
                    role="tab"
                    :aria-selected="tab === t.key"
                    :aria-controls="`panel-${t.key}`"
                    class="min-h-10 flex-1 rounded-md px-3 text-sm font-medium whitespace-nowrap transition-colors"
                    :class="
                        tab === t.key
                            ? 'bg-primary text-primary-foreground'
                            : 'hover:bg-accent'
                    "
                    @click="tab = t.key"
                >
                    {{ t.label }}
                </button>
            </div>

            <!-- CARE -->
            <section
                v-show="tab === 'care'"
                id="panel-care"
                role="tabpanel"
                aria-labelledby="tab-care"
                class="space-y-4"
            >
                <div v-if="can.create" class="space-y-2">
                    <h2
                        class="text-sm font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Log it
                    </h2>
                    <ul class="grid grid-cols-3 gap-2 sm:grid-cols-5">
                        <li v-for="k in quickKinds" :key="k">
                            <button
                                type="button"
                                class="flex min-h-14 w-full flex-col items-center justify-center gap-0.5 rounded-lg border px-1 text-xs font-medium hover:bg-accent"
                                @click="quickLog(k)"
                            >
                                <Utensils
                                    v-if="k === 'feeding'"
                                    class="size-4"
                                />
                                <Footprints
                                    v-else-if="k === 'walk'"
                                    class="size-4"
                                />
                                <PawPrint v-else class="size-4" />
                                {{ LOG_LABEL[k] }}
                                <span
                                    v-if="today_counts[k]"
                                    class="text-[10px] text-muted-foreground"
                                    >{{ today_counts[k] }}× today</span
                                >
                            </button>
                        </li>
                    </ul>
                    <Button variant="ghost" size="sm" @click="logOpen = true"
                        >Log something earlier or with notes…</Button
                    >
                </div>

                <div
                    v-if="pet.feeding_times?.length || pet.food"
                    class="rounded-xl border bg-card p-3 text-sm"
                >
                    <div v-if="pet.food">
                        <span class="font-medium">Food:</span> {{ pet.food }}
                    </div>
                    <div v-if="pet.feeding_times?.length">
                        <span class="font-medium">Meals:</span>
                        {{ pet.feeding_times.map(clock).join(', ') }}
                        <span class="text-muted-foreground">
                            · fed {{ today_counts.feeding ?? 0 }}× today</span
                        >
                    </div>
                    <div v-if="pet.allergies" class="text-destructive">
                        <span class="font-medium">Allergies:</span>
                        {{ pet.allergies }}
                    </div>
                </div>

                <details
                    v-if="can.chore"
                    class="rounded-xl border bg-card p-3 text-sm"
                >
                    <summary class="cursor-pointer font-medium">
                        Make it a chore
                    </summary>
                    <p class="mt-2 text-muted-foreground">
                        Adds a chore (worth 1 point) you can assign and schedule
                        on the Chores page.
                    </p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <Button
                            v-for="c in choreTasks"
                            :key="c.key"
                            variant="outline"
                            size="sm"
                            @click="makeChore(c.key)"
                            >{{ c.label }}</Button
                        >
                    </div>
                </details>

                <div class="space-y-2">
                    <h2
                        class="text-sm font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Recent activity
                    </h2>
                    <ul v-if="logs.length" class="divide-y rounded-lg border">
                        <li
                            v-for="l in logs"
                            :key="l.id"
                            class="flex items-center gap-3 p-3"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-medium">
                                    {{ LOG_LABEL[l.kind] }}
                                    <span
                                        v-if="l.minutes"
                                        class="font-normal text-muted-foreground"
                                        >· {{ l.minutes }} min</span
                                    >
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ timeAgo(l.at)
                                    }}<template v-if="l.by">
                                        · {{ l.by }}</template
                                    ><template v-if="l.notes">
                                        · {{ l.notes }}</template
                                    >
                                </div>
                            </div>
                            <Button
                                v-if="can.delete"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Remove ${LOG_LABEL[l.kind]} entry`"
                                @click="removeLog(l)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">
                        Nothing logged yet.
                    </p>
                </div>
            </section>

            <!-- HEALTH FILE -->
            <section
                v-show="tab === 'health'"
                id="panel-health"
                role="tabpanel"
                aria-labelledby="tab-health"
                class="space-y-4"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="text-sm text-muted-foreground">
                        {{ spend.year }} spend
                        <span class="font-semibold text-foreground">{{
                            money(spend.year_cents)
                        }}</span>
                        · all time {{ money(spend.total_cents) }}
                    </div>
                    <Button v-if="can.edit" @click="openRec()"
                        ><Plus class="mr-1 size-4" /> Add record</Button
                    >
                </div>

                <div v-if="upcoming.length" class="space-y-2">
                    <h2
                        class="text-sm font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Coming up
                    </h2>
                    <ul class="space-y-2">
                        <li
                            v-for="r in upcoming"
                            :key="r.id"
                            class="flex items-center gap-3 rounded-xl border bg-card p-3"
                            :class="
                                dueIn(r.next_due_on!) < 0
                                    ? 'border-destructive/50'
                                    : ''
                            "
                        >
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-medium">
                                    {{ r.title }}
                                </div>
                                <div
                                    class="text-xs"
                                    :class="
                                        dueIn(r.next_due_on!) < 0
                                            ? 'text-destructive'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    {{
                                        dueIn(r.next_due_on!) < 0
                                            ? `Overdue since ${shortDate(r.next_due_on!)}`
                                            : dueIn(r.next_due_on!) === 0
                                              ? 'Due today'
                                              : `Due ${shortDate(r.next_due_on!)} (${dueIn(r.next_due_on!)} days)`
                                    }}
                                </div>
                            </div>
                            <Button
                                v-if="can.edit"
                                size="sm"
                                variant="outline"
                                @click="
                                    openRec(undefined, {
                                        kind: r.kind,
                                        title: r.title,
                                        provider: r.provider ?? '',
                                    })
                                "
                                >Done today</Button
                            >
                        </li>
                    </ul>
                </div>

                <div class="space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <h2
                            class="text-sm font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            History
                        </h2>
                        <select
                            v-model="recFilter"
                            aria-label="Filter records"
                            class="h-9 rounded-md border bg-background px-2 text-sm"
                        >
                            <option value="all">All</option>
                            <option
                                v-for="k in kinds.records"
                                :key="k"
                                :value="k"
                            >
                                {{ RECORD_LABEL[k] }}
                            </option>
                        </select>
                    </div>
                    <ul
                        v-if="shownRecords.length"
                        class="divide-y rounded-lg border"
                    >
                        <li
                            v-for="r in shownRecords"
                            :key="r.id"
                            class="flex items-start gap-3 p-3"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-medium">
                                    {{ r.title }}
                                    <Badge variant="secondary" class="ml-1">{{
                                        RECORD_LABEL[r.kind]
                                    }}</Badge>
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ shortDate(r.occurred_on)
                                    }}<template v-if="r.provider">
                                        · {{ r.provider }}</template
                                    ><template v-if="r.cost_cents !== null">
                                        · {{ money(r.cost_cents) }}</template
                                    ><template v-if="r.next_due_on">
                                        · next
                                        {{ shortDate(r.next_due_on) }}</template
                                    >
                                </div>
                                <p
                                    v-if="r.notes"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ r.notes }}
                                </p>
                            </div>
                            <div class="flex shrink-0">
                                <Button
                                    v-if="can.edit"
                                    variant="ghost"
                                    size="icon"
                                    :aria-label="`Edit ${r.title}`"
                                    @click="openRec(r)"
                                >
                                    <Pencil class="size-4" />
                                </Button>
                                <Button
                                    v-if="can.delete"
                                    variant="ghost"
                                    size="icon"
                                    :aria-label="`Delete ${r.title}`"
                                    @click="removeRec(r)"
                                >
                                    <Trash2 class="size-4" />
                                </Button>
                            </div>
                        </li>
                    </ul>
                    <EmptyState
                        v-else
                        :icon="PawPrint"
                        title="Nothing on file"
                        description="Log vaccines, vet visits, grooming and costs. Add a ‘next due’ date and the grown-ups get a reminder."
                    >
                        <Button v-if="can.edit" @click="openRec()"
                            >Add the first record</Button
                        >
                    </EmptyState>
                </div>
            </section>

            <!-- MEDICINE -->
            <section
                v-show="tab === 'meds'"
                id="panel-meds"
                role="tabpanel"
                aria-labelledby="tab-meds"
                class="space-y-4"
            >
                <div class="flex justify-end">
                    <Button v-if="can.edit" @click="openMed()"
                        ><Plus class="mr-1 size-4" /> Add medicine</Button
                    >
                </div>
                <ul v-if="medications.length" class="space-y-3">
                    <li
                        v-for="m in medications"
                        :key="m.id"
                        class="rounded-xl border bg-card p-3"
                    >
                        <div class="flex items-start gap-2">
                            <Pill
                                class="mt-0.5 size-4 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <div class="min-w-0 flex-1">
                                <div class="font-medium">
                                    {{ m.name }}
                                    <Badge
                                        v-if="m.dose"
                                        variant="secondary"
                                        class="ml-1"
                                        >{{ m.dose }}</Badge
                                    >
                                    <Badge
                                        v-if="!m.is_active"
                                        variant="outline"
                                        class="ml-1"
                                        >paused</Badge
                                    >
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ m.times.map(clock).join(', ') }} ·
                                    {{ shortDate(m.starts_on)
                                    }}{{
                                        m.ends_on
                                            ? ` – ${shortDate(m.ends_on)}`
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
                            <Button
                                v-if="can.edit"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Edit ${m.name}`"
                                @click="openMed(m)"
                            >
                                <Pencil class="size-4" />
                            </Button>
                            <Button
                                v-if="can.delete"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Delete ${m.name}`"
                                @click="removeMed(m)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                        <ul
                            v-if="m.due_today"
                            class="mt-2 flex flex-wrap gap-2"
                        >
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
                                        class="size-4 text-emerald-600"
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
                                        >given by {{ s.by }}</span
                                    >
                                </button>
                            </li>
                        </ul>
                    </li>
                </ul>
                <EmptyState
                    v-else
                    :icon="Pill"
                    title="No medicine"
                    description="Add heartworm, flea & tick or any prescription and the grown-ups are nudged at each dose."
                >
                    <Button v-if="can.edit" @click="openMed()"
                        >Add medicine</Button
                    >
                </EmptyState>
                <p class="text-xs text-muted-foreground">
                    A reminder and log only — follow your vet's instructions for
                    doses.
                </p>
            </section>

            <!-- WEIGHT -->
            <section
                v-show="tab === 'weight'"
                id="panel-weight"
                role="tabpanel"
                aria-labelledby="tab-weight"
                class="space-y-4"
            >
                <form
                    v-if="can.edit"
                    class="flex flex-wrap items-end gap-2"
                    @submit.prevent="saveWeight"
                >
                    <div class="space-y-1">
                        <Label for="w-date">Date</Label>
                        <Input
                            id="w-date"
                            v-model="wForm.measured_on"
                            type="date"
                            :max="today"
                            required
                            class="w-auto"
                        />
                    </div>
                    <div class="space-y-1">
                        <Label for="w-val">Weight ({{ wUnit }})</Label>
                        <Input
                            id="w-val"
                            v-model="wForm.value"
                            type="number"
                            step="0.01"
                            min="0.01"
                            required
                            class="w-28"
                        />
                    </div>
                    <Button type="submit">Add</Button>
                </form>

                <div v-if="chart" class="rounded-xl border bg-card p-3">
                    <svg
                        viewBox="0 0 300 100"
                        class="h-32 w-full"
                        role="img"
                        :aria-label="`Weight from ${chart.lo.toFixed(1)} to ${chart.hi.toFixed(1)} ${wUnit}`"
                    >
                        <polyline
                            :points="chart.d"
                            fill="none"
                            stroke="currentColor"
                            class="text-primary"
                            stroke-width="2"
                        />
                        <circle
                            v-for="(p, i) in chart.dots"
                            :key="i"
                            :cx="p[0]"
                            :cy="p[1]"
                            r="3"
                            class="fill-primary"
                        />
                    </svg>
                    <div
                        class="flex justify-between text-xs text-muted-foreground"
                    >
                        <span>{{ chart.lo.toFixed(1) }} {{ wUnit }}</span>
                        <span>{{ chart.hi.toFixed(1) }} {{ wUnit }}</span>
                    </div>
                </div>

                <ul v-if="weights.length" class="divide-y rounded-lg border">
                    <li
                        v-for="w in [...shownWeights].reverse()"
                        :key="w.id"
                        class="flex items-center gap-3 p-3"
                    >
                        <div class="flex-1 text-sm">
                            <span class="font-medium"
                                >{{ w.v.toFixed(1) }} {{ wUnit }}</span
                            >
                            <span class="text-muted-foreground">
                                · {{ shortDate(w.on) }}</span
                            >
                        </div>
                        <Button
                            v-if="can.delete"
                            variant="ghost"
                            size="icon"
                            aria-label="Delete weigh-in"
                            @click="removeWeight(w)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">
                    No weigh-ins yet.
                </p>
                <p class="text-xs text-muted-foreground">
                    Uses the same lb/kg choice as the Growth page on this
                    device.
                </p>
            </section>

            <!-- ABOUT -->
            <section
                v-show="tab === 'about'"
                id="panel-about"
                role="tabpanel"
                aria-labelledby="tab-about"
                class="space-y-4"
            >
                <dl
                    class="grid gap-x-6 gap-y-3 rounded-2xl border bg-card p-4 text-sm shadow-card sm:grid-cols-2"
                >
                    <template
                        v-for="[label, val] in [
                            ['Species', SPECIES_LABEL[pet.species]],
                            ['Breed', pet.breed],
                            ['Colour', pet.color],
                            [
                                'Birthday',
                                pet.birthdate ? shortDate(pet.birthdate) : null,
                            ],
                            [
                                'Adopted',
                                pet.adopted_on
                                    ? shortDate(pet.adopted_on)
                                    : null,
                            ],
                            ['Microchip', pet.microchip],
                            ['Vet', pet.vet_name],
                            ['Vet phone', pet.vet_phone],
                            ['Insurance', pet.insurance_provider],
                            ['Policy #', pet.insurance_policy],
                            ['Food', pet.food],
                            ['Allergies', pet.allergies],
                        ].filter((r) => r[1])"
                        :key="String(label)"
                    >
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                {{ label }}
                            </dt>
                            <dd class="font-medium">
                                <a
                                    v-if="label === 'Vet phone'"
                                    :href="`tel:${val}`"
                                    class="underline underline-offset-2"
                                    >{{ val }}</a
                                >
                                <template v-else>{{ val }}</template>
                            </dd>
                        </div>
                    </template>
                </dl>
                <div
                    v-if="pet.sire_name || pet.dam_name || pet.lineage_notes"
                    class="space-y-3 rounded-2xl border bg-card p-4 text-sm shadow-card"
                >
                    <h2
                        class="text-sm font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Parents
                    </h2>
                    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                        <div v-if="pet.sire_name">
                            <dt class="text-xs text-muted-foreground">
                                Sire (father)
                            </dt>
                            <dd class="font-medium">{{ pet.sire_name }}</dd>
                        </div>
                        <div v-if="pet.dam_name">
                            <dt class="text-xs text-muted-foreground">
                                Dam (mother)
                            </dt>
                            <dd class="font-medium">{{ pet.dam_name }}</dd>
                        </div>
                    </dl>
                    <p
                        v-if="pet.lineage_notes"
                        class="whitespace-pre-line text-muted-foreground"
                    >
                        {{ pet.lineage_notes }}
                    </p>
                </div>
                <div
                    v-if="
                        pet.source_name ||
                        pet.source_business ||
                        pet.source_phone ||
                        pet.source_email ||
                        pet.source_address ||
                        pet.source_notes
                    "
                    class="space-y-3 rounded-2xl border bg-card p-4 text-sm shadow-card"
                >
                    <h2
                        class="text-sm font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Where {{ pet.name }} came from
                    </h2>
                    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                        <div v-if="pet.source_business">
                            <dt class="text-xs text-muted-foreground">
                                Business / shelter
                            </dt>
                            <dd class="font-medium">
                                {{ pet.source_business }}
                            </dd>
                        </div>
                        <div v-if="pet.source_name">
                            <dt class="text-xs text-muted-foreground">
                                Contact
                            </dt>
                            <dd class="font-medium">{{ pet.source_name }}</dd>
                        </div>
                        <div v-if="pet.source_phone">
                            <dt class="text-xs text-muted-foreground">Phone</dt>
                            <dd class="font-medium">
                                <a
                                    :href="`tel:${pet.source_phone}`"
                                    class="underline underline-offset-2"
                                    >{{ pet.source_phone }}</a
                                >
                            </dd>
                        </div>
                        <div v-if="pet.source_email">
                            <dt class="text-xs text-muted-foreground">Email</dt>
                            <dd class="font-medium break-all">
                                <a
                                    :href="`mailto:${pet.source_email}`"
                                    class="underline underline-offset-2"
                                    >{{ pet.source_email }}</a
                                >
                            </dd>
                        </div>
                        <div v-if="pet.source_address" class="sm:col-span-2">
                            <dt class="text-xs text-muted-foreground">
                                Address
                            </dt>
                            <dd class="font-medium">
                                {{ pet.source_address }}
                            </dd>
                        </div>
                    </dl>
                    <p
                        v-if="pet.source_notes"
                        class="whitespace-pre-line text-muted-foreground"
                    >
                        {{ pet.source_notes }}
                    </p>
                </div>
                <p
                    v-if="pet.notes"
                    class="rounded-2xl border bg-card p-4 text-sm whitespace-pre-line shadow-card"
                >
                    {{ pet.notes }}
                </p>
                <div class="space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <h2
                            class="text-sm font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            Documents
                        </h2>
                        <template v-if="can.edit">
                            <Button
                                variant="outline"
                                size="sm"
                                @click="docInput?.click()"
                                ><Plus class="mr-1 size-4" /> Upload</Button
                            >
                            <input
                                ref="docInput"
                                type="file"
                                accept="application/pdf,image/jpeg,image/png,image/webp"
                                class="sr-only"
                                tabindex="-1"
                                aria-hidden="true"
                                @change="uploadDoc"
                            />
                        </template>
                    </div>
                    <ul
                        v-if="documents.length"
                        class="divide-y rounded-lg border"
                    >
                        <li
                            v-for="d in documents"
                            :key="d.id"
                            class="flex items-center gap-3 p-3"
                        >
                            <a
                                :href="`/pet-documents/${d.id}`"
                                target="_blank"
                                rel="noopener"
                                class="min-w-0 flex-1 text-sm underline-offset-2 hover:underline"
                            >
                                <span class="block truncate font-medium">{{
                                    d.title
                                }}</span>
                                <span class="text-xs text-muted-foreground"
                                    >{{ shortDate(d.added) }} ·
                                    {{ kb(d.size) }}</span
                                >
                            </a>
                            <Button
                                v-if="can.delete"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Delete ${d.title}`"
                                @click="removeDoc(d)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">
                        Vet reports, vaccine certificates, insurance cards —
                        kept private to the family.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-if="can.edit && pet.photo_url"
                        variant="outline"
                        size="sm"
                        @click="removePhoto"
                        >Remove photo</Button
                    >
                    <Button
                        v-if="can.delete"
                        variant="outline"
                        size="sm"
                        class="text-destructive"
                        @click="removePet"
                    >
                        <Trash2 class="mr-1 size-4" /> Delete {{ pet.name }}
                    </Button>
                </div>
            </section>
        </PageShell>

        <!-- log with details -->
        <Dialog v-model:open="logOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Log activity</DialogTitle>
                    <DialogDescription
                        >Add a walk, meal or anything else — now or
                        earlier.</DialogDescription
                    >
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="saveLog">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label for="lg-kind">What</Label>
                            <select
                                id="lg-kind"
                                v-model="logForm.kind"
                                class="h-9 w-full rounded-md border bg-background px-2 text-sm"
                            >
                                <option
                                    v-for="k in kinds.logs"
                                    :key="k"
                                    :value="k"
                                >
                                    {{ LOG_LABEL[k] }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-1">
                            <Label for="lg-min">Minutes</Label>
                            <Input
                                id="lg-min"
                                v-model="logForm.minutes"
                                type="number"
                                min="1"
                                max="1440"
                            />
                        </div>
                    </div>
                    <div class="space-y-1">
                        <Label for="lg-at">When (blank = now)</Label>
                        <Input
                            id="lg-at"
                            v-model="logForm.logged_at"
                            type="datetime-local"
                        />
                    </div>
                    <div class="space-y-1">
                        <Label for="lg-notes">Notes</Label>
                        <Input
                            id="lg-notes"
                            v-model="logForm.notes"
                            maxlength="300"
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="logOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit">Save</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- record -->
        <Dialog v-model:open="recOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle
                        >{{ recId ? 'Edit' : 'Add' }} record</DialogTitle
                    >
                    <DialogDescription
                        >Set “next due” to get a reminder a week ahead and on
                        the day.</DialogDescription
                    >
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="saveRec">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label for="rc-kind">Type</Label>
                            <select
                                id="rc-kind"
                                v-model="recForm.kind"
                                class="h-9 w-full rounded-md border bg-background px-2 text-sm"
                            >
                                <option
                                    v-for="k in kinds.records"
                                    :key="k"
                                    :value="k"
                                >
                                    {{ RECORD_LABEL[k] }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-1">
                            <Label for="rc-title">What</Label>
                            <Input
                                id="rc-title"
                                v-model="recForm.title"
                                required
                                maxlength="160"
                                placeholder="Rabies booster"
                            />
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label for="rc-on">Date</Label>
                            <Input
                                id="rc-on"
                                v-model="recForm.occurred_on"
                                type="date"
                                required
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="rc-next">Next due (optional)</Label>
                            <Input
                                id="rc-next"
                                v-model="recForm.next_due_on"
                                type="date"
                                :min="recForm.occurred_on"
                            />
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label for="rc-prov">Vet / provider</Label>
                            <Input
                                id="rc-prov"
                                v-model="recForm.provider"
                                maxlength="120"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="rc-cost">Cost ($)</Label>
                            <Input
                                id="rc-cost"
                                v-model="recForm.cost"
                                type="number"
                                step="0.01"
                                min="0"
                            />
                        </div>
                    </div>
                    <div
                        v-if="!recId && categories.length && recForm.cost"
                        class="space-y-1"
                    >
                        <Label for="rc-cat">Also add to the budget as</Label>
                        <select
                            id="rc-cat"
                            v-model="recForm.budget_category_id"
                            class="h-9 w-full rounded-md border bg-background px-2 text-sm"
                        >
                            <option value="">Don't add to the budget</option>
                            <option
                                v-for="c in categories"
                                :key="c.id"
                                :value="String(c.id)"
                            >
                                {{ c.name }}
                            </option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <Label for="rc-notes">Notes</Label>
                        <Input
                            id="rc-notes"
                            v-model="recForm.notes"
                            maxlength="1000"
                        />
                    </div>
                    <p v-if="recError" class="text-sm text-destructive">
                        {{ recError }}
                    </p>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="recOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit">Save</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- medicine -->
        <Dialog v-model:open="medOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle
                        >{{ medId ? 'Edit' : 'Add' }} medicine</DialogTitle
                    >
                    <DialogDescription
                        >Times are in the family's local
                        time.</DialogDescription
                    >
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="saveMed">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label for="pm-name">Medicine</Label>
                            <Input
                                id="pm-name"
                                v-model="medForm.name"
                                required
                                maxlength="120"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="pm-dose">Dose</Label>
                            <Input
                                id="pm-dose"
                                v-model="medForm.dose"
                                maxlength="120"
                                placeholder="1 chew"
                            />
                        </div>
                    </div>
                    <fieldset class="space-y-2">
                        <legend class="text-sm font-medium">
                            Times each day
                        </legend>
                        <div
                            v-for="(_, i) in medForm.times"
                            :key="i"
                            class="flex items-center gap-2"
                        >
                            <Input
                                v-model="medForm.times[i]"
                                type="time"
                                required
                                :aria-label="`Time ${i + 1}`"
                                class="w-auto"
                            />
                            <Button
                                v-if="medForm.times.length > 1"
                                type="button"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Remove time ${i + 1}`"
                                @click="medForm.times.splice(i, 1)"
                            >
                                <X class="size-4" />
                            </Button>
                        </div>
                        <Button
                            v-if="medForm.times.length < 6"
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="medForm.times.push('12:00')"
                        >
                            <Plus class="mr-1 size-4" /> Add a time
                        </Button>
                    </fieldset>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label for="pm-start">Starts</Label>
                            <Input
                                id="pm-start"
                                v-model="medForm.starts_on"
                                type="date"
                                required
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="pm-end">Ends (optional)</Label>
                            <Input
                                id="pm-end"
                                v-model="medForm.ends_on"
                                type="date"
                                :min="medForm.starts_on"
                            />
                        </div>
                    </div>
                    <div class="space-y-1">
                        <Label for="pm-notes">Notes</Label>
                        <Input
                            id="pm-notes"
                            v-model="medForm.notes"
                            maxlength="500"
                        />
                    </div>
                    <div class="flex items-center gap-2">
                        <Checkbox
                            id="pm-active"
                            :model-value="medForm.is_active"
                            @update:model-value="medForm.is_active = !!$event"
                        />
                        <Label for="pm-active" class="cursor-pointer"
                            >Active (uncheck to pause reminders)</Label
                        >
                    </div>
                    <p v-if="medError" class="text-sm text-destructive">
                        {{ medError }}
                    </p>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="medOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit">Save</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- profile -->
        <Dialog v-model:open="aboutOpen">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Edit {{ pet.name }}</DialogTitle>
                    <DialogDescription
                        >Meal times here drive “time to feed”
                        reminders.</DialogDescription
                    >
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="saveAbout">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label for="ab-name">Name</Label>
                            <Input
                                id="ab-name"
                                v-model="about.name"
                                required
                                maxlength="80"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="ab-species">Kind of pet</Label>
                            <select
                                id="ab-species"
                                v-model="about.species"
                                class="h-9 w-full rounded-md border bg-background px-2 text-sm"
                            >
                                <option
                                    v-for="s in species"
                                    :key="s"
                                    :value="s"
                                >
                                    {{ SPECIES_LABEL[s] }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-1">
                            <Label for="ab-breed">Breed</Label>
                            <Input
                                id="ab-breed"
                                v-model="about.breed"
                                maxlength="80"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="ab-color">Colour</Label>
                            <Input
                                id="ab-color"
                                v-model="about.color"
                                maxlength="80"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="ab-sex">Sex</Label>
                            <select
                                id="ab-sex"
                                v-model="about.sex"
                                class="h-9 w-full rounded-md border bg-background px-2 text-sm"
                            >
                                <option value="">Unknown</option>
                                <option value="female">Female</option>
                                <option value="male">Male</option>
                            </select>
                        </div>
                        <div class="flex items-end gap-2 pb-2">
                            <Checkbox
                                id="ab-fixed"
                                :model-value="about.neutered"
                                @update:model-value="about.neutered = !!$event"
                            />
                            <Label for="ab-fixed" class="cursor-pointer"
                                >Spayed / neutered</Label
                            >
                        </div>
                        <div class="space-y-1">
                            <Label for="ab-birth">Birthday</Label>
                            <Input
                                id="ab-birth"
                                v-model="about.birthdate"
                                type="date"
                                :max="today"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="ab-adopt">Adopted on</Label>
                            <Input
                                id="ab-adopt"
                                v-model="about.adopted_on"
                                type="date"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="ab-chip">Microchip #</Label>
                            <Input
                                id="ab-chip"
                                v-model="about.microchip"
                                maxlength="40"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="ab-vet">Vet</Label>
                            <Input
                                id="ab-vet"
                                v-model="about.vet_name"
                                maxlength="120"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="ab-vetph">Vet phone</Label>
                            <Input
                                id="ab-vetph"
                                v-model="about.vet_phone"
                                type="tel"
                                maxlength="40"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="ab-ins">Insurance</Label>
                            <Input
                                id="ab-ins"
                                v-model="about.insurance_provider"
                                maxlength="120"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="ab-pol">Policy #</Label>
                            <Input
                                id="ab-pol"
                                v-model="about.insurance_policy"
                                maxlength="80"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="ab-food">Food</Label>
                            <Input
                                id="ab-food"
                                v-model="about.food"
                                maxlength="200"
                                placeholder="1 cup kibble"
                            />
                        </div>
                    </div>
                    <fieldset class="space-y-2">
                        <legend class="text-sm font-medium">Meal times</legend>
                        <div
                            v-for="(_, i) in about.feeding_times as string[]"
                            :key="i"
                            class="flex items-center gap-2"
                        >
                            <Input
                                v-model="about.feeding_times[i]"
                                type="time"
                                required
                                :aria-label="`Meal ${i + 1}`"
                                class="w-auto"
                            />
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Remove meal ${i + 1}`"
                                @click="about.feeding_times.splice(i, 1)"
                            >
                                <X class="size-4" />
                            </Button>
                        </div>
                        <Button
                            v-if="(about.feeding_times ?? []).length < 8"
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="about.feeding_times.push('08:00')"
                        >
                            <Plus class="mr-1 size-4" /> Add a meal
                        </Button>
                    </fieldset>
                    <fieldset class="space-y-3">
                        <legend class="text-sm font-medium">
                            Parents (for your records)
                        </legend>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="space-y-1">
                                <Label for="ab-sire">Sire (father)</Label>
                                <Input
                                    id="ab-sire"
                                    v-model="about.sire_name"
                                    maxlength="120"
                                />
                            </div>
                            <div class="space-y-1">
                                <Label for="ab-dam">Dam (mother)</Label>
                                <Input
                                    id="ab-dam"
                                    v-model="about.dam_name"
                                    maxlength="120"
                                />
                            </div>
                        </div>
                        <div class="space-y-1">
                            <Label for="ab-lineage"
                                >Registry #, litter, pedigree…</Label
                            >
                            <Input
                                id="ab-lineage"
                                v-model="about.lineage_notes"
                                maxlength="500"
                            />
                        </div>
                    </fieldset>
                    <fieldset class="space-y-3">
                        <legend class="text-sm font-medium">
                            Where they came from (for your records)
                        </legend>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="space-y-1">
                                <Label for="ab-sbiz"
                                    >Business / shelter / breeder</Label
                                >
                                <Input
                                    id="ab-sbiz"
                                    v-model="about.source_business"
                                    maxlength="160"
                                />
                            </div>
                            <div class="space-y-1">
                                <Label for="ab-sname">Contact name</Label>
                                <Input
                                    id="ab-sname"
                                    v-model="about.source_name"
                                    maxlength="120"
                                />
                            </div>
                            <div class="space-y-1">
                                <Label for="ab-sph">Phone</Label>
                                <Input
                                    id="ab-sph"
                                    v-model="about.source_phone"
                                    type="tel"
                                    maxlength="40"
                                />
                            </div>
                            <div class="space-y-1">
                                <Label for="ab-smail">Email</Label>
                                <Input
                                    id="ab-smail"
                                    v-model="about.source_email"
                                    type="email"
                                    maxlength="160"
                                />
                            </div>
                        </div>
                        <div class="space-y-1">
                            <Label for="ab-saddr">Address</Label>
                            <Input
                                id="ab-saddr"
                                v-model="about.source_address"
                                maxlength="255"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="ab-snotes"
                                >Notes (contract, price paid…)</Label
                            >
                            <Input
                                id="ab-snotes"
                                v-model="about.source_notes"
                                maxlength="500"
                            />
                        </div>
                    </fieldset>
                    <div class="space-y-1">
                        <Label for="ab-allergy">Allergies / conditions</Label>
                        <Input
                            id="ab-allergy"
                            v-model="about.allergies"
                            maxlength="500"
                        />
                    </div>
                    <div class="space-y-1">
                        <Label for="ab-notes">Notes</Label>
                        <textarea
                            id="ab-notes"
                            v-model="about.notes"
                            rows="3"
                            maxlength="5000"
                            class="w-full rounded-md border bg-background px-3 py-2 text-sm"
                        />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="flex items-center gap-2">
                            <Checkbox
                                id="ab-active"
                                :model-value="about.is_active"
                                @update:model-value="about.is_active = !!$event"
                            />
                            <Label for="ab-active" class="cursor-pointer"
                                >Active (reminders on)</Label
                            >
                        </div>
                        <div class="space-y-1">
                            <Label for="ab-passed"
                                >Passed away (optional)</Label
                            >
                            <Input
                                id="ab-passed"
                                v-model="about.passed_on"
                                type="date"
                            />
                        </div>
                    </div>
                    <p v-if="aboutError" class="text-sm text-destructive">
                        {{ aboutError }}
                    </p>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="aboutOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit">Save</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
