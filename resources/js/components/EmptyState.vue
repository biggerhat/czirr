<script setup lang="ts">
import type { Component } from 'vue';

/** A friendly "nothing here yet" with a clear next step. Put the action button in the default slot. */
defineProps<{
    icon: Component;
    title: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="flex flex-col items-center gap-3 rounded-xl border border-dashed bg-muted/30 px-6 py-10 text-center"
    >
        <span
            class="flex size-14 items-center justify-center rounded-full bg-primary/10 text-primary"
            aria-hidden="true"
        >
            <component :is="icon" class="size-7" />
        </span>
        <div class="space-y-1">
            <h2 class="text-base font-semibold">{{ title }}</h2>
            <p
                v-if="description"
                class="mx-auto max-w-sm text-sm text-muted-foreground"
            >
                {{ description }}
            </p>
        </div>
        <div
            v-if="$slots.default"
            class="mt-1 flex flex-wrap justify-center gap-2"
        >
            <slot />
        </div>
    </div>
</template>
