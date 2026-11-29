<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Download, Play } from 'lucide-vue-next';
import { ref } from 'vue';
import MediaLightbox from '@/components/gallery/MediaLightbox.vue';
import { Button } from '@/components/ui/button';
import type { MediaItem } from '@/types/gallery';

// A public, read-only view of a shared album. No sidebar, no account needed.
type SharedItem = Pick<
    MediaItem,
    | 'id'
    | 'type'
    | 'name'
    | 'caption'
    | 'thumb_url'
    | 'url'
    | 'width'
    | 'height'
    | 'duration'
    | 'taken_at'
> & { download_url: string | null };

const props = defineProps<{
    share: {
        name: string;
        allow_download: boolean;
        expires_at: string | null;
        zip_url: string | null;
    };
    items: SharedItem[];
}>();

// The lightbox expects full items; fill the private fields with neutral values.
const full = props.items.map(
    (i) =>
        ({
            ...i,
            download_url: i.download_url ?? '',
            mime: '',
            size: 0,
            is_favorite: false,
            album_id: null,
            tags: [],
            member_ids: [],
            person_ids: [],
            uploader: null,
            sort_order: 0,
            latitude: null,
            longitude: null,
            event_id: null,
            recipe_id: null,
            comment_count: 0,
            reaction_count: 0,
        }) as MediaItem,
);

const openIndex = ref<number | null>(null);
const slideshow = ref(false);
const prettyDuration = (s: number | null) =>
    s === null
        ? ''
        : `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
</script>

<template>
    <Head :title="share.name">
        <meta name="robots" content="noindex,nofollow" />
    </Head>
    <div class="min-h-screen bg-background text-foreground">
        <header
            class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 p-4"
        >
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ share.name }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{ items.length }}
                    {{ items.length === 1 ? 'item' : 'items' }}
                    <template v-if="share.expires_at">
                        · link expires
                        {{
                            new Date(share.expires_at).toLocaleDateString(
                                undefined,
                                { dateStyle: 'medium' },
                            )
                        }}
                    </template>
                </p>
            </div>
            <div class="flex gap-2">
                <Button
                    v-if="items.length"
                    variant="outline"
                    size="sm"
                    @click="((slideshow = true), (openIndex = 0))"
                >
                    <Play class="size-4" /> Slideshow
                </Button>
                <Button
                    v-if="share.zip_url"
                    as="a"
                    size="sm"
                    :href="share.zip_url"
                >
                    <Download class="size-4" /> Download all
                </Button>
            </div>
        </header>

        <main class="mx-auto max-w-6xl p-4 pt-0">
            <p
                v-if="!items.length"
                class="py-16 text-center text-muted-foreground"
            >
                Nothing to see here yet.
            </p>
            <div class="grid grid-cols-3 gap-1.5 sm:grid-cols-4 lg:grid-cols-6">
                <button
                    v-for="(item, i) in items"
                    :key="item.id"
                    type="button"
                    class="relative aspect-square overflow-hidden rounded-md bg-muted focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary"
                    :aria-label="`${item.type === 'video' ? 'Video' : 'Photo'} ${item.name}`"
                    @click="openIndex = i"
                >
                    <img
                        v-if="item.thumb_url"
                        :src="item.thumb_url"
                        :alt="item.caption ?? ''"
                        class="size-full object-cover"
                        loading="lazy"
                    />
                    <span
                        v-if="item.type === 'video'"
                        class="absolute bottom-1 left-1 flex items-center gap-1 rounded bg-black/70 px-1.5 py-0.5 text-xs text-white"
                    >
                        <Play class="size-3 fill-white" />
                        {{ prettyDuration(item.duration) }}
                    </span>
                </button>
            </div>
        </main>

        <MediaLightbox
            v-if="openIndex !== null"
            v-model:index="openIndex"
            :items="full"
            :albums="[]"
            :members="[]"
            :people="[]"
            :can-edit="false"
            :can-delete="false"
            readonly
            :allow-download="share.allow_download"
            :start-slideshow="slideshow"
            @close="((openIndex = null), (slideshow = false))"
        />
    </div>
</template>
