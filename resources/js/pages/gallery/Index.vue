<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Check,
    Download,
    FolderPlus,
    Image as ImageIcon,
    Link2,
    Lock,
    MapPin,
    Play,
    Star,
    Tag,
    Trash2,
    Upload,
    X,
    SlidersHorizontal,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AlbumPrivacyDialog from '@/components/gallery/AlbumPrivacyDialog.vue';
import MediaLightbox from '@/components/gallery/MediaLightbox.vue';
import ShareDialog from '@/components/gallery/ShareDialog.vue';
import TagManager from '@/components/gallery/TagManager.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useConfirm } from '@/composables/useConfirm';
import { useGalleryUpload } from '@/composables/useGalleryUpload';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';
import type {
    Album,
    GalleryFilters,
    GalleryMember,
    GalleryPerson,
    GalleryPet,
    GalleryShareInfo,
    GalleryTagInfo,
    MediaItem,
} from '@/types/gallery';

const { confirm: ask } = useConfirm();

const props = defineProps<{
    items: MediaItem[];
    total: number;
    hasMore: boolean;
    filters: GalleryFilters;
    albums: Album[];
    tags: GalleryTagInfo[];
    members: GalleryMember[];
    people: GalleryPerson[];
    pets: GalleryPet[];
    counts: { total: number; unsorted: number; favorites: number };
    shares: GalleryShareInfo[];
    limits: { maxBytes: number };
    can: { upload: boolean; edit: boolean; delete: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Gallery' }];

// ── Filters (kept in the URL through Inertia, so views are shareable) ──────────────
const search = ref(props.filters.q ?? '');
// Secondary filters (favorites, person, location, dates) live in a panel that opens by itself
// when one of them is active, so the toolbar stays calm the rest of the time.
const secondaryCount = computed(
    () =>
        (props.filters.favorites ? 1 : 0) +
        (props.filters.person || props.filters.guest || props.filters.pet
            ? 1
            : 0) +
        (props.filters.located ? 1 : 0) +
        (props.filters.from ? 1 : 0) +
        (props.filters.to ? 1 : 0),
);
const showFilters = ref(secondaryCount.value > 0);
const PARTIAL = [
    'items',
    'total',
    'hasMore',
    'filters',
    'albums',
    'tags',
    'counts',
    'shares',
];

function buildQuery(f: GalleryFilters): Record<string, string | number> {
    const query: Record<string, string | number> = {};
    if (f.album) query.album = f.album;
    if (f.type) query.type = f.type;
    if (f.tags.length) {
        query.tags = f.tags.join(',');
        if (f.tag_mode === 'all') query.tag_mode = 'all';
    }
    if (f.event) query.event = f.event;
    if (f.recipe) query.recipe = f.recipe;
    if (f.located) query.located = 1;
    if (f.person) query.person = f.person;
    if (f.guest) query.guest = f.guest;
    if (f.pet) query.pet = f.pet;
    if (f.favorites) query.favorites = 1;
    if (f.from) query.from = f.from;
    if (f.to) query.to = f.to;
    if (f.q) query.q = f.q;
    if (f.sort && f.sort !== 'taken_desc') query.sort = f.sort;

    return query;
}

function visit(next: Partial<GalleryFilters>) {
    router.get('/gallery', buildQuery({ ...props.filters, ...next }), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: PARTIAL,
    });
}

let searchTimer: ReturnType<typeof setTimeout> | null = null;
watch(search, (v) => {
    if (searchTimer) clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        if ((v || null) !== props.filters.q) visit({ q: v || null });
    }, 350);
});

const filtersActive = computed(
    () =>
        !!(
            props.filters.type ||
            props.filters.tags.length ||
            props.filters.event ||
            props.filters.recipe ||
            props.filters.located ||
            props.filters.person ||
            props.filters.guest ||
            props.filters.pet ||
            props.filters.favorites ||
            props.filters.from ||
            props.filters.to ||
            props.filters.q
        ),
);
function clearFilters() {
    search.value = '';
    visit({
        type: null,
        tags: [],
        tag_mode: 'any',
        event: null,
        recipe: null,
        located: false,
        person: null,
        guest: null,
        pet: null,
        favorites: false,
        from: null,
        to: null,
        q: null,
    });
}

// ── Items & infinite scroll ──────────────────────────────────────────────────────────
const items = ref<MediaItem[]>([...props.items]);
const page = ref(1);
const more = ref(props.hasMore);
const loading = ref(false);

watch(
    () => props.items,
    (v) => {
        items.value = [...v];
        page.value = 1;
        more.value = props.hasMore;
    },
);

function queryString(): string {
    const q = new URLSearchParams(
        Object.entries(buildQuery(props.filters)).map(([k, v]) => [
            k,
            String(v),
        ]),
    );
    q.set('sort', props.filters.sort);

    return q.toString();
}

async function loadMore() {
    if (loading.value || !more.value) return;
    loading.value = true;
    try {
        const res = await fetch(
            `/gallery/items?${queryString()}&page=${page.value + 1}`,
            { headers: { Accept: 'application/json' } },
        );
        if (res.ok) {
            const data = (await res.json()) as {
                items: MediaItem[];
                hasMore: boolean;
            };
            const seen = new Set(items.value.map((i) => i.id));
            items.value.push(...data.items.filter((i) => !seen.has(i.id)));
            page.value++;
            more.value = data.hasMore;
        }
    } finally {
        loading.value = false;
    }
}

const sentinel = ref<HTMLElement | null>(null);
let observer: IntersectionObserver | null = null;
onMounted(() => {
    observer = new IntersectionObserver(
        (entries) => entries[0].isIntersecting && loadMore(),
        { rootMargin: '600px' },
    );
    if (sentinel.value) observer.observe(sentinel.value);
});
onBeforeUnmount(() => observer?.disconnect());

const manual = computed(
    () =>
        props.filters.sort === 'manual' &&
        !!props.filters.album &&
        props.can.edit,
);
// Reordering needs the whole album in view.
watch([manual, more], () => manual.value && more.value && loadMore(), {
    immediate: true,
});

