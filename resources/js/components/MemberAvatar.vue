<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { EVENT_COLORS } from '@/lib/calendar';
import { cn } from '@/lib/utils';
import type { EventColor } from '@/types/calendar';

/**
 * A person: their photo when they have one, otherwise coloured initials (the colour they
 * picked in Family). Decorative by default (the name is almost always shown next to it);
 * pass `label` when it stands alone.
 */
const props = withDefaults(
    defineProps<{
        name: string;
        color?: string | null;
        src?: string | null;
        size?: 'xs' | 'sm' | 'md' | 'lg' | 'xl';
        label?: string;
        class?: string;
    }>(),
    { color: 'blue', src: null, size: 'sm' },
);

const failed = ref(false);
watch(
    () => props.src,
    () => (failed.value = false),
);

const initials = computed(() => {
    const words = props.name.trim().split(/\s+/).filter(Boolean);
    if (words.length === 0) return '?';

    return (words.length === 1 ? words[0].slice(0, 2) : words[0][0] + words[words.length - 1][0]).toUpperCase();
});

const palette = computed(() => EVENT_COLORS[(props.color as EventColor) ?? 'blue'] ?? EVENT_COLORS.blue);

const sizes = {
    xs: 'size-5 text-[9px]',
    sm: 'size-7 text-[11px]',
    md: 'size-9 text-sm',
    lg: 'size-12 text-base',
    xl: 'size-20 text-2xl',
};
</script>

<template>
    <span
        :class="
            cn(
                'inline-flex shrink-0 items-center justify-center overflow-hidden rounded-full font-semibold select-none',
                sizes[size],
                !src || failed ? [palette.bg, palette.text] : 'bg-muted',
                props.class,
            )
        "
        :role="label ? 'img' : undefined"
        :aria-label="label"
        :aria-hidden="label ? undefined : 'true'"
    >
        <img
            v-if="src && !failed"
            :src="src"
            alt=""
            loading="lazy"
            class="size-full object-cover"
            @error="failed = true"
        />
        <template v-else>{{ initials }}</template>
    </span>
</template>
