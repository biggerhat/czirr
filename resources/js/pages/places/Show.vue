<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    CalendarPlus,
    Camera,
    ExternalLink,
    Heart,
    Link2,
    Navigation,
    Pencil,
    Plus,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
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
import { Label } from '@/components/ui/label';
import { useConfirm } from '@/composables/useConfirm';
import { toast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import {
    CATEGORY_META,
    formatDay,
    formatDistance,
    hostOf,
    mapsUrl,
    uploadFile,
} from '@/lib/places';
import { outdoorNote, weatherIcon, type Forecast } from '@/lib/weather';
import type { BreadcrumbItem } from '@/types';
import type {
    PlaceCan,
    PlaceCategory,
    PlaceDetail,
    PlaceLink,
    PlacePhoto,
    PlaceVisit,
} from '@/types/places';

const { confirm: ask } = useConfirm();

const props = defineProps<{
    place: PlaceDetail;
    photos: PlacePhoto[];
    links: PlaceLink[];
    visits: PlaceVisit[];
    categories: PlaceCategory[];
    amenityOptions: Record<string, string>;
    maxPhotos: number;
    today: string;
    can: PlaceCan;
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Family', href: '/family' },
    { title: 'Places', href: '/places' },
    { title: props.place.name },
]);

const reload = () => router.reload();
const meta = computed(() => CATEGORY_META[props.place.category]);

// --- edit / delete ------------------------------------------------------------
const editOpen = ref(false);

async function removePlace() {
    if (!(await ask(`Delete ${props.place.name} and all its photos?`))) return;
    const res = await api('DELETE', `/places/${props.place.id}`, undefined, {
        toast: 'Deleted',
    });
    if (res.ok) router.visit('/places');
}

async function toggleFavourite() {
    const p = props.place;
    const res = await api('PUT', `/places/${p.id}`, {
        name: p.name,
        category: p.category,
        status: p.status,
        rating: p.rating,
        address: p.address,
        best_for: p.best_for,
        amenities: p.amenities,
        notes: p.notes,
        is_favorite: !p.is_favorite,
    });
    if (res.ok) reload();
}

// --- photos -------------------------------------------------------------------------
const uploading = ref(false);

async function onPhotos(e: Event) {
    const input = e.target as HTMLInputElement;
    const files = [...(input.files ?? [])];
    input.value = '';
    if (!files.length) return;
    uploading.value = true;
    let added = 0;
    for (const file of files) {
        if (props.photos.length + added >= props.maxPhotos) {
            toast.error(`A place holds up to ${props.maxPhotos} photos.`);
            break;
        }
        const res = await uploadFile(
            `/places/${props.place.id}/photos`,
            'photo',
            file,
        );
        if (!res.ok) {
            toast.error(res.message ?? 'Could not upload that photo.');
            break;
        }
        added++;
    }
    uploading.value = false;
    if (added) {
        toast.success(added === 1 ? 'Photo added' : `${added} photos added`);
        reload();
    }
}

async function makeCover(photo: PlacePhoto) {
    const res = await api('POST', `/places/${props.place.id}/cover`, {
        photo_id: photo.id,
    });
    if (res.ok) {
        toast.success('Cover photo set');
        reload();
    }
}

async function removePhoto(photo: PlacePhoto) {
    if (!(await ask('Delete this photo?'))) return;
    const res = await api('DELETE', `/places/photos/${photo.id}`, undefined, {
        toast: 'Deleted',
    });
    if (res.ok) reload();
}

const lightbox = ref<PlacePhoto | null>(null);
const lightboxOpen = computed({
    get: () => lightbox.value !== null,
    set: (open: boolean) => {
        if (!open) lightbox.value = null;
    },
});

// --- plan a visit (a calendar event) ----------------------------------------------
const page = usePage();
const canPlan = computed(
    () =>
        props.can.create &&
        ((page.props.permissions as string[] | undefined) ?? []).includes(
            'events.create',
        ),
);
const planOpen = ref(false);
const plan = ref({ date: '', time: '' });
const planError = ref('');
const planning = ref(false);

