<script setup lang="ts">
import { ref, watch } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { DocumentActivity } from '@/types/documents';

const props = defineProps<{ scope: 'documents' | 'vault' }>();
const open = defineModel<boolean>('open', { required: true });

const ACTIONS: Record<string, string> = {
    opened: 'opened',
    added: 'added',
    replaced: 'replaced the file of',
    edited: 'edited',
    deleted: 'deleted',
    pet_opened: 'opened pet file',
    pet_added: 'added pet file',
    pet_deleted: 'deleted pet file',
    vault_created: 'created the password vault',
    vault_unlocked: 'unlocked the password vault',
    vault_failed: 'entered a wrong vault PIN',
    vault_added: 'added the login',
    vault_edited: 'edited the login',
    vault_deleted: 'deleted the login',
    vault_access: 'set a vault PIN for',
    vault_removed: 'removed vault access for',
    vault_emergency_set: 'set up emergency vault access for',
    vault_emergency_off: 'turned off emergency vault access',
    vault_emergency_requested: 'asked for emergency vault access',
    vault_emergency_cancelled: 'cancelled an emergency vault request',
    vault_emergency_opened: 'opened the vault with the emergency code',
};
// Entries that already say everything: no title after them.
const NO_TITLE = new Set([
    'vault_created',
    'vault_unlocked',
    'vault_failed',
    'vault_emergency_off',
    'vault_emergency_requested',
    'vault_emergency_cancelled',
    'vault_emergency_opened',
]);

const rows = ref<DocumentActivity[] | null>(null);

watch(open, async (isOpen) => {
    if (!isOpen) return;
    rows.value = null;
    const res = await fetch('/documents/activity', {
        headers: { Accept: 'application/json' },
    });
    const all: DocumentActivity[] = res.ok ? await res.json() : [];
    rows.value = all.filter((a) =>
        props.scope === 'vault'
            ? a.action.startsWith('vault_')
            : !a.action.startsWith('vault_'),
    );
});
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Activity</DialogTitle>
                <DialogDescription>
                    {{
                        scope === 'vault'
                            ? 'Who unlocked or changed the password vault, newest first.'
                            : 'Who opened or changed a document, newest first.'
                    }}
                    Kept for a year.
                </DialogDescription>
            </DialogHeader>
            <p v-if="rows === null" class="text-sm text-muted-foreground">
                Loading…
            </p>
            <p
                v-else-if="rows.length === 0"
                class="text-sm text-muted-foreground"
            >
                Nothing yet.
            </p>
            <ul v-else class="max-h-96 space-y-2 overflow-y-auto">
                <li v-for="a in rows" :key="a.id" class="text-sm">
                    <span class="font-medium">{{ a.who }}</span>
                    {{ ACTIONS[a.action] ?? a.action }}
                    <span v-if="!NO_TITLE.has(a.action)" class="font-medium">{{
                        a.title
                    }}</span>
                    <span class="block text-xs text-muted-foreground">{{
                        new Date(a.at).toLocaleString(undefined, {
                            month: 'short',
                            day: 'numeric',
                            hour: 'numeric',
                            minute: '2-digit',
                        })
                    }}</span>
                </li>
            </ul>
        </DialogContent>
    </Dialog>
</template>
