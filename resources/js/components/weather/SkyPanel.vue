<script setup lang="ts">
import { Moon, Sun, Waves } from '@lucide/vue';
import MoonPhase from '@/components/weather/MoonPhase.vue';
import SunArc from '@/components/weather/SunArc.vue';
import TideChart from '@/components/weather/TideChart.vue';
import type { Sky } from '@/lib/weather';

defineProps<{ sky: Sky }>();
</script>

<template>
    <section
        class="mt-3 space-y-3 border-t pt-3 text-muted-foreground"
        style="--sky-ink: var(--foreground); --sky-ring: var(--card)"
        aria-label="Sun, moon and tides"
    >
        <div v-if="sky.sun && (sky.sun.rise || sky.sun.note)">
            <h4
                class="mb-1 flex items-center gap-1.5 text-xs font-medium text-foreground"
            >
                <Sun class="size-3.5" aria-hidden="true" /> Daylight
            </h4>
            <SunArc v-if="sky.sun.rise" :sun="sky.sun" />
            <p v-else class="text-xs">{{ sky.sun.note }}</p>
        </div>
        <div>
            <h4
                class="mb-1 flex items-center gap-1.5 text-xs font-medium text-foreground"
            >
                <Moon class="size-3.5" aria-hidden="true" /> Moon
            </h4>
            <MoonPhase :moon="sky.moon" />
        </div>
        <div v-if="sky.tides">
            <h4
                class="mb-1 flex items-center gap-1.5 text-xs font-medium text-foreground"
            >
                <Waves class="size-3.5" aria-hidden="true" /> Tides
            </h4>
            <TideChart :tides="sky.tides" />
        </div>
    </section>
</template>
