<script setup lang="ts">
import {
    Cast,
    ChevronLeft,
    ChevronRight,
    Download,
    Info,
    Maximize,
    MapPin,
    Pause,
    Play,
    Send,
    Star,
    Trash2,
    X,
} from 'lucide-vue-next';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import { Button } from '@/components/ui/button';
import { api } from '@/lib/api';
import type {
    Album,
    Comment,
    GalleryMember,
    GalleryPerson,
    GalleryPet,
    Linkables,
    MediaItem,
    Reaction,
} from '@/types/gallery';

const props = defineProps<{
    items: MediaItem[];
    index: number;
    albums: Album[];
    members: GalleryMember[];
    people: GalleryPerson[];
    pets?: GalleryPet[];
    canEdit: boolean;
    canDelete: boolean;
    /** Public share view: no editing, comments or locations. */
    readonly?: boolean;
    allowDownload?: boolean;
    tagSuggestions?: string[];
    startSlideshow?: boolean;
}>();

const emit = defineEmits<{
    close: [];
    'update:index': [value: number];
    patch: [id: number, changes: Record<string, unknown>];
    remove: [id: number];
    'people-changed': [];
    cover: [id: number];
}>();

const item = computed(() => props.items[props.index]);

// ── Cast to a TV ──
// The browser's own pickers: Remote Playback (Chromecast / Google TV / Cast-enabled TVs in Chrome and Android)
// and AirPlay (Safari). The TV fetches the video itself from its signed link. No SDK, nothing external to load.
type RemoteVideo = HTMLVideoElement & {
    remote?: {
        prompt: () => Promise<void>;
        watchAvailability: (
            cb: (available: boolean) => void,
        ) => Promise<number>;
        cancelWatchAvailability: (id?: number) => Promise<void>;
    };
    webkitShowPlaybackTargetPicker?: () => void;
};
const videoEl = ref<RemoteVideo | null>(null);
const canCast = ref(false);
let castWatch: number | null = null;

async function stopCastWatch() {
    if (castWatch !== null) {
        await videoEl.value?.remote
            ?.cancelWatchAvailability(castWatch)
            .catch(() => {});
        castWatch = null;
    }
}
async function setupCast() {
    await stopCastWatch();
    canCast.value = false;
    await nextTick();
    const v = videoEl.value;
    if (!v) return;
    if (v.webkitShowPlaybackTargetPicker) {
        canCast.value = true; // Safari decides for itself whether any AirPlay target exists

        return;
    }
    if (!v.remote) return;
    try {
        castWatch = await v.remote.watchAvailability((ok) => {
            canCast.value = ok;
        });
    } catch {
        // Browsers that can't report availability (some Android builds) still let you open the picker.
        canCast.value = true;
    }
}
async function cast() {
    const v = videoEl.value;
    if (!v) return;
    if (v.webkitShowPlaybackTargetPicker) {
        v.webkitShowPlaybackTargetPicker();

        return;
    }
    try {
        await v.remote?.prompt();
    } catch {
        // Dismissed the picker, or no device was chosen.
    }
}
watch(() => item.value?.id, setupCast, { immediate: true, flush: 'post' });
onBeforeUnmount(stopCastWatch);
const showInfo = ref(false);
const root = ref<HTMLElement | null>(null);
const tagDraft = ref('');
const caption = ref('');
const playing = ref(false);
const delay = ref(5);
const comments = ref<Comment[]>([]);
const reactions = ref<Reaction[]>([]);
const commentDraft = ref('');
const linkables = ref<Linkables | null>(null);
let slideTimer: ReturnType<typeof setTimeout> | null = null;

watch(
    item,
    (i) => {
        caption.value = i?.caption ?? '';
        tagDraft.value = '';
    },
    { immediate: true },
);

const go = (delta: number) => {
    const next = props.index + delta;
    if (next >= 0 && next < props.items.length) emit('update:index', next);
};

