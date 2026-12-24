<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Dices, Heart, House, MapPin, Plus, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import AddressCheckButton from '@/components/AddressCheckButton.vue';
import type { AddressMatch } from '@/components/AddressCheckButton.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageShell from '@/components/PageShell.vue';
import PlaceFormDialog from '@/components/places/PlaceFormDialog.vue';
import StarRating from '@/components/places/StarRating.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import { CATEGORY_META, formatDay, formatDistance } from '@/lib/places';
import type { BreadcrumbItem } from '@/types';
import type {
    PlaceCan,
    PlaceCategory,
    PlaceStatus,
    PlaceSummary,
} from '@/types/places';

const props = defineProps<{
    places: PlaceSummary[];
    categories: PlaceCategory[];
    amenities: Record<string, string>;
    home: { address: string | null };
    can: PlaceCan & { home: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Family', href: '/family' },
    { title: 'Places' },
];

// Filters are instant and local: a family has tens of places, not thousands.
const search = ref('');
const category = ref<PlaceCategory | null>(null);
const status = ref<PlaceStatus | null>(null);
const favouritesOnly = ref(false);

const usedCategories = computed(() =>
    props.categories.filter((c) => props.places.some((p) => p.category === c)),
);

const nearestFirst = ref(false);
const hasDistances = computed(() => props.places.some((p) => p.distance));

const shown = computed(() => {
    const q = search.value.trim().toLowerCase();

    const list = props.places.filter(
        (p) =>
            (!category.value || p.category === category.value) &&
            (!status.value || p.status === status.value) &&
            (!favouritesOnly.value || p.is_favorite) &&
            (!q ||
                [p.name, p.address, p.best_for].some((t) =>
                    t?.toLowerCase().includes(q),
                )),
    );

    // Places without a checked address have no distance, so they go last.
    return nearestFirst.value
        ? list
              .slice()
              .sort(
                  (a, b) =>
                      (a.distance?.miles ?? Infinity) -
                      (b.distance?.miles ?? Infinity),
              )
        : list;
});

function clearFilters() {
    search.value = '';
    category.value = null;
    status.value = null;
    favouritesOnly.value = false;
}

// --- home address (for distances) ----------------------------------------------
const homeOpen = ref(false);
const homeText = ref('');
const homePick = ref<AddressMatch | null>(null);
const homeError = ref('');

function openHome() {
    homeText.value = props.home.address ?? '';
    homePick.value = null;
    homeError.value = '';
    homeOpen.value = true;
}
function homePicked(m: AddressMatch) {
    homePick.value = m;
    homeText.value = m.formatted;
}
async function saveHome() {
    if (
        !homePick.value ||
        homePick.value.lat === null ||
        homePick.value.lon === null
    ) {
        homeError.value =
            'Check the address first, so we can find it on the map.';

        return;
    }
    const res = await api(
        'PUT',
        '/places/home',
        {
            address: homePick.value.formatted,
            lat: homePick.value.lat,
            lon: homePick.value.lon,
        },
        { toast: 'Home saved' },
    );
    if (res.ok) {
        homeOpen.value = false;
        router.reload({ only: ['places', 'home'] });
    } else {
        homeError.value = res.message ?? 'Could not save the home address.';
    }
}
async function clearHome() {
    const res = await api('DELETE', '/places/home', undefined, {
        toast: 'Home removed',
    });
    if (res.ok) {
        homeOpen.value = false;
        router.reload({ only: ['places', 'home'] });
    }
}

// --- add ---------------------------------------------------------------------
const addOpen = ref(false);
function saved(id: number) {
    if (id) router.visit(`/places/${id}`);
}

// --- "Pick one for us" ------------------------------------------------------------
const pickOpen = ref(false);
const picked = ref<PlaceSummary | null>(null);

function pick() {
    // Favourites and places still on the wish list make the best suggestions.
    const wishes = shown.value.filter(
        (p) => p.status === 'want' || p.is_favorite,
    );
    const pool = wishes.length ? wishes : shown.value;
    if (!pool.length) return;
    const others = pool.filter((p) => p.id !== picked.value?.id);
    const from = others.length ? others : pool;
    picked.value = from[Math.floor(Math.random() * from.length)];
    pickOpen.value = true;
}
</script>

<template>
    <Head title="Places" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="xl" section="family">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Places
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Parks, playgrounds and favourite spots — with notes,
                        photos and links so you don’t forget.
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <Button v-if="shown.length" variant="outline" @click="pick">
                        <Dices class="mr-1 size-4" /> Pick one for us
                    </Button>
                    <Button v-if="can.create" @click="addOpen = true">
                        <Plus class="mr-1 size-4" /> Add
                    </Button>
                </div>
            </div>

            <p
                v-if="can.home && places.length"
                class="mt-3 flex flex-wrap items-center gap-x-2 text-sm text-muted-foreground"
            >
                <House class="size-4" aria-hidden="true" />
                <span v-if="home.address">Home: {{ home.address }}</span>
                <span v-else
                    >Set your home address to see how far each place is.</span
                >
                <button
                    type="button"
                    class="underline underline-offset-4"
                    @click="openHome"
                >
                    {{ home.address ? 'Change' : 'Set home' }}
                </button>
            </p>

            <div v-if="places.length" class="mt-4 space-y-3">
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        v-model="search"
                        type="search"
                        placeholder="Search places"
                        aria-label="Search places"
                        class="pl-9"
                    />
                </div>
                <div
                    class="flex flex-wrap gap-2"
                    role="group"
                    aria-label="Filters"
                >
                    <button
                        v-for="s in [
                            { k: 'want', l: 'Want to go' },
                            { k: 'been', l: 'Been there' },
                        ] as const"
                        :key="s.k"
                        type="button"
                        class="rounded-full border px-3 py-1 text-sm"
                        :class="
                            status === s.k
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :aria-pressed="status === s.k"
                        @click="status = status === s.k ? null : s.k"
                    >
                        {{ s.l }}
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm"
                        :class="
                            favouritesOnly
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :aria-pressed="favouritesOnly"
                        @click="favouritesOnly = !favouritesOnly"
                    >
                        <Heart class="size-3.5" /> Favourites
                    </button>
                    <button
                        v-if="hasDistances"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm"
                        :class="
                            nearestFirst
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :aria-pressed="nearestFirst"
                        @click="nearestFirst = !nearestFirst"
                    >
                        <House class="size-3.5" /> Nearest first
                    </button>
                    <button
                        v-for="c in usedCategories"
                        :key="c"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm"
                        :class="
                            category === c
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :aria-pressed="category === c"
                        @click="category = category === c ? null : c"
                    >
                        <component
                            :is="CATEGORY_META[c].icon"
                            class="size-3.5"
                        />
                        {{ CATEGORY_META[c].label }}
                    </button>
                </div>
            </div>

            <EmptyState
                v-if="!places.length"
                class="mt-6"
                :icon="MapPin"
                title="Where do you like to go?"
                description="Save the parks, playgrounds and hidden gems you find — with what to bring, what the kids loved and a few photos."
            >
                <Button v-if="can.create" @click="addOpen = true">
                    <Plus class="mr-1 size-4" /> Add your first place
                </Button>
            </EmptyState>
            <EmptyState
                v-else-if="!shown.length"
                class="mt-6"
                :icon="Search"
                title="Nothing matches"
                description="Try a different search or clear the filters."
            >
                <Button variant="outline" @click="clearFilters"
                    >Clear filters</Button
                >
            </EmptyState>

            <ul v-else class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <li v-for="p in shown" :key="p.id">
                    <Link
                        :href="`/places/${p.id}`"
                        :prefetch="['hover', 'click']"
                        cache-for="30s"
                        class="flex h-full flex-col overflow-hidden rounded-xl border bg-card transition-colors hover:border-primary/50"
                    >
                        <div
                            class="relative bg-muted"
                            :class="p.cover_url ? 'aspect-[16/9]' : 'h-20'"
                        >
                            <img
                                v-if="p.cover_url"
                                :src="p.cover_url"
                                alt=""
                                class="size-full object-cover"
                                loading="lazy"
                            />
                            <span
                                v-else
                                class="flex size-full items-center justify-center text-muted-foreground"
                                aria-hidden="true"
                            >
                                <component
                                    :is="CATEGORY_META[p.category].icon"
                                    class="size-8"
                                />
                            </span>
                            <span
                                v-if="p.is_favorite"
                                class="absolute top-2 right-2 rounded-full bg-background/90 p-1.5 text-primary"
                                role="img"
                                aria-label="Favourite"
                            >
                                <Heart class="size-4 fill-current" />
                            </span>
                        </div>
                        <div class="flex flex-1 flex-col gap-1.5 p-3">
                            <h2 class="font-semibold break-words">
                                {{ p.name }}
                            </h2>
                            <p
                                class="flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground"
                            >
                                <span class="inline-flex items-center gap-1">
                                    <component
                                        :is="CATEGORY_META[p.category].icon"
                                        class="size-3"
                                    />
                                    {{ CATEGORY_META[p.category].label }}
                                </span>
                                <span v-if="p.status === 'want'"
                                    >Want to go</span
                                >
                                <span v-else-if="p.last_visited">
                                    Last visit {{ formatDay(p.last_visited) }}
                                </span>
                            </p>
                            <p
                                v-if="p.distance"
                                class="text-xs text-muted-foreground"
                            >
                                {{ formatDistance(p.distance) }}
                            </p>
                            <StarRating
                                v-if="p.rating"
                                :model-value="p.rating"
                            />
                            <p
                                v-if="p.best_for"
                                class="line-clamp-2 text-sm text-muted-foreground"
                            >
                                {{ p.best_for }}
                            </p>
                        </div>
                    </Link>
                </li>
            </ul>
        </PageShell>

        <PlaceFormDialog
            v-model:open="addOpen"
            :categories="categories"
            :amenities="amenities"
            @saved="saved"
        />

        <Dialog v-model:open="homeOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Home address</DialogTitle>
                    <DialogDescription>
                        Used only to show how far each place is. Type the
                        address and press Check address; only the address you
                        typed is looked up.
                    </DialogDescription>
                </DialogHeader>
                <div class="space-y-3">
                    <Input
                        v-model="homeText"
                        maxlength="200"
                        aria-label="Home address"
                        placeholder="12 Maple St, Springfield, IL"
                        @input="homePick = null"
                    />
                    <AddressCheckButton
                        :query="homeText"
                        @picked="homePicked"
                    />
                    <p
                        v-if="homeError"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ homeError }}
                    </p>
                </div>
                <DialogFooter>
                    <Button
                        v-if="home.address"
                        variant="ghost"
                        @click="clearHome"
                        >Remove</Button
                    >
                    <Button variant="outline" @click="homeOpen = false"
                        >Cancel</Button
                    >
                    <Button @click="saveHome">Save</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="pickOpen">
            <DialogContent class="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>How about…</DialogTitle>
                    <DialogDescription>
                        A pick from your favourites and wish list.
                    </DialogDescription>
                </DialogHeader>
                <div v-if="picked" class="space-y-2 text-center">
                    <component
                        :is="CATEGORY_META[picked.category].icon"
                        class="mx-auto size-10 text-primary"
                        aria-hidden="true"
                    />
                    <p class="text-xl font-semibold break-words">
                        {{ picked.name }}
                    </p>
                    <p
                        v-if="picked.best_for"
                        class="text-sm text-muted-foreground"
                    >
                        {{ picked.best_for }}
                    </p>
                </div>
                <DialogFooter class="gap-2 sm:justify-center">
                    <Button variant="outline" @click="pick">
                        <Dices class="mr-1 size-4" /> Try another
                    </Button>
                    <Button v-if="picked" as-child>
                        <Link :href="`/places/${picked.id}`">Let’s look</Link>
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
