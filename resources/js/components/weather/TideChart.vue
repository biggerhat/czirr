<script setup lang="ts">
import { computed } from 'vue';
import { minuteNow, span, type Sky } from '@/lib/weather';

/**
 * Today's tide as a smooth curve through the day's highs and lows (the usual cosine between extremes), with a
 * "now" marker, and a list underneath that carries every number: the drawing is for the eye only.
 */
const props = defineProps<{
    tides: NonNullable<Sky['tides']>;
    now?: number;
    compact?: boolean;
}>();

const W = 240;
const H = 76;
const PAD_Y = 10;
const now = computed(() => props.now ?? minuteNow());
const events = computed(() =>
    [...props.tides.events].sort((a, b) => a.minute - b.minute),
);

// Extremes alternate high/low, so the one just before the first (and after the last) sits at the neighbour's height.
const extended = computed(() => {
    const e = events.value;
    if (e.length < 2) return [];
    const gapStart = e[1].minute - e[0].minute;
    const gapEnd = e[e.length - 1].minute - e[e.length - 2].minute;

    return [
        { minute: e[0].minute - gapStart, value: e[1].value },
        ...e,
        {
            minute: e[e.length - 1].minute + gapEnd,
            value: e[e.length - 2].value,
        },
    ];
});

function heightAt(t: number): number | null {
    const x = extended.value;
    for (let i = 0; i < x.length - 1; i++) {
        if (t >= x[i].minute && t <= x[i + 1].minute) {
            const u = (t - x[i].minute) / (x[i + 1].minute - x[i].minute);

            return (
                x[i].value +
                (x[i + 1].value - x[i].value) *
                    ((1 - Math.cos(Math.PI * u)) / 2)
            );
        }
    }

    return null;
}

const samples = computed(() => {
    const out: { t: number; v: number }[] = [];
    for (let t = 0; t <= 1440; t += 10) {
        const v = heightAt(t);
        if (v !== null) out.push({ t, v });
    }

    return out;
});
const range = computed(() => {
    const vs = samples.value.map((s) => s.v);
    const lo = Math.min(...vs);
    const hi = Math.max(...vs);

    return { lo, hi: hi === lo ? lo + 1 : hi };
});
const px = (t: number) => (t / 1440) * W;
const py = (v: number) =>
    H -
    PAD_Y -
    ((v - range.value.lo) / (range.value.hi - range.value.lo)) *
        (H - 2 * PAD_Y);

const line = computed(() =>
    samples.value
        .map(
            (s, i) =>
                `${i ? 'L' : 'M'} ${px(s.t).toFixed(1)} ${py(s.v).toFixed(1)}`,
        )
        .join(' '),
);
const area = computed(() =>
    samples.value.length
        ? `${line.value} L ${px(samples.value[samples.value.length - 1].t)} ${H} L ${px(samples.value[0].t)} ${H} Z`
        : '',
);
const nowV = computed(() => heightAt(now.value));

// Rising or falling, and when the next extreme comes.
const status = computed(() => {
    const next = events.value.find((e) => e.minute > now.value);
    if (!next) return 'Next tide is tomorrow';

    return `${next.type === 'High' ? 'Rising' : 'Falling'} · ${next.type.toLowerCase()} tide in ${span(next.minute - now.value)}`;
});
const past = (e: { minute: number }) => e.minute < now.value;
</script>

<template>
    <div>
        <p
            class="mb-1 text-xs font-medium"
            style="color: var(--sky-ink, currentColor)"
        >
            {{ status }}
        </p>
        <svg
            v-if="samples.length"
            :viewBox="`0 0 ${W} ${H}`"
            class="h-auto w-full"
            aria-hidden="true"
            focusable="false"
        >
            <!-- three-hourly guides, recessive -->
            <line
                v-for="h in [6, 12, 18]"
                :key="h"
                :x1="px(h * 60)"
                :x2="px(h * 60)"
                y1="0"
                :y2="H"
                stroke="currentColor"
                stroke-opacity="0.15"
            />
            <path :d="area" fill="#3b82b8" fill-opacity="0.16" />
            <path
                :d="line"
                fill="none"
                stroke="#3b82b8"
                stroke-width="2"
                stroke-linejoin="round"
            />
            <g v-for="e in events" :key="e.minute">
                <circle
                    :cx="px(e.minute)"
                    :cy="py(e.value)"
                    r="4.5"
                    :fill="e.type === 'High' ? '#3b82b8' : '#8fb8d6'"
                    stroke="var(--sky-ring, #fff)"
                    stroke-width="2"
                >
                    <title>
                        {{ e.type }} tide {{ e.time }}, {{ e.height }}
                    </title>
                </circle>
            </g>
            <g v-if="nowV !== null">
                <line
                    :x1="px(now)"
                    :x2="px(now)"
                    y1="0"
                    :y2="H"
                    stroke="currentColor"
                    stroke-opacity="0.6"
                    stroke-dasharray="2 3"
                />
                <circle
                    :cx="px(now)"
                    :cy="py(nowV)"
                    r="3"
                    fill="currentColor"
                />
            </g>
        </svg>
        <div class="mt-0.5 flex justify-between text-[10px]" aria-hidden="true">
            <span>12 AM</span><span>6 AM</span><span>12 PM</span
            ><span>6 PM</span><span>12 AM</span>
        </div>
        <ul
            class="mt-1.5 grid gap-x-3 gap-y-0.5 text-xs"
            :class="compact ? 'grid-cols-2' : 'grid-cols-2 sm:grid-cols-4'"
            aria-label="Today's tides"
        >
            <li v-for="e in events" :key="e.minute">
                <span
                    :class="past(e) ? '' : 'font-medium'"
                    :style="
                        past(e) ? '' : 'color: var(--sky-ink, currentColor)'
                    "
                    >{{ e.type }}</span
                >
                {{ e.time }}
                <span>· {{ e.height }}</span>
            </li>
        </ul>
        <p class="mt-1 text-[11px]">{{ tides.station }}</p>
    </div>
</template>