function advance() {
    emit(
        'update:index',
        props.index + 1 < props.items.length ? props.index + 1 : 0,
    );
}
function schedule() {
    if (slideTimer) clearTimeout(slideTimer);
    slideTimer = null;
    // Photos advance on a timer; videos play through and advance when they end.
    if (playing.value && item.value?.type === 'image') {
        slideTimer = setTimeout(advance, delay.value * 1000);
    }
}
watch([playing, delay, item], schedule);
function togglePlay() {
    playing.value = !playing.value;
    if (playing.value) {
        showInfo.value = false;
        root.value?.requestFullscreen?.().catch(() => undefined);
    } else if (document.fullscreenElement) document.exitFullscreen?.();
}
const toggleFullscreen = () =>
    document.fullscreenElement
        ? document.exitFullscreen?.()
        : root.value?.requestFullscreen?.().catch(() => undefined);
function onFullscreen() {
    if (!document.fullscreenElement && playing.value) playing.value = false;
}
function onVideoEnded() {
    if (playing.value) advance();
}

async function loadEngagement() {
    comments.value = [];
    reactions.value = [];
    if (props.readonly || !item.value) return;
    const id = item.value.id;
    const res = await fetch(`/gallery/items/${id}/engagement`, {
        headers: { Accept: 'application/json' },
    });
    if (res.ok && item.value?.id === id) {
        const data = await res.json();
        comments.value = data.comments;
        reactions.value = data.reactions;
    }
}
watch(() => item.value?.id, loadEngagement, { immediate: true });

async function react(emoji: string) {
    const res = await api<{ comments: Comment[]; reactions: Reaction[] }>(
        'POST',
        `/gallery/items/${item.value.id}/react`,
        { emoji },
    );
    if (res.ok && res.data) reactions.value = res.data.reactions;
}
async function postComment() {
    const body = commentDraft.value.trim();
    if (!body) return;
    const res = await api<{ comments: Comment[]; reactions: Reaction[] }>(
        'POST',
        `/gallery/items/${item.value.id}/comments`,
        { body },
    );
    if (res.ok && res.data) {
        comments.value = res.data.comments;
        commentDraft.value = '';
    }
}
async function deleteComment(c: Comment) {
    const res = await api<{ comments: Comment[]; reactions: Reaction[] }>(
        'DELETE',
        `/gallery/comments/${c.id}`,
    );
    if (res.ok && res.data) comments.value = res.data.comments;
}

watch(
    () => [showInfo.value, props.canEdit],
    async ([open, edit]) => {
        if (open && edit && !props.readonly && !linkables.value) {
            const res = await fetch('/gallery/linkables', {
                headers: { Accept: 'application/json' },
            });
            if (res.ok) linkables.value = await res.json();
        }
    },
);

const mapUrl = computed(() =>
    item.value?.latitude != null && item.value?.longitude != null
        ? `https://www.openstreetmap.org/?mlat=${item.value.latitude}&mlon=${item.value.longitude}#map=15/${item.value.latitude}/${item.value.longitude}`
        : null,
);
const when = (iso: string) =>
    new Date(iso).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });

function onKey(e: KeyboardEvent) {
    const typing = (e.target as HTMLElement)?.matches?.(
        'input, textarea, select',
    );
    if (e.key === 'Escape') emit('close');
    else if (!typing && e.key === 'ArrowLeft') go(-1);
    else if (!typing && e.key === 'ArrowRight') go(1);
    else if (!typing && e.key === ' ' && playing.value) {
        e.preventDefault();
        togglePlay();
    }
}

// Warm the neighbours so paging through photos feels instant.
watch(
    () => props.index,
    () => {
        for (const n of [
            props.items[props.index + 1],
            props.items[props.index - 1],
        ]) {
            if (n?.type === 'image') new Image().src = n.url;
        }
    },
);

let startX = 0;
const onPointerDown = (e: PointerEvent) => (startX = e.clientX);
const onPointerUp = (e: PointerEvent) => {
    const dx = e.clientX - startX;
    if (Math.abs(dx) > 70) go(dx > 0 ? -1 : 1);
};

