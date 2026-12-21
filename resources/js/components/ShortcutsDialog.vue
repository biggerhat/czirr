<script setup lang="ts">
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { NAV_SHORTCUTS, shortcutsState } from '@/composables/useShortcuts';

const isMac =
    typeof navigator !== 'undefined' && /mac/i.test(navigator.platform);
</script>

<template>
    <Dialog v-model:open="shortcutsState.open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Keyboard shortcuts</DialogTitle>
                <DialogDescription
                    >Press a key, then the next — no need to hold
                    anything.</DialogDescription
                >
            </DialogHeader>
            <dl class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1.5 text-sm">
                <dt>Search everything</dt>
                <dd>
                    <kbd class="rounded border px-1.5 py-0.5 font-mono text-xs"
                        >{{ isMac ? '⌘' : 'Ctrl' }} K</kbd
                    >
                </dd>
                <dt>Show this list</dt>
                <dd>
                    <kbd class="rounded border px-1.5 py-0.5 font-mono text-xs"
                        >?</kbd
                    >
                </dd>
                <template v-for="s in NAV_SHORTCUTS" :key="s.keys">
                    <dt>Go to {{ s.label }}</dt>
                    <dd class="flex gap-1">
                        <kbd
                            v-for="k in s.keys.split(' ')"
                            :key="k"
                            class="rounded border px-1.5 py-0.5 font-mono text-xs uppercase"
                            >{{ k }}</kbd
                        >
                    </dd>
                </template>
            </dl>
        </DialogContent>
    </Dialog>
</template>
