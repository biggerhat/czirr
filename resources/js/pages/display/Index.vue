<script setup lang="ts">
import { Head, Link, usePage, usePoll } from '@inertiajs/vue3';
import { Check, Cake, Image, Maximize2, X } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import MemberAvatar from '@/components/MemberAvatar.vue';
import MoonPhase from '@/components/weather/MoonPhase.vue';
import SunArc from '@/components/weather/SunArc.vue';
import type { Sky } from '@/lib/weather';

type Chore = { name: string; done: boolean };
type Person = {
    id: number;
    name: string;
    color: string;
    avatar_url: string | null;
    items: Chore[];
};
type Photo = {
    id: number;
    url: string;
    caption: string | null;
    years_ago: number | null;
};

const props = defineProps<{
    date: string;
    events: { title: string; time: string }[];
    tomorrowEvents: { title: string; time: string }[];
    rides: {
        time: string;
        title: string;
        kind: string;
        driver: string | null;
    }[];
    meals: { type: string; name: string }[];
    tomorrowMeals: { type: string; name: string }[];
    birthdays: { name: string; when: string; age: number | null }[];
    chores: Person[];
    post: { body: string; author: string | null } | null;
    poll: {
        question: string;
        options: { label: string; votes: number }[];
        total: number;
    } | null;
    photos: Photo[];
    sky?: Sky | null;
    movement?: {
        title: string;
        reward: string | null;
        target: number;
        minutes: number;
        percent: number;
        done: boolean;
    } | null;
    goal?: {
        title: string;
        reward: string | null;
        target: number;
        points: number;
        percent: number;
        done: boolean;
    } | null;
}>();

// Refresh the data every minute (the realtime ping handles instant updates when enabled).
usePoll(60_000, {}, { autoStart: !usePage().props.realtime });

// --- clock -----------------------------------------------------------------
const now = ref(new Date());
let clock: ReturnType<typeof setInterval>;
let slides: ReturnType<typeof setInterval>;
const photoIndex = ref(0);

// Photo frame: just the pictures, a small clock and the "years ago" note (also at /display?frame=1).
const frame = ref(
    typeof location !== 'undefined' &&
        new URLSearchParams(location.search).has('frame'),
);
function toggleFrame() {
    frame.value = !frame.value;
    const url = new URL(location.href);
    if (frame.value) url.searchParams.set('frame', '1');
    else url.searchParams.delete('frame');
    history.replaceState(history.state, '', url);
}

onMounted(() => {
    clock = setInterval(() => (now.value = new Date()), 15_000);
    slides = setInterval(() => {
        if (props.photos.length > 1) {
            photoIndex.value = (photoIndex.value + 1) % props.photos.length;
        }
    }, 20_000);
});
onBeforeUnmount(() => {
    clearInterval(clock);
    clearInterval(slides);
});

const clock12 = (t: string) => {
    const [h, m] = t.split(':').map(Number);

    return new Date(2000, 0, 1, h, m).toLocaleTimeString([], {
        hour: 'numeric',
        minute: '2-digit',
    });
};

const time = computed(() =>
    now.value.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }),
);
const dateLabel = computed(() =>
    now.value.toLocaleDateString([], {
        weekday: 'long',
        month: 'long',
        day: 'numeric',
    }),
);
const photo = computed(
    () => props.photos[photoIndex.value % (props.photos.length || 1)] ?? null,
);

async function fullscreen() {
    try {
        await document.documentElement.requestFullscreen();
    } catch {
        /* not allowed / unsupported */
    }
}
</script>

