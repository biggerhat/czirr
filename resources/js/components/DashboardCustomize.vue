<script setup lang="ts">
import { ArrowDown, ArrowUp, SlidersHorizontal } from 'lucide-vue-next';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DASHBOARD_WIDGETS,
    useDashboardLayout,
} from '@/composables/useDashboardLayout';

const layout = useDashboardLayout();
const open = ref(false);
const label = (k: string) =>
    DASHBOARD_WIDGETS.find((w) => w.key === k)?.label ?? k;
</script>

<template>
    <Button
        variant="ghost"
        size="sm"
        class="text-muted-foreground"
        @click="open = true"
    >
        <SlidersHorizontal class="mr-1.5 size-4" aria-hidden="true" /> Customize
    </Button>

    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Customize your dashboard</DialogTitle>
                <DialogDescription>
                    Choose which cards to show and in what order. This is saved
                    on this device.
                </DialogDescription>
            </DialogHeader>
            <ul class="divide-y rounded-lg border">
                <li
                    v-for="(k, i) in layout.order.value"
                    :key="k"
                    class="flex items-center gap-3 px-3 py-2"
                >
                    <Checkbox
                        :id="`dw-${k}`"
                        :model-value="!layout.isHidden(k)"
                        @update:model-value="layout.toggle(k)"
                    />
                    <label
                        :for="`dw-${k}`"
                        class="flex-1 cursor-pointer text-sm"
                        >{{ label(k) }}</label
                    >
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-8"
                        :disabled="i === 0"
                        :aria-label="`Move ${label(k)} up`"
                        @click="layout.move(k, -1)"
                    >
                        <ArrowUp class="size-4" />
                    </Button>
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-8"
                        :disabled="i === layout.order.value.length - 1"
                        :aria-label="`Move ${label(k)} down`"
                        @click="layout.move(k, 1)"
                    >
                        <ArrowDown class="size-4" />
                    </Button>
                </li>
            </ul>
            <DialogFooter class="gap-2">
                <Button variant="outline" @click="layout.reset()">Reset</Button>
                <Button @click="open = false">Done</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