// ── Layout ───────────────────────────────────────────────────────────────────────────
const density = ref<'sm' | 'md' | 'lg'>('md');
try {
    const saved = localStorage.getItem('gallery-density');
    if (saved === 'sm' || saved === 'md' || saved === 'lg')
        density.value = saved;
} catch {
    /* storage unavailable */
}
function setDensity(d: 'sm' | 'md' | 'lg') {
    density.value = d;
    try {
        localStorage.setItem('gallery-density', d);
    } catch {
        /* ignore */
    }
}
const gridClass = computed(
    () =>
        ({
            sm: 'grid-cols-4 sm:grid-cols-6 lg:grid-cols-8',
            md: 'grid-cols-3 sm:grid-cols-4 lg:grid-cols-6',
            lg: 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4',
        })[density.value],
);

const groups = computed(() => {
    if (!props.filters.sort.startsWith('taken')) {
        return [{ label: '', items: items.value }];
    }
    const out: { label: string; items: MediaItem[] }[] = [];
    for (const i of items.value) {
        const label = i.taken_at
            ? new Date(i.taken_at).toLocaleDateString(undefined, {
                  month: 'long',
                  year: 'numeric',
              })
            : 'Undated';
        const last = out[out.length - 1];
        if (last && last.label === label) last.items.push(i);
        else out.push({ label, items: [i] });
    }

    return out;
});

