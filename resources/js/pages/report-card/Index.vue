<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, NotebookPen, Printer } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import MemberAvatar from '@/components/MemberAvatar.vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';

type Card = {
    id: number;
    name: string;
    color: string | null;
    avatar_url: string | null;
    highlight: string | null;
    note: string | null;
    chores: {
        done: number;
        days: number;
        points: number;
        streak: number | null;
        moved: { minutes: number; days: number };
        top: { name: string; times: number }[];
    } | null;
    school: {
        finished: { title: string; subject: string | null }[];
        open: { title: string; due_on: string }[];
        reading_minutes: number;
        reading_days: number;
        books: string[];
        points: number;
    } | null;
};

const props = defineProps<{
    report: {
        kind: 'week' | 'month';
        week_of: string;
        week_end: string;
        members: Card[];
    };
    current: boolean;
    prev: string;
    next: string | null;
    canNote: boolean;
}>();

const monthly = computed(() => props.report.kind === 'month');
// Links keep the chosen view: ?week=… or ?month=…
const link = (v: string | null) =>
    v === null
        ? '/report-card'
        : `/report-card?${monthly.value ? 'month' : 'week'}=${v}`;

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Chores', href: '/chores' },
    { title: 'Report card' },
];

const who = ref<number | 'all'>('all');
const shown = computed(() =>
    who.value === 'all'
        ? props.report.members
        : props.report.members.filter((m) => m.id === who.value),
);

const fmt = (d: string) =>
    new Date(`${d}T12:00:00`).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
    });
const range = computed(() =>
    monthly.value
        ? new Date(`${props.report.week_of}T12:00:00`).toLocaleDateString(
              undefined,
              { month: 'long', year: 'numeric' },
          )
        : `${fmt(props.report.week_of)} – ${fmt(props.report.week_end)}`,
);
const unitWord = computed(() => (monthly.value ? 'month' : 'week'));

// A parent's note on the week (chores.edit). Saved when the box loses focus.
const drafts = ref<Record<number, string>>({});
const editing = ref<number | null>(null);
function startNote(m: Card) {
    drafts.value[m.id] = m.note ?? '';
    editing.value = m.id;
}
async function saveNote(m: Card) {
    const body = (drafts.value[m.id] ?? '').trim();
    editing.value = null;
    if (body === (m.note ?? '')) return;
    const res = await api('PUT', '/report-card/notes', {
        family_member_id: m.id,
        week_of: props.report.week_of,
        body: body || null,
    });
    if (res.ok) router.reload({ only: ['report'] });
}
const day = (d: string) =>
    new Date(`${d}T12:00:00`).toLocaleDateString(undefined, {
        weekday: 'short',
    });
const print = () => window.print();
const plural = (n: number, w: string) => `${n} ${w}${n === 1 ? '' : 's'}`;
</script>

