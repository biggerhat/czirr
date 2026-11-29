<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { api } from '@/lib/api';
import type { FamilyMember } from '@/types/calendar';

const props = defineProps<{ familyMembers: FamilyMember[] }>();
const open = defineModel<boolean>('open', { required: true });

const KINDS = [
    ['beach', 'Beach / lake'],
    ['camping', 'Camping'],
    ['roadtrip', 'Road trip'],
    ['flight', 'Flight'],
    ['ski', 'Ski / winter'],
    ['city', 'City break'],
] as const;

const destination = ref('');
const kind = ref<string>('roadtrip');
const start = ref('');
const end = ref('');
const picked = ref<number[]>([]);
const calendar = ref(true);
const error = ref('');
const saving = ref(false);

watch(open, (isOpen) => {
    if (!isOpen) return;
    destination.value = '';
    kind.value = 'roadtrip';
    start.value = '';
    end.value = '';
    picked.value = props.familyMembers.map((m) => m.id);
    calendar.value = true;
    error.value = '';
});

function toggle(id: number) {
    picked.value = picked.value.includes(id)
        ? picked.value.filter((x) => x !== id)
        : [...picked.value, id];
}

async function save() {
    saving.value = true;
    error.value = '';
    const res = await api<{ id: number }>('POST', '/trips', {
        destination: destination.value,
        kind: kind.value,
        start: start.value,
        end: end.value,
        member_ids: picked.value,
        add_to_calendar: calendar.value,
    });
    saving.value = false;
    if (res.ok && res.data) {
        open.value = false;
        router.visit(`/lists/${res.data.id}`);
    } else {
        error.value =
            res.message ??
            'Could not plan that trip — check the dates and who is going.';
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Plan a trip</DialogTitle>
                <DialogDescription>
                    We'll make a packing list with items for each person (due
                    the day before) and the shared things to bring. Edit it like
                    any other list.
                </DialogDescription>
            </DialogHeader>
            <form class="space-y-3" @submit.prevent="save">
                <div class="space-y-1">
                    <Label for="trip-dest">Where to?</Label>
                    <Input
                        id="trip-dest"
                        v-model="destination"
                        required
                        maxlength="100"
                        placeholder="Grandma's, Lake Tahoe…"
                    />
                </div>
                <div class="space-y-1">
                    <Label for="trip-kind">Kind of trip</Label>
                    <select
                        id="trip-kind"
                        v-model="kind"
                        class="h-9 w-full rounded-md border bg-background px-2 text-sm"
                    >
                        <option v-for="[v, l] in KINDS" :key="v" :value="v">
                            {{ l }}
                        </option>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <Label for="trip-start">Leave</Label>
                        <Input
                            id="trip-start"
                            v-model="start"
                            type="date"
                            required
                        />
                    </div>
                    <div class="space-y-1">
                        <Label for="trip-end">Back</Label>
                        <Input
                            id="trip-end"
                            v-model="end"
                            type="date"
                            required
                            :min="start"
                        />
                    </div>
                </div>
                <fieldset class="space-y-1">
                    <legend class="text-sm font-medium">Who's going?</legend>
                    <div
                        v-for="m in familyMembers"
                        :key="m.id"
                        class="flex items-center gap-2"
                    >
                        <Checkbox
                            :id="`trip-m-${m.id}`"
                            :model-value="picked.includes(m.id)"
                            @update:model-value="toggle(m.id)"
                        />
                        <Label :for="`trip-m-${m.id}`" class="cursor-pointer">{{
                            m.nickname ?? m.name
                        }}</Label>
                    </div>
                </fieldset>
                <div class="flex items-center gap-2">
                    <Checkbox
                        id="trip-cal"
                        :model-value="calendar"
                        @update:model-value="calendar = !!$event"
                    />
                    <Label for="trip-cal" class="cursor-pointer"
                        >Add the trip to the calendar</Label
                    >
                </div>
                <p v-if="error" class="text-sm text-destructive">{{ error }}</p>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        :disabled="saving || picked.length === 0"
                    >
                        {{ saving ? 'Planning…' : 'Make packing list' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