let opener: HTMLElement | null = null;
onMounted(async () => {
    opener = document.activeElement as HTMLElement | null;
    document.addEventListener('keydown', onKey);
    document.addEventListener('fullscreenchange', onFullscreen);
    document.body.style.overflow = 'hidden';
    await nextTick();
    root.value?.focus();
    if (props.startSlideshow) togglePlay();
});
onBeforeUnmount(() => {
    if (slideTimer) clearTimeout(slideTimer);
    if (document.fullscreenElement) document.exitFullscreen?.();
    document.removeEventListener('keydown', onKey);
    document.removeEventListener('fullscreenchange', onFullscreen);
    document.body.style.overflow = '';
    opener?.focus?.();
});

function saveCaption() {
    if (item.value && caption.value !== (item.value.caption ?? '')) {
        emit('patch', item.value.id, { caption: caption.value || null });
    }
}
function addTag() {
    const name = tagDraft.value.trim();
    if (!name || !item.value) return;
    if (!item.value.tags.some((t) => t.toLowerCase() === name.toLowerCase())) {
        emit('patch', item.value.id, { tags: [...item.value.tags, name] });
    }
    tagDraft.value = '';
}
const removeTag = (name: string) =>
    emit('patch', item.value.id, {
        tags: item.value.tags.filter((t) => t !== name),
    });
function toggleMember(id: number) {
    const ids = item.value.member_ids.includes(id)
        ? item.value.member_ids.filter((m) => m !== id)
        : [...item.value.member_ids, id];
    emit('patch', item.value.id, { member_ids: ids });
}
function togglePerson(id: number) {
    const ids = item.value.person_ids.includes(id)
        ? item.value.person_ids.filter((p) => p !== id)
        : [...item.value.person_ids, id];
    emit('patch', item.value.id, { person_ids: ids });
}
function togglePet(id: number) {
    const have = item.value.pet_ids ?? [];
    const ids = have.includes(id)
        ? have.filter((p) => p !== id)
        : [...have, id];
    emit('patch', item.value.id, { pet_ids: ids });
}
const personDraft = ref('');
const personError = ref<string | null>(null);
/** Tag someone outside the family: reuse them if the name exists, else create. */
async function addPerson() {
    const name = personDraft.value.trim();
    if (!name) return;
    personError.value = null;
    const res = await api<{ id: number; name: string }>(
        'POST',
        '/gallery/people',
        { name },
    );
    if (!res.ok || !res.data) {
        personError.value = res.message ?? 'Could not add that person.';
        return;
    }
    personDraft.value = '';
    const id = res.data.id;
    if (!item.value.person_ids.includes(id)) togglePerson(id);
    emit('people-changed');
}

const localDate = computed(() => {
    if (!item.value?.taken_at) return '';
    const d = new Date(item.value.taken_at);
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
});
const setDate = (e: Event) => {
    const v = (e.target as HTMLInputElement).value;
    if (v)
        emit('patch', item.value.id, { taken_at: new Date(v).toISOString() });
};

const prettySize = (b: number) =>
    b > 1e9
        ? `${(b / 1e9).toFixed(1)} GB`
        : b > 1e6
          ? `${(b / 1e6).toFixed(1)} MB`
          : `${Math.max(1, Math.round(b / 1e3))} KB`;
