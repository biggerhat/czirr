<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { formatValue, ordinal, toDisplay, type Units } from '@/lib/growth';
import type { GrowthCurvePoint, GrowthMetric, GrowthRef } from '@/types/growth';

export type ChartPoint = {
    /** Age in years (or a decimal calendar year when there is no birth date). */
    x: number;
    /** Metric (cm / kg) value. */
    y: number;
    date: string;
    age: string;
    ref?: GrowthRef;
};

const props = defineProps<{
    metric: GrowthMetric;
    units: Units;
    points: ChartPoint[];
    /** Reference percentile curves, ages in months. Empty = plain trend line. */
    bands: GrowthCurvePoint[];
    /** Show the whole 0–20 y reference instead of zooming to the data. */
    full: boolean;
    label: string;
}>();

// Drawn at the container's real width so text stays a readable size on phones.
const root = ref<HTMLElement | null>(null);
const width = ref(640);
const W = computed(() => width.value);
const H = computed(() => (width.value < 480 ? 250 : 300));
const M = { l: 40, r: 30, t: 12, b: 26 };
const plotW = computed(() => W.value - M.l - M.r);
const plotH = computed(() => H.value - M.t - M.b);

let observer: ResizeObserver | null = null;
onMounted(() => {
    if (!root.value || typeof ResizeObserver === 'undefined') return;
    observer = new ResizeObserver(([entry]) => {
        const w = Math.round(entry.contentRect.width);
        if (w > 200) width.value = w;
    });
    observer.observe(root.value);
});
onBeforeUnmount(() => observer?.disconnect());

const hasBands = computed(() => props.bands.length > 0);
const bandYears = computed(() =>
    props.bands.map((b) => ({ ...b, x: b.age / 12 })),
);

// --- x window -------------------------------------------------------------
const xDomain = computed<[number, number]>(() => {
    const xs = props.points.map((p) => p.x);
    if (hasBands.value) {
        const bandMin = bandYears.value[0].x;
        const bandMax = bandYears.value[bandYears.value.length - 1].x;
        if (props.full || xs.length === 0) return [bandMin, bandMax];
        let lo = Math.max(bandMin, Math.floor(Math.min(...xs) - 1));
        let hi = Math.min(bandMax, Math.ceil(Math.max(...xs) + 2));
        if (hi - lo < 3) {
            hi = Math.min(bandMax, lo + 3);
            lo = Math.max(bandMin, hi - 3);
        }

        return [lo, hi];
    }
    if (xs.length === 0) return [0, 1];
    const lo = Math.min(...xs);
    const hi = Math.max(...xs);
    const pad = Math.max((hi - lo) * 0.08, 0.08);

    return [lo - pad, hi + pad];
});

const sx = (x: number) =>
    M.l +
    ((x - xDomain.value[0]) / (xDomain.value[1] - xDomain.value[0] || 1)) *
        plotW.value;

// --- y window -------------------------------------------------------------
const visibleBands = computed(() =>
    bandYears.value.filter(
        (b) => b.x >= xDomain.value[0] && b.x <= xDomain.value[1],
    ),
);

const yDomain = computed<[number, number]>(() => {
    const vals = props.points.map((p) => p.y);
    for (const b of visibleBands.value) vals.push(b.p3, b.p97);
    if (vals.length === 0) return [0, 1];
    let lo = Math.min(...vals);
    let hi = Math.max(...vals);
    const pad = (hi - lo) * 0.06 || 1;
    lo = Math.max(0, lo - pad);
    hi += pad;

    return [lo, hi];
});

const sy = (y: number) =>
    M.t +
    plotH.value -
    ((y - yDomain.value[0]) / (yDomain.value[1] - yDomain.value[0] || 1)) *
        plotH.value;

// --- ticks ----------------------------------------------------------------
function niceStep(span: number, target: number): number {
    const raw = span / target;
    const pow = 10 ** Math.floor(Math.log10(raw));
    const f = raw / pow;

    return (f < 1.5 ? 1 : f < 3.5 ? 2 : f < 7.5 ? 5 : 10) * pow;
}

