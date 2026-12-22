<script setup lang="ts">
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { toast } from '@/composables/useToast';
import { api } from '@/lib/api';

const props = defineProps<{
    open: boolean;
    country: string | null;
    countries: string[];
}>();
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [] }>();

const names = new Intl.DisplayNames(undefined, { type: 'region' });
const label = (code: string) => names.of(code) ?? code;

/** Offer the country matching the browser's language first (en-US → US), so it is one tap for most people. */
function guess(): string {
    const region = (navigator.language || '').split('-')[1]?.toUpperCase();

    return region && props.countries.includes(region) ? region : '';
}

const choice = ref('');
const saving = ref(false);
watch(
    () => props.open,
    (open) => {
        if (open) choice.value = props.country ?? guess();
    },
);

async function save(country: string | null) {
    saving.value = true;
    const res = await api('PUT', '/holidays', { country });
    saving.value = false;
    if (!res.ok) return;
    toast.success(country ? 'Holidays added' : 'Holidays turned off');
    emit('update:open', false);
    emit('saved');
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Holidays on the calendar</DialogTitle>
                <DialogDescription>
                    Public holidays appear automatically, for everyone in the
                    family. Only the country is used to look them up.
                </DialogDescription>
            </DialogHeader>
            <label class="block space-y-1.5 text-sm font-medium">
                Country
                <select
                    v-model="choice"
                    class="w-full rounded-md border border-input bg-background px-3 py-2"
                >
                    <option value="" disabled>Choose a country…</option>
                    <option
                        v-for="c in [...countries].sort((a, b) =>
                            label(a).localeCompare(label(b)),
                        )"
                        :key="c"
                        :value="c"
                    >
                        {{ label(c) }}
                    </option>
                </select>
            </label>
            <DialogFooter class="gap-2">
                <Button
                    v-if="country"
                    variant="ghost"
                    :disabled="saving"
                    @click="save(null)"
                >
                    Turn off
                </Button>
                <Button :disabled="!choice || saving" @click="save(choice)">
                    Save
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
