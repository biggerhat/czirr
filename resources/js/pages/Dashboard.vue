<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ChevronRight,
    Info,
    CookingPot,
    Flame,
    Medal,
    Trophy,
} from '@lucide/vue';
import { ref, computed, onMounted } from 'vue';
import DashboardCustomize from '@/components/DashboardCustomize.vue';
import GetStartedCard from '@/components/GetStartedCard.vue';
import InstallPrompt from '@/components/InstallPrompt.vue';
import PageShell from '@/components/PageShell.vue';
import { Badge } from '@/components/ui/badge';
import { Checkbox } from '@/components/ui/checkbox';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import WeatherCard from '@/components/weather/WeatherCard.vue';
import { useDashboardLayout } from '@/composables/useDashboardLayout';
import AppLayout from '@/layouts/AppLayout.vue';
import { EVENT_COLORS, getEventColor, formatEventTime } from '@/lib/calendar';
import type { Forecast } from '@/lib/weather';
import { type BreadcrumbItem } from '@/types';
import type { UpcomingBill } from '@/types/budgeting';
import type { CalendarEvent } from '@/types/calendar';
import type { ChoreAssignment, MemberScore } from '@/types/chores';
import type { FamilyList, FamilyListItem } from '@/types/lists';
import type { MealType } from '@/types/meal-plans';
import { MEAL_TYPE_LABELS } from '@/types/meal-plans';

type DashboardMeal = {
    id: number;
    meal_type: MealType;
    name: string;
    recipe_id: number | null;
};

const layout = useDashboardLayout();

const props = defineProps<{
    getStarted: {
        steps: {
            key: string;
            label: string;
            hint: string;
            href: string;
            done: boolean;
        }[];
        done: number;
        total: number;
    } | null;
    headsUp: {
        key: string;
        text: string;
        href: string;
        tone: 'danger' | 'warn' | 'info';
    }[];
    pendingApprovals: number;
    mySavings: number | null;
    /** Deferred: null = forecast unavailable. */
    weather?: Forecast | null;
    weatherConfigured: boolean;
    canSetWeather: boolean;
    /** Deferred: arrives a moment after first paint. */
    onThisDay?: {
        id: number;
        type: string;
        thumb_url: string | null;
        years_ago: number;
        date: string;
    }[];
    memoryThrowbacks?: {
        id: number;
        kind: string;
        title: string | null;
        body: string;
        who: string | null;
        age: string | null;
        years_ago: number;
    }[];
    latestPost: { body: string; author: string | null; pinned: boolean } | null;
    todaysBills: UpcomingBill[];
    todaysChores: ChoreAssignment[];
    todaysMeals: DashboardMeal[];
    pinnedLists: FamilyList[];
    /** Deferred: arrives a moment after first paint. */
    scoreboardSummary?: MemberScore[];
    can: {
        viewBills: boolean;
        viewEvents: boolean;
        viewMeals: boolean;
        viewChores: boolean;
        viewLists: boolean;
    };
}>();

const greeting = computed(() => {
    const h = new Date().getHours();
    const part = h < 12 ? 'morning' : h < 18 ? 'afternoon' : 'evening';
    return `Good ${part}`;
});
const todayLabel = new Date().toLocaleDateString(undefined, {
    weekday: 'long',
    month: 'long',
    day: 'numeric',
});

const medalColors = [
    'text-yellow-500',
    'text-muted-foreground',
    'text-amber-700',
];

const mealTypeColors: Record<MealType, string> = {
    breakfast: 'bg-amber-500',
    lunch: 'bg-green-500',
    dinner: 'bg-blue-500',
    snack: 'bg-purple-500',
};

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/',
    },
];

// Events state
const events = ref<CalendarEvent[]>([]);
const eventsLoading = ref(false);
// Every "today" card is empty: show one calm line instead of four empty boxes.
const todayQuiet = computed(
    () =>
        !eventsLoading.value &&
        events.value.length === 0 &&
        props.todaysBills.length === 0 &&
        props.todaysMeals.length === 0 &&
        props.todaysChores.length === 0 &&
        (['bills', 'events', 'meals', 'chores'] as const).some(
            (k) => !layout.isHidden(k),
        ),
);
const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;

function formatAmount(amount: number): string {
    return new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency: 'USD',
    }).format(amount);
}

