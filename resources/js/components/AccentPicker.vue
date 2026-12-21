<script setup lang="ts">
import { Check } from 'lucide-vue-next';
import { ACCENTS, useAccent } from '@/composables/useAccent';

const { accent, setAccent } = useAccent();
</script>

<template>
    <fieldset class="space-y-3">
        <legend class="text-sm font-medium">Accent colour</legend>
        <p class="text-sm text-muted-foreground">
            Colours buttons, links and highlights. It's saved to your account,
            so it follows you to every device you log in on.
        </p>
        <div
            class="grid grid-cols-4 gap-3 sm:grid-cols-8"
            role="radiogroup"
            aria-label="Accent colour"
        >
            <button
                v-for="a in ACCENTS"
                :key="a.key"
                type="button"
                role="radio"
                :aria-checked="accent === a.key"
                class="group flex flex-col items-center gap-1.5 rounded-lg p-1.5 focus-visible:ring-2 focus-visible:ring-ring"
                @click="setAccent(a.key)"
            >
                <span
                    class="flex size-10 items-center justify-center rounded-full text-white ring-offset-2 ring-offset-background transition-shadow"
                    :class="
                        accent === a.key
                            ? 'ring-2 ring-foreground'
                            : 'group-hover:ring-2 group-hover:ring-border'
                    "
                    :style="{ backgroundColor: a.swatch }"
                >
                    <Check
                        v-if="accent === a.key"
                        class="size-5"
                        aria-hidden="true"
                    />
                </span>
                <span
                    class="text-xs"
                    :class="
                        accent === a.key
                            ? 'font-medium'
                            : 'text-muted-foreground'
                    "
                    >{{ a.label }}</span
                >
            </button>
        </div>
    </fieldset>
</template>
