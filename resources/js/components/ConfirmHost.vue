<script setup lang="ts">
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { confirmState, settleConfirm } from '@/composables/useConfirm';
</script>

<template>
    <Dialog
        :open="confirmState.open"
        @update:open="(v: boolean) => !v && settleConfirm(false)"
    >
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>{{ confirmState.title }}</DialogTitle>
                <DialogDescription class="whitespace-pre-line">
                    {{ confirmState.message }}
                </DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <Button variant="outline" @click="settleConfirm(false)"
                    >Cancel</Button
                >
                <Button
                    :variant="
                        confirmState.destructive ? 'destructive' : 'default'
                    "
                    @click="settleConfirm(true)"
                >
                    {{ confirmState.confirmText }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
