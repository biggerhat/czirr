<script setup lang="ts">
import { WifiOff } from 'lucide-vue-next';
import { useOnline } from '@/composables/useOnline';

const { online } = useOnline();
</script>

<template>
    <div
        v-if="!online"
        class="fixed inset-x-0 top-0 z-[70] flex items-center justify-center gap-2 bg-amber-100 px-4 py-2 text-center text-sm font-medium text-amber-950 dark:bg-amber-900 dark:text-amber-50 print:hidden"
        role="status"
    >
        <WifiOff class="size-4 shrink-0" aria-hidden="true" />
        You're offline — memories and visits are kept on this device and sent
        later; other changes need a connection.
    </div>
</template>