/** The coming Saturday (or today, if it is one) — the usual day out. */
function nextSaturday(): string {
    const d = new Date(`${props.today}T12:00:00`);
    d.setDate(d.getDate() + ((6 - d.getDay() + 7) % 7));

    return d.toLocaleDateString('en-CA');
}

const forecast = ref<Forecast | null>(null);
const planDay = computed(
    () => forecast.value?.days.find((d) => d.date === plan.value.date) ?? null,
);

async function loadForecast() {
    if (forecast.value) return;
    try {
        const res = await fetch('/weather', {
            headers: { Accept: 'application/json' },
        });
        if (res.ok) forecast.value = (await res.json()).forecast;
    } catch {
        /* the hint is optional */
    }
}

function openPlan() {
    plan.value = { date: nextSaturday(), time: '' };
    planError.value = '';
    planOpen.value = true;
    void loadForecast();
}

async function savePlan() {
    planning.value = true;
    planError.value = '';
    const { date, time } = plan.value;
    const allDay = time === '';
    const [h, m] = (time || '00:00').split(':').map(Number);
    const end = `${String((h + 2) % 24).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
    const details = [
        props.place.address,
        props.place.distance ? formatDistance(props.place.distance) : null,
        props.place.best_for,
    ]
        .filter(Boolean)
        .join('\n');
    const res = await api('POST', '/events', {
        title: `Visit ${props.place.name}`,
        description: details || null,
        is_all_day: allDay,
        start_date: date,
        end_date: date,
        start_time: time || '00:00',
        end_time: allDay ? '23:59' : end,
        timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
    });
    planning.value = false;
    if (!res.ok) {
        planError.value = res.message ?? 'Could not add it to the calendar.';

        return;
    }
    planOpen.value = false;
    toast.success('Added to the calendar');
}

// --- links ----------------------------------------------------------------------------
const linkForm = ref({ label: '', url: '' });
const linkError = ref('');

async function addLink() {
    linkError.value = '';
    let url = linkForm.value.url.trim();
    if (url && !/^https?:\/\//i.test(url)) url = `https://${url}`;
    const res = await api('POST', `/places/${props.place.id}/links`, {
        label: linkForm.value.label.trim(),
        url,
    });
    if (!res.ok) {
        linkError.value = res.message ?? 'Check the link and try again.';

        return;
    }
    linkForm.value = { label: '', url: '' };
    reload();
}

async function removeLink(l: PlaceLink) {
    if (!(await ask(`Remove the link “${l.label}”?`))) return;
    const res = await api('DELETE', `/places/links/${l.id}`, undefined, {
        toast: 'Removed',
    });
    if (res.ok) reload();
}

// --- visits ----------------------------------------------------------------------------
const visitForm = ref({ date: props.today, note: '' });
const visitError = ref('');

async function addVisit() {
    visitError.value = '';
    const res = await api('POST', `/places/${props.place.id}/visits`, {
        visited_on: visitForm.value.date,
        note: visitForm.value.note.trim() || null,
    });
    if (!res.ok) {
        visitError.value = res.message ?? 'Check the date and try again.';

        return;
    }
    visitForm.value = { date: props.today, note: '' };
    if (res.queued) return;
    toast.success('Visit logged');
    reload();
}

async function removeVisit(v: PlaceVisit) {
    if (!(await ask(`Remove the ${formatDay(v.visited_on)} visit?`))) return;
    const res = await api('DELETE', `/places/visits/${v.id}`, undefined, {
        toast: 'Removed',
    });
    if (res.ok) reload();
}
</script>

