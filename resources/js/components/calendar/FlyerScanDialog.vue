<script setup lang="ts">
import { Camera } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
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
import { Textarea } from '@/components/ui/textarea';
import { toast } from '@/composables/useToast';
import { api } from '@/lib/api';
import { uploadPhoto } from '@/lib/image';

interface Proposal {
    title: string;
    date: string;
    start_time: string | null;
    end_time: string | null;
    all_day: boolean;
    description: string | null;
    selected: boolean;
}

const props = defineProps<{ open: boolean; timezone: string }>();
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [] }>();

const input = ref<HTMLInputElement | null>(null);
const reading = ref(false);
const saving = ref(false);
const proposals = ref<Proposal[] | null>(null);
const pasted = ref('');

async function readText() {
    if (pasted.value.trim().length < 10) return;
    reading.value = true;
    try {
        const res = await api<{
            events?: Omit<Proposal, 'selected'>[];
            message?: string;
        }>('POST', '/scan/text', { text: pasted.value }, { quiet: true });
        if (!res.ok || !res.data?.events) {
            toast.error(
                res.data?.message ?? "Couldn't read that text. Try again.",
            );

            return;
        }
        proposals.value = res.data.events.map((e) => ({
            ...e,
            selected: true,
        }));
    } finally {
        reading.value = false;
    }
}

watch(
    () => props.open,
    (open) => {
        if (open) {
            proposals.value = null;
            pasted.value = '';
        }
    },
);

const chosen = computed(() =>
    (proposals.value ?? []).filter((p) => p.selected),
);

function when(p: Proposal): string {
    const day = new Date(`${p.date}T12:00:00`).toLocaleDateString(undefined, {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
    });

    return p.all_day
        ? `${day} · all day`
        : `${day} · ${p.start_time}–${p.end_time}`;
}

async function pick(event: Event) {
    const el = event.target as HTMLInputElement;
    const file = el.files?.[0];
    el.value = '';
    if (!file) return;
    reading.value = true;
    try {
        const res = await uploadPhoto<{
            events?: Omit<Proposal, 'selected'>[];
            message?: string;
        }>('/scan/flyer', file);
        if (!res.ok || !res.data?.events) {
            toast.error(
                res.data?.message ?? "Couldn't read that flyer. Try again.",
            );

            return;
        }
        proposals.value = res.data.events.map((e) => ({
            ...e,
            selected: true,
        }));
    } finally {
        reading.value = false;
    }
}

async function save() {
    saving.value = true;
    let done = 0;
    for (const p of chosen.value) {
        const res = await api(
            'POST',
            '/events',
            {
                title: p.title,
                description: p.description,
                is_all_day: p.all_day,
                start_date: p.date,
                end_date: p.date,
                start_time: p.start_time ?? '00:00',
                end_time: p.end_time ?? '23:59',
                timezone: props.timezone,
            },
            { quiet: true },
        );
        if (res.ok) done++;
    }
    saving.value = false;
    if (done > 0) {
        toast.success(done === 1 ? 'Added 1 event' : `Added ${done} events`);
        emit('saved');
    }
    if (done < chosen.value.length) {
        toast.error('Some events could not be added.');
    }
    emit('update:open', false);
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>Scan a flyer or paste a message</DialogTitle>
                <DialogDescription>
                    Take a photo of a school note or flyer, or paste an email or
                    message, and pick which dates go on the calendar. It is read
                    once and not kept.
                </DialogDescription>
            </DialogHeader>

            <input
                ref="input"
                type="file"
                accept="image/*"
                capture="environment"
                class="sr-only"
                tabindex="-1"
                aria-label="Flyer photo"
                @change="pick"
            />

            <div v-if="!proposals" class="py-4 text-center">
                <Button :disabled="reading" @click="input?.click()">
                    <Camera class="mr-2 h-4 w-4" />
                    {{ reading ? 'Reading…' : 'Take or choose a photo' }}
                </Button>
                <p class="my-3 text-xs text-muted-foreground">or paste text</p>
                <Textarea
                    v-model="pasted"
                    rows="4"
                    maxlength="12000"
                    aria-label="Pasted email or message"
                    placeholder="Paste an email, newsletter or text message…"
                />
                <Button
                    class="mt-2"
                    variant="outline"
                    :disabled="reading || pasted.trim().length < 10"
                    @click="readText"
                >
                    {{ reading ? 'Reading…' : 'Find dates in this text' }}
                </Button>
            </div>

            <div v-else-if="proposals.length === 0" class="space-y-3 py-2">
                <p class="text-sm text-muted-foreground">
                    No dates found on that photo.
                </p>
                <Button variant="outline" @click="proposals = null">
                    Try another photo
                </Button>
            </div>

            <ul v-else class="max-h-[50dvh] space-y-2 overflow-y-auto">
                <li
                    v-for="(p, i) in proposals"
                    :key="i"
                    class="flex items-start gap-3 rounded-md border p-3"
                >
                    <Checkbox
                        :id="`flyer-${i}`"
                        v-model="p.selected"
                        class="mt-0.5"
                        :aria-label="`Add ${p.title}`"
                    />
                    <label :for="`flyer-${i}`" class="min-w-0 flex-1 text-sm">
                        <span class="block font-medium">{{ p.title }}</span>
                        <span class="block text-muted-foreground">{{
                            when(p)
                        }}</span>
                        <span
                            v-if="p.description"
                            class="block text-xs text-muted-foreground"
                            >{{ p.description }}</span
                        >
                    </label>
                </li>
            </ul>

            <DialogFooter v-if="proposals && proposals.length > 0">
                <Button variant="outline" @click="emit('update:open', false)">
                    Cancel
                </Button>
                <Button :disabled="saving || chosen.length === 0" @click="save">
                    {{
                        saving ? 'Adding…' : `Add ${chosen.length} to calendar`
                    }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
