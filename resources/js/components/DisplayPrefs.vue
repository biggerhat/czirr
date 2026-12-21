<script setup lang="ts">
import { TEXT_SIZES, useDisplayPrefs } from '@/composables/useDisplayPrefs';

const { textSize, motion, setTextSize, setMotion } = useDisplayPrefs();
</script>

<template>
    <div class="space-y-6">
        <fieldset class="space-y-3">
            <legend class="text-sm font-medium">Text size</legend>
            <p class="text-sm text-muted-foreground">
                Makes everything bigger and easier to read. Saved on this
                device.
            </p>
            <div
                class="inline-flex rounded-md border p-0.5"
                role="radiogroup"
                aria-label="Text size"
            >
                <button
                    v-for="t in TEXT_SIZES"
                    :key="t.key"
                    type="button"
                    role="radio"
                    :aria-checked="textSize === t.key"
                    class="rounded px-3 py-1.5 text-sm focus-visible:ring-2 focus-visible:ring-ring"
                    :class="
                        textSize === t.key
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="setTextSize(t.key)"
                >
                    {{ t.label }}
                </button>
            </div>
        </fieldset>

        <fieldset class="space-y-3">
            <legend class="text-sm font-medium">Animations</legend>
            <p class="text-sm text-muted-foreground">
                Turn off confetti, sliding and fading. We also follow your
                device's “reduce motion” setting automatically.
            </p>
            <div
                class="inline-flex rounded-md border p-0.5"
                role="radiogroup"
                aria-label="Animations"
            >
                <button
                    v-for="m in [
                        ['system', 'Normal'],
                        ['reduced', 'Reduced'],
                    ] as const"
                    :key="m[0]"
                    type="button"
                    role="radio"
                    :aria-checked="motion === m[0]"
                    class="rounded px-3 py-1.5 text-sm focus-visible:ring-2 focus-visible:ring-ring"
                    :class="
                        motion === m[0]
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="setMotion(m[0])"
                >
                    {{ m[1] }}
                </button>
            </div>
        </fieldset>
    </div>
</template>