async function loadEvents() {
    eventsLoading.value = true;
    try {
        const start = new Date();
        start.setHours(0, 0, 0, 0);
        const end = new Date(start);
        end.setHours(23, 59, 59, 999);

        const params = new URLSearchParams({
            start: start.toISOString(),
            end: end.toISOString(),
            timezone,
        });
        const response = await fetch(`/events?${params}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        if (response.ok) {
            const allEvents: CalendarEvent[] = await response.json();
            events.value = allEvents.filter((e) => e.source !== 'bill');
        }
    } finally {
        eventsLoading.value = false;
    }
}

onMounted(() => {
    if (props.can.viewEvents) {
        loadEvents();
    }
});

const MAX_PINNED_ITEMS = 8;

function xsrfHeaders(): HeadersInit {
    return {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-XSRF-TOKEN': decodeURIComponent(
            document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
        ),
    };
}

async function toggleListItem(item: FamilyListItem) {
    await fetch(`/list-items/${item.id}/toggle`, {
        method: 'PATCH',
        headers: xsrfHeaders(),
    });
    item.is_completed = !item.is_completed;
}

function pinnedListProgress(list: FamilyList): string {
    const items = list.items ?? [];
    const done = items.filter((i) => i.is_completed).length;
    return `${done}/${items.length}`;
}
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="full">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        {{ greeting }}
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        {{ todayLabel }}
                    </p>
                </div>
                <DashboardCustomize />
            </div>

            <section
                v-if="headsUp.length"
                aria-labelledby="heads-up"
                class="rounded-lg border bg-card"
            >
                <h2 id="heads-up" class="px-4 pt-3 text-base font-semibold">
                    Heads up
                </h2>
                <ul class="divide-y">
                    <li v-for="h in headsUp" :key="h.key">
                        <Link
                            :href="h.href"
                            class="flex items-center gap-3 px-4 py-2.5 text-sm transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            <component
                                :is="h.tone === 'info' ? Info : AlertTriangle"
                                class="size-4 shrink-0"
                                :class="
                                    h.tone === 'danger'
                                        ? 'text-destructive'
                                        : h.tone === 'warn'
                                          ? 'text-warning'
                                          : 'text-muted-foreground'
                                "
                                aria-hidden="true"
                            />
                            <span class="min-w-0 flex-1">{{ h.text }}</span>
                            <ChevronRight
                                class="size-4 shrink-0 text-muted-foreground"
                                aria-hidden="true"
                            />
                        </Link>
                    </li>
                </ul>
            </section>

            <GetStartedCard v-if="getStarted" :data="getStarted" />

            <InstallPrompt />

            <div
                v-if="pendingApprovals > 0 || latestPost || mySavings !== null"
                class="grid gap-2 sm:grid-cols-2"
            >
                <Link
                    v-if="mySavings !== null"
                    href="/savings"
                    class="rounded-xl border bg-card p-3 text-sm hover:bg-accent"
                >
                    <span class="block text-xs text-muted-foreground"
                        >Your savings</span
                    >
                    <span class="text-lg font-semibold tabular-nums">{{
                        formatAmount(mySavings)
                    }}</span>
                </Link>
                <Link
                    v-if="pendingApprovals > 0"
                    href="/chores"
                    class="rounded-lg border border-warning/40 bg-warning/10 p-3 text-sm hover:bg-warning/15"
                >
                    <span class="font-medium"
                        >{{ pendingApprovals }} chore{{
                            pendingApprovals === 1 ? '' : 's'
                        }}
                        waiting for approval</span
                    >
                    <span class="block text-xs text-muted-foreground"
                        >Tap to review</span
                    >
                </Link>
                <Link
                    v-if="latestPost"
                    href="/board"
                    class="rounded-xl border bg-card p-3 text-sm hover:bg-accent"
                >
                    <span class="block text-xs text-muted-foreground">
                        {{
                            latestPost.pinned
                                ? 'Pinned on the board'
                                : 'Latest on the board'
                        }}<template v-if="latestPost.author">
                            · {{ latestPost.author }}</template
                        >
                    </span>
                    <span class="line-clamp-2">{{ latestPost.body }}</span>
                </Link>
            </div>

            <div class="grid items-start gap-4 md:grid-cols-2">
                <WeatherCard
                    :forecast="weather"
                    :configured="weatherConfigured"
                    :can-set="canSetWeather"
                    :class="{ hidden: layout.isHidden('weather') }"
                    :style="layout.orderOf('weather')"
                    @changed="
                        router.reload({
                            only: ['weather', 'weatherConfigured'],
                        })
                    "
                />
                <div
                    v-if="onThisDay?.length"
                    class="rounded-xl border bg-card p-3 md:col-span-2"
                    :class="{ hidden: layout.isHidden('photos') }"
                    :style="layout.orderOf('photos')"
                >
                    <h3 class="mb-2 text-sm font-semibold">On this day</h3>
                    <div class="flex gap-2 overflow-x-auto pb-1">
                        <Link
                            v-for="m in onThisDay"
                            :key="m.id"
                            :href="`/gallery?from=${m.date}&to=${m.date}`"
                            class="relative size-24 shrink-0 overflow-hidden rounded-md bg-muted"
                            :aria-label="`${m.years_ago} year${m.years_ago === 1 ? '' : 's'} ago`"
                        >
                            <img
                                v-if="m.thumb_url"
                                :src="m.thumb_url"
                                alt=""
                                class="size-full object-cover"
                                loading="lazy"
                            />
                            <span
                                class="absolute bottom-1 left-1 rounded bg-black/70 px-1.5 py-0.5 text-xs text-white"
                            >
                                {{ m.years_ago }}y ago
                            </span>
                        </Link>
                    </div>
                </div>
                <div
                    v-if="memoryThrowbacks?.length"
                    class="rounded-xl border bg-card p-3 md:col-span-2"
                    :class="{ hidden: layout.isHidden('photos') }"
                    :style="layout.orderOf('photos')"
                >
                    <h3 class="mb-2 text-sm font-semibold">
                        <Link href="/memories" class="hover:underline">
                            Remember this?
                        </Link>
                    </h3>
                    <ul class="space-y-2">
                        <li
                            v-for="m in memoryThrowbacks"
                            :key="m.id"
                            class="text-sm"
                        >
                            <span class="text-xs text-muted-foreground">
                                {{ m.years_ago }} year{{
                                    m.years_ago === 1 ? '' : 's'
                                }}
                                ago<template v-if="m.who">
                                    · {{ m.who
                                    }}<template v-if="m.age">
                                        , {{ m.age }}</template
                                    ></template
                                >
                            </span>
                            <p class="break-words">
                                <span v-if="m.title" class="font-medium"
                                    >{{ m.title }} —
                                </span>
                                <template v-if="m.kind === 'quote'"
                                    >“{{ m.body }}”</template
                                >
                                <template v-else>{{ m.body }}</template>
                            </p>
                        </li>
                    </ul>
                </div>
                <!-- When all four "today" cards would be empty, say so once. -->
                <div
                    v-if="todayQuiet"
                    class="rounded-2xl border bg-card p-4 shadow-card md:col-span-2"
                    :style="layout.orderOf('events')"
                >
                    <h2 class="text-base font-semibold">Today</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Nothing scheduled today: no events, bills, meals or
                        chores.
                    </p>
                </div>
                <!-- Today's Bills -->
                <div
                    v-if="can.viewBills && !todayQuiet"
                    class="space-y-3 rounded-2xl border bg-card p-4 shadow-card"
                    :class="{ hidden: layout.isHidden('bills') }"
                    :style="layout.orderOf('bills')"
                >
                    <h2 class="text-base font-semibold">Today's Bills</h2>
                    <p
                        v-if="todaysBills.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        No bills due today.
                    </p>
                    <ul v-else class="space-y-2">
                        <li
                            v-for="bill in todaysBills"
                            :key="bill.id"
                            class="flex items-center gap-3"
                        >
                            <span
                                class="size-2.5 shrink-0 rounded-full"
                                :class="
                                    EVENT_COLORS[bill.category.color]?.dot ??
                                    'bg-gray-400'
                                "
                            />
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-medium">
                                    {{ bill.name }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ bill.category?.name }}
                                </div>
                            </div>
                            <div class="text-sm font-medium tabular-nums">
                                {{ formatAmount(bill.amount) }}
                            </div>
                            <Badge
                                v-if="bill.is_paid_this_month"
                                variant="secondary"
                                >Paid</Badge
                            >
                        </li>
                    </ul>
                </div>

                <!-- Today's Events -->
                <div
                    v-if="can.viewEvents && !todayQuiet"
                    class="space-y-3 rounded-2xl border bg-card p-4 shadow-card"
                    :class="{ hidden: layout.isHidden('events') }"
                    :style="layout.orderOf('events')"
                >
                    <h2 class="text-base font-semibold">Today's Events</h2>
                    <div
                        v-if="eventsLoading"
                        class="flex items-center justify-center py-6"
                    >
                        <Spinner class="size-5" />
                    </div>
                    <p
                        v-else-if="events.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        No events today.
                    </p>
                    <ul v-else class="space-y-2">
                        <li
                            v-for="event in events"
                            :key="event.id"
                            class="flex items-center gap-3"
                        >
                            <span
                                class="size-2.5 shrink-0 rounded-full"
                                :class="EVENT_COLORS[getEventColor(event)].dot"
                            />
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-medium">
                                    {{ event.title }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{
                                        event.is_all_day
                                            ? 'All day'
                                            : formatEventTime(
                                                  event.starts_at,
                                                  timezone,
                                              )
                                    }}
                                </div>
                            </div>
                        </li>
                    </ul>
                </div>

                <!-- Today's Meals -->
                <div
                    v-if="can.viewMeals && !todayQuiet"
                    class="space-y-3 rounded-2xl border bg-card p-4 shadow-card"
                    :class="{ hidden: layout.isHidden('meals') }"
                    :style="layout.orderOf('meals')"
                >
                    <h2 class="text-base font-semibold">Today's Meals</h2>
                    <p
                        v-if="todaysMeals.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        No meals planned for today.
                    </p>
                    <ul v-else class="space-y-2">
                        <li
                            v-for="meal in todaysMeals"
                            :key="meal.id"
                            class="flex items-center gap-3"
                        >
                            <span
                                class="size-2.5 shrink-0 rounded-full"
                                :class="mealTypeColors[meal.meal_type]"
                            />
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-medium">
                                    {{ meal.name }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ MEAL_TYPE_LABELS[meal.meal_type] }}
                                </div>
                            </div>
                            <CookingPot
                                v-if="meal.recipe_id"
                                class="h-3.5 w-3.5 shrink-0 text-muted-foreground"
                            />
                        </li>
                    </ul>
                </div>

                <!-- Today's Chores -->
                <div
                    v-if="can.viewChores && !todayQuiet"
                    class="space-y-3 rounded-2xl border bg-card p-4 shadow-card"
                    :class="{ hidden: layout.isHidden('chores') }"
                    :style="layout.orderOf('chores')"
                >
                    <h2 class="text-base font-semibold">Today's Chores</h2>
                    <p
                        v-if="todaysChores.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        No chores scheduled for today.
                    </p>
                    <ul v-else class="space-y-2">
                        <li
                            v-for="assignment in todaysChores"
                            :key="assignment.id"
                            class="flex items-center gap-3"
                        >
                            <span
                                class="size-2.5 shrink-0 rounded-full"
                                :class="
                                    EVENT_COLORS[assignment.family_member.color]
                                        ?.dot ?? 'bg-gray-400'
                                "
                            />
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-medium">
                                    {{ assignment.chore?.name }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{
                                        assignment.family_member.nickname ||
                                        assignment.family_member.name
                                    }}
                                </div>
                            </div>
                        </li>
                    </ul>
                </div>

                <!-- Scoreboard Summary -->
                <div
                    v-if="can.viewChores && scoreboardSummary?.length"
                    class="space-y-3 rounded-2xl border bg-card p-4 shadow-card"
                    :class="{ hidden: layout.isHidden('scoreboard') }"
                    :style="layout.orderOf('scoreboard')"
                >
                    <div class="flex items-center justify-between">
                        <h3
                            class="flex items-center gap-2 font-display text-base font-semibold"
                        >
                            <Trophy class="h-4 w-4" />
                            This Week's Top
                        </h3>
                        <Link
                            href="/scoreboard"
                            class="text-xs text-primary hover:underline"
                        >
                            View all &rarr;
                        </Link>
                    </div>
                    <div class="space-y-2">
                        <!-- Deferred prop still loading: placeholder rows instead of an empty box -->
                        <template v-if="!scoreboardSummary">
                            <Skeleton
                                v-for="n in 3"
                                :key="n"
                                class="h-9 w-full"
                            />
                        </template>
                        <div
                            v-for="(score, i) in scoreboardSummary"
                            :key="score.family_member_id"
                            class="flex items-center gap-2 rounded-lg border px-2.5 py-2 transition-colors sm:gap-3 sm:px-3"
                            :class="[
                                score.weekly_total <= 0
                                    ? 'border-transparent'
                                    : i === 0
                                      ? 'border-warning/30 bg-warning/10'
                                      : i === 1
                                        ? 'border-border bg-muted'
                                        : i === 2
                                          ? 'border-warning/20 bg-warning/5'
                                          : 'border-transparent',
                            ]"
                        >
                            <Medal
                                v-if="score.weekly_total > 0"
                                class="h-4 w-4 shrink-0"
                                :class="medalColors[i]"
                            />
                            <span v-else class="h-4 w-4 shrink-0" />
                            <span
                                class="h-2.5 w-2.5 shrink-0 rounded-full"
                                :class="
                                    EVENT_COLORS[
                                        score.color as keyof typeof EVENT_COLORS
                                    ]?.dot ?? 'bg-gray-400'
                                "
                            />
                            <div class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-sm font-medium"
                                    >{{ score.name }}</span
                                >
                                <span
                                    class="hidden text-xs text-muted-foreground sm:inline"
                                >
                                    {{ score.chore_points }} chores<template
                                        v-if="score.bonus_points"
                                    >
                                        +
                                        {{ score.bonus_points }} bonus</template
                                    >
                                </span>
                            </div>
                            <span
                                class="shrink-0 text-sm font-semibold tabular-nums"
                                >{{ score.weekly_total }} pts</span
                            >
                            <span
                                v-if="score.streak >= 3"
                                class="flex shrink-0 items-center gap-0.5 rounded-full px-1.5 py-0.5 text-xs font-medium"
                                :class="
                                    score.streak >= 7
                                        ? 'bg-warning/20 text-warning'
                                        : 'bg-warning/10 text-warning'
                                "
                            >
                                <Flame class="h-3 w-3" />
                                {{ score.streak }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Pinned Lists -->
                <template v-if="can.viewLists">
                    <div
                        v-for="list in pinnedLists"
                        :key="`list-${list.id}`"
                        class="space-y-3 rounded-2xl border bg-card p-4 shadow-card"
                        :class="{ hidden: layout.isHidden('lists') }"
                        :style="layout.orderOf('lists')"
                    >
                        <div class="flex items-center justify-between">
                            <h3 class="text-sm font-semibold">
                                <a
                                    :href="`/lists/${list.id}`"
                                    class="hover:underline"
                                    >{{ list.name }}</a
                                >
                            </h3>
                            <span class="text-xs text-muted-foreground"
                                >{{ pinnedListProgress(list) }} done</span
                            >
                        </div>
                        <p
                            v-if="!list.items || list.items.length === 0"
                            class="text-sm text-muted-foreground"
                        >
                            No items in this list.
                        </p>
                        <ul v-else class="space-y-2">
                            <li
                                v-for="item in list.items!.slice(
                                    0,
                                    MAX_PINNED_ITEMS,
                                )"
                                :key="item.id"
                                class="flex cursor-pointer items-center gap-2"
                                @click="toggleListItem(item)"
                            >
                                <Checkbox
                                    :aria-label="`Mark ${item.name} ${item.is_completed ? 'not done' : 'done'}`"
                                    :model-value="item.is_completed"
                                    @click.stop
                                    @update:model-value="toggleListItem(item)"
                                />
                                <span
                                    class="truncate text-sm"
                                    :style="
                                        item.is_completed
                                            ? {
                                                  textDecoration:
                                                      'line-through',
                                                  color: 'var(--color-muted-foreground)',
                                              }
                                            : {}
                                    "
                                >
                                    {{ item.name
                                    }}<span
                                        v-if="item.quantity"
                                        class="text-muted-foreground"
                                    >
                                        ({{ item.quantity }})</span
                                    >
                                </span>
                            </li>
                            <li
                                v-if="list.items!.length > MAX_PINNED_ITEMS"
                                class="pt-1"
                            >
                                <a
                                    :href="`/lists/${list.id}`"
                                    class="text-xs text-primary hover:underline"
                                >
                                    View all {{ list.items!.length }} items
                                    &rarr;
                                </a>
                            </li>
                        </ul>
                    </div>
                </template>
            </div>
        </PageShell>
    </AppLayout>
</template>