<template>
    <Head title="Today" />

    <div
        class="relative min-h-screen overflow-hidden bg-neutral-950 text-white"
    >
        <!-- Slideshow behind everything, dimmed so text stays readable -->
        <transition-group name="fade">
            <img
                v-if="photo"
                :key="photo.id"
                :src="photo.url"
                alt=""
                class="absolute inset-0 h-full w-full object-cover"
                :class="frame ? 'opacity-100' : 'opacity-30'"
            />
        </transition-group>
        <div
            class="absolute inset-0"
            :class="
                frame
                    ? 'bg-gradient-to-t from-black/60 via-transparent to-transparent'
                    : 'bg-gradient-to-b from-black/40 to-black/70'
            "
        />

        <main
            class="relative z-10 flex min-h-screen flex-col gap-6 p-6 lg:p-10"
            aria-label="Today"
        >
            <h1 class="sr-only">Today</h1>
            <header class="flex items-start justify-between gap-4">
                <div>
                    <div
                        class="font-semibold tabular-nums"
                        :class="
                            frame
                                ? 'text-4xl drop-shadow lg:text-5xl'
                                : 'text-6xl lg:text-8xl'
                        "
                    >
                        {{ time }}
                    </div>
                    <div
                        class="text-2xl text-white/80 lg:text-3xl"
                        :class="frame ? 'drop-shadow' : ''"
                    >
                        {{ dateLabel }}
                    </div>
                    <div
                        v-if="sky && !frame"
                        class="mt-3 flex flex-wrap items-center gap-x-6 gap-y-3 text-white/70"
                        style="--sky-ink: #fff; --sky-ring: transparent"
                    >
                        <SunArc
                            v-if="sky.sun?.rise"
                            :sun="sky.sun"
                            class="w-64 lg:w-80"
                        />
                        <MoonPhase :moon="sky.moon" :size="64" />
                    </div>
                </div>
                <div class="flex gap-2">
                    <button
                        v-if="photos.length"
                        type="button"
                        class="rounded-full bg-white/10 p-3 hover:bg-white/20"
                        :aria-pressed="frame"
                        :aria-label="
                            frame ? 'Show the day again' : 'Photo frame'
                        "
                        @click="toggleFrame"
                    >
                        <Image class="size-5" />
                    </button>
                    <button
                        type="button"
                        class="rounded-full bg-white/10 p-3 hover:bg-white/20"
                        aria-label="Full screen"
                        @click="fullscreen"
                    >
                        <Maximize2 class="size-5" />
                    </button>
                    <Link
                        href="/dashboard"
                        class="rounded-full bg-white/10 p-3 hover:bg-white/20"
                        aria-label="Leave display"
                    >
                        <X class="size-5" />
                    </Link>
                </div>
            </header>

            <p
                v-if="post && !frame"
                class="max-w-3xl rounded-2xl bg-white/10 px-5 py-3 text-xl lg:text-2xl"
            >
                {{ post.body }}
                <span v-if="post.author" class="text-base text-white/60">
                    — {{ post.author }}
                </span>
            </p>

            <div
                v-show="!frame"
                class="grid flex-1 grid-cols-1 gap-6 lg:grid-cols-3"
            >
                <section class="space-y-3">
                    <h2
                        class="text-sm font-semibold tracking-widest text-white/60 uppercase"
                    >
                        Today
                    </h2>
                    <p v-if="events.length === 0" class="text-xl text-white/60">
                        Nothing on the calendar.
                    </p>
                    <ul class="space-y-2">
                        <li
                            v-for="(e, i) in events"
                            :key="i"
                            class="flex gap-3 text-2xl"
                        >
                            <span
                                class="w-24 shrink-0 text-white/60 tabular-nums"
                                >{{ e.time }}</span
                            >
                            <span>{{ e.title }}</span>
                        </li>
                    </ul>
                    <div v-if="rides.length" class="pt-4">
                        <h3
                            class="mb-1 text-sm font-semibold tracking-widest text-white/60 uppercase"
                        >
                            Rides today
                        </h3>
                        <ul class="space-y-1 text-lg">
                            <li v-for="(r, i) in rides" :key="i">
                                <span class="text-white/60 tabular-nums">{{
                                    clock12(r.time)
                                }}</span>
                                {{ r.title }} —
                                <span :class="r.driver ? '' : 'text-amber-300'">
                                    {{
                                        r.driver
                                            ? `${r.driver} drives`
                                            : 'nobody yet'
                                    }}
                                </span>
                            </li>
                        </ul>
                    </div>

                    <div v-if="tomorrowEvents.length" class="pt-4">
                        <h3
                            class="mb-1 text-sm font-semibold tracking-widest text-white/60 uppercase"
                        >
                            Tomorrow
                        </h3>
                        <ul class="space-y-1 text-lg text-white/80">
                            <li
                                v-for="(e, i) in tomorrowEvents.slice(0, 4)"
                                :key="i"
                            >
                                <span class="text-white/50">{{ e.time }}</span>
                                {{ e.title }}
                            </li>
                        </ul>
                    </div>
                </section>

                <section class="space-y-3">
                    <h2
                        class="text-sm font-semibold tracking-widest text-white/60 uppercase"
                    >
                        Chores
                    </h2>
                    <div v-if="goal" class="rounded-2xl bg-white/10 p-4">
                        <div class="text-xl font-semibold">
                            🎯 {{ goal.title }}
                        </div>
                        <div
                            class="mt-2 h-4 overflow-hidden rounded-full bg-white/20"
                            role="progressbar"
                            :aria-valuenow="goal.percent"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            :aria-label="`${goal.title} progress`"
                        >
                            <div
                                class="h-full rounded-full bg-white transition-all duration-500"
                                :style="{ width: `${goal.percent}%` }"
                            />
                        </div>
                        <div class="mt-1 text-lg text-white/70">
                            {{
                                goal.done
                                    ? `Done! ${goal.reward ?? ''}`
                                    : `${goal.points} / ${goal.target} points`
                            }}
                        </div>
                    </div>
                    <div v-if="movement" class="rounded-2xl bg-white/10 p-4">
                        <div class="text-xl font-semibold">
                            👟 {{ movement.title }}
                        </div>
                        <div
                            class="mt-2 h-4 overflow-hidden rounded-full bg-white/20"
                            role="progressbar"
                            :aria-valuenow="movement.percent"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            :aria-label="`${movement.title} progress`"
                        >
                            <div
                                class="h-full rounded-full bg-white transition-all duration-500"
                                :style="{ width: `${movement.percent}%` }"
                            />
                        </div>
                        <div class="mt-1 text-lg text-white/70">
                            {{
                                movement.done
                                    ? `Done! ${movement.reward ?? ''}`
                                    : `${movement.minutes} / ${movement.target} minutes`
                            }}
                        </div>
                    </div>
                    <p v-if="chores.length === 0" class="text-xl text-white/60">
                        No chores today.
                    </p>
                    <div
                        v-for="p in chores"
                        :key="p.id"
                        class="rounded-2xl bg-white/10 p-4"
                    >
                        <div
                            class="mb-1 flex items-center gap-2 text-xl font-medium"
                        >
                            <MemberAvatar
                                :name="p.name"
                                :color="p.color"
                                :src="p.avatar_url"
                                size="md"
                            />
                            {{ p.name }}
                        </div>
                        <ul class="space-y-1 text-lg">
                            <li
                                v-for="(c, i) in p.items"
                                :key="i"
                                class="flex items-center gap-2"
                                :class="
                                    c.done ? 'text-white/40 line-through' : ''
                                "
                            >
                                <Check
                                    v-if="c.done"
                                    class="size-4 text-emerald-400"
                                />
                                <span
                                    v-else
                                    class="size-4 rounded-full border border-white/40"
                                />
                                {{ c.name }}
                            </li>
                        </ul>
                    </div>
                </section>

                <section class="space-y-3">
                    <h2
                        class="text-sm font-semibold tracking-widest text-white/60 uppercase"
                    >
                        Meals
                    </h2>
                    <p v-if="meals.length === 0" class="text-xl text-white/60">
                        Nothing planned.
                    </p>
                    <ul class="space-y-1 text-2xl">
                        <li v-for="(m, i) in meals" :key="i">
                            <span class="text-white/60">{{ m.type }}:</span>
                            {{ m.name }}
                        </li>
                    </ul>
                    <div
                        v-if="tomorrowMeals.length"
                        class="pt-2 text-lg text-white/70"
                    >
                        Tomorrow:
                        {{ tomorrowMeals.map((m) => m.name).join(' · ') }}
                    </div>

                    <div v-if="poll" class="pt-4">
                        <h3
                            class="mb-1 text-sm font-semibold tracking-widest text-white/60 uppercase"
                        >
                            Family poll
                        </h3>
                        <p class="mb-1 text-xl">{{ poll.question }}</p>
                        <ul class="space-y-1 text-lg">
                            <li
                                v-for="(o, i) in poll.options"
                                :key="i"
                                class="flex justify-between gap-4"
                            >
                                <span>{{ o.label }}</span>
                                <span class="text-white/70 tabular-nums">{{
                                    o.votes
                                }}</span>
                            </li>
                        </ul>
                    </div>

                    <div v-if="birthdays.length" class="pt-4">
                        <h3
                            class="mb-1 text-sm font-semibold tracking-widest text-white/60 uppercase"
                        >
                            Coming up
                        </h3>
                        <ul class="space-y-1 text-xl">
                            <li
                                v-for="(b, i) in birthdays"
                                :key="i"
                                class="flex items-center gap-2"
                            >
                                <Cake class="size-5 text-pink-300" />
                                {{ b.name }}
                                <span class="text-white/60">
                                    {{ b.when
                                    }}<template v-if="b.age">
                                        · turns {{ b.age }}</template
                                    >
                                </span>
                            </li>
                        </ul>
                    </div>
                </section>
            </div>

            <div v-if="frame" class="flex-1" />
            <p
                v-if="photo?.caption && frame"
                class="text-2xl text-white drop-shadow"
            >
                {{ photo.caption }}
            </p>
            <p
                v-if="photo?.years_ago"
                class="text-right text-white/60"
                :class="frame ? 'text-lg text-white drop-shadow' : 'text-sm'"
            >
                {{ photo.years_ago }}
                {{ photo.years_ago === 1 ? 'year' : 'years' }} ago today
            </p>
        </main>
    </div>
</template>

<style scoped>
.fade-enter-active,
.fade-leave-active {
    transition: opacity 1.5s ease;
}
.fade-enter-from,
.fade-leave-to {
    opacity: 0;
}
</style>
