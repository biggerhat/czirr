<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    CalendarDays,
    Camera,
    ListChecks,
    UtensilsCrossed,
} from 'lucide-vue-next';
import PageShell from '@/components/PageShell.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

defineProps<{
    year: number;
    years: number[];
    gallery?: {
        photos: number;
        videos: number;
        busiest_month: string | null;
        highlights: { id: number; thumb_url: string | null; name: string }[];
    };
    chores?: {
        completed: number;
        points: number;
        leaders: { name: string; done: number }[];
    };
    meals?: {
        planned: number;
        new_recipes: number | null;
        top_recipes: { name: string; times: number }[];
    };
    events?: { count: number };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Year in review' }];
const pick = (e: Event) =>
    router.get(
        '/year-in-review',
        { year: (e.target as HTMLSelectElement).value },
        { preserveScroll: true },
    );
const n = (v: number) => v.toLocaleString();
</script>

<template>
    <Head title="Year in review" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="xl">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ year }} in review
                </h1>
                <select
                    :value="year"
                    class="h-9 rounded-md border bg-background px-2 text-sm"
                    aria-label="Choose a year"
                    @change="pick"
                >
                    <option v-for="y in years" :key="y" :value="y">
                        {{ y }}
                    </option>
                </select>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <Card v-if="gallery">
                    <CardHeader class="pb-2">
                        <CardTitle class="flex items-center gap-2 text-base"
                            ><Camera class="size-4" /> Memories</CardTitle
                        >
                    </CardHeader>
                    <CardContent class="space-y-3">
                        <p class="text-3xl font-bold tabular-nums">
                            {{ n(gallery.photos) }}
                            <span
                                class="text-base font-normal text-muted-foreground"
                                >photos</span
                            >
                            <template v-if="gallery.videos">
                                ·
                                {{ n(gallery.videos) }}
                                <span
                                    class="text-base font-normal text-muted-foreground"
                                    >videos</span
                                >
                            </template>
                        </p>
                        <p
                            v-if="gallery.busiest_month"
                            class="text-sm text-muted-foreground"
                        >
                            Busiest month: {{ gallery.busiest_month }}
                        </p>
                        <div
                            v-if="gallery.highlights.length"
                            class="grid grid-cols-3 gap-1.5"
                        >
                            <img
                                v-for="h in gallery.highlights"
                                :key="h.id"
                                :src="h.thumb_url ?? ''"
                                :alt="h.name"
                                loading="lazy"
                                class="aspect-square w-full rounded-md object-cover"
                            />
                        </div>
                        <p
                            v-else-if="gallery.photos"
                            class="text-sm text-muted-foreground"
                        >
                            Star some favourites in the gallery and they'll show
                            up here.
                        </p>
                    </CardContent>
                </Card>

                <Card v-if="chores">
                    <CardHeader class="pb-2">
                        <CardTitle class="flex items-center gap-2 text-base"
                            ><ListChecks class="size-4" /> Chores</CardTitle
                        >
                    </CardHeader>
                    <CardContent class="space-y-3">
                        <p class="text-3xl font-bold tabular-nums">
                            {{ n(chores.completed) }}
                            <span
                                class="text-base font-normal text-muted-foreground"
                                >chores done ·
                                {{ n(chores.points) }} points</span
                            >
                        </p>
                        <ol
                            v-if="chores.leaders.length"
                            class="space-y-1 text-sm"
                        >
                            <li
                                v-for="(l, i) in chores.leaders"
                                :key="l.name"
                                class="flex justify-between"
                            >
                                <span
                                    >{{ ['🥇', '🥈', '🥉'][i] }}
                                    {{ l.name }}</span
                                >
                                <span
                                    class="text-muted-foreground tabular-nums"
                                    >{{ n(l.done) }}</span
                                >
                            </li>
                        </ol>
                    </CardContent>
                </Card>

                <Card v-if="meals">
                    <CardHeader class="pb-2">
                        <CardTitle class="flex items-center gap-2 text-base"
                            ><UtensilsCrossed class="size-4" /> Meals</CardTitle
                        >
                    </CardHeader>
                    <CardContent class="space-y-3">
                        <p class="text-3xl font-bold tabular-nums">
                            {{ n(meals.planned) }}
                            <span
                                class="text-base font-normal text-muted-foreground"
                                >meals planned</span
                            >
                        </p>
                        <p
                            v-if="meals.new_recipes !== null"
                            class="text-sm text-muted-foreground"
                        >
                            {{ n(meals.new_recipes) }} new recipes saved
                        </p>
                        <ol
                            v-if="meals.top_recipes.length"
                            class="space-y-1 text-sm"
                        >
                            <li
                                v-for="r in meals.top_recipes"
                                :key="r.name"
                                class="flex justify-between"
                            >
                                <span class="truncate">{{ r.name }}</span>
                                <span class="text-muted-foreground tabular-nums"
                                    >{{ r.times }}×</span
                                >
                            </li>
                        </ol>
                    </CardContent>
                </Card>

                <Card v-if="events">
                    <CardHeader class="pb-2">
                        <CardTitle class="flex items-center gap-2 text-base"
                            ><CalendarDays class="size-4" /> Calendar</CardTitle
                        >
                    </CardHeader>
                    <CardContent>
                        <p class="text-3xl font-bold tabular-nums">
                            {{ n(events.count) }}
                            <span
                                class="text-base font-normal text-muted-foreground"
                                >one-off events</span
                            >
                        </p>
                    </CardContent>
                </Card>
            </div>
        </PageShell>
    </AppLayout>
</template>
