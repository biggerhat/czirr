<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    BookHeart,
    CalendarPlus,
    Camera,
    ListPlus,
    ListTodo,
    Plus,
    Receipt,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Textarea } from '@/components/ui/textarea';
import { usePermissions } from '@/composables/usePermissions';
import { api } from '@/lib/api';

/**
 * The global "+": one thumb-reach button on every screen. The three most common
 * "jot it down" adds (event, list item, memory) are tiny inline forms that post to the
 * normal endpoints; everything else is a shortcut to the page that does it properly.
 */
const { can } = usePermissions();

type Mode = 'menu' | 'event' | 'list' | 'memory';
type ListChoice = { id: number; name: string; type: string };

const open = ref(false);
const mode = ref<Mode>('menu');
const busy = ref(false);
const error = ref('');
const lists = ref<ListChoice[]>([]);
let optionsLoaded = false;

const today = () => {
    const d = new Date();

    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

const eventForm = ref({ title: '', date: today(), time: '' });
const listForm = ref({ listId: 0, name: '' });
const memoryForm = ref({ body: '', date: today() });

const actions = computed(() =>
    [
        {
            key: 'event',
            label: 'Event',
            icon: CalendarPlus,
            show: can('events.create'),
        },
        {
            key: 'list',
            label: 'List item',
            icon: ListPlus,
            show: can('lists.edit'),
        },
        {
            key: 'memory',
            label: 'Memory',
            icon: BookHeart,
            show: can('memories.create'),
        },
    ].filter((a) => a.show),
);

const links = computed(() =>
    [
        {
            href: '/chores',
            label: 'Chore',
            icon: ListTodo,
            show: can('chores.create'),
        },
        {
            href: '/budgeting',
            label: 'Expense',
            icon: Receipt,
            show: can('budgeting.create'),
        },
        {
            href: '/gallery',
            label: 'Photo',
            icon: Camera,
            show: can('gallery.create'),
        },
    ].filter((a) => a.show),
);

watch(open, async (isOpen) => {
    if (!isOpen) {
        return;
    }
    mode.value = 'menu';
    error.value = '';
    eventForm.value = { title: '', date: today(), time: '' };
    memoryForm.value = { body: '', date: today() };
    listForm.value.name = '';

    if (!optionsLoaded && can('lists.edit')) {
        optionsLoaded = true;
        try {
            const res = await fetch('/quick-add/options', {
                headers: { Accept: 'application/json' },
            });
            if (res.ok) {
                lists.value = (await res.json()).lists ?? [];
                const last = Number(localStorage.getItem('quick-add-list'));
                listForm.value.listId = lists.value.some((l) => l.id === last)
                    ? last
                    : (lists.value[0]?.id ?? 0);
            }
        } catch {
            optionsLoaded = false;
        }
    }
});

function done() {
    open.value = false;
    // Re-render the current page so the new thing shows up (calendar included).
    router.visit(window.location.pathname + window.location.search, {
        replace: true,
        preserveScroll: true,
        preserveState: false,
    });
}

async function submit() {
    error.value = '';
    busy.value = true;
    try {
        if (mode.value === 'event') {
            const f = eventForm.value;
            if (!f.title.trim()) {
                error.value = 'Give it a name.';

                return;
            }
            const timezone =
                Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
            let payload: Record<string, unknown> = {
                title: f.title.trim(),
                start_date: f.date,
                end_date: f.date,
                timezone,
            };
            if (f.time) {
                const [h, m] = f.time.split(':').map(Number);
                const end = `${String(Math.min(h + 1, 23)).padStart(2, '0')}:${h >= 23 ? '59' : String(m).padStart(2, '0')}`;
                payload = {
                    ...payload,
                    is_all_day: false,
                    start_time: f.time,
                    end_time: end,
                };
            } else {
                payload = { ...payload, is_all_day: true };
            }
            const res = await api('POST', '/events', payload, {
                toast: 'Added to the calendar',
            });
            if (res.ok) done();
            else error.value = res.message ?? 'Could not save that.';
        } else if (mode.value === 'list') {
            const f = listForm.value;
            if (!f.listId || !f.name.trim()) {
                error.value = 'Pick a list and type what to add.';

                return;
            }
            const res = await api(
                'POST',
                `/lists/${f.listId}/items`,
                { name: f.name.trim() },
                { toast: 'Added' },
            );
            if (res.ok) {
                localStorage.setItem('quick-add-list', String(f.listId));
                done();
            } else error.value = res.message ?? 'Could not save that.';
        } else if (mode.value === 'memory') {
            const f = memoryForm.value;
            if (!f.body.trim()) {
                error.value = 'Write a line or two first.';

                return;
            }
            const res = await api(
                'POST',
                '/memories',
                { kind: 'memory', body: f.body.trim(), happened_on: f.date },
                { toast: 'Saved to Memories' },
            );
            if (res.ok) done();
            else error.value = res.message ?? 'Could not save that.';
        }
    } finally {
        busy.value = false;
    }
}

const title = computed(
    () =>
        ({
            menu: 'Add something',
            event: 'New event',
            list: 'Add to a list',
            memory: 'New memory',
        })[mode.value],
);
const hasAnything = computed(
    () => actions.value.length > 0 || links.value.length > 0,
);
</script>

<template>
    <button
        v-if="hasAnything"
        type="button"
        class="fixed right-4 bottom-[calc(4.75rem+env(safe-area-inset-bottom))] z-30 flex size-14 items-center justify-center rounded-full bg-primary text-primary-foreground shadow-lift transition focus-visible:ring-4 focus-visible:ring-ring/40 focus-visible:outline-none active:scale-95 md:right-6 md:bottom-6 print:hidden"
        aria-label="Add something"
        @click="open = true"
    >
        <Plus class="size-7" aria-hidden="true" />
    </button>

    <Sheet v-model:open="open">
        <SheetContent side="bottom" class="rounded-t-3xl pb-6">
            <SheetHeader>
                <SheetTitle class="font-display text-xl">{{
                    title
                }}</SheetTitle>
                <SheetDescription class="sr-only"
                    >Quickly add an event, a list item, a memory, or jump to
                    another page to add more.</SheetDescription
                >
            </SheetHeader>

            <div v-if="mode === 'menu'" class="grid gap-4 px-4">
                <div class="grid grid-cols-3 gap-3">
                    <button
                        v-for="a in actions"
                        :key="a.key"
                        type="button"
                        class="flex min-h-24 flex-col items-center justify-center gap-2 rounded-2xl border bg-accent/60 p-3 text-sm font-medium transition active:scale-95"
                        @click="mode = a.key as Mode"
                    >
                        <component
                            :is="a.icon"
                            class="size-7 text-primary"
                            aria-hidden="true"
                        />
                        {{ a.label }}
                    </button>
                </div>
                <div v-if="links.length" class="grid grid-cols-3 gap-3">
                    <a
                        v-for="l in links"
                        :key="l.href"
                        :href="l.href"
                        class="flex min-h-20 flex-col items-center justify-center gap-1.5 rounded-2xl border p-3 text-sm text-muted-foreground transition active:scale-95"
                        @click.prevent="
                            open = false;
                            router.visit(l.href);
                        "
                    >
                        <component
                            :is="l.icon"
                            class="size-6"
                            aria-hidden="true"
                        />
                        {{ l.label }}
                    </a>
                </div>
            </div>

            <form v-else class="grid gap-4 px-4" @submit.prevent="submit">
                <template v-if="mode === 'event'">
                    <div class="grid gap-1.5">
                        <Label for="qa-title">What's happening?</Label>
                        <Input
                            id="qa-title"
                            v-model="eventForm.title"
                            autofocus
                            maxlength="255"
                            placeholder="Dentist, soccer game…"
                        />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="grid gap-1.5">
                            <Label for="qa-date">Day</Label>
                            <Input
                                id="qa-date"
                                v-model="eventForm.date"
                                type="date"
                            />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="qa-time">Time (optional)</Label>
                            <Input
                                id="qa-time"
                                v-model="eventForm.time"
                                type="time"
                            />
                        </div>
                    </div>
                    <p class="-mt-2 text-xs text-muted-foreground">
                        No time means all day. Need repeats or people? Use the
                        calendar's full form.
                    </p>
                </template>

                <template v-else-if="mode === 'list'">
                    <div class="grid gap-1.5">
                        <Label for="qa-list">Which list?</Label>
                        <select
                            id="qa-list"
                            v-model.number="listForm.listId"
                            class="h-10 rounded-lg border border-input bg-card/60 px-3 text-base md:h-9 md:text-sm"
                        >
                            <option
                                v-for="l in lists"
                                :key="l.id"
                                :value="l.id"
                            >
                                {{ l.name }}
                            </option>
                        </select>
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="qa-item">What to add?</Label>
                        <Input
                            id="qa-item"
                            v-model="listForm.name"
                            autofocus
                            maxlength="255"
                            placeholder="Milk"
                        />
                    </div>
                </template>

                <template v-else>
                    <div class="grid gap-1.5">
                        <Label for="qa-memory"
                            >What do you want to remember?</Label
                        >
                        <Textarea
                            id="qa-memory"
                            v-model="memoryForm.body"
                            autofocus
                            rows="4"
                            maxlength="2000"
                            placeholder="Something funny, sweet or proud…"
                        />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="qa-mdate">When</Label>
                        <Input
                            id="qa-mdate"
                            v-model="memoryForm.date"
                            type="date"
                        />
                    </div>
                </template>

                <p v-if="error" class="text-sm text-destructive" role="alert">
                    {{ error }}
                </p>
                <div class="flex gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        class="flex-1"
                        @click="mode = 'menu'"
                        >Back</Button
                    >
                    <Button type="submit" class="flex-1" :disabled="busy"
                        >Save</Button
                    >
                </div>
            </form>
        </SheetContent>
    </Sheet>
</template>