const prettyDuration = (s: number | null) =>
    s === null
        ? ''
        : `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
const dateLabel = computed(() =>
    item.value?.taken_at
        ? new Date(item.value.taken_at).toLocaleString(undefined, {
              dateStyle: 'long',
              timeStyle: 'short',
          })
        : '',
);
</script>

<template>
    <div
        ref="root"
        class="fixed inset-0 z-50 flex flex-col bg-black text-white outline-none"
        role="dialog"
        aria-modal="true"
        :aria-label="item?.name ?? 'Media viewer'"
        tabindex="-1"
    >
        <template v-if="item">
            <div class="flex items-center gap-1 p-2">
                <Button
                    variant="ghost"
                    size="icon"
                    class="text-white hover:bg-white/10 hover:text-white"
                    aria-label="Close viewer"
                    @click="emit('close')"
                    ><X class="size-5"
                /></Button>
                <p class="min-w-0 flex-1 truncate px-2 text-sm">
                    {{ item.name }}
                    <span class="text-white/70"
                        >· {{ index + 1 }} / {{ items.length }}</span
                    >
                </p>
                <Button
                    v-if="canEdit"
                    variant="ghost"
                    size="icon"
                    class="text-white hover:bg-white/10 hover:text-white"
                    :aria-label="
                        item.is_favorite ? 'Remove favorite' : 'Add favorite'
                    "
                    :aria-pressed="item.is_favorite"
                    @click="
                        emit('patch', item.id, {
                            is_favorite: !item.is_favorite,
                        })
                    "
                    ><Star
                        class="size-5"
                        :class="
                            item.is_favorite
                                ? 'fill-yellow-400 text-yellow-400'
                                : ''
                        "
                /></Button>
                <Button
                    v-if="allowDownload !== false"
                    as="a"
                    variant="ghost"
                    size="icon"
                    class="text-white hover:bg-white/10 hover:text-white"
                    :href="item.download_url"
                    aria-label="Download original"
                    download
                    ><Download class="size-5"
                /></Button>
                <select
                    v-if="playing"
                    v-model.number="delay"
                    class="h-9 rounded-md border border-white/25 bg-neutral-900 px-1 text-sm text-white"
                    aria-label="Seconds per photo"
                >
                    <option :value="3">3s</option>
                    <option :value="5">5s</option>
                    <option :value="10">10s</option>
                </select>
                <Button
                    variant="ghost"
                    size="icon"
                    class="text-white hover:bg-white/10 hover:text-white"
                    :aria-label="
                        playing ? 'Pause slideshow' : 'Start slideshow'
                    "
                    :aria-pressed="playing"
                    @click="togglePlay"
                    ><Pause v-if="playing" class="size-5" /><Play
                        v-else
                        class="size-5"
                /></Button>
                <Button
                    v-if="item.type === 'video' && canCast"
                    variant="ghost"
                    size="icon"
                    class="text-white hover:bg-white/10 hover:text-white"
                    aria-label="Play on a TV"
                    title="Play on a TV"
                    @click="cast"
                    ><Cast class="size-5"
                /></Button>
                <Button
                    variant="ghost"
                    size="icon"
                    class="hidden text-white hover:bg-white/10 hover:text-white sm:inline-flex"
                    aria-label="Toggle fullscreen"
                    @click="toggleFullscreen"
                    ><Maximize class="size-5"
                /></Button>
                <Button
                    variant="ghost"
                    size="icon"
                    class="text-white hover:bg-white/10 hover:text-white"
                    aria-label="Details"
                    :aria-pressed="showInfo"
                    @click="showInfo = !showInfo"
                    ><Info class="size-5"
                /></Button>
                <Button
                    v-if="canDelete && !readonly"
                    variant="ghost"
                    size="icon"
                    class="text-white hover:bg-white/10 hover:text-red-300"
                    aria-label="Delete"
                    @click="emit('remove', item.id)"
                    ><Trash2 class="size-5"
                /></Button>
            </div>

            <div class="flex min-h-0 flex-1 flex-col md:flex-row">
                <div
                    class="relative flex min-h-0 flex-1 items-center justify-center"
                    @pointerdown="onPointerDown"
                    @pointerup="onPointerUp"
                >
                    <video
                        v-if="item.type === 'video'"
                        :key="item.id"
                        ref="videoEl"
                        :src="item.url"
                        :poster="item.thumb_url ?? undefined"
                        class="max-h-full max-w-full"
                        controls
                        playsinline
                        preload="metadata"
                        :autoplay="playing"
                        @ended="onVideoEnded"
                    />
                    <img
                        v-else
                        :key="item.id"
                        :src="item.url"
                        :alt="item.caption ?? item.name"
                        class="max-h-full max-w-full object-contain"
                        draggable="false"
                    />
                    <Button
                        v-if="index > 0"
                        variant="ghost"
                        size="icon"
                        class="absolute top-1/2 left-2 size-11 -translate-y-1/2 rounded-full bg-black/40 text-white hover:bg-black/60 hover:text-white"
                        aria-label="Previous"
                        @click="go(-1)"
                        ><ChevronLeft class="size-6"
                    /></Button>
                    <Button
                        v-if="index < items.length - 1"
                        variant="ghost"
                        size="icon"
                        class="absolute top-1/2 right-2 size-11 -translate-y-1/2 rounded-full bg-black/40 text-white hover:bg-black/60 hover:text-white"
                        aria-label="Next"
                        @click="go(1)"
                        ><ChevronRight class="size-6"
                    /></Button>
                    <div
                        v-if="!readonly && !playing"
                        class="absolute bottom-2 left-1/2 flex -translate-x-1/2 gap-1.5 rounded-full bg-black/60 px-2 py-1"
                        role="group"
                        aria-label="Reactions"
                    >
                        <button
                            v-for="r in reactions"
                            :key="r.emoji"
                            type="button"
                            class="rounded-full px-2 py-0.5 text-sm"
                            :class="
                                r.mine ? 'bg-white/30' : 'hover:bg-white/15'
                            "
                            :aria-pressed="r.mine"
                            :aria-label="`React ${r.emoji}${r.count ? `, ${r.count}` : ''}`"
                            @click="react(r.emoji)"
                        >
                            {{ r.emoji
                            }}<span v-if="r.count" class="ml-1 text-xs">{{
                                r.count
                            }}</span>
                        </button>
                    </div>
                </div>

                <aside
                    v-if="showInfo"
                    class="max-h-[45%] w-full shrink-0 overflow-y-auto border-t border-white/15 p-4 text-sm md:max-h-none md:w-80 md:border-t-0 md:border-l"
                    aria-label="Details"
                >
                    <p class="text-white/80">{{ dateLabel }}</p>
                    <p class="mt-1 text-white/80">
                        {{ prettySize(item.size)
                        }}<template v-if="item.width && item.height">
                            · {{ item.width }}×{{ item.height }}</template
                        ><template v-if="item.duration !== null">
                            · {{ prettyDuration(item.duration) }}</template
                        ><template v-if="item.uploader">
                            · by {{ item.uploader }}</template
                        >
                    </p>

                    <template v-if="canEdit && !readonly">
                        <label class="mt-4 block text-white/80">
                            Caption
                            <textarea
                                v-model="caption"
                                rows="3"
                                maxlength="1000"
                                class="mt-1 w-full rounded-md border border-white/25 bg-white/10 p-2 text-white placeholder:text-white/50"
                                placeholder="Add a caption"
                                @blur="saveCaption"
                            />
                        </label>

                        <label class="mt-3 block text-white/80">
                            Date taken
                            <input
                                type="datetime-local"
                                :value="localDate"
                                class="mt-1 w-full rounded-md border border-white/25 bg-white/10 p-2 text-white [color-scheme:dark]"
                                @change="setDate"
                            />
                        </label>

                        <label class="mt-3 block text-white/80">
                            Album
                            <select
                                :value="item.album_id ?? ''"
                                class="mt-1 w-full rounded-md border border-white/25 bg-neutral-900 p-2 text-white"
                                @change="
                                    emit('patch', item.id, {
                                        album_id:
                                            ($event.target as HTMLSelectElement)
                                                .value || null,
                                    })
                                "
                            >
                                <option value="">Unsorted</option>
                                <option
                                    v-for="a in albums"
                                    :key="a.id"
                                    :value="a.id"
                                >
                                    {{ a.name }}
                                </option>
                            </select>
                        </label>
                        <Button
                            v-if="item.album_id"
                            variant="ghost"
                            size="sm"
                            class="mt-1 px-0 text-white/80 hover:bg-transparent hover:text-white"
                            @click="emit('cover', item.id)"
                            >Use as album cover</Button
                        >

                        <p class="mt-3 text-white/80">Tags</p>
                        <div class="mt-1 flex flex-wrap gap-1.5">
                            <span
                                v-for="t in item.tags"
                                :key="t"
                                class="flex items-center gap-1 rounded-full bg-white/15 py-0.5 pr-1 pl-2.5 text-xs"
                                >{{ t }}
                                <button
                                    type="button"
                                    class="rounded-full p-0.5 hover:bg-white/20"
                                    :aria-label="`Remove tag ${t}`"
                                    @click="removeTag(t)"
                                >
                                    <X class="size-3" />
                                </button>
                            </span>
                        </div>
                        <input
                            v-model="tagDraft"
                            type="text"
                            maxlength="40"
                            class="mt-2 w-full rounded-md border border-white/25 bg-white/10 p-2 text-white placeholder:text-white/50"
                            placeholder="Add a tag, press Enter"
                            aria-label="Add a tag"
                            list="gallery-tag-suggestions"
                            @keydown.enter.prevent="addTag"
                        />

                        <datalist id="gallery-tag-suggestions">
                            <option
                                v-for="t in tagSuggestions ?? []"
                                :key="t"
                                :value="t"
                            />
                        </datalist>

                        <label class="mt-3 block text-white/80">
                            Event
                            <select
                                :value="item.event_id ?? ''"
                                class="mt-1 w-full rounded-md border border-white/25 bg-neutral-900 p-2 text-white"
                                @change="
                                    emit('patch', item.id, {
                                        event_id:
                                            ($event.target as HTMLSelectElement)
                                                .value || null,
                                    })
                                "
                            >
                                <option value="">Not linked</option>
                                <option
                                    v-for="e in linkables?.events ?? []"
                                    :key="e.id"
                                    :value="e.id"
                                >
                                    {{ e.date }} · {{ e.title }}
                                </option>
                            </select>
                        </label>
                        <label class="mt-3 block text-white/80">
                            Recipe
                            <select
                                :value="item.recipe_id ?? ''"
                                class="mt-1 w-full rounded-md border border-white/25 bg-neutral-900 p-2 text-white"
                                @change="
                                    emit('patch', item.id, {
                                        recipe_id:
                                            ($event.target as HTMLSelectElement)
                                                .value || null,
                                    })
                                "
                            >
                                <option value="">Not linked</option>
                                <option
                                    v-for="r in linkables?.recipes ?? []"
                                    :key="r.id"
                                    :value="r.id"
                                >
                                    {{ r.title }}
                                </option>
                            </select>
                        </label>

                        <p class="mt-3 text-white/80">Who's in it</p>
                        <div class="mt-1 flex flex-wrap gap-1.5">
                            <button
                                v-for="m in members"
                                :key="m.id"
                                type="button"
                                class="rounded-full border px-2.5 py-0.5 text-xs"
                                :class="
                                    item.member_ids.includes(m.id)
                                        ? 'border-white bg-white text-black'
                                        : 'border-white/30 text-white/90'
                                "
                                :aria-pressed="item.member_ids.includes(m.id)"
                                @click="toggleMember(m.id)"
                            >
                                {{ m.name }}
                            </button>
                            <button
                                v-for="pt in pets ?? []"
                                :key="`pet${pt.id}`"
                                type="button"
                                class="rounded-full border px-2.5 py-0.5 text-xs"
                                :class="
                                    (item.pet_ids ?? []).includes(pt.id)
                                        ? 'border-white bg-white text-black'
                                        : 'border-white/30 text-white/90'
                                "
                                :aria-pressed="
                                    (item.pet_ids ?? []).includes(pt.id)
                                "
                                @click="togglePet(pt.id)"
                            >
                                🐾 {{ pt.name }}
                            </button>
                            <button
                                v-for="p in people"
                                :key="`p${p.id}`"
                                type="button"
                                class="rounded-full border border-dashed px-2.5 py-0.5 text-xs"
                                :class="
                                    item.person_ids.includes(p.id)
                                        ? 'border-white bg-white text-black'
                                        : 'border-white/40 text-white/90'
                                "
                                :aria-pressed="item.person_ids.includes(p.id)"
                                @click="togglePerson(p.id)"
                            >
                                {{ p.name }}
                            </button>
                        </div>
                        <form
                            class="mt-2 flex gap-1.5"
                            @submit.prevent="addPerson"
                        >
                            <input
                                v-model="personDraft"
                                maxlength="60"
                                placeholder="Add someone outside the family…"
                                aria-label="Add a person who is not a family member"
                                class="h-8 min-w-0 flex-1 rounded-md border border-white/30 bg-transparent px-2 text-xs text-white placeholder:text-white/70"
                            />
                            <button
                                type="submit"
                                class="rounded-md border border-white/30 px-2.5 text-xs text-white"
                            >
                                Add
                            </button>
                        </form>
                        <p v-if="personError" class="mt-1 text-xs text-red-300">
                            {{ personError }}
                        </p>
                    </template>
                    <template v-else>
                        <p v-if="item.caption" class="mt-4">
                            {{ item.caption }}
                        </p>
                        <p v-if="item.tags.length" class="mt-3 text-white/80">
                            {{ item.tags.join(', ') }}
                        </p>
                    </template>
                    <a
                        v-if="mapUrl && !readonly"
                        :href="mapUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="mt-4 flex items-center gap-1.5 text-white/80 underline"
                    >
                        <MapPin class="size-4" /> Open where this was taken
                    </a>

                    <section
                        v-if="!readonly"
                        class="mt-5 border-t border-white/15 pt-3"
                        aria-label="Comments"
                    >
                        <p class="text-white/80">Comments</p>
                        <ul class="mt-2 space-y-2">
                            <li
                                v-for="c in comments"
                                :key="c.id"
                                class="rounded-md bg-white/10 p-2"
                            >
                                <div
                                    class="flex items-start justify-between gap-2"
                                >
                                    <p class="text-xs text-white/70">
                                        {{ c.author }} ·
                                        {{ when(c.created_at) }}
                                    </p>
                                    <button
                                        v-if="c.can_delete"
                                        type="button"
                                        class="rounded p-0.5 text-white/70 hover:bg-white/20 hover:text-white"
                                        :aria-label="`Delete comment by ${c.author}`"
                                        @click="deleteComment(c)"
                                    >
                                        <X class="size-3.5" />
                                    </button>
                                </div>
                                <p
                                    class="mt-0.5 break-words whitespace-pre-wrap"
                                >
                                    {{ c.body }}
                                </p>
                            </li>
                            <li v-if="!comments.length" class="text-white/60">
                                No comments yet.
                            </li>
                        </ul>
                        <form
                            class="mt-2 flex gap-2"
                            @submit.prevent="postComment"
                        >
                            <input
                                v-model="commentDraft"
                                type="text"
                                maxlength="1000"
                                class="min-w-0 flex-1 rounded-md border border-white/25 bg-white/10 p-2 text-white placeholder:text-white/50"
                                placeholder="Add a comment"
                                aria-label="Add a comment"
                            />
                            <Button
                                type="submit"
                                size="icon"
                                variant="ghost"
                                class="text-white hover:bg-white/10 hover:text-white"
                                aria-label="Post comment"
                            >
                                <Send class="size-4" />
                            </Button>
                        </form>
                    </section>
                </aside>
            </div>

            <p
                v-if="!showInfo && item.caption"
                class="px-4 pb-3 text-center text-sm text-white/90"
            >
                {{ item.caption }}
            </p>
        </template>
    </div>
</template>
