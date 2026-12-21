<script setup lang="ts">
import { computed } from 'vue';
import { asHtml } from '@/lib/richtext';

/**
 * Shows rich text. The HTML was sanitised on the server before it was stored
 * (App\Support\RichText); legacy plain text is escaped by asHtml().
 */
const props = defineProps<{
    value?: string | null;
    /** Alternative HTML to show (e.g. recipe steps built from plain text). */
    html?: string;
    steps?: boolean;
}>();

const content = computed(() => props.html ?? asHtml(props.value));
</script>

<template>
    <!-- eslint-disable-next-line vue/no-v-html -->
    <div
        v-if="content"
        class="rich"
        :class="{ 'rich-steps': steps }"
        v-html="content"
    />
</template>
