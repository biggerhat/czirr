<script setup lang="ts">
import {
    ChevronLeft,
    ChevronRight,
    Download,
    Info,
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
import type { Album, GalleryMember, MediaItem } from '@/types/gallery';

const props = defineProps<{
    items: MediaItem[];
    index: number;
    albums: Album[];
    members: GalleryMember[];
    canEdit: boolean;
    canDelete: boolean;
}>();

const emit = defineEmits<{
    close: [];
    'update:index': [value: number];
    patch: [id: number, changes: Record<string, unknown>];
    remove: [id: number];
    cover: [id: number];
}>();

const item = computed(() => props.items[props.index]);
const showInfo = ref(false);
const root = ref<HTMLElement | null>(null);
const tagDraft = ref('');
const caption = ref('');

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

function onKey(e: KeyboardEvent) {
    const typing = (e.target as HTMLElement)?.matches?.(
        'input, textarea, select',
    );
    if (e.key === 'Escape') emit('close');
    else if (!typing && e.key === 'ArrowLeft') go(-1);
    else if (!typing && e.key === 'ArrowRight') go(1);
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
    document.body.style.overflow = 'hidden';
    await nextTick();
    root.value?.focus();
});
onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKey);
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
                    as="a"
                    variant="ghost"
                    size="icon"
                    class="text-white hover:bg-white/10 hover:text-white"
                    :href="item.download_url"
                    aria-label="Download original"
                    download
                    ><Download class="size-5"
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
                    v-if="canDelete"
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
                        :src="item.url"
                        :poster="item.thumb_url ?? undefined"
                        class="max-h-full max-w-full"
                        controls
                        playsinline
                        preload="metadata"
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

                    <template v-if="canEdit">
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
                            @keydown.enter.prevent="addTag"
                        />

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
                        </div>
                    </template>
                    <template v-else>
                        <p v-if="item.caption" class="mt-4">
                            {{ item.caption }}
                        </p>
                        <p v-if="item.tags.length" class="mt-3 text-white/80">
                            {{ item.tags.join(', ') }}
                        </p>
                    </template>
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
