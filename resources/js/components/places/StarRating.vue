<script setup lang="ts">
import { Star } from 'lucide-vue-next';

/** 1–5 stars. Read-only unless `editable`; clicking the current value clears it. */
const props = defineProps<{ modelValue: number | null; editable?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: number | null] }>();

function pick(n: number) {
    emit('update:modelValue', props.modelValue === n ? null : n);
}
</script>

<template>
    <div
        class="inline-flex items-center gap-0.5"
        :role="editable ? 'group' : 'img'"
        :aria-label="
            editable
                ? 'Rating'
                : modelValue
                  ? `${modelValue} out of 5 stars`
                  : 'Not rated'
        "
    >
        <template v-if="editable">
            <button
                v-for="n in 5"
                :key="n"
                type="button"
                class="rounded p-1"
                :aria-label="`${n} star${n === 1 ? '' : 's'}`"
                :aria-pressed="(modelValue ?? 0) >= n"
                @click="pick(n)"
            >
                <Star
                    class="size-5"
                    :class="
                        (modelValue ?? 0) >= n
                            ? 'fill-warning text-warning'
                            : 'text-muted-foreground'
                    "
                />
            </button>
        </template>
        <template v-else>
            <Star
                v-for="n in 5"
                :key="n"
                class="size-3.5"
                aria-hidden="true"
                :class="
                    (modelValue ?? 0) >= n
                        ? 'fill-warning text-warning'
                        : 'text-muted-foreground/40'
                "
            />
        </template>
    </div>
</template>
