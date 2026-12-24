<script setup lang="ts">
import { computed } from 'vue';
import { minuteNow, span, type Sky } from '@/lib/weather';

/**
 * The day's sun as an arc from sunrise to sunset with the sun at its place right now. Text underneath
 * (times, daylight, "sunset in 2h 10m") says the same thing, so the drawing is decorative.
 */
const props = defineProps<{ sun: NonNullable<Sky['sun']>; now?: number }>();

const W = 240;
const H = 84;
const HORIZON = 64;
const CX = W / 2;
const RX = 100;
const RY = 50;

const now = computed(() => props.now ?? minuteNow());
const has = computed(
    () => props.sun.rise_min !== null && props.sun.set_min !== null,
);
const frac = computed(() => {
    if (!has.value) return null;
    const a = props.sun.rise_min!;
    const b = props.sun.set_min!;

    return (now.value - a) / (b - a);
});
const up = computed(
    () => frac.value !== null && frac.value >= 0 && frac.value <= 1,
);

// A point on the arc: 0 = sunrise (left horizon), 1 = sunset (right horizon).
const at = (t: number) => ({
    x: CX - RX * Math.cos(Math.PI * t),
    y: HORIZON - RY * Math.sin(Math.PI * t),
});
const arc = `M ${CX - RX} ${HORIZON} A ${RX} ${RY} 0 0 1 ${CX + RX} ${HORIZON}`;
const sunPos = computed(() => (up.value ? at(frac.value!) : null));
// The part of the arc already travelled.
const done = computed(() => {
    if (frac.value === null || frac.value <= 0) return '';
    const p = at(Math.min(1, frac.value));

    return `M ${CX - RX} ${HORIZON} A ${RX} ${RY} 0 0 1 ${p.x} ${p.y}`;
});

const status = computed(() => {
    if (!has.value) return props.sun.note ?? '';
    const a = props.sun.rise_min!;
    const b = props.sun.set_min!;
    if (now.value < a) return `Sunrise in ${span(a - now.value)}`;
    if (now.value <= b) return `Sunset in ${span(b - now.value)}`;

    return 'The sun has set';
});

const change = computed(() => {
    const c = props.sun.change_sec;
    if (c === null || Math.abs(c) < 30) return null;
    const m = Math.floor(Math.abs(c) / 60);
    const s = Math.abs(c) % 60;
    const amount = m > 0 ? `${m}m ${s}s` : `${s}s`;

    return `${amount} ${c > 0 ? 'longer' : 'shorter'} than yesterday`;
});
</script>

<template>
    <div>
        <svg
            :viewBox="`0 0 ${W} ${H}`"
            class="h-auto w-full"
            aria-hidden="true"
            focusable="false"
        >
            <line
                :x1="8"
                :x2="W - 8"
                :y1="HORIZON"
                :y2="HORIZON"
                stroke="currentColor"
                stroke-opacity="0.35"
                stroke-width="1"
            />
            <path
                :d="arc"
                fill="none"
                stroke="currentColor"
                stroke-opacity="0.35"
                stroke-width="2"
                stroke-dasharray="3 4"
                stroke-linecap="round"
            />
            <path
                v-if="done"
                :d="done"
                fill="none"
                stroke="#e8a317"
                stroke-width="2.5"
                stroke-linecap="round"
            />
            <circle
                v-for="t in has ? [0, 1] : []"
                :key="t"
                :cx="at(t).x"
                :cy="HORIZON"
                r="3"
                fill="currentColor"
                fill-opacity="0.55"
            />
            <g v-if="sunPos">
                <circle
                    :cx="sunPos.x"
                    :cy="sunPos.y"
                    r="9"
                    fill="#e8a317"
                    fill-opacity="0.25"
                />
                <circle
                    :cx="sunPos.x"
                    :cy="sunPos.y"
                    r="5.5"
                    fill="#e8a317"
                    stroke="var(--sky-ring, #fff)"
                    stroke-width="2"
                />
            </g>
        </svg>
        <div class="mt-0.5 flex items-start justify-between gap-2 text-xs">
            <div>
                <p class="text-foreground-ink font-medium">
                    {{ sun.rise ?? '' }}
                </p>
                <p>Sunrise</p>
            </div>
            <div class="text-center">
                <p class="text-foreground-ink font-medium">{{ status }}</p>
                <p v-if="sun.day">{{ sun.day }} of daylight</p>
                <p v-if="change">{{ change }}</p>
            </div>
            <div class="text-right">
                <p class="text-foreground-ink font-medium">
                    {{ sun.set ?? '' }}
                </p>
                <p>Sunset</p>
            </div>
        </div>
    </div>
</template>
