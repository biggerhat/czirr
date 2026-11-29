<script setup lang="ts">
import { Download, X } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import { useInstallPrompt } from '@/composables/useInstallPrompt';

const { show, canPrompt, install, dismiss } = useInstallPrompt();
</script>

<template>
    <div
        v-if="show"
        class="flex items-start gap-3 rounded-lg border bg-card p-3 text-sm"
        role="region"
        aria-label="Install the app"
    >
        <Download
            class="mt-0.5 size-5 shrink-0 text-primary"
            aria-hidden="true"
        />
        <div class="min-w-0 flex-1">
            <p class="font-medium">Install Czirr on your phone</p>
            <p class="text-muted-foreground">
                Get reminders and alerts, share photos straight from your camera
                roll, and open it like any other app.
            </p>
            <p v-if="!canPrompt" class="mt-1 text-muted-foreground">
                On iPhone: tap the Share button in Safari, then
                <strong>Add to Home Screen</strong>.
            </p>
            <Button v-if="canPrompt" size="sm" class="mt-2" @click="install"
                >Install</Button
            >
        </div>
        <Button
            variant="ghost"
            size="icon"
            class="size-8 shrink-0"
            aria-label="Dismiss"
            @click="dismiss"
        >
            <X class="size-4" />
        </Button>
    </div>
</template>