<template>
    <Head :title="place.name" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg" section="family">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h1
                        class="text-2xl font-semibold tracking-tight break-words"
                    >
                        {{ place.name }}
                    </h1>
                    <p
                        class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground"
                    >
                        <span class="inline-flex items-center gap-1">
                            <component :is="meta.icon" class="size-4" />
                            {{ meta.label }}
                        </span>
                        <span>{{
                            place.status === 'been'
                                ? 'Been there'
                                : 'Want to go'
                        }}</span>
                        <StarRating
                            v-if="place.rating"
                            :model-value="place.rating"
                        />
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2 print:hidden">
                    <Button
                        v-if="can.edit"
                        variant="outline"
                        size="icon"
                        :aria-label="
                            place.is_favorite
                                ? 'Remove from favourites'
                                : 'Add to favourites'
                        "
                        :aria-pressed="place.is_favorite"
                        @click="toggleFavourite"
                    >
                        <Heart
                            class="size-4"
                            :class="
                                place.is_favorite
                                    ? 'fill-current text-primary'
                                    : ''
                            "
                        />
                    </Button>
                    <Button variant="outline" as-child>
                        <a
                            :href="mapsUrl(place.name, place.address)"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <Navigation class="mr-1 size-4" /> Open in Maps
                        </a>
                    </Button>
                    <Button v-if="canPlan" variant="outline" @click="openPlan">
                        <CalendarPlus class="mr-1 size-4" /> Plan a visit
                    </Button>
                    <Button
                        v-if="can.edit"
                        variant="outline"
                        @click="editOpen = true"
                    >
                        <Pencil class="mr-1 size-4" /> Edit
                    </Button>
                    <Button
                        v-if="can.delete"
                        variant="ghost"
                        size="icon"
                        class="text-destructive"
                        :aria-label="`Delete ${place.name}`"
                        @click="removePlace"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </div>

            <p
                v-if="place.is_favorite && !can.edit"
                class="mt-2 inline-flex items-center gap-1 text-sm text-primary"
            >
                <Heart class="size-4 fill-current" /> A family favourite
            </p>

            <!-- Details -->
            <section
                class="mt-5 space-y-3 rounded-xl border bg-card p-4"
                aria-label="Details"
            >
                <p v-if="place.address" class="text-sm break-words">
                    {{ place.address }}
                </p>
                <p v-if="place.distance" class="text-sm text-muted-foreground">
                    {{ formatDistance(place.distance) }}
                </p>
                <p v-if="place.best_for" class="text-sm">
                    <span class="font-medium">Best for:</span>
                    {{ place.best_for }}
                </p>
                <ul
                    v-if="place.amenities.length"
                    class="flex flex-wrap gap-1.5"
                    aria-label="Good to know"
                >
                    <li
                        v-for="a in place.amenities"
                        :key="a"
                        class="rounded-full bg-muted px-2.5 py-0.5 text-xs"
                    >
                        {{ amenityOptions[a] ?? a }}
                    </li>
                </ul>
                <p
                    v-if="place.notes"
                    class="text-sm break-words whitespace-pre-line"
                >
                    {{ place.notes }}
                </p>
                <p
                    v-if="
                        !place.address &&
                        !place.best_for &&
                        !place.amenities.length &&
                        !place.notes
                    "
                    class="text-sm text-muted-foreground"
                >
                    No notes yet<template v-if="can.edit">
                        — tap Edit to add some</template
                    >.
                </p>
            </section>

            <!-- Photos -->
            <section class="mt-6" aria-labelledby="place-photos">
                <div class="mb-2 flex items-center justify-between">
                    <h2 id="place-photos" class="text-sm font-semibold">
                        Photos
                    </h2>
                    <label
                        v-if="can.create && photos.length < maxPhotos"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-md border px-3 py-1.5 text-sm hover:bg-muted print:hidden"
                    >
                        <Camera class="size-4" />
                        {{ uploading ? 'Uploading…' : 'Add photos' }}
                        <input
                            type="file"
                            accept="image/jpeg,image/png,image/webp,image/gif"
                            multiple
                            class="sr-only"
                            :disabled="uploading"
                            @change="onPhotos"
                        />
                    </label>
                </div>
                <p v-if="!photos.length" class="text-sm text-muted-foreground">
                    No photos yet.
                </p>
                <ul v-else class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    <li
                        v-for="ph in photos"
                        :key="ph.id"
                        class="relative overflow-hidden rounded-lg bg-muted"
                    >
                        <button
                            type="button"
                            class="block aspect-square w-full"
                            aria-label="View photo"
                            @click="lightbox = ph"
                        >
                            <img
                                :src="ph.url"
                                alt=""
                                class="size-full object-cover"
                                loading="lazy"
                            />
                        </button>
                        <span
                            v-if="ph.id === place.cover_photo_id"
                            class="absolute top-1.5 left-1.5 rounded bg-background/90 px-1.5 py-0.5 text-xs"
                        >
                            Cover
                        </span>
                        <div
                            v-if="can.edit"
                            class="absolute right-1.5 bottom-1.5 flex gap-1 print:hidden"
                        >
                            <Button
                                v-if="ph.id !== place.cover_photo_id"
                                size="sm"
                                variant="secondary"
                                class="h-8 px-2 text-xs"
                                @click="makeCover(ph)"
                            >
                                Make cover
                            </Button>
                            <Button
                                size="icon"
                                variant="secondary"
                                class="size-8 text-destructive"
                                aria-label="Delete photo"
                                @click="removePhoto(ph)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                    </li>
                </ul>
            </section>

            <!-- Links -->
            <section class="mt-6" aria-labelledby="place-links">
                <h2 id="place-links" class="mb-2 text-sm font-semibold">
                    Links
                </h2>
                <ul v-if="links.length" class="space-y-1.5">
                    <li
                        v-for="l in links"
                        :key="l.id"
                        class="flex items-center gap-2 rounded-lg border p-2.5"
                    >
                        <Link2
                            class="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <a
                            :href="l.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="min-w-0 flex-1 text-sm hover:underline"
                        >
                            <span class="font-medium break-words">{{
                                l.label
                            }}</span>
                            <span class="ml-2 text-xs text-muted-foreground">{{
                                hostOf(l.url)
                            }}</span>
                            <ExternalLink
                                class="ml-1 inline size-3 text-muted-foreground"
                                aria-hidden="true"
                            />
                        </a>
                        <Button
                            v-if="can.edit"
                            variant="ghost"
                            size="icon"
                            class="size-8 text-destructive print:hidden"
                            :aria-label="`Remove link ${l.label}`"
                            @click="removeLink(l)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </li>
                </ul>
                <p
                    v-else-if="!can.create"
                    class="text-sm text-muted-foreground"
                >
                    No links.
                </p>

                <form
                    v-if="can.create"
                    class="mt-2 grid gap-2 sm:grid-cols-[1fr_2fr_auto] print:hidden"
                    @submit.prevent="addLink"
                >
                    <div>
                        <Label for="link-label" class="sr-only"
                            >Link label</Label
                        >
                        <Input
                            id="link-label"
                            v-model="linkForm.label"
                            maxlength="80"
                            placeholder="Label (Hours, Trail map…)"
                            required
                        />
                    </div>
                    <div>
                        <Label for="link-url" class="sr-only"
                            >Web address</Label
                        >
                        <Input
                            id="link-url"
                            v-model="linkForm.url"
                            type="text"
                            inputmode="url"
                            maxlength="500"
                            placeholder="example.com/maple-park"
                            required
                        />
                    </div>
                    <Button type="submit" variant="outline">
                        <Plus class="mr-1 size-4" /> Add
                    </Button>
                    <p
                        v-if="linkError"
                        class="text-sm text-destructive sm:col-span-3"
                        role="alert"
                    >
                        {{ linkError }}
                    </p>
                </form>
            </section>

            <!-- Visits -->
            <section class="mt-6" aria-labelledby="place-visits">
                <h2 id="place-visits" class="mb-2 text-sm font-semibold">
                    Visits
                </h2>
                <form
                    v-if="can.create"
                    class="mb-3 grid gap-2 sm:grid-cols-[auto_1fr_auto] print:hidden"
                    @submit.prevent="addVisit"
                >
                    <div>
                        <Label for="visit-date" class="sr-only">Date</Label>
                        <Input
                            id="visit-date"
                            v-model="visitForm.date"
                            type="date"
                            :max="today"
                            required
                        />
                    </div>
                    <div>
                        <Label for="visit-note" class="sr-only"
                            >What happened</Label
                        >
                        <Input
                            id="visit-note"
                            v-model="visitForm.note"
                            maxlength="500"
                            placeholder="We went! Sam loved the zipline"
                        />
                    </div>
                    <Button type="submit" variant="outline">
                        <Plus class="mr-1 size-4" /> Log visit
                    </Button>
                    <p
                        v-if="visitError"
                        class="text-sm text-destructive sm:col-span-3"
                        role="alert"
                    >
                        {{ visitError }}
                    </p>
                </form>
                <p v-if="!visits.length" class="text-sm text-muted-foreground">
                    No visits logged yet.
                </p>
                <ul v-else class="space-y-1.5">
                    <li
                        v-for="v in visits"
                        :key="v.id"
                        class="flex items-start gap-2 rounded-lg border p-2.5 text-sm"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">
                                {{ formatDay(v.visited_on) }}
                            </p>
                            <p
                                v-if="v.note"
                                class="break-words text-muted-foreground"
                            >
                                {{ v.note }}
                            </p>
                        </div>
                        <Button
                            v-if="can.edit"
                            variant="ghost"
                            size="icon"
                            class="size-8 text-destructive print:hidden"
                            :aria-label="`Remove the ${formatDay(v.visited_on)} visit`"
                            @click="removeVisit(v)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </li>
                </ul>
            </section>
        </PageShell>

        <PlaceFormDialog
            v-model:open="editOpen"
            :categories="categories"
            :amenities="amenityOptions"
            :place="place"
            @saved="reload"
        />

        <Dialog v-model:open="planOpen">
            <DialogContent class="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>Plan a visit</DialogTitle>
                    <DialogDescription>
                        Adds “Visit {{ place.name }}” to the family calendar.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="savePlan">
                    <div class="space-y-2">
                        <Label for="plan-date">Day</Label>
                        <Input
                            id="plan-date"
                            v-model="plan.date"
                            type="date"
                            :min="today"
                            required
                        />
                    </div>
                    <p
                        v-if="planDay"
                        class="flex items-center gap-2 rounded-md bg-muted/60 px-3 py-2 text-sm"
                    >
                        <component
                            :is="weatherIcon(planDay.icon)"
                            class="size-5 shrink-0 text-primary"
                            aria-hidden="true"
                        />
                        <span>
                            {{ planDay.label }}, {{ planDay.high }}°/{{
                                planDay.low
                            }}°
                            <span
                                v-if="outdoorNote(planDay)"
                                class="font-medium text-warning"
                                >— {{ outdoorNote(planDay) }}</span
                            >
                        </span>
                    </p>
                    <div class="space-y-2">
                        <Label for="plan-time">Time (optional)</Label>
                        <Input id="plan-time" v-model="plan.time" type="time" />
                        <p class="text-xs text-muted-foreground">
                            Leave blank for an all-day event; otherwise it runs
                            two hours.
                        </p>
                    </div>
                    <p
                        v-if="planError"
                        class="text-sm text-destructive"
                        role="alert"
                    >
                        {{ planError }}
                    </p>
                    <DialogFooter>
                        <Button
                            type="submit"
                            :disabled="planning || !plan.date"
                        >
                            {{ planning ? 'Adding…' : 'Add to calendar' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="lightboxOpen">
            <DialogContent class="sm:max-w-3xl">
                <DialogHeader class="sr-only">
                    <DialogTitle>{{ place.name }} photo</DialogTitle>
                    <DialogDescription
                        >A larger view of the photo.</DialogDescription
                    >
                </DialogHeader>
                <img
                    v-if="lightbox"
                    :src="lightbox.url"
                    alt=""
                    class="max-h-[75dvh] w-full rounded-lg object-contain"
                />
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
