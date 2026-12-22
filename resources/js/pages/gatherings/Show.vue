<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { CalendarPlus, Copy, Link2, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useConfirm } from '@/composables/useConfirm';
import { toast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';

type Guest = {
    id: number;
    name: string;
    status: string;
    party_size: number;
    note: string | null;
    source: string;
};
type Dish = {
    id: number;
    name: string;
    category: string | null;
    guest_id: number | null;
    brought_by: string | null;
};

const props = defineProps<{
    gathering: {
        id: number;
        title: string;
        when: string;
        starts_local: string;
        location: string | null;
        host_name: string | null;
        description: string | null;
        potluck: boolean;
        rsvp_open: boolean;
        rsvp_url: string;
        on_calendar: boolean;
    };
    guests: Guest[];
    dishes: Dish[];
    categories: string[];
    counts: { yes: number; maybe: number; no: number; pending: number };
    can: { create: boolean; edit: boolean; delete: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Gatherings', href: '/gatherings' },
    { title: props.gathering.title },
];
const { confirm } = useConfirm();
const base = `/gatherings/${props.gathering.id}`;
const reload = () =>
    router.reload({ only: ['gathering', 'guests', 'dishes', 'counts'] });

const STATUS: Record<string, string> = {
    yes: 'Coming',
    maybe: 'Maybe',
    no: "Can't come",
    pending: 'No answer',
};

async function copyLink() {
    try {
        await navigator.clipboard.writeText(props.gathering.rsvp_url);
        toast.success('Link copied');
    } catch {
        toast.error('Could not copy. Select the link and copy it.');
    }
}
async function newLink() {
    if (
        !(await confirm(
            'Make a new link? The old one will stop working for anyone who has it.',
        ))
    )
        return;
    if ((await api('POST', `${base}/link`)).ok) reload();
}
async function toCalendar() {
    if (
        (
            await api('POST', `${base}/calendar`, undefined, {
                toast: 'Added to the calendar',
            })
        ).ok
    )
        reload();
}
async function toggleOpen() {
    const g = props.gathering;
    const res = await api('PUT', base, {
        title: g.title,
        starts_local: g.starts_local,
        location: g.location,
        host_name: g.host_name,
        description: g.description,
        potluck: g.potluck,
        rsvp_open: !g.rsvp_open,
    });
    if (res.ok) reload();
}
async function removeGathering() {
    if (!(await confirm(`Delete "${props.gathering.title}"?`))) return;
    if ((await api('DELETE', base)).ok) router.visit('/gatherings');
}

// guests
const gName = ref('');
const gSize = ref(1);
async function addGuest() {
    if (!gName.value.trim()) return;
    const res = await api('POST', `${base}/guests`, {
        name: gName.value.trim(),
        party_size: gSize.value || 1,
    });
    if (res.ok) {
        gName.value = '';
        gSize.value = 1;
        reload();
    }
}
async function setStatus(g: Guest, status: string) {
    if ((await api('PUT', `${base}/guests/${g.id}`, { status })).ok) reload();
}
async function removeGuest(g: Guest) {
    if (!(await confirm(`Remove ${g.name} from the list?`))) return;
    if ((await api('DELETE', `${base}/guests/${g.id}`)).ok) reload();
}

// dishes
const dName = ref('');
const dCat = ref('');
async function addDish() {
    if (!dName.value.trim()) return;
    const res = await api('POST', `${base}/dishes`, {
        name: dName.value.trim(),
        category: dCat.value || null,
    });
    if (res.ok) {
        dName.value = '';
        reload();
    }
}
const assigning = ref<number | null>(null);
const assignName = ref('');
async function saveAssign(d: Dish) {
    const res = await api('PUT', `${base}/dishes/${d.id}`, {
        brought_by: assignName.value.trim() || null,
    });
    if (res.ok) {
        assigning.value = null;
        reload();
    }
}
async function freeDish(d: Dish) {
    if ((await api('PUT', `${base}/dishes/${d.id}`, { brought_by: null })).ok)
        reload();
}
async function removeDish(d: Dish) {
    if (!(await confirm(`Remove "${d.name}"?`))) return;
    if ((await api('DELETE', `${base}/dishes/${d.id}`)).ok) reload();
}
</script>

<template>
    <Head :title="gathering.title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        {{ gathering.title }}
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        {{ gathering.when
                        }}<template v-if="gathering.location">
                            · {{ gathering.location }}</template
                        >
                    </p>
                    <p
                        v-if="gathering.description"
                        class="mt-1 text-sm whitespace-pre-line"
                    >
                        {{ gathering.description }}
                    </p>
                </div>
                <div class="flex gap-2">
                    <Button
                        v-if="can.create && !gathering.on_calendar"
                        variant="outline"
                        size="sm"
                        @click="toCalendar"
                    >
                        <CalendarPlus class="mr-1 size-4" /> Add to calendar
                    </Button>
                    <Button
                        v-if="can.delete"
                        variant="ghost"
                        size="icon"
                        aria-label="Delete gathering"
                        @click="removeGathering"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </div>

            <section
                class="space-y-2 rounded-2xl border bg-card p-4 shadow-card"
                aria-label="RSVP link"
            >
                <h2 class="flex items-center gap-1.5 text-sm font-semibold">
                    <Link2 class="size-4" /> RSVP link
                </h2>
                <p class="text-sm text-muted-foreground">
                    Anyone with this link can answer and sign up for dishes.
                    They only see the details above, never your guest list.
                </p>
                <div class="flex gap-2">
                    <Input :model-value="gathering.rsvp_url" readonly />
                    <Button variant="outline" @click="copyLink">
                        <Copy class="mr-1 size-4" /> Copy
                    </Button>
                </div>
                <div v-if="can.edit" class="flex flex-wrap gap-3 text-sm">
                    <button type="button" class="underline" @click="toggleOpen">
                        {{
                            gathering.rsvp_open
                                ? 'Close RSVPs'
                                : 'Re-open RSVPs'
                        }}
                    </button>
                    <button type="button" class="underline" @click="newLink">
                        Make a new link
                    </button>
                </div>
            </section>

            <section aria-label="Guests" class="space-y-3">
                <h2 class="text-lg font-semibold">
                    Guests
                    <span class="text-sm font-normal text-muted-foreground">
                        · {{ counts.yes }} coming, {{ counts.maybe }} maybe,
                        {{ counts.no }} no, {{ counts.pending }} no answer
                    </span>
                </h2>
                <form
                    v-if="can.create"
                    class="flex gap-2"
                    @submit.prevent="addGuest"
                >
                    <Input
                        v-model="gName"
                        maxlength="80"
                        placeholder="Add a guest"
                        aria-label="Guest name"
                    />
                    <Input
                        v-model.number="gSize"
                        type="number"
                        min="1"
                        max="20"
                        class="w-20"
                        aria-label="Party size"
                    />
                    <Button type="submit">Add</Button>
                </form>
                <ul class="divide-y rounded-2xl border bg-card shadow-card">
                    <li
                        v-for="g in guests"
                        :key="g.id"
                        class="flex flex-wrap items-center gap-2 p-3"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">
                                {{ g.name
                                }}<span
                                    v-if="g.party_size > 1"
                                    class="text-muted-foreground"
                                >
                                    (+{{ g.party_size - 1 }})</span
                                >
                            </p>
                            <p
                                v-if="g.note"
                                class="text-sm text-muted-foreground"
                            >
                                {{ g.note }}
                            </p>
                        </div>
                        <select
                            v-if="can.edit"
                            :value="g.status"
                            class="rounded-md border border-input bg-background px-2 py-1 text-sm"
                            :aria-label="`Answer for ${g.name}`"
                            @change="
                                setStatus(
                                    g,
                                    ($event.target as HTMLSelectElement).value,
                                )
                            "
                        >
                            <option
                                v-for="(label, key) in STATUS"
                                :key="key"
                                :value="key"
                            >
                                {{ label }}
                            </option>
                        </select>
                        <span v-else class="text-sm">{{
                            STATUS[g.status]
                        }}</span>
                        <Button
                            v-if="can.delete"
                            variant="ghost"
                            size="icon"
                            :aria-label="`Remove ${g.name}`"
                            @click="removeGuest(g)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </li>
                    <li
                        v-if="!guests.length"
                        class="p-4 text-sm text-muted-foreground"
                    >
                        No guests yet. Add names, or share the link above.
                    </li>
                </ul>
            </section>

            <section
                v-if="gathering.potluck"
                aria-label="Potluck"
                class="space-y-3"
            >
                <h2 class="text-lg font-semibold">Potluck</h2>
                <form
                    v-if="can.create"
                    class="flex flex-wrap gap-2"
                    @submit.prevent="addDish"
                >
                    <Input
                        v-model="dName"
                        maxlength="80"
                        placeholder="A dish we need (e.g. Salad)"
                        aria-label="Dish"
                        class="min-w-0 flex-1"
                    />
                    <select
                        v-model="dCat"
                        class="rounded-md border border-input bg-background px-2 py-1 text-sm"
                        aria-label="Category"
                    >
                        <option value="">Any</option>
                        <option v-for="c in categories" :key="c" :value="c">
                            {{ c }}
                        </option>
                    </select>
                    <Button type="submit">Add</Button>
                </form>
                <ul class="divide-y rounded-2xl border bg-card shadow-card">
                    <li v-for="d in dishes" :key="d.id" class="space-y-2 p-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <div class="min-w-0 flex-1">
                                <p class="font-medium">
                                    {{ d.name
                                    }}<span
                                        v-if="d.category"
                                        class="text-sm font-normal text-muted-foreground"
                                    >
                                        · {{ d.category }}</span
                                    >
                                </p>
                                <p
                                    class="text-sm"
                                    :class="
                                        d.brought_by
                                            ? 'text-muted-foreground'
                                            : 'text-warning'
                                    "
                                >
                                    {{
                                        d.brought_by
                                            ? `${d.brought_by} is bringing it`
                                            : 'Still needed'
                                    }}
                                </p>
                            </div>
                            <Button
                                v-if="can.edit && d.brought_by"
                                variant="ghost"
                                size="sm"
                                @click="freeDish(d)"
                                >Free up</Button
                            >
                            <Button
                                v-if="can.edit && !d.brought_by"
                                variant="outline"
                                size="sm"
                                @click="((assigning = d.id), (assignName = ''))"
                                >Assign</Button
                            >
                            <Button
                                v-if="can.delete"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Remove ${d.name}`"
                                @click="removeDish(d)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                        <form
                            v-if="assigning === d.id"
                            class="flex gap-2"
                            @submit.prevent="saveAssign(d)"
                        >
                            <Input
                                v-model="assignName"
                                maxlength="80"
                                placeholder="Who is bringing it?"
                                aria-label="Who is bringing it"
                            />
                            <Button type="submit" size="sm">Save</Button>
                        </form>
                    </li>
                    <li
                        v-if="!dishes.length"
                        class="p-4 text-sm text-muted-foreground"
                    >
                        Add the dishes you need, or let guests add their own
                        from the RSVP page.
                    </li>
                </ul>
            </section>
        </PageShell>
    </AppLayout>
</template>
