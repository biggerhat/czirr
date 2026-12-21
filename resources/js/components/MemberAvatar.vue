<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { cn } from '@/lib/utils';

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

    return (
        words.length === 1
            ? words[0].slice(0, 2)
            : words[0][0] + words[words.length - 1][0]
    ).toUpperCase();
});

// Solid (not translucent) colours: avatars also sit on selected chips and tinted cards, where a
// see-through background would wash out the initials.
const SOLID: Record<string, string> = {
    rose: 'bg-rose-100 text-rose-800 dark:bg-rose-900 dark:text-rose-100',
    orange: 'bg-orange-100 text-orange-800 dark:bg-orange-900 dark:text-orange-100',
    amber: 'bg-amber-100 text-amber-900 dark:bg-amber-900 dark:text-amber-100',
    emerald:
        'bg-emerald-100 text-emerald-800 dark:bg-emerald-900 dark:text-emerald-100',
    cyan: 'bg-cyan-100 text-cyan-900 dark:bg-cyan-900 dark:text-cyan-100',
    blue: 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-100',
    violet: 'bg-violet-100 text-violet-800 dark:bg-violet-900 dark:text-violet-100',
    pink: 'bg-pink-100 text-pink-800 dark:bg-pink-900 dark:text-pink-100',
};
const palette = computed(() => SOLID[props.color ?? 'blue'] ?? SOLID.blue);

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
                !src || failed ? palette : 'bg-muted',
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
