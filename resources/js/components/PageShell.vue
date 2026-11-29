<script setup lang="ts">
import { computed } from 'vue';
import SectionTabs from '@/components/SectionTabs.vue';
import type { SectionKey } from '@/lib/sections';

/**
 * The one page container: consistent padding, a width preset, and (for hub pages)
 * the shared tab bar. Page titles use `text-2xl font-semibold tracking-tight`.
 */
const props = withDefaults(
    defineProps<{
        width?: 'sm' | 'md' | 'lg' | 'xl' | '2xl' | 'full';
        section?: SectionKey;
    }>(),
    { width: 'lg' },
);

const maxWidth = computed(
    () =>
        ({
            sm: 'max-w-md',
            md: 'max-w-2xl',
            lg: 'max-w-3xl',
            xl: 'max-w-4xl',
            '2xl': 'max-w-5xl',
            full: '',
        })[props.width],
);
</script>

<template>
    <div
        class="mx-auto flex w-full flex-1 flex-col gap-4 p-4 sm:p-6"
        :class="maxWidth"
    >
        <SectionTabs v-if="section" :section="section" />
        <slot />
    </div>
</template>