const yTicks = computed(() => {
    const [lo, hi] = yDomain.value;
    const dLo = toDisplay(props.metric, lo, props.units);
    const dHi = toDisplay(props.metric, hi, props.units);
    const step = niceStep(dHi - dLo, 5);
    const out: { y: number; label: string }[] = [];
    for (let v = Math.ceil(dLo / step) * step; v <= dHi; v += step) {
        // Back to metric to place it on the (metric) scale.
        const metricValue =
            props.metric === 'bmi' || props.units === 'metric'
                ? v
                : props.metric === 'weight'
                  ? v / 2.2046226218
                  : v * 2.54;
        out.push({
            y: sy(metricValue),
            label: String(Math.round(v * 10) / 10),
        });
    }

    return out;
});

const xTicks = computed(() => {
    const [lo, hi] = xDomain.value;
    const out: { x: number; label: string }[] = [];
    if (!hasBands.value) {
        // Calendar years.
        const step = Math.max(1, Math.round(niceStep(hi - lo, 5)));
        for (let v = Math.ceil(lo / step) * step; v <= hi; v += step) {
            out.push({ x: sx(v), label: String(v) });
        }
        if (out.length < 2) {
            out.length = 0;
            for (const v of [lo, hi]) {
                out.push({ x: sx(v), label: String(Math.round(v * 10) / 10) });
            }
        }

        return out;
    }
    const span = hi - lo;
    const candidates = [0.25, 0.5, 1, 2, 5];
    const step = candidates.find((c) => span / c <= 9) ?? 5;
    for (let v = Math.ceil(lo / step) * step; v <= hi + 1e-9; v += step) {
        const label =
            step < 1 && v < 3
                ? `${Math.round(v * 12)} mo`
                : `${Math.round(v * 10) / 10} y`;
        out.push({ x: sx(v), label });
    }

    return out;
});

// --- paths ----------------------------------------------------------------
const poly = (pts: [number, number][]) =>
    pts.map(([x, y]) => `${x.toFixed(1)},${y.toFixed(1)}`).join(' ');

const band = (lo: keyof GrowthCurvePoint, hi: keyof GrowthCurvePoint) => {
    const b = visibleBands.value;
    const top = b.map(
        (p) => [sx(p.x), sy(p[hi] as number)] as [number, number],
    );
    const bottom = b
        .map((p) => [sx(p.x), sy(p[lo] as number)] as [number, number])
        .reverse();

    return poly([...top, ...bottom]);
};

const line = (key: keyof GrowthCurvePoint) =>
    poly(
        visibleBands.value.map(
            (p) => [sx(p.x), sy(p[key] as number)] as [number, number],
        ),
    );

const sorted = computed(() => [...props.points].sort((a, b) => a.x - b.x));
const trend = computed(() =>
    poly(sorted.value.map((p) => [sx(p.x), sy(p.y)] as [number, number])),
);

const edgeLabels = computed(() => {
    const last = visibleBands.value[visibleBands.value.length - 1];
    if (!last) return [];

    return [
        { text: '97th', y: sy(last.p97) },
        { text: '50th', y: sy(last.p50) },
        { text: '3rd', y: sy(last.p3) },
    ];
});

// --- hover ----------------------------------------------------------------
const hover = ref<number | null>(null);
const svg = ref<SVGSVGElement | null>(null);

function onMove(e: PointerEvent) {
    if (!svg.value || sorted.value.length === 0) return;
    const rect = svg.value.getBoundingClientRect();
    const px = ((e.clientX - rect.left) / rect.width) * W.value;
    let best = 0;
    let bestD = Infinity;
    sorted.value.forEach((p, i) => {
        const d = Math.abs(sx(p.x) - px);
        if (d < bestD) {
            bestD = d;
            best = i;
        }
    });
    hover.value = best;
}

