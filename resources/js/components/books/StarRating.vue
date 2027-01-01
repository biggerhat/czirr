<script setup lang="ts">
import { Star } from '@lucide/vue';

// Read-only unless `editable`; tapping the chosen star again clears it.
defineProps<{ value: number | null; editable?: boolean }>();
const emit = defineEmits<{ pick: [rating: number | null] }>();
</script>

<template>
    <span v-if="editable" class="flex" role="group" aria-label="Your rating">
        <button
            v-for="n in 5"
            :key="n"
            type="button"
            class="flex size-10 items-center justify-center text-primary"
            :aria-label="n === 1 ? '1 star' : `${n} stars`"
            :aria-pressed="value === n"
            @click="emit('pick', value === n ? null : n)"
        >
            <Star class="size-6" :class="n <= (value ?? 0) && 'fill-current'" />
        </button>
    </span>
    <span
        v-else-if="value"
        class="inline-flex text-primary"
        role="img"
        :aria-label="`${value} out of 5 stars`"
    >
        <Star
            v-for="n in 5"
            :key="n"
            class="size-3.5"
            :class="n <= value && 'fill-current'"
        />
    </span>
</template>