const prettyDuration = (s: number | null) =>
    s === null
        ? ''
        : `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;

// ── Selection ────────────────────────────────────────────────────────────────────────
const selected = ref<Set<number>>(new Set());
const selecting = ref(false);
let lastPicked: number | null = null;
const selectMode = computed(() => selecting.value || selected.value.size > 0);

function toggle(id: number, shift = false) {
    const next = new Set(selected.value);
    if (shift && lastPicked !== null) {
        const ids = items.value.map((i) => i.id);
        const [a, b] = [ids.indexOf(lastPicked), ids.indexOf(id)].sort(
            (x, y) => x - y,
        );
        ids.slice(a, b + 1).forEach((i) => next.add(i));
    } else if (next.has(id)) next.delete(id);
    else next.add(id);
    lastPicked = id;
    selected.value = next;
}
const clearSelection = () => {
    selected.value = new Set();
    selecting.value = false;
    lastPicked = null;
};
const selectAll = () =>
    (selected.value = new Set(items.value.map((i) => i.id)));

function onTile(item: MediaItem, e: MouseEvent) {
    if (selectMode.value) toggle(item.id, e.shiftKey);
    else openIndex.value = items.value.findIndex((i) => i.id === item.id);
}

// ── Actions ──────────────────────────────────────────────────────────────────────────
const error = ref<string | null>(null);
const refresh = () => router.reload({ only: PARTIAL });

async function bulk(
    action: string,
    extra: Record<string, unknown> = {},
    ids?: number[],
) {
    const list = ids ?? [...selected.value];
    if (!list.length) return false;
    error.value = null;
    const res = await api('POST', '/gallery/bulk', {
        ids: list,
        action,
        ...extra,
    });
    if (!res.ok) {
        error.value = res.message ?? 'That did not work.';
        return false;
    }
    refresh();
    return true;
}

async function moveTo(albumId: number | null, ids?: number[]) {
    if (await bulk('move', { album_id: albumId }, ids)) clearSelection();
}
async function favoriteSelected() {
    const all = [...selected.value].every(
        (id) => items.value.find((i) => i.id === id)?.is_favorite,
    );
    await bulk('favorite', { value: !all });
}
async function deleteSelected() {
    const n = selected.value.size;
    if (!(await ask(`Delete ${n} item${n === 1 ? '' : 's'} permanently?`)))
        return;
    if (await bulk('delete')) clearSelection();
}

const tagging = ref(false);
const tagDraft = ref('');
async function tagSelected() {
    const name = tagDraft.value.trim();
    if (!name) return;
    if (await bulk('tag_add', { tags: [name] })) {
        tagDraft.value = '';
        tagging.value = false;
    }
}
function filterPerson(e: Event) {
    const [kind, raw] = (e.target as HTMLSelectElement).value.split(':');
    const id = Number(raw) || null;
    visit({
        person: kind === 'm' ? id : null,
        guest: kind === 'g' ? id : null,
        pet: kind === 'p' ? id : null,
    });
}
async function peopleSelected(e: Event) {
    const el = e.target as HTMLSelectElement;
    const [kind, raw] = el.value.split(':');
    const id = Number(raw);
    el.value = '';
    if (!id) return;
    await bulk(
        'people_add',
        kind === 'g'
            ? { person_ids: [id] }
            : kind === 'p'
              ? { pet_ids: [id] }
              : { member_ids: [id] },
    );
}

// ── Lightbox ─────────────────────────────────────────────────────────────────────────
const openIndex = ref<number | null>(null);

async function patchItem(id: number, changes: Record<string, unknown>) {
    const item = items.value.find((i) => i.id === id);
    if (item) Object.assign(item, changes); // optimistic
    const res = await api('PATCH', `/gallery/items/${id}`, changes);
    if (res.ok) refresh();
    else {
        error.value = res.message ?? 'Could not save that change.';
        refresh();
    }
}
async function removeItem(id: number) {
    if (!(await ask('Delete this item permanently?'))) return;
    if (
        (
            await api('DELETE', `/gallery/items/${id}`, undefined, {
                toast: 'Deleted',
            })
        ).ok
    ) {
        const idx = items.value.findIndex((i) => i.id === id);
        items.value.splice(idx, 1);
        if (!items.value.length) openIndex.value = null;
        else if (openIndex.value !== null)
            openIndex.value = Math.min(openIndex.value, items.value.length - 1);
        refresh();
    }
}
async function setCover(id: number) {
    const item = items.value.find((i) => i.id === id);
    if (item?.album_id) {
        await api('PATCH', `/gallery/albums/${item.album_id}`, {
            cover_item_id: id,
        });
        refresh();
    }
}

// ── Tags, sharing, slideshow, downloads, auto-albums ────────────────────────────────
const tagManager = ref(false);
const shareOpen = ref(false);
const shareAlbumMode = ref(false);
const slideshow = ref(false);
const tagSuggestions = computed(() => props.tags.map((t) => t.name));

function toggleTagFilter(id: number) {
    const next = props.filters.tags.includes(id)
        ? props.filters.tags.filter((t) => t !== id)
        : [...props.filters.tags, id];
    visit({ tags: next });
}
function openShare(album: boolean) {
    shareAlbumMode.value = album;
    shareOpen.value = true;
}
function startShow() {
    slideshow.value = true;
    openIndex.value = 0;
}
function downloadSelected() {
    const ids = [...selected.value];
    if (!ids.length) return;
    window.location.href = `/gallery/download?${ids.map((i) => `ids[]=${i}`).join('&')}`;
}
const autoMessage = ref<string | null>(null);
async function autoAlbums() {
    if (
        !(await ask(
            'File every unsorted photo and video into an album for the month it was taken?',
        ))
    )
        return;
    const res = await api<{ albums_created: number; items_moved: number }>(
        'POST',
        '/gallery/auto-albums',
    );
    if (res.ok && res.data) {
        autoMessage.value = `Filed ${res.data.items_moved} item${res.data.items_moved === 1 ? '' : 's'} into ${res.data.albums_created} new album${res.data.albums_created === 1 ? '' : 's'}.`;
        refresh();
    }
}

// ── Albums ───────────────────────────────────────────────────────────────────────────
const newAlbum = ref(false);
const albumName = ref('');
const privacyOpen = ref(false);
const renaming = ref(false);
const renameDraft = ref('');
const currentAlbum = computed(() =>
    props.albums.find((a) => String(a.id) === props.filters.album),
);

async function createAlbum() {
    const name = albumName.value.trim();
    if (!name) return;
    const res = await api<{ id: number }>('POST', '/gallery/albums', { name });
    if (res.ok && res.data) {
        albumName.value = '';
        newAlbum.value = false;
        visit({ album: String(res.data.id) });
    }
}
async function renameAlbum() {
    const name = renameDraft.value.trim();
    if (name && currentAlbum.value) {
        await api('PATCH', `/gallery/albums/${currentAlbum.value.id}`, {
            name,
        });
        refresh();
    }
    renaming.value = false;
}
async function deleteAlbum() {
    const a = currentAlbum.value;
    if (
        !a ||
        !(await ask(
            `Delete the album "${a.name}"? Its photos are kept in Unsorted.`,
        ))
    )
        return;
    if (
        (
            await api('DELETE', `/gallery/albums/${a.id}`, undefined, {
                toast: 'Deleted',
            })
        ).ok
    )
        visit({ album: null });
}

// ── Drag & drop (files in, items onto albums, reorder within an album) ──────────────
const GALLERY_IDS = 'application/x-gallery-ids';
const GALLERY_ALBUM = 'application/x-gallery-album';
const dropAlbum = ref<string | null>(null);
const draggingFiles = ref(false);
const dragOverItem = ref<number | null>(null);
let dragDepth = 0;

function onItemDragStart(item: MediaItem, e: DragEvent) {
    const ids = selected.value.has(item.id) ? [...selected.value] : [item.id];
    e.dataTransfer?.setData(GALLERY_IDS, JSON.stringify(ids));
    if (e.dataTransfer) e.dataTransfer.effectAllowed = 'move';
}
const hasType = (e: DragEvent, t: string) =>
    !!e.dataTransfer?.types.includes(t);

function albumDragOver(key: string, e: DragEvent) {
    if (hasType(e, GALLERY_IDS) || hasType(e, GALLERY_ALBUM)) {
        e.preventDefault();
        dropAlbum.value = key;
    }
}
async function albumDrop(target: Album | null, e: DragEvent) {
    dropAlbum.value = null;
    if (hasType(e, GALLERY_ALBUM) && target) {
        e.preventDefault();
        const from = Number(e.dataTransfer?.getData(GALLERY_ALBUM));
        const ids = props.albums.map((a) => a.id).filter((id) => id !== from);
        ids.splice(ids.indexOf(target.id), 0, from);
        await api('POST', '/gallery/albums/reorder', { ids });
        refresh();
    } else if (hasType(e, GALLERY_IDS) && props.can.edit) {
        e.preventDefault();
        const ids = JSON.parse(
            e.dataTransfer?.getData(GALLERY_IDS) ?? '[]',
        ) as number[];
        await moveTo(target?.id ?? null, ids);
    }
}

async function itemDrop(target: MediaItem, e: DragEvent) {
    dragOverItem.value = null;
    if (!manual.value || !hasType(e, GALLERY_IDS)) return;
    e.preventDefault();
    const moving = (
        JSON.parse(e.dataTransfer?.getData(GALLERY_IDS) ?? '[]') as number[]
    ).filter((id) => id !== target.id);
    if (!moving.length) return;
    const rest = items.value.filter((i) => !moving.includes(i.id));
    const movedItems = items.value.filter((i) => moving.includes(i.id));
    rest.splice(
        rest.findIndex((i) => i.id === target.id),
        0,
        ...movedItems,
    );
    items.value = rest;
    await api('POST', '/gallery/reorder', {
        album_id: Number(props.filters.album),
        ids: rest.map((i) => i.id),
    });
}

function pageDragEnter(e: DragEvent) {
    if (hasType(e, 'Files')) {
        dragDepth++;
        draggingFiles.value = true;
    }
}
function pageDragLeave(e: DragEvent) {
    if (hasType(e, 'Files') && --dragDepth <= 0) {
        dragDepth = 0;
        draggingFiles.value = false;
    }
}
function pageDrop(e: DragEvent) {
    if (!hasType(e, 'Files')) return;
    e.preventDefault();
    dragDepth = 0;
    draggingFiles.value = false;
    if (props.can.upload && e.dataTransfer?.files.length)
        upload.add(e.dataTransfer.files);
}

// ── Uploads ──────────────────────────────────────────────────────────────────────────
let refreshTimer: ReturnType<typeof setTimeout> | null = null;
const upload = useGalleryUpload({
    albumId: () => (currentAlbum.value ? currentAlbum.value.id : null),
    maxBytes: props.limits.maxBytes,
    onItemDone: () => {
        if (refreshTimer) return;
        refreshTimer = setTimeout(() => {
            refreshTimer = null;
            refresh();
        }, 1500);
    },
    onFinished: refresh,
});
const fileInput = ref<HTMLInputElement | null>(null);
function picked(e: Event) {
    const el = e.target as HTMLInputElement;
    if (el.files?.length) upload.add(el.files);
    el.value = '';
}
// Photos shared from the phone's Share sheet arrive via the service worker
// (public/push-sw.js), which parks them in a cache and sends us here with ?shared=N.
onMounted(async () => {
    if (!new URLSearchParams(window.location.search).has('shared')) return;
    window.history.replaceState({}, '', window.location.pathname);
    if (!props.can.upload || !('caches' in window)) return;
    try {
        const cache = await caches.open('share-target');
        const files: File[] = [];
        for (const req of await cache.keys()) {
            const res = await cache.match(req);
            if (!res) continue;
            const blob = await res.blob();
            files.push(
                new File(
                    [blob],
                    decodeURIComponent(
                        res.headers.get('X-Filename') ?? 'shared',
                    ),
                    { type: blob.type, lastModified: Date.now() },
                ),
            );
            await cache.delete(req);
        }
        if (files.length) upload.add(files);
    } catch {
        /* nothing to import */
    }
});

const activeUploads = computed(
    () =>
        upload.jobs.filter((j) =>
            ['queued', 'preparing', 'uploading'].includes(j.status),
        ).length,
);

const SORTS = [
    ['taken_desc', 'Newest first'],
    ['taken_asc', 'Oldest first'],
    ['added_desc', 'Recently added'],
    ['name_asc', 'Name'],
    ['size_desc', 'Largest'],
];
</script>

<template>
    <Head title="Gallery" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="relative flex w-full flex-col gap-4 p-4"
            @dragenter="pageDragEnter"
            @dragleave="pageDragLeave"
            @dragover.prevent
            @drop="pageDrop"
        >
            <div
                v-if="draggingFiles && can.upload"
                class="pointer-events-none fixed inset-0 z-40 flex items-center justify-center bg-primary/10 text-lg font-medium"
            >
                <div
                    class="rounded-xl border-2 border-dashed border-primary bg-background/90 px-8 py-6"
                >
                    Drop to upload{{
                        currentAlbum ? ` to “${currentAlbum.name}”` : ''
                    }}
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Gallery
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        {{ total.toLocaleString() }}
                        {{ total === 1 ? 'item' : 'items' }}
                        <template v-if="filtersActive || filters.album">
                            shown</template
                        >
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <Button
                        v-if="can.edit && items.length"
                        size="sm"
                        :variant="selectMode ? 'secondary' : 'outline'"
                        @click="
                            selectMode ? clearSelection() : (selecting = true)
                        "
                    >
                        <Check class="size-4" />
                        {{ selectMode ? 'Done' : 'Select' }}
                    </Button>
                    <Button
                        v-if="items.length"
                        size="sm"
                        variant="outline"
                        @click="startShow"
                    >
                        <Play class="size-4" /> Slideshow
                    </Button>
                    <Button
                        v-if="can.upload"
                        size="sm"
                        @click="fileInput?.click()"
                    >
                        <Upload class="size-4" /> Upload
                    </Button>
                    <input
                        ref="fileInput"
                        type="file"
                        multiple
                        accept="image/*,video/*,.heic,.heif,.mov"
                        class="sr-only"
                        tabindex="-1"
                        aria-label="Choose photos and videos"
                        @change="picked"
                    />
                </div>
            </div>

            <!-- Albums: a strip on phones, drop targets everywhere -->
            <nav
                aria-label="Albums"
                class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1"
            >
                <button
                    type="button"
                    class="flex shrink-0 items-center gap-2 rounded-lg border px-3 py-2 text-sm transition-colors"
                    :class="[
                        !filters.album
                            ? 'border-primary bg-primary/10 font-medium'
                            : 'hover:bg-muted',
                        dropAlbum === 'all' ? 'ring-2 ring-primary' : '',
                    ]"
                    :aria-current="!filters.album ? 'page' : undefined"
                    @click="visit({ album: null })"
                >
                    All
                    <span class="text-muted-foreground">{{
                        counts.total
                    }}</span>
                </button>
                <button
                    type="button"
                    class="flex shrink-0 items-center gap-2 rounded-lg border px-3 py-2 text-sm transition-colors"
                    :class="[
                        filters.album === 'none'
                            ? 'border-primary bg-primary/10 font-medium'
                            : 'hover:bg-muted',
                        dropAlbum === 'none' ? 'ring-2 ring-primary' : '',
                    ]"
                    :aria-current="
                        filters.album === 'none' ? 'page' : undefined
                    "
                    @click="visit({ album: 'none' })"
                    @dragover="albumDragOver('none', $event)"
                    @dragleave="dropAlbum = null"
                    @drop="albumDrop(null, $event)"
                >
                    Unsorted
                    <span class="text-muted-foreground">{{
                        counts.unsorted
                    }}</span>
                </button>
                <button
                    v-for="a in albums"
                    :key="a.id"
                    type="button"
                    class="flex shrink-0 items-center gap-2 rounded-lg border py-1.5 pr-3 pl-1.5 text-sm transition-colors"
                    :class="[
                        filters.album === String(a.id)
                            ? 'border-primary bg-primary/10 font-medium'
                            : 'hover:bg-muted',
                        dropAlbum === String(a.id) ? 'ring-2 ring-primary' : '',
                    ]"
                    :aria-current="
                        filters.album === String(a.id) ? 'page' : undefined
                    "
                    :draggable="can.edit"
                    @click="visit({ album: String(a.id) })"
                    @dragstart="
                        $event.dataTransfer?.setData(
                            GALLERY_ALBUM,
                            String(a.id),
                        )
                    "
                    @dragover="albumDragOver(String(a.id), $event)"
                    @dragleave="dropAlbum = null"
                    @drop="albumDrop(a, $event)"
                >
                    <img
                        v-if="a.cover_url"
                        :src="a.cover_url"
                        alt=""
                        class="size-8 rounded object-cover"
                        loading="lazy"
                    />
                    <span
                        v-else
                        class="flex size-8 items-center justify-center rounded bg-muted"
                    >
                        <ImageIcon class="size-4 text-muted-foreground" />
                    </span>
                    {{ a.name }}
                    <Lock
                        v-if="a.restricted"
                        class="size-3.5 text-muted-foreground"
                        aria-label="Private album"
                    />
                    <span class="text-muted-foreground">{{ a.count }}</span>
                </button>
                <template v-if="can.edit">
                    <form
                        v-if="newAlbum"
                        class="flex shrink-0 items-center gap-1"
                        @submit.prevent="createAlbum"
                    >
                        <Input
                            v-model="albumName"
                            class="h-9 w-40"
                            maxlength="80"
                            placeholder="Album name"
                            aria-label="New album name"
                            autofocus
                        />
                        <Button type="submit" size="sm">Add</Button>
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            aria-label="Cancel"
                            @click="newAlbum = false"
                        >
                            <X class="size-4" />
                        </Button>
                    </form>
                    <Button
                        v-else
                        variant="outline"
                        size="sm"
                        class="shrink-0"
                        @click="newAlbum = true"
                    >
                        <FolderPlus class="size-4" /> New album
                    </Button>
                </template>
            </nav>

            <div
                v-if="currentAlbum && can.edit"
                class="flex flex-wrap items-center gap-2 text-sm"
            >
                <form
                    v-if="renaming"
                    class="flex items-center gap-1"
                    @submit.prevent="renameAlbum"
                >
                    <Input
                        v-model="renameDraft"
                        class="h-8 w-48"
                        maxlength="80"
                        aria-label="Album name"
                        autofocus
                    />
                    <Button type="submit" size="sm">Save</Button>
                </form>
                <template v-else>
                    <Button
                        variant="ghost"
                        size="sm"
                        @click="
                            ((renameDraft = currentAlbum.name),
                            (renaming = true))
                        "
                        >Rename album</Button
                    >
                    <Button
                        v-if="currentAlbum.can_manage_privacy"
                        variant="ghost"
                        size="sm"
                        @click="privacyOpen = true"
                    >
                        <Lock class="size-4" />
                        {{ currentAlbum.restricted ? 'Private' : 'Privacy' }}
                    </Button>
                    <Button variant="ghost" size="sm" @click="openShare(true)">
                        <Link2 class="size-4" /> Share
                    </Button>
                    <Button
                        as="a"
                        variant="ghost"
                        size="sm"
                        :href="`/gallery/download?album=${currentAlbum.id}`"
                    >
                        <Download class="size-4" /> Download zip
                    </Button>
                    <Button
                        v-if="can.delete"
                        variant="ghost"
                        size="sm"
                        class="text-muted-foreground hover:text-destructive"
                        @click="deleteAlbum"
                        >Delete album</Button
                    >
                </template>
                <span v-if="manual" class="text-muted-foreground"
                    >Drag photos to reorder.</span
                >
            </div>

            <!-- Filters -->
            <div class="flex flex-wrap items-center gap-2">
                <Input
                    v-model="search"
                    type="search"
                    class="h-9 w-full sm:w-56"
                    placeholder="Search captions & names"
                    aria-label="Search the gallery"
                />
                <div
                    class="flex rounded-md border"
                    role="group"
                    aria-label="Type"
                >
                    <button
                        v-for="[value, label] in [
                            [null, 'All'],
                            ['image', 'Photos'],
                            ['video', 'Videos'],
                        ]"
                        :key="String(value)"
                        type="button"
                        class="px-3 py-1.5 text-sm first:rounded-l-md last:rounded-r-md"
                        :class="
                            filters.type === value
                                ? 'bg-primary text-primary-foreground'
                                : 'hover:bg-muted'
                        "
                        :aria-pressed="filters.type === value"
                        @click="
                            visit({ type: value as 'image' | 'video' | null })
                        "
                    >
                        {{ label }}
                    </button>
                </div>
                <Button
                    size="sm"
                    variant="outline"
                    :aria-expanded="showFilters"
                    aria-controls="gallery-filter-panel"
                    @click="showFilters = !showFilters"
                >
                    <SlidersHorizontal class="size-4" />
                    Filters
                    <span
                        v-if="secondaryCount"
                        class="ml-1 rounded-full bg-primary px-1.5 text-xs text-primary-foreground"
                        >{{ secondaryCount }}</span
                    >
                </Button>
                <select
                    :value="filters.sort"
                    class="h-9 rounded-md border bg-background px-2 text-sm"
                    aria-label="Sort by"
                    @change="
                        visit({
                            sort: ($event.target as HTMLSelectElement).value,
                        })
                    "
                >
                    <option v-for="[v, l] in SORTS" :key="v" :value="v">
                        {{ l }}
                    </option>
                    <option v-if="filters.album && can.edit" value="manual">
                        My order (drag)
                    </option>
                </select>
                <div
                    class="ml-auto flex rounded-md border"
                    role="group"
                    aria-label="Thumbnail size"
                >
                    <button
                        v-for="[d, l] in [
                            ['sm', 'S'],
                            ['md', 'M'],
                            ['lg', 'L'],
                        ]"
                        :key="d"
                        type="button"
                        class="w-8 py-1.5 text-sm first:rounded-l-md last:rounded-r-md"
                        :class="
                            density === d
                                ? 'bg-primary text-primary-foreground'
                                : 'hover:bg-muted'
                        "
                        :aria-pressed="density === d"
                        :aria-label="`Thumbnail size ${l}`"
                        @click="setDensity(d as 'sm' | 'md' | 'lg')"
                    >
                        {{ l }}
                    </button>
                </div>
                <Button
                    v-if="filtersActive"
                    variant="ghost"
                    size="sm"
                    @click="clearFilters"
                    >Clear filters</Button
                >
            </div>

            <div
                v-if="showFilters"
                id="gallery-filter-panel"
                class="flex flex-wrap items-center gap-2 rounded-lg border bg-muted/30 p-2"
            >
                <Button
                    size="sm"
                    :variant="filters.favorites ? 'default' : 'outline'"
                    :aria-pressed="filters.favorites"
                    @click="visit({ favorites: !filters.favorites })"
                >
                    <Star class="size-4" /> Favorites
                </Button>
                <select
                    v-if="members.length || people.length || pets.length"
                    :value="
                        filters.person
                            ? `m:${filters.person}`
                            : filters.guest
                              ? `g:${filters.guest}`
                              : filters.pet
                                ? `p:${filters.pet}`
                                : ''
                    "
                    class="h-9 rounded-md border bg-background px-2 text-sm"
                    aria-label="Filter by person"
                    @change="filterPerson"
                >
                    <option value="">Everyone</option>
                    <optgroup v-if="members.length" label="Family">
                        <option
                            v-for="m in members"
                            :key="`m${m.id}`"
                            :value="`m:${m.id}`"
                        >
                            {{ m.name }}
                        </option>
                    </optgroup>
                    <optgroup v-if="people.length" label="Friends & others">
                        <option
                            v-for="p in people"
                            :key="`g${p.id}`"
                            :value="`g:${p.id}`"
                        >
                            {{ p.name }} ({{ p.count }})
                        </option>
                    </optgroup>
                    <optgroup v-if="pets.length" label="Pets">
                        <option
                            v-for="pt in pets"
                            :key="`p${pt.id}`"
                            :value="`p:${pt.id}`"
                        >
                            {{ pt.name }}
                        </option>
                    </optgroup>
                </select>
                <Button
                    size="sm"
                    :variant="filters.located ? 'default' : 'outline'"
                    :aria-pressed="filters.located"
                    @click="visit({ located: !filters.located })"
                >
                    <MapPin class="size-4" /> Has location
                </Button>
                <div class="flex flex-wrap items-center gap-2">
                    <label
                        class="flex items-center gap-1 text-sm text-muted-foreground"
                    >
                        From
                        <input
                            type="date"
                            :value="filters.from ?? ''"
                            class="h-9 rounded-md border bg-background px-2 text-foreground"
                            @change="
                                visit({
                                    from:
                                        ($event.target as HTMLInputElement)
                                            .value || null,
                                })
                            "
                        />
                    </label>
                    <label
                        class="flex items-center gap-1 text-sm text-muted-foreground"
                    >
                        To
                        <input
                            type="date"
                            :value="filters.to ?? ''"
                            class="h-9 rounded-md border bg-background px-2 text-foreground"
                            @change="
                                visit({
                                    to:
                                        ($event.target as HTMLInputElement)
                                            .value || null,
                                })
                            "
                        />
                    </label>
                </div>
            </div>

            <!-- Tags: click to filter, several at once -->
            <div
                v-if="tags.length || filters.event || filters.recipe"
                class="flex flex-wrap items-center gap-1.5"
                aria-label="Tags"
            >
                <button
                    v-for="t in tags"
                    :key="t.id"
                    type="button"
                    class="rounded-full border px-2.5 py-0.5 text-sm transition-colors"
                    :class="
                        filters.tags.includes(t.id)
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'hover:bg-muted'
                    "
                    :aria-pressed="filters.tags.includes(t.id)"
                    @click="toggleTagFilter(t.id)"
                >
                    {{ t.name }} <span class="opacity-80">{{ t.count }}</span>
                </button>
                <div
                    v-if="filters.tags.length > 1"
                    class="flex rounded-md border text-xs"
                    role="group"
                    aria-label="Match"
                >
                    <button
                        v-for="[mode, label] in [
                            ['any', 'Any of these'],
                            ['all', 'All of these'],
                        ]"
                        :key="mode"
                        type="button"
                        class="px-2 py-1 first:rounded-l-md last:rounded-r-md"
                        :class="
                            filters.tag_mode === mode
                                ? 'bg-primary text-primary-foreground'
                                : 'hover:bg-muted'
                        "
                        :aria-pressed="filters.tag_mode === mode"
                        @click="visit({ tag_mode: mode as 'any' | 'all' })"
                    >
                        {{ label }}
                    </button>
                </div>
                <Button
                    v-if="can.edit && tags.length"
                    variant="ghost"
                    size="sm"
                    class="h-7"
                    @click="tagManager = true"
                >
                    <Tag class="size-3.5" /> Manage tags
                </Button>
                <span
                    v-if="filters.event"
                    class="flex items-center gap-1 rounded-full bg-muted px-2.5 py-0.5 text-sm"
                >
                    Linked to an event
                    <button
                        type="button"
                        class="rounded-full p-0.5 hover:bg-background"
                        aria-label="Clear event filter"
                        @click="visit({ event: null })"
                    >
                        <X class="size-3" />
                    </button>
                </span>
                <span
                    v-if="filters.recipe"
                    class="flex items-center gap-1 rounded-full bg-muted px-2.5 py-0.5 text-sm"
                >
                    Linked to a recipe
                    <button
                        type="button"
                        class="rounded-full p-0.5 hover:bg-background"
                        aria-label="Clear recipe filter"
                        @click="visit({ recipe: null })"
                    >
                        <X class="size-3" />
                    </button>
                </span>
            </div>

            <!-- Selection toolbar -->
            <div
                v-if="selectMode"
                class="sticky top-0 z-30 flex flex-wrap items-center gap-2 rounded-lg border bg-background p-2 shadow-sm"
                role="toolbar"
                aria-label="Selected items"
            >
                <span class="px-1 text-sm font-medium"
                    >{{ selected.size }} selected</span
                >
                <Button variant="ghost" size="sm" @click="selectAll"
                    >Select all</Button
                >
                <select
                    class="h-9 rounded-md border bg-background px-2 text-sm"
                    aria-label="Move selected to album"
                    :disabled="!selected.size"
                    @change="
                        moveTo(
                            ($event.target as HTMLSelectElement).value ===
                                'none'
                                ? null
                                : Number(
                                      ($event.target as HTMLSelectElement)
                                          .value,
                                  ),
                        );
                        ($event.target as HTMLSelectElement).value = '';
                    "
                >
                    <option value="">Move to…</option>
                    <option value="none">Unsorted</option>
                    <option v-for="a in albums" :key="a.id" :value="a.id">
                        {{ a.name }}
                    </option>
                </select>
                <form
                    v-if="tagging"
                    class="flex items-center gap-1"
                    @submit.prevent="tagSelected"
                >
                    <Input
                        v-model="tagDraft"
                        class="h-9 w-36"
                        maxlength="40"
                        placeholder="Tag name"
                        aria-label="Tag to add"
                        autofocus
                    />
                    <Button type="submit" size="sm">Add</Button>
                </form>
                <Button
                    v-else
                    variant="outline"
                    size="sm"
                    :disabled="!selected.size"
                    @click="tagging = true"
                >
                    <Tag class="size-4" /> Tag
                </Button>
                <select
                    v-if="members.length || people.length || pets.length"
                    class="h-9 rounded-md border bg-background px-2 text-sm"
                    aria-label="Mark who is in the selected items"
                    :disabled="!selected.size"
                    @change="peopleSelected"
                >
                    <option value="">Who's in it…</option>
                    <optgroup v-if="members.length" label="Family">
                        <option
                            v-for="m in members"
                            :key="`m${m.id}`"
                            :value="`m:${m.id}`"
                        >
                            {{ m.name }}
                        </option>
                    </optgroup>
                    <optgroup v-if="people.length" label="Friends & others">
                        <option
                            v-for="p in people"
                            :key="`g${p.id}`"
                            :value="`g:${p.id}`"
                        >
                            {{ p.name }}
                        </option>
                    </optgroup>
                    <optgroup v-if="pets.length" label="Pets">
                        <option
                            v-for="pt in pets"
                            :key="`p${pt.id}`"
                            :value="`p:${pt.id}`"
                        >
                            {{ pt.name }}
                        </option>
                    </optgroup>
                </select>
                <Button
                    v-if="can.edit"
                    variant="outline"
                    size="sm"
                    :disabled="!selected.size"
                    @click="openShare(false)"
                >
                    <Link2 class="size-4" /> Share
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="!selected.size"
                    @click="downloadSelected"
                >
                    <Download class="size-4" /> Download
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="!selected.size"
                    @click="favoriteSelected"
                >
                    <Star class="size-4" /> Favorite
                </Button>
                <Button
                    v-if="can.delete"
                    variant="outline"
                    size="sm"
                    class="text-destructive"
                    :disabled="!selected.size"
                    @click="deleteSelected"
                >
                    <Trash2 class="size-4" /> Delete
                </Button>
                <Button
                    variant="ghost"
                    size="icon"
                    class="ml-auto"
                    aria-label="Clear selection"
                    @click="clearSelection"
                >
                    <X class="size-4" />
                </Button>
            </div>
            <p v-if="error" class="text-sm text-destructive" role="alert">
                {{ error }}
            </p>
            <p
                v-if="selectMode && can.edit"
                class="-mt-2 text-xs text-muted-foreground"
            >
                Tip: shift-click to select a range, or drag selected photos onto
                an album above.
            </p>

            <div
                v-if="can.edit"
                class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm"
            >
                <Button
                    v-if="counts.unsorted > 0 && !filters.album"
                    variant="ghost"
                    size="sm"
                    class="h-7"
                    @click="autoAlbums"
                >
                    Auto-sort {{ counts.unsorted }} unsorted into monthly albums
                </Button>
                <Button
                    v-else-if="filters.album === 'none' && counts.unsorted > 0"
                    variant="ghost"
                    size="sm"
                    class="h-7"
                    @click="autoAlbums"
                >
                    Auto-sort into monthly albums
                </Button>
                <Link
                    href="/gallery/people"
                    class="text-muted-foreground underline-offset-2 hover:underline"
                    >People</Link
                >
                <Link
                    href="/gallery/storage"
                    class="text-muted-foreground underline-offset-2 hover:underline"
                    >Storage &amp; large files</Link
                >
                <span
                    v-if="autoMessage"
                    class="text-muted-foreground"
                    role="status"
                    >{{ autoMessage }}</span
                >
            </div>

            <!-- Grid -->
            <div
                v-if="!items.length"
                class="flex flex-col items-center gap-3 rounded-xl border border-dashed py-16 text-center"
            >
                <ImageIcon class="size-10 text-muted-foreground" />
                <p class="font-medium">
                    {{
                        filtersActive || filters.album
                            ? 'Nothing matches these filters'
                            : 'No photos or videos yet'
                    }}
                </p>
                <p class="max-w-sm text-sm text-muted-foreground">
                    <template v-if="filtersActive"
                        >Try clearing a filter.</template
                    >
                    <template v-else-if="can.upload"
                        >Drag files here or use Upload. Originals are stored
                        safely in your private Backblaze bucket.</template
                    >
                </p>
                <Button
                    v-if="filtersActive"
                    variant="outline"
                    size="sm"
                    @click="clearFilters"
                    >Clear filters</Button
                >
                <Button
                    v-else-if="can.upload"
                    size="sm"
                    @click="fileInput?.click()"
                >
                    <Upload class="size-4" /> Upload
                </Button>
            </div>

            <section
                v-for="g in groups"
                :key="g.label"
                class="flex flex-col gap-2"
            >
                <h2
                    v-if="g.label"
                    class="text-sm font-semibold text-muted-foreground"
                >
                    {{ g.label }}
                </h2>
                <div class="grid gap-1.5" :class="gridClass">
                    <div
                        v-for="item in g.items"
                        :key="item.id"
                        class="group relative aspect-square overflow-hidden rounded-md bg-muted"
                        :class="[
                            selected.has(item.id)
                                ? 'ring-4 ring-primary ring-inset'
                                : '',
                            dragOverItem === item.id
                                ? 'outline outline-2 outline-primary'
                                : '',
                        ]"
                        :draggable="can.edit"
                        @dragstart="onItemDragStart(item, $event)"
                        @dragover="
                            manual && hasType($event, GALLERY_IDS)
                                ? ($event.preventDefault(),
                                  (dragOverItem = item.id))
                                : null
                        "
                        @dragleave="dragOverItem = null"
                        @drop="itemDrop(item, $event)"
                    >
                        <button
                            type="button"
                            class="absolute inset-0 block size-full focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary"
                            :aria-label="`${item.type === 'video' ? 'Video' : 'Photo'} ${item.name}${selectMode ? (selected.has(item.id) ? ', selected' : ', not selected') : ''}`"
                            @click="onTile(item, $event)"
                        >
                            <img
                                v-if="item.thumb_url"
                                :src="item.thumb_url"
                                :alt="item.caption ?? ''"
                                class="size-full object-cover"
                                loading="lazy"
                                draggable="false"
                            />
                            <span
                                v-else
                                class="flex size-full items-center justify-center"
                            >
                                <Play
                                    v-if="item.type === 'video'"
                                    class="size-8 text-muted-foreground"
                                />
                                <ImageIcon
                                    v-else
                                    class="size-8 text-muted-foreground"
                                />
                            </span>
                        </button>
                        <span
                            v-if="item.type === 'video'"
                            class="pointer-events-none absolute bottom-1 left-1 flex items-center gap-1 rounded bg-black/70 px-1.5 py-0.5 text-xs text-white"
                        >
                            <Play class="size-3 fill-white" />
                            {{ prettyDuration(item.duration) }}
                        </span>
                        <Star
                            v-if="item.is_favorite"
                            class="pointer-events-none absolute right-1.5 bottom-1.5 size-4 fill-yellow-400 text-yellow-400 drop-shadow"
                        />
                        <button
                            v-if="can.edit"
                            type="button"
                            class="absolute top-1.5 left-1.5 flex size-6 items-center justify-center rounded-full border-2 border-white bg-black/40 text-white transition-opacity focus-visible:opacity-100"
                            :class="
                                selectMode
                                    ? 'opacity-100'
                                    : 'opacity-0 group-hover:opacity-100'
                            "
                            :aria-label="
                                selected.has(item.id)
                                    ? `Deselect ${item.name}`
                                    : `Select ${item.name}`
                            "
                            :aria-pressed="selected.has(item.id)"
                            @click.stop="toggle(item.id, $event.shiftKey)"
                        >
                            <Check
                                v-if="selected.has(item.id)"
                                class="size-4 rounded-full bg-primary p-0.5"
                            />
                        </button>
                    </div>
                </div>
            </section>

            <div ref="sentinel" class="h-8" aria-hidden="true" />
            <p
                v-if="loading"
                class="text-center text-sm text-muted-foreground"
                role="status"
            >
                Loading more…
            </p>
            <p
                v-else-if="!more && items.length > props.items.length"
                class="text-center text-xs text-muted-foreground"
            >
                That's everything.
            </p>
        </div>

        <TagManager
            v-model:open="tagManager"
            :tags="tags"
            :people="people"
            @changed="refresh"
        />
        <AlbumPrivacyDialog
            v-model:open="privacyOpen"
            :album="currentAlbum ?? null"
            :members="members"
            @changed="refresh"
        />
        <ShareDialog
            v-model:open="shareOpen"
            :album-id="shareAlbumMode ? (currentAlbum?.id ?? null) : null"
            :album-name="currentAlbum?.name ?? null"
            :item-ids="shareAlbumMode ? [] : [...selected]"
            :shares="shares"
            @changed="refresh"
        />

        <MediaLightbox
            v-if="openIndex !== null && items[openIndex]"
            v-model:index="openIndex"
            :items="items"
            :albums="albums"
            :members="members"
            :people="people"
            :pets="pets"
            :can-edit="can.edit"
            :can-delete="can.delete"
            :tag-suggestions="tagSuggestions"
            :start-slideshow="slideshow"
            @close="((openIndex = null), (slideshow = false))"
            @patch="patchItem"
            @remove="removeItem"
            @cover="setCover"
            @people-changed="refresh"
        />

        <!-- Upload progress -->
        <div
            v-if="upload.jobs.length"
            class="fixed right-4 bottom-4 z-40 w-80 max-w-[calc(100vw-2rem)] rounded-xl border bg-background p-3 shadow-lg"
            role="status"
            aria-live="polite"
        >
            <div class="mb-2 flex items-center justify-between">
                <p class="text-sm font-medium">
                    {{
                        activeUploads
                            ? `Uploading ${activeUploads} file${activeUploads === 1 ? '' : 's'}…`
                            : 'Uploads finished'
                    }}
                </p>
                <Button
                    variant="ghost"
                    size="icon"
                    class="size-7"
                    aria-label="Dismiss finished uploads"
                    @click="upload.clearFinished()"
                >
                    <X class="size-4" />
                </Button>
            </div>
            <ul class="max-h-48 space-y-1.5 overflow-y-auto">
                <li v-for="j in upload.jobs" :key="j.key" class="text-xs">
                    <div class="flex justify-between gap-2">
                        <span class="truncate">{{ j.name }}</span>
                        <span
                            :class="
                                j.status === 'error'
                                    ? 'text-destructive'
                                    : 'text-muted-foreground'
                            "
                        >
                            {{
                                j.status === 'done'
                                    ? 'Done'
                                    : j.status === 'error'
                                      ? 'Failed'
                                      : j.status === 'skipped'
                                        ? 'Skipped'
                                        : j.status === 'queued'
                                          ? 'Waiting'
                                          : j.status === 'preparing'
                                            ? 'Preparing'
                                            : `${j.progress}%`
                            }}
                        </span>
                    </div>
                    <p v-if="j.error" class="text-destructive">
                        {{ j.error }}
                    </p>
                    <div
                        v-else
                        class="mt-0.5 h-1 overflow-hidden rounded bg-muted"
                        aria-hidden="true"
                    >
                        <div
                            class="h-full bg-primary transition-all"
                            :style="{ width: `${j.progress}%` }"
                        />
                    </div>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
