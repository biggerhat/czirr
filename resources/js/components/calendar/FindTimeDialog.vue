<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import MemberAvatar from '@/components/MemberAvatar.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { toLocalDateString } from '@/lib/calendar';
import type { FamilyMember } from '@/types/calendar';

/** "When is everyone free?" — picks people and a length, lists open slots, hands one to the event form. */
const props = defineProps<{
    open: boolean;
    timezone: string;
    familyMembers: FamilyMember[];
}>();
const emit = defineEmits<{
    'update:open': [value: boolean];
    pick: [
        slot: { date: string; start: string; end: string; memberIds: number[] },
    ];
}>();

type Slot = { starts_at: string; ends_at: string };

const chosen = ref<number[]>([]);
const minutes = ref(60);
const days = ref(7);
const slots = ref<Slot[]>([]);
const loading = ref(false);
const searched = ref(false);

const DURATIONS = [
    [30, '30 min'],
    [60, '1 hour'],
    [90, '1½ hours'],
    [120, '2 hours'],
    [180, '3 hours'],
] as const;

watch(
    () => props.open,
    (o) => {
        if (o) {
            slots.value = [];
            searched.value = false;
        }
    },
);

function toggle(id: number) {
    chosen.value = chosen.value.includes(id)
        ? chosen.value.filter((x) => x !== id)
        : [...chosen.value, id];
}

async function search() {
    if (chosen.value.length === 0) return;
    loading.value = true;
    const params = new URLSearchParams({
        minutes: String(minutes.value),
        days: String(days.value),
        timezone: props.timezone,
    });
    chosen.value.forEach((id) => params.append('member_ids[]', String(id)));
    try {
        const res = await fetch(`/events/free-times?${params}`, {
            headers: { Accept: 'application/json' },
        });
        slots.value = res.ok ? (await res.json()).slots : [];
    } catch {
        slots.value = [];
    } finally {
        loading.value = false;
        searched.value = true;
    }
}

const time = (iso: string) =>
    new Date(iso).toLocaleTimeString([], {
        hour: 'numeric',
        minute: '2-digit',
        timeZone: props.timezone,
    });

const grouped = computed(() => {
    const out: { day: string; label: string; slots: Slot[] }[] = [];
    for (const s of slots.value) {
        const d = new Date(s.starts_at);
        const day = toLocalDateString(d, props.timezone);
        let g = out.find((x) => x.day === day);
        if (!g) {
            g = {
                day,
                label: d.toLocaleDateString([], {
                    weekday: 'long',
                    month: 'short',
                    day: 'numeric',
                    timeZone: props.timezone,
                }),
                slots: [],
            };
            out.push(g);
        }
        g.slots.push(s);
    }

    return out;
});

function pick(s: Slot) {
    const hhmm = (iso: string) =>
        new Date(iso).toLocaleTimeString('en-GB', {
            hour: '2-digit',
            minute: '2-digit',
            timeZone: props.timezone,
        });
    emit('pick', {
        date: toLocalDateString(new Date(s.starts_at), props.timezone),
        start: hhmm(s.starts_at),
        end: hhmm(s.ends_at),
        memberIds: [...chosen.value],
    });
    emit('update:open', false);
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle class="font-display">Find a time</DialogTitle>
                <DialogDescription
                    >Pick who needs to be there and how long. We'll look for
                    gaps in everyone's calendar (8 am–9 pm).</DialogDescription
                >
            </DialogHeader>

            <div class="space-y-4">
                <fieldset class="space-y-2">
                    <legend class="text-sm font-medium">Who?</legend>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="m in familyMembers"
                            :key="m.id"
                            type="button"
                            class="flex items-center gap-2 rounded-full border px-3 py-1.5 text-sm transition"
                            :class="
                                chosen.includes(m.id)
                                    ? 'border-primary bg-primary/10 text-primary'
                                    : 'text-muted-foreground'
                            "
                            :aria-pressed="chosen.includes(m.id)"
                            @click="toggle(m.id)"
                        >
                            <MemberAvatar
                                :name="m.nickname ?? m.name"
                                :color="m.color"
                                size="xs"
                            />
                            {{ m.nickname ?? m.name }}
                        </button>
                    </div>
                </fieldset>

                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <Label for="ft-len">How long?</Label>
                        <select
                            id="ft-len"
                            v-model.number="minutes"
                            class="h-10 w-full rounded-lg border bg-card/60 px-2 text-base md:h-9 md:text-sm"
                        >
                            <option
                                v-for="[v, l] in DURATIONS"
                                :key="v"
                                :value="v"
                            >
                                {{ l }}
                            </option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <Label for="ft-days">Look ahead</Label>
                        <select
                            id="ft-days"
                            v-model.number="days"
                            class="h-10 w-full rounded-lg border bg-card/60 px-2 text-base md:h-9 md:text-sm"
                        >
                            <option :value="3">3 days</option>
                            <option :value="7">1 week</option>
                            <option :value="14">2 weeks</option>
                        </select>
                    </div>
                </div>

                <Button
                    class="w-full"
                    :disabled="chosen.length === 0 || loading"
                    @click="search"
                >
                    {{ loading ? 'Looking…' : 'Find times' }}
                </Button>

                <div v-if="searched" class="max-h-64 space-y-3 overflow-y-auto">
                    <p
                        v-if="grouped.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        No time works for everyone in that window. Try fewer
                        people, a shorter slot or a longer look-ahead.
                    </p>
                    <div v-for="g in grouped" :key="g.day" class="space-y-1.5">
                        <p class="text-sm font-medium">{{ g.label }}</p>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-for="s in g.slots"
                                :key="s.starts_at"
                                size="sm"
                                variant="outline"
                                @click="pick(s)"
                            >
                                {{ time(s.starts_at) }}–{{ time(s.ends_at) }}
                            </Button>
                        </div>
                    </div>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
