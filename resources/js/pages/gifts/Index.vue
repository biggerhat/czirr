<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ExternalLink, Gift, Plus, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';

type Status = 'idea' | 'bought' | 'wrapped' | 'given';
type GiftItem = {
    id: number;
    family_member_id: number | null;
    recipient: string;
    recipient_name: string | null;
    title: string;
    occasion: string | null;
    occasion_on: string | null;
    url: string | null;
    price: number | null;
    status: Status;
    notes: string | null;
};

const props = defineProps<{
    today: string;
    members: { id: number; name: string }[];
    gifts: GiftItem[];
    birthdays: { member_id: number; name: string; on: string; days: number }[];
    can: { create: boolean; edit: boolean; delete: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Family', href: '/family' },
    { title: 'Gifts' },
];
const { confirm } = useConfirm();

const STEPS: Status[] = ['idea', 'bought', 'wrapped', 'given'];
const LABEL: Record<Status, string> = {
    idea: 'Idea',
    bought: 'Bought',
    wrapped: 'Wrapped',
    given: 'Given',
};
const NEXT: Record<Status, Status | null> = {
    idea: 'bought',
    bought: 'wrapped',
    wrapped: 'given',
    given: null,
};

const filter = ref<'open' | 'all'>('open');
const shown = computed(() =>
    props.gifts.filter((g) => filter.value === 'all' || g.status !== 'given'),
);
const groups = computed(() => {
    const map = new Map<string, GiftItem[]>();
    for (const g of shown.value) {
        const key = g.recipient || 'Someone';
        map.set(key, [...(map.get(key) ?? []), g]);
    }

    return [...map.entries()];
});

const money = (n: number) =>
    n.toLocaleString(undefined, { style: 'currency', currency: 'USD' });
const totals = computed(() => {
    const open = props.gifts.filter((g) => g.status !== 'given');
    const sum = (list: GiftItem[]) =>
        list.reduce((t, g) => t + (g.price ?? 0), 0);

    return {
        planned: sum(open.filter((g) => g.status === 'idea')),
        spent: sum(open.filter((g) => g.status !== 'idea')),
    };
});

function when(g: GiftItem): string | null {
    if (!g.occasion && !g.occasion_on) return null;
    const date = g.occasion_on
        ? new Date(`${g.occasion_on}T12:00:00`).toLocaleDateString(undefined, {
              month: 'short',
              day: 'numeric',
          })
        : null;

    return [g.occasion, date].filter(Boolean).join(' · ');
}
const late = (g: GiftItem) =>
    g.status === 'idea' && g.occasion_on && g.occasion_on < props.today;

async function advance(g: GiftItem) {
    const next = NEXT[g.status];
    if (!next) return;
    const res = await api('PATCH', `/gifts/${g.id}/status`, { status: next });
    if (res.ok) router.reload({ only: ['gifts'] });
}
async function remove(g: GiftItem) {
    if (!(await confirm(`Delete "${g.title}"?`))) return;
    const res = await api('DELETE', `/gifts/${g.id}`, undefined, {
        toast: 'Deleted',
    });
    if (res.ok) router.reload({ only: ['gifts'] });
}

// ── add / edit ──
const open = ref(false);
const editing = ref<GiftItem | null>(null);
const saving = ref(false);
const error = ref<string | null>(null);
const blank = () => ({
    recipient: '' as string, // "m:ID" for a family member, otherwise typed text
    typed: '',
    title: '',
    occasion: '',
    occasion_on: '',
    url: '',
    price: '' as number | '',
    notes: '',
});
const form = ref(blank());

function openAdd(preset?: Partial<ReturnType<typeof blank>>) {
    editing.value = null;
    error.value = null;
    form.value = { ...blank(), ...preset };
    open.value = true;
}
function openEdit(g: GiftItem) {
    editing.value = g;
    error.value = null;
    form.value = {
        recipient: g.family_member_id ? `m:${g.family_member_id}` : '',
        typed: g.recipient_name ?? '',
        title: g.title,
        occasion: g.occasion ?? '',
        occasion_on: g.occasion_on ?? '',
        url: g.url ?? '',
        price: g.price ?? '',
        notes: g.notes ?? '',
    };
    open.value = true;
}

async function save() {
    saving.value = true;
    error.value = null;
    const f = form.value;
    const body = {
        family_member_id: f.recipient.startsWith('m:')
            ? Number(f.recipient.slice(2))
            : null,
        recipient_name: f.recipient.startsWith('m:') ? null : f.typed || null,
        title: f.title,
        occasion: f.occasion || null,
        occasion_on: f.occasion_on || null,
        url: f.url || null,
        price: f.price === '' ? null : f.price,
        notes: f.notes || null,
    };
    const res = editing.value
        ? await api('PUT', `/gifts/${editing.value.id}`, body)
        : await api('POST', '/gifts', body);
    saving.value = false;
    if (!res.ok) {
        error.value = res.message ?? 'Could not save that.';
        return;
    }
    open.value = false;
    router.reload({ only: ['gifts'] });
}

const birthdayHint = computed(() =>
    props.birthdays.filter(
        (b) =>
            !props.gifts.some(
                (g) =>
                    g.family_member_id === b.member_id &&
                    g.status !== 'given' &&
                    g.occasion_on === b.on,
            ),
    ),
);
</script>

<template>
    <Head title="Gifts" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg" section="family">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">Gifts</h1>
                    <p class="text-sm text-muted-foreground">
                        Ideas, what you've bought and what's wrapped. Only
                        parents can see this page.
                    </p>
                </div>
                <Button v-if="can.create" @click="openAdd()">
                    <Plus class="mr-1 size-4" /> Add a gift
                </Button>
            </div>

            <div
                v-if="gifts.length"
                class="flex flex-wrap gap-2 text-sm"
                aria-label="Totals"
            >
                <span class="rounded-full border bg-card px-3 py-1 shadow-card"
                    >Still to buy: {{ money(totals.planned) }}</span
                >
                <span class="rounded-full border bg-card px-3 py-1 shadow-card"
                    >Bought so far: {{ money(totals.spent) }}</span
                >
                <label class="ml-auto flex items-center gap-1.5">
                    <input
                        type="checkbox"
                        :checked="filter === 'all'"
                        @change="
                            filter = ($event.target as HTMLInputElement).checked
                                ? 'all'
                                : 'open'
                        "
                    />
                    Show given
                </label>
            </div>

            <div
                v-if="can.create && birthdayHint.length"
                class="flex flex-wrap gap-2"
            >
                <button
                    v-for="b in birthdayHint"
                    :key="b.member_id"
                    type="button"
                    class="rounded-full border border-dashed px-3 py-1 text-sm text-muted-foreground hover:bg-muted"
                    @click="
                        openAdd({
                            recipient: `m:${b.member_id}`,
                            occasion: 'Birthday',
                            occasion_on: b.on,
                        })
                    "
                >
                    🎂 {{ b.name }}'s birthday is
                    {{ b.days === 0 ? 'today' : `in ${b.days} days` }} — add an
                    idea
                </button>
            </div>

            <EmptyState
                v-if="!groups.length"
                :icon="Gift"
                title="No gift ideas yet"
                description="Jot down ideas as you think of them, for birthdays and holidays. Mark them bought and wrapped, and see what's still left to get."
            >
                <Button v-if="can.create" @click="openAdd()">
                    <Plus class="mr-1 size-4" /> Add the first one
                </Button>
            </EmptyState>

            <section
                v-for="[who, list] in groups"
                :key="who"
                class="space-y-2"
                :aria-label="`Gifts for ${who}`"
            >
                <h2 class="font-display text-lg font-semibold">{{ who }}</h2>
                <ul class="space-y-2">
                    <li
                        v-for="g in list"
                        :key="g.id"
                        class="rounded-2xl border bg-card p-3 shadow-card"
                        :class="g.status === 'given' ? 'opacity-60' : ''"
                    >
                        <div class="flex items-start gap-2">
                            <div class="min-w-0 flex-1">
                                <p class="font-medium">
                                    {{ g.title }}
                                    <a
                                        v-if="g.url"
                                        :href="g.url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="ml-1 inline-flex align-middle text-primary"
                                        :aria-label="`Open link for ${g.title}`"
                                        ><ExternalLink class="size-4"
                                    /></a>
                                </p>
                                <p class="text-sm text-muted-foreground">
                                    <span v-if="when(g)">{{ when(g) }}</span>
                                    <span v-if="g.price !== null">
                                        <template v-if="when(g)"> · </template
                                        >{{ money(g.price) }}</span
                                    >
                                    <span
                                        v-if="late(g)"
                                        class="font-medium text-destructive"
                                    >
                                        · date has passed</span
                                    >
                                </p>
                                <p
                                    v-if="g.notes"
                                    class="mt-1 text-sm text-muted-foreground"
                                >
                                    {{ g.notes }}
                                </p>
                            </div>
                            <div class="flex shrink-0 gap-1">
                                <Button
                                    v-if="can.edit"
                                    variant="ghost"
                                    size="sm"
                                    @click="openEdit(g)"
                                    >Edit</Button
                                >
                                <Button
                                    v-if="can.delete"
                                    variant="ghost"
                                    size="icon"
                                    :aria-label="`Delete ${g.title}`"
                                    @click="remove(g)"
                                >
                                    <Trash2 class="size-4" />
                                </Button>
                            </div>
                        </div>
                        <div class="mt-2 flex flex-wrap items-center gap-1.5">
                            <span
                                v-for="s in STEPS"
                                :key="s"
                                class="rounded-full px-2.5 py-0.5 text-xs"
                                :class="
                                    s === g.status
                                        ? 'bg-primary text-primary-foreground'
                                        : STEPS.indexOf(s) <
                                            STEPS.indexOf(g.status)
                                          ? 'bg-primary/10 text-primary'
                                          : 'border text-muted-foreground'
                                "
                                >{{ LABEL[s] }}</span
                            >
                            <Button
                                v-if="can.edit && NEXT[g.status]"
                                size="sm"
                                variant="outline"
                                class="ml-auto"
                                @click="advance(g)"
                            >
                                Mark {{ LABEL[NEXT[g.status]!].toLowerCase() }}
                            </Button>
                        </div>
                    </li>
                </ul>
            </section>
        </PageShell>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{
                        editing ? 'Edit gift' : 'Add a gift'
                    }}</DialogTitle>
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="save">
                    <label class="block space-y-1 text-sm font-medium">
                        For
                        <select
                            v-model="form.recipient"
                            class="w-full rounded-md border border-input bg-background px-3 py-2"
                        >
                            <option value="">Someone else (type a name)</option>
                            <option
                                v-for="m in members"
                                :key="m.id"
                                :value="`m:${m.id}`"
                            >
                                {{ m.name }}
                            </option>
                        </select>
                    </label>
                    <label
                        v-if="!form.recipient"
                        class="block space-y-1 text-sm font-medium"
                    >
                        Name
                        <Input
                            v-model="form.typed"
                            maxlength="80"
                            required
                            placeholder="Grandma"
                        />
                    </label>
                    <label class="block space-y-1 text-sm font-medium">
                        Gift
                        <Input
                            v-model="form.title"
                            maxlength="150"
                            required
                            placeholder="LEGO set"
                        />
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="block space-y-1 text-sm font-medium">
                            Occasion
                            <Input
                                v-model="form.occasion"
                                maxlength="60"
                                placeholder="Birthday"
                            />
                        </label>
                        <label class="block space-y-1 text-sm font-medium">
                            Date
                            <Input v-model="form.occasion_on" type="date" />
                        </label>
                        <label class="block space-y-1 text-sm font-medium">
                            Price
                            <Input
                                v-model="form.price"
                                type="number"
                                min="0"
                                step="0.01"
                                inputmode="decimal"
                            />
                        </label>
                        <label class="block space-y-1 text-sm font-medium">
                            Link
                            <Input
                                v-model="form.url"
                                type="url"
                                maxlength="500"
                                placeholder="https://…"
                            />
                        </label>
                    </div>
                    <label class="block space-y-1 text-sm font-medium">
                        Notes
                        <Textarea
                            v-model="form.notes"
                            rows="2"
                            maxlength="1000"
                        />
                    </label>
                    <p
                        v-if="error"
                        class="text-sm text-destructive"
                        role="alert"
                    >
                        {{ error }}
                    </p>
                    <DialogFooter>
                        <Button type="submit" :disabled="saving">{{
                            saving ? 'Saving…' : 'Save'
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
