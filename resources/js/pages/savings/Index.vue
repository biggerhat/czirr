<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Flag, Settings2, Trash2 } from 'lucide-vue-next';
import { reactive, ref, watch } from 'vue';
import MemberAvatar from '@/components/MemberAvatar.vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useConfirm } from '@/composables/useConfirm';
import { toast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import { confetti } from '@/lib/celebrate';
import type { BreadcrumbItem } from '@/types';

const { confirm: ask } = useConfirm();

interface Entry {
    id: number;
    amount: number;
    note: string | null;
    date: string;
}
interface Goal {
    id: number;
    name: string;
    target: number;
    pct: number;
    reached: boolean;
}
interface Allowance {
    weekly_amount: number;
    per_point: number;
    pay_day: number;
    is_active: boolean;
}
interface Account {
    id: number;
    name: string;
    color: string;
    avatar_url: string | null;
    balance: number;
    allowance: Allowance | null;
    goals: Goal[];
    entries: Entry[];
}

const props = defineProps<{ accounts: Account[]; can: { manage: boolean } }>();

// Celebrate when a goal flips to "reached" (after a deposit / allowance / reload) — not on first load.
const reachedBefore = new Set(props.accounts.flatMap((a) => a.goals.filter((g) => g.reached).map((g) => g.id)));
watch(
    () => props.accounts,
    (accounts) => {
        for (const g of accounts.flatMap((a) => a.goals)) {
            if (g.reached && !reachedBefore.has(g.id)) {
                confetti();
                toast.success(`Goal reached: ${g.name}! 🎉`);
            }
            if (g.reached) reachedBefore.add(g.id);
            else reachedBefore.delete(g.id);
        }
    },
);

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Chores', href: '/chores' },
    { title: 'Savings' },
];

const money = (n: number) =>
    new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency: 'USD',
    }).format(n);

const forms = reactive<Record<number, { amount: string; note: string }>>({});
const busy = ref(false);
const openId = ref<number | null>(null);
const error = ref('');

function form(id: number) {
    return (forms[id] ??= { amount: '', note: '' });
}

/** sign: +1 adds money, -1 pays it out. */
async function submit(account: Account, sign: 1 | -1) {
    const f = form(account.id);
    const value = Math.abs(parseFloat(f.amount.replace(',', '.')));
    if (!value || busy.value) return;
    busy.value = true;
    error.value = '';
    const res = await api('POST', '/savings', {
        family_member_id: account.id,
        amount: sign * value,
        note: f.note || null,
    });
    busy.value = false;
    if (!res.ok) {
        error.value = res.message ?? 'Could not save that entry.';
        return;
    }
    f.amount = '';
    f.note = '';
    router.reload({ only: ['accounts'] });
}

const DAYS = [
    'Sundays',
    'Mondays',
    'Tuesdays',
    'Wednesdays',
    'Thursdays',
    'Fridays',
    'Saturdays',
];

// ── allowance (parents) ──
const allowanceOpen = ref<number | null>(null);
const allow = reactive({
    weekly_amount: '0',
    per_point: '0',
    pay_day: 0,
    is_active: true,
});
function openAllowance(a: Account) {
    allowanceOpen.value = allowanceOpen.value === a.id ? null : a.id;
    allow.weekly_amount = String(a.allowance?.weekly_amount ?? 0);
    allow.per_point = String(a.allowance?.per_point ?? 0);
    allow.pay_day = a.allowance?.pay_day ?? 0;
    allow.is_active = a.allowance?.is_active ?? true;
}
async function saveAllowance(a: Account) {
    error.value = '';
    const res = await api('PUT', `/savings/${a.id}/allowance`, {
        weekly_amount: parseFloat(allow.weekly_amount.replace(',', '.')) || 0,
        per_point: parseFloat(allow.per_point.replace(',', '.')) || 0,
        pay_day: allow.pay_day,
        is_active: allow.is_active,
    });
    if (res.ok) {
        allowanceOpen.value = null;
        router.reload({ only: ['accounts'] });
    } else error.value = res.message ?? 'Could not save the allowance.';
}

