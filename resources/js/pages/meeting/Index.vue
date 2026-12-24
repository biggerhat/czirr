<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    Gift,
    GraduationCap,
    Printer,
    Receipt,
    UtensilsCrossed,
} from '@lucide/vue';
import { ref, watch } from 'vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { toast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';

type Day = {
    date: string;
    label: string;
    is_today: boolean;
    events: { title: string; time: string }[];
    meals: { type: string; name: string }[];
    school: { title: string; kind: string; who: string | null }[];
};

const props = defineProps<{
    week_of: string;
    week_label: string;
    prev: string;
    next: string;
    days: Day[];
    bills: { name: string; amount: string | number; due: string }[];
    birthdays: { name: string; when: string; age: number | null }[];
    notes: string;
    can: { edit: boolean; events: boolean; meals: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Family', href: '/family' },
    { title: 'Meeting' },
];

const text = ref(props.notes);
const saving = ref(false);
const dirty = ref(false);
watch(
    () => [props.week_of, props.notes],
    () => {
        text.value = props.notes;
        dirty.value = false;
    },
);

async function save() {
    saving.value = true;
    const res = await api('PUT', '/meeting', {
        week_of: props.week_of,
        notes: text.value,
    });
    saving.value = false;
    if (res.ok) {
        dirty.value = false;
        toast.success('Notes saved');
    }
}

function print() {
    window.print();
}

const money = (v: string | number) =>
    new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency: 'USD',
    }).format(Number(v));
</script>

<template>
    <Head title="Family meeting" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg" section="family">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Family meeting
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        The week at a glance, and a place to write down what you
                        decide.
                    </p>
                </div>
                <Button variant="outline" class="print:hidden" @click="print">
                    <Printer class="mr-1 size-4" /> Print
                </Button>
            </div>

            <div
                class="flex items-center justify-between rounded-2xl border bg-card px-2 py-1.5 shadow-card print:border-0 print:shadow-none"
            >
                <Button
                    as-child
                    variant="ghost"
                    size="icon"
                    aria-label="Previous week"
                    class="print:hidden"
                >
                    <Link :href="`/meeting?week=${prev}`" preserve-scroll>
                        <ChevronLeft class="size-4" />
                    </Link>
                </Button>
                <h2 class="font-display text-lg font-semibold">
                    {{ week_label }}
                </h2>
                <Button
                    as-child
                    variant="ghost"
                    size="icon"
                    aria-label="Next week"
                    class="print:hidden"
                >
                    <Link :href="`/meeting?week=${next}`" preserve-scroll>
                        <ChevronRight class="size-4" />
                    </Link>
                </Button>
            </div>

            <section
                v-if="birthdays.length || bills.length"
                aria-label="Worth talking about"
                class="grid gap-3 sm:grid-cols-2"
            >
                <div
                    v-if="birthdays.length"
                    class="rounded-2xl border bg-card p-4 shadow-card"
                >
                    <h2
                        class="mb-2 flex items-center gap-2 text-sm font-semibold"
                    >
                        <Gift class="size-4 text-primary" /> Birthdays
                    </h2>
                    <ul class="space-y-1 text-sm">
                        <li v-for="b in birthdays" :key="b.name + b.when">
                            {{ b.name }}
                            <span class="text-muted-foreground"
                                >— {{ b.when
                                }}<template v-if="b.age">
                                    (turns {{ b.age }})</template
                                ></span
                            >
                        </li>
                    </ul>
                </div>
                <div
                    v-if="bills.length"
                    class="rounded-2xl border bg-card p-4 shadow-card"
                >
                    <h2
                        class="mb-2 flex items-center gap-2 text-sm font-semibold"
                    >
                        <Receipt class="size-4 text-primary" /> Bills due
                    </h2>
                    <ul class="space-y-1 text-sm">
                        <li
                            v-for="b in bills"
                            :key="b.name + b.due"
                            class="flex justify-between gap-2"
                        >
                            <span>{{ b.name }}</span>
                            <span class="text-muted-foreground"
                                >{{ money(b.amount) }} · {{ b.due }}</span
                            >
                        </li>
                    </ul>
                </div>
            </section>

            <section aria-label="The week" class="space-y-3">
                <article
                    v-for="d in days"
                    :key="d.date"
                    class="rounded-2xl border bg-card p-4 shadow-card"
                    :class="d.is_today ? 'border-primary/60' : ''"
                >
                    <h2 class="mb-2 text-sm font-semibold">
                        {{ d.label }}
                        <span
                            v-if="d.is_today"
                            class="ml-1 rounded-full bg-primary/10 px-2 py-0.5 text-xs font-normal text-primary"
                            >today</span
                        >
                    </h2>
                    <p
                        v-if="
                            !d.events.length &&
                            !d.meals.length &&
                            !d.school.length
                        "
                        class="text-sm text-muted-foreground"
                    >
                        Nothing planned.
                    </p>
                    <ul v-if="d.events.length" class="space-y-1 text-sm">
                        <li
                            v-for="(e, i) in d.events"
                            :key="i"
                            class="flex items-start gap-2"
                        >
                            <CalendarDays
                                class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                            />
                            <span
                                >{{ e.title }}
                                <span class="text-muted-foreground"
                                    >· {{ e.time }}</span
                                ></span
                            >
                        </li>
                    </ul>
                    <ul v-if="d.school.length" class="mt-1 space-y-1 text-sm">
                        <li
                            v-for="(x, i) in d.school"
                            :key="i"
                            class="flex items-start gap-2"
                        >
                            <GraduationCap
                                class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                            />
                            <span
                                >{{ x.kind === 'form' ? 'Form' : 'Due' }}:
                                {{ x.title
                                }}<span
                                    v-if="x.who"
                                    class="text-muted-foreground"
                                >
                                    · {{ x.who }}</span
                                ></span
                            >
                        </li>
                    </ul>
                    <ul v-if="d.meals.length" class="mt-1 space-y-1 text-sm">
                        <li
                            v-for="(m, i) in d.meals"
                            :key="i"
                            class="flex items-start gap-2"
                        >
                            <UtensilsCrossed
                                class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                            />
                            <span
                                ><span class="text-muted-foreground"
                                    >{{ m.type }}:</span
                                >
                                {{ m.name }}</span
                            >
                        </li>
                    </ul>
                </article>
            </section>

            <section
                aria-label="Notes and decisions"
                class="space-y-2 rounded-2xl border bg-card p-4 shadow-card"
            >
                <h2 class="text-sm font-semibold">Notes &amp; decisions</h2>
                <Textarea
                    v-model="text"
                    rows="6"
                    maxlength="10000"
                    :disabled="!can.edit"
                    placeholder="What did you decide? Who's doing what? Ideas for the weekend…"
                    class="print:hidden"
                    @input="dirty = true"
                />
                <p class="hidden whitespace-pre-line print:block">{{ text }}</p>
                <div v-if="can.edit" class="flex justify-end print:hidden">
                    <Button :disabled="saving || !dirty" @click="save">
                        {{
                            saving ? 'Saving…' : dirty ? 'Save notes' : 'Saved'
                        }}
                    </Button>
                </div>
            </section>
        </PageShell>
    </AppLayout>
</template>
