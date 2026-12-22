<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import GrowthChart from '@/components/growth/GrowthChart.vue';
import type { ChartPoint } from '@/components/growth/GrowthChart.vue';
import MemberAvatar from '@/components/MemberAvatar.vue';
import PageShell from '@/components/PageShell.vue';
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
import {
    formatAge,
    formatDate,
    formatValue,
    fromDisplay,
    METRIC_LABEL,
    ordinal,
    toDisplay,
    unitLabel,
    valueOf,
    type Units,
} from '@/lib/growth';
import type { BreadcrumbItem } from '@/types';
import type {
    GrowthCurves,
    GrowthMeasurement,
    GrowthMember,
    GrowthMetric,
} from '@/types/growth';

const { confirm: ask } = useConfirm();

const props = defineProps<{
    members: GrowthMember[];
    selectedId: number | null;
    ageMonths: number | null;
    measurements: GrowthMeasurement[];
    curves: GrowthCurves | null;
    maxReferenceMonths: number;
    can: { create: boolean; edit: boolean; delete: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Family', href: '/family' },
    { title: 'Growth' },
];

// --- units (per device) ----------------------------------------------------
const units = ref<Units>('imperial');
try {
    const saved = localStorage.getItem('growth-units');
    if (saved === 'metric' || saved === 'imperial') units.value = saved;
} catch {
    /* storage unavailable */
}
watch(units, (u) => {
    try {
        localStorage.setItem('growth-units', u);
    } catch {
        /* ignore */
    }
});

const member = computed(
    () => props.members.find((m) => m.id === props.selectedId) ?? null,
);
const grownUp = computed(
    () =>
        props.ageMonths !== null && props.ageMonths > props.maxReferenceMonths,
);
const hasReference = computed(() => props.curves !== null);

function pickMember(id: number) {
    router.get('/growth', { member: id }, { preserveScroll: true });
}

// --- metric tabs -----------------------------------------------------------
const metric = ref<GrowthMetric>('height');
const fullRange = ref(false);

const metrics = computed<GrowthMetric[]>(() => {
    const out: GrowthMetric[] = ['height', 'weight'];
    // BMI means little before age 2 (and the CDC has no reference for it).
    if (
        props.measurements.some(
            (m) =>
                m.bmi !== null && (m.age_months === null || m.age_months >= 24),
        )
    ) {
        out.push('bmi');
    }
    if (
        props.measurements.some((m) => m.head_cm !== null) ||
        (props.ageMonths !== null && props.ageMonths <= 36)
    ) {
        out.push('head');
    }

    return out;
});
watch(metrics, (list) => {
    if (!list.includes(metric.value)) metric.value = 'height';
});

function decimalYear(iso: string): number {
    const d = new Date(`${iso}T00:00:00`);
    const start = new Date(d.getFullYear(), 0, 1).getTime();
    const end = new Date(d.getFullYear() + 1, 0, 1).getTime();

    return d.getFullYear() + (d.getTime() - start) / (end - start);
}

const chartPoints = computed<ChartPoint[]>(() =>
    props.measurements.flatMap((m) => {
        const y = valueOf(m, metric.value);
        if (y === null) return [];

        return [
            {
                x:
                    m.age_months !== null
                        ? m.age_months / 12
                        : decimalYear(m.measured_on),
                y,
                date: formatDate(m.measured_on),
                age: formatAge(m.age_months),
                ref: m.ref[metric.value],
            },
        ];
    }),
);

const chartBands = computed(() => props.curves?.[metric.value] ?? []);
const chartLabel = computed(
    () =>
        `${METRIC_LABEL[metric.value]} over time for ${member.value?.name ?? ''}` +
        (chartBands.value.length
            ? ', against the CDC 3rd–97th percentile range'
            : ''),
);

// --- summary cards ---------------------------------------------------------
type Summary = {
    metric: GrowthMetric;
    latest: GrowthMeasurement;
    value: number;
    since: string | null;
    year: string | null;
};

function delta(metricKey: GrowthMetric, from: number, to: number): string {
    const d =
        toDisplay(metricKey, to, units.value) -
        toDisplay(metricKey, from, units.value);
    const rounded = Math.round(d * 10) / 10;

    return `${rounded > 0 ? '+' : ''}${rounded} ${unitLabel(metricKey, units.value)}`;
}

const summaries = computed<Summary[]>(() =>
    metrics.value.flatMap((k) => {
        const withValue = props.measurements.filter(
            (m) => valueOf(m, k) !== null,
        );
        const latest = withValue[withValue.length - 1];
        if (!latest) return [];
        const value = valueOf(latest, k) as number;
        const prev = withValue[withValue.length - 2];

        // The reading closest to a year before the latest (9–15 months back).
        const t = new Date(`${latest.measured_on}T00:00:00`).getTime();
        const yearAgo = withValue
            .slice(0, -1)
            .map((m) => ({
                m,
                gap:
                    (t - new Date(`${m.measured_on}T00:00:00`).getTime()) /
                    86_400_000,
            }))
            .filter((x) => x.gap >= 270 && x.gap <= 460)
            .sort((a, b) => Math.abs(a.gap - 365) - Math.abs(b.gap - 365))[0];

        return [
            {
                metric: k,
                latest,
                value,
                since: prev
                    ? `${delta(k, valueOf(prev, k) as number, value)} since ${formatDate(prev.measured_on)}`
                    : null,
                year: yearAgo
                    ? `${delta(k, valueOf(yearAgo.m, k) as number, value)} over the past year`
                    : null,
            },
        ];
    }),
);

const compareWord: Record<GrowthMetric, string> = {
    height: 'taller than',
    weight: 'heavier than',
    bmi: 'higher BMI than',
    head: 'larger than',
};

function adultBmiLabel(bmi: number): string {
    if (bmi < 18.5) return 'Underweight range';
    if (bmi < 25) return 'Healthy range';
    if (bmi < 30) return 'Overweight range';

    return 'Obesity range';
}

// --- birth date / sex ------------------------------------------------------
const profile = ref({ birthdate: '', sex: '' });
const profileError = ref('');
watch(
    member,
    (m) => {
        profile.value = { birthdate: m?.birthdate ?? '', sex: m?.sex ?? '' };
        profileError.value = '';
    },
    { immediate: true },
);

async function saveProfile() {
    if (!member.value) return;
    profileError.value = '';
    const res = await api('PATCH', `/growth/members/${member.value.id}`, {
        birthdate: profile.value.birthdate || null,
        sex: profile.value.sex || null,
    });
    if (res.ok) router.reload();
    else profileError.value = res.message ?? 'Could not save.';
}

// --- add / edit ------------------------------------------------------------
const dialogOpen = ref(false);
const editingId = ref<number | null>(null);
const form = ref({ date: '', height: '', weight: '', head: '', notes: '' });
const formError = ref('');
const saving = ref(false);

function today(): string {
    const d = new Date();

    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

const show = (metricKey: GrowthMetric, v: number | null) =>
    v === null
        ? ''
        : String(Math.round(toDisplay(metricKey, v, units.value) * 100) / 100);

function openAdd() {
    editingId.value = null;
    form.value = { date: today(), height: '', weight: '', head: '', notes: '' };
    formError.value = '';
    dialogOpen.value = true;
}

function openEdit(m: GrowthMeasurement) {
    editingId.value = m.id;
    form.value = {
        date: m.measured_on,
        height: show('height', m.height_cm),
        weight: show('weight', m.weight_kg),
        head: show('head', m.head_cm),
        notes: m.notes ?? '',
    };
    formError.value = '';
    dialogOpen.value = true;
}

function metricOrNull(
    metricKey: GrowthMetric,
    raw: string | number | null,
): number | null {
    if (raw === null || String(raw).trim() === '') return null;
    const n = Number(raw);

    return Number.isFinite(n)
        ? Math.round(fromDisplay(metricKey, n, units.value) * 100) / 100
        : null;
}

async function save() {
    if (!member.value) return;
    saving.value = true;
    formError.value = '';
    const body = {
        family_member_id: member.value.id,
        measured_on: form.value.date,
        height_cm: metricOrNull('height', form.value.height),
        weight_kg: metricOrNull('weight', form.value.weight),
        head_cm: metricOrNull('head', form.value.head),
        notes: form.value.notes || null,
    };
    const res = editingId.value
        ? await api('PUT', `/growth/${editingId.value}`, body)
        : await api('POST', '/growth', body);
    saving.value = false;
    if (res.ok) {
        toast.success('Saved');
        dialogOpen.value = false;
        router.reload();
    } else {
        formError.value =
            res.message ?? 'Could not save — check the numbers and date.';
    }
}

async function remove(m: GrowthMeasurement) {
    if (!(await ask(`Delete the ${formatDate(m.measured_on)} measurement?`)))
        return;
    const res = await api('DELETE', `/growth/${m.id}`, undefined, {
        toast: 'Deleted',
    });
    if (res.ok) router.reload();
}

const showHead = computed(
    () =>
        (props.ageMonths !== null && props.ageMonths <= 36) ||
        props.measurements.some((m) => m.head_cm !== null) ||
        form.value.head !== '',
);

const tableRows = computed(() => [...props.measurements].reverse());
</script>

<template>
    <Head title="Growth" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="2xl" section="family">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Growth
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Height, weight and more over time, compared with CDC
                        averages for age.
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <div
                        class="inline-flex rounded-md border p-0.5 text-sm"
                        role="group"
                        aria-label="Units"
                    >
                        <button
                            v-for="u in ['imperial', 'metric'] as const"
                            :key="u"
                            type="button"
                            class="rounded px-2.5 py-1 capitalize"
                            :class="
                                units === u
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            :aria-pressed="units === u"
                            @click="units = u"
                        >
                            {{ u === 'imperial' ? 'ft / lb' : 'cm / kg' }}
                        </button>
                    </div>
                    <Button v-if="can.create && member" @click="openAdd">
                        <Plus class="mr-1 size-4" /> Add measurement
                    </Button>
                </div>
            </div>

            <div class="flex flex-wrap gap-2" role="group" aria-label="Person">
                <button
                    v-for="m in members"
                    :key="m.id"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-full border py-1 pr-3 pl-1.5 text-sm transition-colors"
                    :class="
                        m.id === selectedId
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'hover:bg-accent'
                    "
                    :aria-pressed="m.id === selectedId"
                    @click="pickMember(m.id)"
                >
                    <MemberAvatar
                        :name="m.name"
                        :color="m.color"
                        :src="m.avatar_url"
                        size="xs"
                    />
                    {{ m.name }}
                </button>
            </div>

            <p v-if="!member" class="text-sm text-muted-foreground">
                Add people on the Family page to start tracking.
            </p>

            <template v-else>
                <!-- Needs birth date + sex for the percentile curves -->
                <div
                    v-if="!hasReference && can.edit"
                    class="rounded-lg border border-dashed p-4"
                >
                    <p class="text-sm font-medium">
                        Add {{ member.name }}'s birth date and sex to compare
                        with averages
                    </p>
                    <p class="mb-3 text-xs text-muted-foreground">
                        The CDC curves are different for boys and girls and
                        depend on exact age. Without these, you still get a
                        trend line.
                    </p>
                    <form
                        class="flex flex-wrap items-end gap-3"
                        @submit.prevent="saveProfile"
                    >
                        <div class="space-y-1">
                            <Label for="g-birth">Birth date</Label>
                            <Input
                                id="g-birth"
                                v-model="profile.birthdate"
                                type="date"
                                :max="today()"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="g-sex">Sex (for the reference)</Label>
                            <select
                                id="g-sex"
                                v-model="profile.sex"
                                class="h-9 rounded-md border bg-background px-3 text-sm"
                            >
                                <option value="">Not set</option>
                                <option value="male">Male</option>
                                <option value="female">Female</option>
                            </select>
                        </div>
                        <Button type="submit" variant="secondary">Save</Button>
                        <p v-if="profileError" class="text-sm text-destructive">
                            {{ profileError }}
                        </p>
                    </form>
                </div>

                <p
                    v-if="grownUp"
                    class="rounded-md bg-muted px-3 py-2 text-sm text-muted-foreground"
                >
                    The CDC percentile curves stop at age 20, so grown-ups get a
                    trend line (and a BMI range) instead.
                </p>

                <div
                    v-if="measurements.length === 0"
                    class="rounded-lg border p-8 text-center"
                >
                    <p class="font-medium">
                        No measurements for {{ member.name }} yet
                    </p>
                    <p class="mb-4 text-sm text-muted-foreground">
                        A doorframe pencil mark or the last doctor visit is a
                        fine place to start.
                    </p>
                    <Button v-if="can.create" @click="openAdd">
                        <Plus class="mr-1 size-4" /> Add the first one
                    </Button>
                </div>

                <template v-else>
                    <!-- Latest readings -->
                    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                        <button
                            v-for="s in summaries"
                            :key="s.metric"
                            type="button"
                            class="rounded-xl border bg-card p-3 text-left transition-colors hover:bg-accent"
                            :class="
                                s.metric === metric ? 'ring-2 ring-primary' : ''
                            "
                            @click="metric = s.metric"
                        >
                            <div class="text-xs text-muted-foreground">
                                {{ METRIC_LABEL[s.metric] }}
                            </div>
                            <div class="text-xl font-semibold">
                                {{ formatValue(s.metric, s.value, units) }}
                            </div>
                            <div
                                v-if="s.latest.ref[s.metric]"
                                class="mt-1 text-xs"
                            >
                                <span class="font-medium">
                                    {{ ordinal(s.latest.ref[s.metric]!.pct) }}
                                    percentile
                                </span>
                                <span class="text-muted-foreground">
                                    — {{ compareWord[s.metric] }}
                                    {{
                                        Math.round(s.latest.ref[s.metric]!.pct)
                                    }}
                                    in 100 kids the same age
                                </span>
                                <div class="text-muted-foreground">
                                    Typical:
                                    {{
                                        formatValue(
                                            s.metric,
                                            s.latest.ref[s.metric]!.median,
                                            units,
                                        )
                                    }}
                                </div>
                            </div>
                            <div
                                v-else-if="s.metric === 'bmi' && grownUp"
                                class="mt-1 text-xs text-muted-foreground"
                            >
                                {{ adultBmiLabel(s.value) }}
                            </div>
                            <div
                                v-if="s.since"
                                class="mt-1 text-xs text-muted-foreground"
                            >
                                {{ s.since }}
                            </div>
                            <div
                                v-if="s.year"
                                class="text-xs text-muted-foreground"
                            >
                                {{ s.year }}
                            </div>
                        </button>
                    </div>

                    <!-- Chart -->
                    <div class="rounded-xl border bg-card p-3 sm:p-4">
                        <div
                            class="mb-2 flex flex-wrap items-center justify-between gap-2"
                        >
                            <div
                                class="inline-flex rounded-md border p-0.5 text-sm"
                                role="group"
                                aria-label="Measurement"
                            >
                                <button
                                    v-for="k in metrics"
                                    :key="k"
                                    type="button"
                                    class="rounded px-2.5 py-1"
                                    :class="
                                        metric === k
                                            ? 'bg-primary text-primary-foreground'
                                            : 'text-muted-foreground hover:text-foreground'
                                    "
                                    :aria-pressed="metric === k"
                                    @click="metric = k"
                                >
                                    {{ METRIC_LABEL[k] }}
                                </button>
                            </div>
                            <label
                                v-if="chartBands.length"
                                class="flex items-center gap-2 text-xs text-muted-foreground"
                            >
                                <input v-model="fullRange" type="checkbox" />
                                Show full range (birth–20 y)
                            </label>
                        </div>

                        <GrowthChart
                            :metric="metric"
                            :units="units"
                            :points="chartPoints"
                            :bands="chartBands"
                            :full="fullRange"
                            :label="chartLabel"
                        />

                        <p class="mt-1 text-xs text-muted-foreground">
                            <template v-if="chartBands.length">
                                <span class="font-medium text-foreground"
                                    >●</span
                                >
                                {{ member.name }} · shaded: the middle 94% of
                                kids (3rd–97th percentile), darker: 25th–75th ·
                                dashed: average (50th).
                            </template>
                            <template v-else-if="metric === 'bmi' && !grownUp">
                                BMI percentiles start at age 2.
                            </template>
                            <template v-else>
                                Trend only — no reference curve for this
                                measurement.
                            </template>
                        </p>
                    </div>

                    <!-- Log (also the text alternative to the chart) -->
                    <div class="overflow-x-auto rounded-lg border">
                        <table class="w-full text-sm">
                            <caption class="sr-only">
                                All measurements for
                                {{
                                    member.name
                                }}
                            </caption>
                            <thead class="bg-muted/50 text-left text-xs">
                                <tr>
                                    <th scope="col" class="px-3 py-2">Date</th>
                                    <th scope="col" class="px-3 py-2">Age</th>
                                    <th scope="col" class="px-3 py-2">
                                        Height
                                    </th>
                                    <th scope="col" class="px-3 py-2">
                                        Weight
                                    </th>
                                    <th scope="col" class="px-3 py-2">BMI</th>
                                    <th
                                        v-if="showHead"
                                        scope="col"
                                        class="px-3 py-2"
                                    >
                                        Head
                                    </th>
                                    <th scope="col" class="px-3 py-2">Notes</th>
                                    <th
                                        v-if="can.edit || can.delete"
                                        scope="col"
                                        class="px-3 py-2"
                                    >
                                        <span class="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="m in tableRows"
                                    :key="m.id"
                                    class="border-t align-top"
                                >
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        {{ formatDate(m.measured_on) }}
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        {{ formatAge(m.age_months) }}
                                    </td>
                                    <td
                                        v-for="k in [
                                            'height',
                                            'weight',
                                            'bmi',
                                        ] as const"
                                        :key="k"
                                        class="px-3 py-2 whitespace-nowrap"
                                    >
                                        {{
                                            formatValue(k, valueOf(m, k), units)
                                        }}
                                        <span
                                            v-if="m.ref[k]"
                                            class="block text-xs text-muted-foreground"
                                        >
                                            {{ ordinal(m.ref[k]!.pct) }} pct
                                        </span>
                                    </td>
                                    <td
                                        v-if="showHead"
                                        class="px-3 py-2 whitespace-nowrap"
                                    >
                                        {{
                                            formatValue(
                                                'head',
                                                m.head_cm,
                                                units,
                                            )
                                        }}
                                        <span
                                            v-if="m.ref.head"
                                            class="block text-xs text-muted-foreground"
                                        >
                                            {{ ordinal(m.ref.head.pct) }} pct
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 text-muted-foreground">
                                        {{ m.notes }}
                                    </td>
                                    <td
                                        v-if="can.edit || can.delete"
                                        class="px-3 py-2 whitespace-nowrap"
                                    >
                                        <Button
                                            v-if="can.edit"
                                            variant="ghost"
                                            size="icon"
                                            :aria-label="`Edit ${formatDate(m.measured_on)}`"
                                            @click="openEdit(m)"
                                        >
                                            <Pencil class="size-4" />
                                        </Button>
                                        <Button
                                            v-if="can.delete"
                                            variant="ghost"
                                            size="icon"
                                            :aria-label="`Delete ${formatDate(m.measured_on)}`"
                                            @click="remove(m)"
                                        >
                                            <Trash2 class="size-4" />
                                        </Button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>

                <p class="text-xs text-muted-foreground">
                    Percentiles use the CDC 2000 growth charts and are a general
                    guide, not medical advice — every healthy kid follows their
                    own curve, and steady tracking matters more than any one
                    number. Talk to your pediatrician about concerns.
                </p>
            </template>
        </PageShell>

        <Dialog v-model:open="dialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {{ editingId ? 'Edit' : 'Add' }} measurement for
                        {{ member?.name }}
                    </DialogTitle>
                    <DialogDescription>
                        Fill in whatever you measured — any one number is
                        enough.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="save">
                    <div class="space-y-1">
                        <Label for="gm-date">Date</Label>
                        <Input
                            id="gm-date"
                            v-model="form.date"
                            type="date"
                            :max="today()"
                            required
                        />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label for="gm-height"
                                >Height ({{
                                    unitLabel('height', units)
                                }})</Label
                            >
                            <Input
                                id="gm-height"
                                v-model="form.height"
                                type="number"
                                step="any"
                                min="0"
                                inputmode="decimal"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="gm-weight"
                                >Weight ({{
                                    unitLabel('weight', units)
                                }})</Label
                            >
                            <Input
                                id="gm-weight"
                                v-model="form.weight"
                                type="number"
                                step="any"
                                min="0"
                                inputmode="decimal"
                            />
                        </div>
                    </div>
                    <div v-if="showHead" class="space-y-1">
                        <Label for="gm-head"
                            >Head circumference ({{
                                unitLabel('head', units)
                            }})</Label
                        >
                        <Input
                            id="gm-head"
                            v-model="form.head"
                            type="number"
                            step="any"
                            min="0"
                            inputmode="decimal"
                        />
                    </div>
                    <div class="space-y-1">
                        <Label for="gm-notes">Note</Label>
                        <Input
                            id="gm-notes"
                            v-model="form.notes"
                            maxlength="255"
                            placeholder="e.g. 9-year checkup, no shoes"
                        />
                    </div>
                    <p v-if="formError" class="text-sm text-destructive">
                        {{ formError }}
                    </p>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="dialogOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="saving">
                            {{ saving ? 'Saving…' : 'Save' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
