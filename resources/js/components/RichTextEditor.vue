<script setup lang="ts">
import { defineAsyncComponent } from 'vue';

/**
 * Rich text field (TipTap). The editor code is loaded on demand so pages that
 * never open a form don't pay for it. v-model is HTML, or null when empty.
 */
defineProps<{
    modelValue: string | null | undefined;
    id?: string;
    label?: string;
    placeholder?: string;
    minHeight?: string;
    invalid?: boolean;
}>();
defineEmits<{ 'update:modelValue': [value: string | null] }>();

const Editor = defineAsyncComponent(() => import('./RichTextEditorInner.vue'));
</script>

<template>
    <Suspense>
        <Editor
            :model-value="modelValue"
            :id="id"
            :label="label"
            :placeholder="placeholder"
            :min-height="minHeight"
            :invalid="invalid"
            @update:model-value="$emit('update:modelValue', $event)"
        />
        <template #fallback>
            <div
                class="rounded-md border bg-muted/30"
                :style="{ minHeight: minHeight ?? '9rem' }"
                aria-busy="true"
            />
        </template>
    </Suspense>
</template>
