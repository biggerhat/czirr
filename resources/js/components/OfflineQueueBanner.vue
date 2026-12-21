<script setup lang="ts">
import { CloudOff } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import { queue } from '@/lib/offlineQueue';

defineEmits<{ sync: [] }>();
</script>

<template>
    <div
        v-if="queue.items.length"
        class="mx-4 mt-3 flex items-center gap-3 rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-sm sm:mx-6 print:hidden"
        role="status"
    >
        <CloudOff class="size-4 shrink-0 text-warning" aria-hidden="true" />
        <span class="flex-1">
            {{ queue.items.length }}
            {{ queue.items.length === 1 ? 'entry is' : 'entries are' }} saved on
            this device and will send when you’re back online.
        </span>
        <Button
            size="sm"
            variant="outline"
            :disabled="queue.syncing"
            @click="$emit('sync')"
        >
            {{ queue.syncing ? 'Sending…' : 'Send now' }}
        </Button>
    </div>
</template>
