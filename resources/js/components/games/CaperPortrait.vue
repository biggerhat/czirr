<script setup lang="ts">
import { computed } from 'vue';
import { hashSeed, rng } from '@/lib/sudoku';

// A small drawn face, always the same for the same name. Decorative: the name is given in text next to it.
const props = defineProps<{
    name: string;
    colour: string;
    victim?: boolean;
}>();

const SKIN = ['#f6d3b3', '#e8b48c', '#c98d63', '#a56b45', '#7c4a2d'];
const HAIR = ['#1c1917', '#4a2c17', '#8a4b1f', '#c9932f', '#b0aca4', '#8f2d1e'];

const face = computed(() => {
    const rand = rng(hashSeed(props.name));
    const of = <T,>(list: T[]) => list[Math.floor(rand() * list.length)];
    return {
        skin: of(SKIN),
        hair: of(HAIR),
        style: Math.floor(rand() * 5),
        extra: Math.floor(rand() * 5),
    };
});
</script>

<template>
    <svg viewBox="0 0 40 40" aria-hidden="true" focusable="false">
        <circle cx="20" cy="20" r="20" :fill="colour" />
        <!-- long hair sits behind the head -->
        <path
            v-if="face.style === 1"
            d="M9 20a11 12 0 0 1 22 0v13H9z"
            :fill="face.hair"
        />
        <path d="M8 40c1-8 6-10 12-10s11 2 12 10z" fill="#27272a" />
        <ellipse cx="20" cy="21" rx="9" ry="10.5" :fill="face.skin" />
        <path
            v-if="face.style === 0 || face.style === 1"
            d="M11 19c-1-7 4-11 9-11s10 4 9 11c-4-1-7-3-9-5-2 3-5 4-9 5z"
            :fill="face.hair"
        />
        <path
            v-else-if="face.style === 2"
            d="M11 18c0-7 4-10 9-10s9 3 9 10c-3-4-15-4-18 0z"
            :fill="face.hair"
        />
        <g v-else-if="face.style === 3" :fill="face.hair">
            <circle cx="12" cy="15" r="4" />
            <circle cx="17" cy="11" r="4.5" />
            <circle cx="24" cy="11" r="4.5" />
            <circle cx="28" cy="15" r="4" />
        </g>
        <g v-else>
            <path d="M12 14h16l-2-7H14z" :fill="face.hair" />
            <path d="M7 14h26v2.5H7z" :fill="face.hair" />
        </g>
        <path
            v-if="victim"
            d="M14 19l4 4m0-4l-4 4M22 19l4 4m0-4l-4 4"
            stroke="#1c1917"
            stroke-width="1.6"
            fill="none"
        />
        <g v-else fill="#1c1917">
            <circle cx="16.5" cy="21" r="1.4" />
            <circle cx="23.5" cy="21" r="1.4" />
        </g>
        <path
            :d="victim ? 'M17 27h6' : 'M17 26q3 2 6 0'"
            stroke="#1c1917"
            stroke-width="1.2"
            fill="none"
        />
        <g
            v-if="!victim && face.extra === 0"
            stroke="#1c1917"
            stroke-width="1"
            fill="none"
        >
            <circle cx="16.5" cy="21" r="3" />
            <circle cx="23.5" cy="21" r="3" />
            <path d="M19.5 21h1" />
        </g>
        <path
            v-else-if="!victim && face.extra === 1"
            d="M15 25q2.5-2 5 0q2.5-2 5 0q-2.500 2-5 0.500q-2.500 1.500-5-0.500z"
            :fill="face.hair"
        />
    </svg>
</template>
