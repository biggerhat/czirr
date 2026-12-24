<script setup lang="ts">
import { computed } from 'vue';
import type { Sky } from '@/lib/weather';

/**
 * The moon drawn at its current phase. `phase` runs 0 (new) → 0.5 (full) → 1. The lit part is the right-hand
 * limb plus a terminator ellipse, mirrored for the waning half and for the southern hemisphere.
 */
const props = withDefaults(
    defineProps<{
        moon: Sky['moon'];
        size?: number;
        label?: boolean;
    }>(),
    { size: 56, label: true },
);

const R = 24;
const lit = computed(() => {
    const f = props.moon.phase;
    const k = Math.cos(2 * Math.PI * f); // 1 new … -1 full
    const rx = (R * Math.abs(k)).toFixed(2);
    const sweep = k > 0 ? 0 : 1;

    return `M 0 ${-R} A ${R} ${R} 0 0 1 0 ${R} A ${rx} ${R} 0 0 ${sweep} 0 ${-R} Z`;
});
// Waning moons are lit on the left; the southern sky is the mirror image.
const mirrored = computed(() => props.moon.phase > 0.5 !== props.moon.flip);

const when = computed(() => {
    const m = props.moon;
    if (m.name === 'Full moon') return 'Full moon tonight';
    if (m.name === 'New moon') return 'New moon';

    return m.next_full_in <= 1
        ? 'Full moon tomorrow'
        : `Full moon in ${m.next_full_in} days (${m.next_full})`;
});
</script>

<template>
    <div class="flex items-center gap-3">
        <svg
            :width="size"
            :height="size"
            viewBox="-28 -28 56 56"
            class="shrink-0"
            role="img"
            :aria-label="`${moon.name}, ${moon.illumination}% lit`"
        >
            <circle r="26" fill="#1d2638" />
            <circle :r="R" fill="#38435a" />
            <path
                :d="lit"
                fill="#f2e9c9"
                :transform="mirrored ? 'scale(-1 1)' : undefined"
            />
        </svg>
        <div v-if="label" class="min-w-0 text-xs">
            <p class="font-medium" style="color: var(--sky-ink, currentColor)">
                {{ moon.name }}
            </p>
            <p>{{ moon.illumination }}% lit</p>
            <p>{{ when }}</p>
        </div>
    </div>
</template>
