<script setup lang="ts">
import { BookOpen } from '@lucide/vue';
import { ref, watch } from 'vue';

// Covers come straight from Open Library to the device; a missing one shows a plain book.
const props = defineProps<{ coverId: number | null }>();
const failed = ref(false);
watch(
    () => props.coverId,
    () => (failed.value = false),
);
</script>

<template>
    <span
        class="flex aspect-[2/3] shrink-0 items-center justify-center overflow-hidden rounded-md border bg-muted"
    >
        <img
            v-if="coverId && !failed"
            :src="`https://covers.openlibrary.org/b/id/${coverId}-M.jpg?default=false`"
            alt=""
            loading="lazy"
            class="size-full object-cover"
            @error="failed = true"
        />
        <BookOpen v-else class="size-5 text-muted-foreground" />
    </span>
</template>
