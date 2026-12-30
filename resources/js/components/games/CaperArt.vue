<script setup lang="ts">
import type { Shape } from '@/lib/caperArt';

// Decorative: what the drawing shows is always also said in text.
defineProps<{ shapes: Shape[] }>();
</script>

<template>
    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
        <path
            v-for="([d, fill], i) in shapes"
            :key="i"
            :d="d"
            :fill="fill"
            stroke="#292524"
            stroke-width="0.7"
            stroke-linejoin="round"
        />
    </svg>
</template>
