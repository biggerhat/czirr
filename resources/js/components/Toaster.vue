<script setup lang="ts">
import { AlertCircle, CheckCircle2, Info, X } from 'lucide-vue-next';
import { dismissToast, toasts } from '@/composables/useToast';

const icon = { success: CheckCircle2, error: AlertCircle, info: Info };
const color = {
    success: 'text-success',
    error: 'text-destructive',
    info: 'text-muted-foreground',
};
</script>

<template>
    <!-- Above the mobile tab bar; polite for good news, assertive for failures. -->
    <div
        class="pointer-events-none fixed inset-x-0 bottom-20 z-[60] flex flex-col items-center gap-2 px-4 md:bottom-6 print:hidden"
    >
        <TransitionGroup name="toast">
            <div
                v-for="t in toasts"
                :key="t.id"
                class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-lg border bg-popover p-3 text-sm text-popover-foreground shadow-lg"
                :role="t.tone === 'error' ? 'alert' : 'status'"
            >
                <component
                    :is="icon[t.tone]"
                    class="mt-0.5 size-4 shrink-0"
                    :class="color[t.tone]"
                    aria-hidden="true"
                />
                <p class="min-w-0 flex-1">{{ t.message }}</p>
                <button
                    type="button"
                    class="rounded p-0.5 text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
                    aria-label="Dismiss"
                    @click="dismissToast(t.id)"
                >
                    <X class="size-4" />
                </button>
            </div>
        </TransitionGroup>
    </div>
</template>

<style scoped>
.toast-enter-active,
.toast-leave-active {
    transition: all 0.2s ease;
}
.toast-enter-from,
.toast-leave-to {
    opacity: 0;
    transform: translateY(0.5rem);
}
</style>