<template>
    <Head title="Report card" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="md" section="chores">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Report card
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        <template v-if="monthly">{{ range }}</template>
                        <template v-else>Week of {{ range }}</template>
                        <span v-if="current"> · so far</span>
                    </p>
                </div>
                <Button
                    variant="outline"
                    size="sm"
                    class="print:hidden"
                    @click="print"
                >
                    <Printer class="mr-1 size-4" /> Print
                </Button>
            </div>

            <div
                class="inline-flex self-start rounded-xl border bg-card p-1 shadow-card print:hidden"
                role="group"
                aria-label="Report length"
            >
                <Link
                    v-for="o in [
                        { k: 'week', l: 'Week', href: '/report-card' },
                        {
                            k: 'month',
                            l: 'Month',
                            href: `/report-card?month=${report.week_of.slice(0, 7)}`,
                        },
                    ]"
                    :key="o.k"
                    :href="o.href"
                    class="rounded-lg px-3 py-1.5 text-sm"
                    :class="
                        report.kind === o.k
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground'
                    "
                    :aria-current="report.kind === o.k ? 'page' : undefined"
                >
                    {{ o.l }}
                </Link>
            </div>

            <nav
                class="flex items-center justify-between rounded-2xl border bg-card px-2 py-1.5 shadow-card print:hidden"
                :aria-label="`Choose a ${unitWord}`"
            >
                <Link
                    :href="link(prev)"
                    class="inline-flex min-h-10 items-center gap-1 rounded-md px-2 text-sm hover:bg-muted"
                    preserve-scroll
                >
                    <ChevronLeft class="size-4" /> Earlier
                </Link>
                <Link
                    v-if="!current"
                    href="/report-card"
                    class="text-sm text-primary underline"
                    >This {{ unitWord }}</Link
                >
                <Link
                    v-if="next"
                    :href="link(next)"
                    class="inline-flex min-h-10 items-center gap-1 rounded-md px-2 text-sm hover:bg-muted"
                    preserve-scroll
                >
                    Later <ChevronRight class="size-4" />
                </Link>
                <span v-else class="w-16" aria-hidden="true" />
            </nav>

            <div
                v-if="report.members.length > 1"
                class="flex flex-wrap gap-2 print:hidden"
                role="group"
                aria-label="Whose report"
            >
                <button
                    v-for="o in [
                        { id: 'all' as const, name: 'Everyone' },
                        ...report.members,
                    ]"
                    :key="o.id"
                    type="button"
                    class="min-h-10 rounded-full border px-3 text-sm"
                    :class="
                        who === o.id
                            ? 'border-primary bg-primary/10 text-primary'
                            : 'bg-card'
                    "
                    :aria-pressed="who === o.id"
                    @click="who = o.id"
                >
                    {{ o.name }}
                </button>
            </div>

            <EmptyState
                v-if="!report.members.length"
                :icon="NotebookPen"
                title="Nothing to report yet"
                description="Chores, school work and reading show up here once they are in use."
            />

            <div class="space-y-4">
                <article
                    v-for="m in shown"
                    :key="m.id"
                    class="break-inside-avoid rounded-2xl border bg-card p-4 shadow-card print:shadow-none"
                    :aria-label="`${m.name}'s ${unitWord}`"
                >
                    <header class="flex items-center gap-3">
                        <MemberAvatar
                            :name="m.name"
                            :color="m.color"
                            :src="m.avatar_url"
                            size="md"
                        />
                        <div class="min-w-0">
                            <h2 class="text-lg font-semibold">{{ m.name }}</h2>
                            <p
                                v-if="m.highlight"
                                class="text-sm text-muted-foreground"
                            >
                                {{ m.highlight }}
                            </p>
                            <p v-else class="text-sm text-muted-foreground">
                                A quiet {{ unitWord }}.
                            </p>
                        </div>
                    </header>

                    <section v-if="m.chores" class="mt-4" aria-label="Chores">
                        <h3 class="text-sm font-semibold">Chores</h3>
                        <dl class="mt-2 grid grid-cols-3 gap-2 text-center">
                            <div class="rounded-xl bg-muted/50 p-2">
                                <dd class="text-xl font-semibold">
                                    {{ m.chores.done }}
                                </dd>
                                <dt class="text-xs text-muted-foreground">
                                    done
                                </dt>
                            </div>
                            <div class="rounded-xl bg-muted/50 p-2">
                                <dd class="text-xl font-semibold">
                                    {{ m.chores.points }}
                                </dd>
                                <dt class="text-xs text-muted-foreground">
                                    points
                                </dt>
                            </div>
                            <div
                                v-if="m.chores.streak !== null"
                                class="rounded-xl bg-muted/50 p-2"
                            >
                                <dd class="text-xl font-semibold">
                                    {{ m.chores.streak }}
                                </dd>
                                <dt class="text-xs text-muted-foreground">
                                    day streak
                                </dt>
                            </div>
                            <div v-else class="rounded-xl bg-muted/50 p-2">
                                <dd class="text-xl font-semibold">
                                    {{ m.chores.days }}
                                </dd>
                                <dt class="text-xs text-muted-foreground">
                                    active days
                                </dt>
                            </div>
                        </dl>
                        <p v-if="m.chores.moved.minutes" class="mt-2 text-sm">
                            Moved {{ m.chores.moved.minutes }} minutes on
                            {{ plural(m.chores.moved.days, 'day') }}.
                        </p>
                        <p
                            v-if="m.chores.top.length"
                            class="mt-2 text-sm text-muted-foreground"
                        >
                            Most often:
                            {{
                                m.chores.top
                                    .map((c) => `${c.name} ×${c.times}`)
                                    .join(', ')
                            }}
                        </p>
                    </section>

                    <section
                        v-if="m.school"
                        class="mt-4"
                        aria-label="School and reading"
                    >
                        <h3 class="text-sm font-semibold">School & reading</h3>
                        <p class="mt-1 text-sm">
                            <template v-if="m.school.reading_minutes">
                                Read {{ m.school.reading_minutes }} minutes on
                                {{ plural(m.school.reading_days, 'day')
                                }}<template v-if="m.school.books.length">
                                    ({{ m.school.books.join(', ') }})</template
                                >.
                            </template>
                            <template v-else>No reading logged.</template>
                        </p>
                        <p v-if="m.school.points" class="mt-1 text-sm">
                            Earned {{ m.school.points }} school points.
                        </p>
                        <p v-if="m.school.finished.length" class="mt-1 text-sm">
                            Finished:
                            {{
                                m.school.finished
                                    .map((i) =>
                                        i.subject
                                            ? `${i.title} (${i.subject})`
                                            : i.title,
                                    )
                                    .join(', ')
                            }}.
                        </p>
                        <p v-if="m.school.open.length" class="mt-1 text-sm">
                            Still open from this week:
                            {{
                                m.school.open
                                    .map(
                                        (i) =>
                                            `${i.title} (due ${day(i.due_on)})`,
                                    )
                                    .join(', ')
                            }}.
                        </p>
                    </section>

                    <section
                        v-if="m.note || (canNote && !monthly)"
                        class="mt-4 border-t pt-3"
                        :class="m.note ? '' : 'print:hidden'"
                        aria-label="Note from a parent"
                    >
                        <h3 class="text-sm font-semibold">
                            Note from a parent
                        </h3>
                        <Textarea
                            v-if="editing === m.id"
                            v-model="drafts[m.id]"
                            :aria-label="`Note for ${m.name}`"
                            maxlength="500"
                            rows="3"
                            class="mt-1"
                            autofocus
                            @blur="saveNote(m)"
                        />
                        <p
                            v-else-if="m.note"
                            class="mt-1 text-sm whitespace-pre-line"
                        >
                            {{ m.note }}
                        </p>
                        <button
                            v-if="canNote && !monthly && editing !== m.id"
                            type="button"
                            class="mt-1 text-sm text-primary underline underline-offset-4 print:hidden"
                            @click="startNote(m)"
                        >
                            {{ m.note ? 'Edit the note' : 'Add a note' }}
                        </button>
                    </section>
                </article>
            </div>
        </PageShell>
    </AppLayout>
</template>
