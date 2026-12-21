<script setup lang="ts">
import { Check } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

export type PickedPhoto = {
    id: number;
    type: string;
    thumb_url: string | null;
    url: string | null;
};

const props = defineProps<{
    /** Already attached, so they start selected. */
    selected: PickedPhoto[];
    max: number;
}>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ confirm: [photos: PickedPhoto[]] }>();

const items = ref<PickedPhoto[]>([]);
const chosen = ref<PickedPhoto[]>([]);
const page = ref(0);
const hasMore = ref(true);
const loading = ref(false);
const failed = ref(false);

async function loadMore() {
    if (loading.value || !hasMore.value) return;
    loading.value = true;
    failed.value = false;
    try {
        const res = await fetch(
            `/gallery/items?type=image&page=${page.value + 1}`,
            { headers: { Accept: 'application/json' } },
        );
        if (!res.ok) throw new Error(String(res.status));
        const data = (await res.json()) as {
            items: PickedPhoto[];
            hasMore: boolean;
        };
        items.value.push(...data.items);
        hasMore.value = data.hasMore;
        page.value++;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}

watch(open, (isOpen) => {
    if (!isOpen) return;
    chosen.value = [...props.selected];
    if (!items.value.length) loadMore();
});

const isChosen = (p: PickedPhoto) => chosen.value.some((c) => c.id === p.id);

function toggle(p: PickedPhoto) {
    if (isChosen(p)) {
        chosen.value = chosen.value.filter((c) => c.id !== p.id);
    } else if (chosen.value.length < props.max) {
        chosen.value = [...chosen.value, p];
    }
}

function done() {
    emit('confirm', chosen.value);
    open.value = false;
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>Choose photos</DialogTitle>
                <DialogDescription>
                    From your family gallery — up to {{ max }}. Upload new ones
                    in Photos first.
                </DialogDescription>
            </DialogHeader>

            <p
                v-if="!items.length && !loading && !failed"
                class="py-6 text-center text-sm text-muted-foreground"
            >
                No photos in the gallery yet.
            </p>
            <p v-if="failed" class="text-sm text-destructive" role="alert">
                Couldn’t load photos.
                <button type="button" class="underline" @click="loadMore">
                    Try again
                </button>
            </p>

            <ul
                class="grid max-h-[50dvh] grid-cols-3 gap-1.5 overflow-y-auto sm:grid-cols-4"
            >
                <li v-for="p in items" :key="p.id" class="relative">
                    <button
                        type="button"
                        class="relative block aspect-square w-full overflow-hidden rounded-md bg-muted"
                        :class="isChosen(p) ? 'ring-2 ring-primary' : ''"
                        :aria-pressed="isChosen(p)"
                        aria-label="Select photo"
                        @click="toggle(p)"
                    >
                        <img
                            v-if="p.thumb_url"
                            :src="p.thumb_url"
                            alt=""
                            class="size-full object-cover"
                            loading="lazy"
                        />
                        <span
                            v-if="isChosen(p)"
                            class="absolute top-1 right-1 flex size-5 items-center justify-center rounded-full bg-primary text-primary-foreground"
                            aria-hidden="true"
                        >
                            <Check class="size-3.5" />
                        </span>
                    </button>
                </li>
            </ul>
            <div v-if="hasMore && items.length" class="text-center">
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="loading"
                    @click="loadMore"
                >
                    {{ loading ? 'Loading…' : 'Load more' }}
                </Button>
            </div>

            <DialogFooter class="items-center gap-2 sm:justify-between">
                <span class="text-sm text-muted-foreground">
                    {{ chosen.length }} of {{ max }} selected
                </span>
                <Button type="button" @click="done">Done</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
