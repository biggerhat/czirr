<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Footprints, Lock, Plus, Target, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import MemberAvatar from '@/components/MemberAvatar.vue';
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
import { Label } from '@/components/ui/label';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import { confetti } from '@/lib/celebrate';
import type { BreadcrumbItem } from '@/types';

type Member = {
    id: number;
    name: string;
    color: string | null;
    avatar_url: string | null;
};
type Challenge = {
    id: number;
    title: string;
    reward: string | null;
    target: number;
    minutes: number;
    percent: number;
    done: boolean;
    starts_on: string;
    ends_on: string;
    days_left: number;
};
type Entry = {
    key: string;
    date: string;
    member_id: number | null;
    minutes: number;
    label: string;
    source: 'manual' | 'pet' | 'place';
    id: number | null;
};

const props = defineProps<{
    today: string;
    challenge: Challenge | null;
    streak: number;
    members: Member[];
    me: number | null;
    week: {
        minutes: number;
        people: Record<string, number>;
        shared: number;
    };
    entries: Entry[];
    kinds: { key: string; label: string }[];
    can: { edit: boolean; private_weight: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Chores', href: '/chores' },
    { title: 'Movement' },
];
const { confirm } = useConfirm();

const member = (id: number | null) =>
    id === null ? null : props.members.find((m) => m.id === id);
const fmt = (d: string) =>
    new Date(`${d}T12:00:00`).toLocaleDateString(undefined, {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
    });

// ── log some movement ──
const who = ref<number | null>(props.me ?? props.members[0]?.id ?? null);
const kind = ref('walk');
const minutes = ref<number | string>(30);
const note = ref('');
const busy = ref(false);
const message = ref<string | null>(null);
const canPickWho = computed(() => props.can.edit || props.me === null);

async function log() {
    if (!who.value || !minutes.value) return;
    busy.value = true;
    message.value = null;
    const before = props.challenge?.done ?? false;
    const res = await api<{ id: number }>('POST', '/movement/logs', {
        family_member_id: who.value,
        kind: kind.value,
        minutes: Number(minutes.value),
        logged_on: props.today,
        note: note.value.trim() || null,
    });
    busy.value = false;
    if (!res.ok) {
        message.value =
            res.message ??
            'That did not save. Check the minutes and try again.';

        return;
    }
    note.value = '';
    message.value = 'Logged. Nice work!';
    router.reload({
        only: ['challenge', 'week', 'entries'],
        onSuccess: () => {
            if (!before && props.challenge?.done) confetti();
        },
    });
}

async function remove(e: Entry) {
    if (e.id === null) return;
    if (!(await confirm(`Remove "${e.label}" (${e.minutes} min)?`))) return;
    const res = await api('DELETE', `/movement/logs/${e.id}`, undefined, {
        toast: 'Removed',
    });
    if (res.ok) router.reload({ only: ['challenge', 'week', 'entries'] });
}

// ── start a challenge ──
const open = ref(false);
const form = ref({ title: '', target: 500, ends_on: '', reward: '' });
const formError = ref<string | null>(null);

function openNew() {
    const end = new Date(`${props.today}T12:00:00`);
    end.setMonth(end.getMonth() + 1, 0); // last day of this month
    form.value = {
        title: 'Move together this month',
        target: 500,
        ends_on: end.toISOString().slice(0, 10),
        reward: '',
    };
    formError.value = null;
    open.value = true;
}

async function startChallenge() {
    const res = await api<unknown>(
        'POST',
        '/movement/challenges',
        {
            title: form.value.title,
            target_minutes: form.value.target,
            starts_on: props.today,
            ends_on: form.value.ends_on,
            reward: form.value.reward.trim() || null,
        },
        { quiet: true, toast: 'Challenge started' },
    );
    if (res.ok) {
        open.value = false;
        router.reload({ only: ['challenge'] });
    } else {
        formError.value =
            res.message ?? 'That did not save. Check the details.';
    }
}

async function endChallenge(c: Challenge) {
    if (!(await confirm(`Remove the challenge "${c.title}"?`))) return;
    const res = await api('DELETE', `/movement/challenges/${c.id}`, undefined, {
        toast: 'Removed',
    });
    if (res.ok) router.reload({ only: ['challenge'] });
}

const source = (s: Entry['source']) =>
    s === 'pet' ? 'Pet walk' : s === 'place' ? 'Outing' : null;
</script>

<template>
    <Head title="Movement" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="md" section="chores">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Movement
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Minutes the family moves together. No weights, no
                        calories.
                    </p>
                </div>
                <Button v-if="can.edit" variant="outline" @click="openNew">
                    <Target class="mr-1 size-4" /> New challenge
                </Button>
            </div>

            <!-- Challenge -->
            <section
                v-if="challenge"
                class="rounded-2xl border bg-card p-4 shadow-card"
                aria-labelledby="challenge-title"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h2
                            id="challenge-title"
                            class="text-lg font-semibold break-words"
                        >
                            {{ challenge.title }}
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            <template v-if="challenge.done"
                                >Done! You moved {{ challenge.target }} minutes
                                together.</template
                            >
                            <template v-else-if="challenge.days_left === 0"
                                >Last day</template
                            >
                            <template v-else
                                >{{ challenge.days_left }} day{{
                                    challenge.days_left === 1 ? '' : 's'
                                }}
                                left</template
                            >
                            <template v-if="challenge.reward">
                                · Reward: {{ challenge.reward }}</template
                            >
                        </p>
                    </div>
                    <Button
                        v-if="can.edit"
                        variant="ghost"
                        size="icon"
                        :aria-label="`Remove ${challenge.title}`"
                        @click="endChallenge(challenge)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
                <div
                    class="mt-3 h-3 overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    :aria-valuenow="challenge.percent"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    :aria-label="`${challenge.minutes} of ${challenge.target} minutes`"
                >
                    <div
                        class="h-full rounded-full bg-primary transition-all"
                        :style="{ width: `${challenge.percent}%` }"
                    />
                </div>
                <p class="mt-1.5 text-sm">
                    <span class="font-semibold">{{ challenge.minutes }}</span>
                    of {{ challenge.target }} minutes · {{ challenge.percent }}%
                </p>
            </section>
            <EmptyState
                v-else
                :icon="Target"
                title="No challenge yet"
                description="Pick a minutes target for the whole family, like 500 minutes this month, and a reward to look forward to."
            >
                <Button v-if="can.edit" @click="openNew">
                    <Plus class="mr-1 size-4" /> Start a challenge
                </Button>
            </EmptyState>

            <!-- Log -->
            <section
                class="space-y-3 rounded-2xl border bg-card p-4 shadow-card"
                aria-labelledby="log-title"
            >
                <h2 id="log-title" class="font-semibold">We moved</h2>
                <div v-if="canPickWho" class="flex flex-wrap gap-2">
                    <button
                        v-for="m in members"
                        :key="m.id"
                        type="button"
                        :aria-pressed="who === m.id"
                        class="flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm"
                        :class="
                            who === m.id
                                ? 'border-primary bg-primary/10 font-medium'
                                : 'text-muted-foreground'
                        "
                        @click="who = m.id"
                    >
                        <MemberAvatar
                            :name="m.name"
                            :color="m.color"
                            :src="m.avatar_url"
                            size="xs"
                        />
                        {{ m.name }}
                    </button>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="k in kinds"
                        :key="k.key"
                        type="button"
                        :aria-pressed="kind === k.key"
                        class="rounded-full border px-3 py-1 text-sm"
                        :class="
                            kind === k.key
                                ? 'border-primary bg-primary/10 font-medium'
                                : 'text-muted-foreground'
                        "
                        @click="kind = k.key"
                    >
                        {{ k.label }}
                    </button>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        v-for="m in [15, 30, 45, 60]"
                        :key="m"
                        type="button"
                        :aria-pressed="minutes === m"
                        class="rounded-lg border px-3 py-1.5 text-sm"
                        :class="
                            minutes === m
                                ? 'border-primary bg-primary text-primary-foreground'
                                : ''
                        "
                        @click="minutes = m"
                    >
                        {{ m }} min
                    </button>
                    <div class="flex items-center gap-1.5">
                        <Label for="mv-min" class="sr-only">Minutes</Label>
                        <Input
                            id="mv-min"
                            v-model.number="minutes"
                            type="number"
                            min="1"
                            max="600"
                            class="w-24"
                        />
                        <span class="text-sm text-muted-foreground">min</span>
                    </div>
                </div>
                <div class="space-y-1.5">
                    <Label for="mv-note" class="sr-only">Note</Label>
                    <Input
                        id="mv-note"
                        v-model="note"
                        maxlength="200"
                        placeholder="Optional: where, or who with"
                    />
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <Button :disabled="busy || !who || !minutes" @click="log">
                        <Footprints class="mr-1 size-4" /> Log it
                    </Button>
                    <p
                        v-if="message"
                        role="status"
                        class="text-sm text-muted-foreground"
                    >
                        {{ message }}
                    </p>
                </div>
            </section>

            <!-- This week -->
            <section aria-labelledby="week-title" class="space-y-2">
                <h2 id="week-title" class="font-semibold">
                    This week:
                    <span class="font-normal text-muted-foreground"
                        >{{ week.minutes }} minutes as a family</span
                    >
                </h2>
                <p v-if="streak >= 2" class="text-sm">
                    🔥 The family has moved {{ streak }} days in a row.
                </p>
                <div class="flex flex-wrap gap-2">
                    <span
                        v-for="m in members.filter((x) => week.people[x.id])"
                        :key="m.id"
                        class="flex items-center gap-1.5 rounded-full border bg-card px-3 py-1 text-sm shadow-card"
                    >
                        <MemberAvatar
                            :name="m.name"
                            :color="m.color"
                            :src="m.avatar_url"
                            size="xs"
                        />
                        {{ m.name }}: {{ week.people[m.id] }} min
                    </span>
                    <span
                        v-if="week.shared"
                        class="rounded-full border bg-card px-3 py-1 text-sm shadow-card"
                        >Outings: {{ week.shared }} min</span
                    >
                </div>
            </section>

            <!-- Recent -->
            <section v-if="entries.length" aria-labelledby="recent-title">
                <h2 id="recent-title" class="mb-2 font-semibold">Recent</h2>
                <ul class="space-y-2">
                    <li
                        v-for="e in entries"
                        :key="e.key"
                        class="flex items-center gap-3 rounded-2xl border bg-card p-3 shadow-card"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="font-medium break-words">
                                {{ e.label }}
                            </p>
                            <p class="text-sm text-muted-foreground">
                                {{ member(e.member_id)?.name ?? 'The family' }}
                                · {{ fmt(e.date) }} · {{ e.minutes }} min
                                <template v-if="source(e.source)">
                                    · counted automatically ({{
                                        source(e.source)
                                    }}, an estimate)</template
                                >
                            </p>
                        </div>
                        <Button
                            v-if="e.id !== null"
                            variant="ghost"
                            size="icon"
                            :aria-label="`Remove ${e.label}`"
                            @click="remove(e)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </li>
                </ul>
            </section>

            <p v-if="can.private_weight" class="print:hidden">
                <Link
                    href="/my-weight"
                    class="inline-flex items-center gap-1.5 text-sm text-muted-foreground underline underline-offset-4"
                >
                    <Lock class="size-3.5" /> Private weight log (only you can
                    see it)
                </Link>
            </p>
        </PageShell>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>New movement challenge</DialogTitle>
                </DialogHeader>
                <div class="space-y-3">
                    <div class="space-y-1.5">
                        <Label for="ch-title">Name</Label>
                        <Input
                            id="ch-title"
                            v-model="form.title"
                            maxlength="100"
                        />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <Label for="ch-target">Family minutes</Label>
                            <Input
                                id="ch-target"
                                v-model.number="form.target"
                                type="number"
                                min="30"
                            />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="ch-end">Ends on</Label>
                            <Input
                                id="ch-end"
                                v-model="form.ends_on"
                                type="date"
                            />
                        </div>
                    </div>
                    <div class="space-y-1.5">
                        <Label for="ch-reward">Reward (optional)</Label>
                        <Input
                            id="ch-reward"
                            v-model="form.reward"
                            maxlength="150"
                            placeholder="Pizza and a movie night"
                        />
                    </div>
                    <p
                        v-if="formError"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ formError }}
                    </p>
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="open = false"
                        >Cancel</Button
                    >
                    <Button @click="startChallenge">Start</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