const hovered = computed(() =>
    hover.value === null ? null : sorted.value[hover.value],
);
const tipStyle = computed(() => {
    const p = hovered.value;
    if (!p) return {};
    const left = (sx(p.x) / W.value) * 100;

    return {
        left: `${Math.min(Math.max(left, 18), 82)}%`,
        top: `${(sy(p.y) / H.value) * 100}%`,
    };
});
</script>

<template>
    <div ref="root" class="relative">
        <svg
            ref="svg"
            :viewBox="`0 0 ${W} ${H}`"
            class="h-auto w-full touch-pan-y select-none"
            role="img"
            :aria-label="label"
            @pointermove="onMove"
            @pointerleave="hover = null"
        >
            <!-- grid -->
            <g class="stroke-border" stroke-width="1">
                <line
                    v-for="t in yTicks"
                    :key="`gy${t.label}`"
                    :x1="M.l"
                    :x2="W - M.r"
                    :y1="t.y"
                    :y2="t.y"
                />
            </g>
            <g class="fill-muted-foreground text-[10px]">
                <text
                    v-for="t in yTicks"
                    :key="`ty${t.label}`"
                    :x="M.l - 6"
                    :y="t.y + 3"
                    text-anchor="end"
                >
                    {{ t.label }}
                </text>
                <text
                    v-for="t in xTicks"
                    :key="`tx${t.label}`"
                    :x="t.x"
                    :y="H - 8"
                    text-anchor="middle"
                >
                    {{ t.label }}
                </text>
            </g>

            <!-- reference percentile bands (neutral, so the family's own line is the accent) -->
            <g v-if="hasBands">
                <polygon
                    :points="band('p3', 'p97')"
                    class="fill-muted-foreground/10"
                />
                <polygon
                    :points="band('p10', 'p90')"
                    class="fill-muted-foreground/15"
                />
                <polygon
                    :points="band('p25', 'p75')"
                    class="fill-muted-foreground/15"
                />
                <polyline
                    :points="line('p50')"
                    fill="none"
                    class="stroke-muted-foreground"
                    stroke-width="1.5"
                    stroke-dasharray="4 3"
                />
                <text
                    v-for="l in edgeLabels"
                    :key="l.text"
                    :x="W - M.r + 4"
                    :y="l.y + 3"
                    class="fill-muted-foreground text-[10px]"
                >
                    {{ l.text }}
                </text>
            </g>

            <!-- hover crosshair -->
            <line
                v-if="hovered"
                :x1="sx(hovered.x)"
                :x2="sx(hovered.x)"
                :y1="M.t"
                :y2="M.t + plotH"
                class="stroke-border"
                stroke-width="1"
            />

            <!-- the person -->
            <polyline
                v-if="sorted.length > 1"
                :points="trend"
                fill="none"
                class="stroke-primary"
                stroke-width="2"
                stroke-linejoin="round"
                stroke-linecap="round"
            />
            <circle
                v-for="(p, i) in sorted"
                :key="i"
                :cx="sx(p.x)"
                :cy="sy(p.y)"
                :r="hover === i ? 5.5 : 4"
                class="fill-primary stroke-background"
                stroke-width="2"
            />
        </svg>

        <div
            v-if="hovered"
            class="pointer-events-none absolute z-10 -translate-x-1/2 -translate-y-[calc(100%+12px)] rounded-md border bg-popover px-2.5 py-1.5 text-xs whitespace-nowrap text-popover-foreground shadow-md"
            :style="tipStyle"
        >
            <div class="font-medium">
                {{ formatValue(metric, hovered.y, units) }}
            </div>
            <div class="text-muted-foreground">
                {{ hovered.date
                }}<span v-if="hovered.age"> · {{ hovered.age }}</span>
            </div>
            <div v-if="hovered.ref" class="text-muted-foreground">
                {{ ordinal(hovered.ref.pct) }} percentile · typical
                {{ formatValue(metric, hovered.ref.median, units) }}
            </div>
        </div>
    </div>
</template>