// ── goals ──
const goalForms = reactive<Record<number, { name: string; target: string }>>(
    {},
);
const goalForm = (id: number) => (goalForms[id] ??= { name: '', target: '' });
async function addGoal(a: Account) {
    const f = goalForm(a.id);
    const target = parseFloat(f.target.replace(',', '.'));
    if (!f.name.trim() || !target) return;
    const res = await api('POST', '/savings/goals', {
        family_member_id: a.id,
        name: f.name.trim(),
        target,
    });
    if (res.ok) {
        f.name = '';
        f.target = '';
        router.reload({ only: ['accounts'] });
    } else error.value = res.message ?? 'Could not add that goal.';
}
async function removeGoal(g: Goal) {
    if (!(await ask(`Remove the goal "${g.name}"?`))) return;
    if ((await api('DELETE', `/savings/goals/${g.id}`, undefined, { toast: 'Deleted' })).ok)
        router.reload({ only: ['accounts'] });
}

async function remove(entry: Entry) {
    if ((await api('DELETE', `/savings/${entry.id}`, undefined, { toast: 'Deleted' })).ok) {
        router.reload({ only: ['accounts'] });
    }
}
</script>

<template>
    <Head title="Savings" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg" section="chores">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">Savings</h1>
                <p class="text-sm text-muted-foreground">
                    Money owed to or saved for each family member. Add allowance
                    or earnings, and record payouts when it's paid or spent.
                </p>
            </div>

            <p v-if="error" class="text-sm text-destructive" role="alert">
                {{ error }}
            </p>

            <div
                v-if="accounts.length === 0"
                class="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground"
            >
                No accounts to show yet.
            </div>

            <section
                v-for="account in accounts"
                :key="account.id"
                class="space-y-3 rounded-lg border p-4"
            >
                <div class="flex items-center justify-between gap-3">
                    <h2 class="flex items-center gap-2 font-semibold">
                        <MemberAvatar :name="account.name" :color="account.color" :src="account.avatar_url" size="sm" />
                        {{ account.name }}
                    </h2>
                    <span
                        class="text-xl font-bold tabular-nums"
                        :class="account.balance < 0 ? 'text-destructive' : ''"
                    >
                        {{ money(account.balance) }}
                    </span>
                </div>

                <Button
                    v-if="can.manage && openId !== account.id"
                    variant="outline"
                    size="sm"
                    @click="openId = account.id"
                >
                    Add or pay out money
                </Button>
                <form
                    v-if="can.manage && openId === account.id"
                    class="flex flex-col gap-2 sm:flex-row"
                    @submit.prevent="submit(account, 1)"
                >
                    <Input
                        v-model="form(account.id).amount"
                        inputmode="decimal"
                        placeholder="Amount"
                        :aria-label="`Amount for ${account.name}`"
                        class="sm:w-32"
                    />
                    <Input
                        v-model="form(account.id).note"
                        maxlength="255"
                        placeholder="What for? (optional)"
                        :aria-label="`Note for ${account.name}`"
                    />
                    <div class="flex gap-2">
                        <Button type="submit" :disabled="busy">Add</Button>
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="busy"
                            @click="submit(account, -1)"
                        >
                            Pay out
                        </Button>
                    </div>
                </form>

                <div
                    v-if="can.manage"
                    class="flex flex-wrap items-center gap-2 text-sm"
                >
                    <Button
                        variant="ghost"
                        size="sm"
                        :aria-expanded="allowanceOpen === account.id"
                        @click="openAllowance(account)"
                    >
                        <Settings2 class="mr-1 h-4 w-4" />
                        {{
                            account.allowance?.is_active
                                ? `Allowance: ${money(account.allowance.weekly_amount)}${account.allowance.per_point ? ` + ${money(account.allowance.per_point)}/pt` : ''} · ${DAYS[account.allowance.pay_day]}`
                                : 'Set up allowance'
                        }}
                    </Button>
                </div>
                <form
                    v-if="can.manage && allowanceOpen === account.id"
                    class="grid gap-3 rounded-md border p-3 sm:grid-cols-4"
                    @submit.prevent="saveAllowance(account)"
                >
                    <label class="space-y-1 text-sm">
                        <span>Per week ($)</span>
                        <Input
                            v-model="allow.weekly_amount"
                            inputmode="decimal"
                        />
                    </label>
                    <label class="space-y-1 text-sm">
                        <span>Plus per chore point ($)</span>
                        <Input
                            v-model="allow.per_point"
                            inputmode="decimal"
                            placeholder="0.05"
                        />
                    </label>
                    <label class="space-y-1 text-sm">
                        <span>Paid on</span>
                        <select
                            v-model.number="allow.pay_day"
                            class="h-9 w-full rounded-md border bg-background px-2"
                        >
                            <option v-for="(d, i) in DAYS" :key="i" :value="i">
                                {{ d }}
                            </option>
                        </select>
                    </label>
                    <div class="flex items-end gap-2">
                        <label class="flex items-center gap-2 pb-2 text-sm">
                            <input v-model="allow.is_active" type="checkbox" />
                            On
                        </label>
                        <Button type="submit">Save</Button>
                    </div>
                    <p class="text-xs text-muted-foreground sm:col-span-4">
                        Paid into savings that morning: the weekly amount plus
                        the rate × approved chore points from the past 7 days.
                    </p>
                </form>

                <div class="space-y-2">
                    <ul
                        v-if="account.goals.length"
                        class="space-y-2"
                        :aria-label="`${account.name}'s goals`"
                    >
                        <li v-for="g in account.goals" :key="g.id">
                            <div
                                class="flex items-center justify-between gap-2 text-sm"
                            >
                                <span
                                    class="flex items-center gap-1.5 font-medium"
                                >
                                    <Flag
                                        class="h-3.5 w-3.5 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    {{ g.name }}
                                    <span
                                        v-if="g.reached"
                                        class="text-emerald-700 dark:text-emerald-400"
                                        >— you can afford it! 🎉</span
                                    >
                                </span>
                                <span
                                    class="flex items-center gap-1 text-muted-foreground tabular-nums"
                                >
                                    {{
                                        money(
                                            Math.min(
                                                Math.max(account.balance, 0),
                                                g.target,
                                            ),
                                        )
                                    }}
                                    / {{ money(g.target) }}
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="h-7 w-7"
                                        :aria-label="`Remove goal ${g.name}`"
                                        @click="removeGoal(g)"
                                    >
                                        <Trash2 class="h-3.5 w-3.5" />
                                    </Button>
                                </span>
                            </div>
                            <div
                                class="mt-1 h-2 overflow-hidden rounded-full bg-muted"
                                role="progressbar"
                                :aria-valuenow="g.pct"
                                aria-valuemin="0"
                                aria-valuemax="100"
                                :aria-label="`${g.name}: ${g.pct}% saved`"
                            >
                                <div
                                    class="h-full rounded-full transition-all"
                                    :class="
                                        g.reached
                                            ? 'bg-emerald-500'
                                            : 'bg-primary'
                                    "
                                    :style="{ width: `${g.pct}%` }"
                                />
                            </div>
                        </li>
                    </ul>
                    <form
                        class="flex flex-wrap gap-2"
                        @submit.prevent="addGoal(account)"
                    >
                        <Input
                            v-model="goalForm(account.id).name"
                            maxlength="120"
                            placeholder="Save up for…"
                            :aria-label="`New goal for ${account.name}`"
                            class="min-w-40 flex-1"
                        />
                        <Input
                            v-model="goalForm(account.id).target"
                            inputmode="decimal"
                            placeholder="$ target"
                            :aria-label="`Target for ${account.name}'s goal`"
                            class="w-28"
                        />
                        <Button type="submit" variant="outline"
                            >Add goal</Button
                        >
                    </form>
                </div>

                <ul v-if="account.entries.length" class="divide-y text-sm">
                    <li
                        v-for="entry in account.entries"
                        :key="entry.id"
                        class="flex items-center gap-3 py-2"
                    >
                        <span
                            class="w-24 shrink-0 text-xs text-muted-foreground"
                        >
                            {{ entry.date }}
                        </span>
                        <span class="min-w-0 flex-1 truncate">
                            {{
                                entry.note ||
                                (entry.amount > 0 ? 'Added' : 'Paid out')
                            }}
                        </span>
                        <span
                            class="font-medium tabular-nums"
                            :class="
                                entry.amount > 0
                                    ? 'text-emerald-700 dark:text-emerald-400'
                                    : ''
                            "
                        >
                            {{ entry.amount > 0 ? '+' : ''
                            }}{{ money(entry.amount) }}
                        </span>
                        <Button
                            v-if="can.manage"
                            variant="ghost"
                            size="icon"
                            class="h-8 w-8 text-muted-foreground hover:text-destructive hover:text-muted-foreground"
                            aria-label="Delete entry"
                            @click="remove(entry)"
                        >
                            <Trash2 class="h-3.5 w-3.5" />
                        </Button>
                    </li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">
                    Nothing recorded yet.
                </p>
            </section>
        </PageShell>
    </AppLayout>
</template>
