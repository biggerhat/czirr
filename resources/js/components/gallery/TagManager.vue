<script setup lang="ts">
import { Trash2 } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { api } from '@/lib/api';
import type { GalleryTagInfo } from '@/types/gallery';

const props = defineProps<{ open: boolean; tags: GalleryTagInfo[] }>();
const emit = defineEmits<{ 'update:open': [value: boolean]; changed: [] }>();

const drafts = ref<Record<number, string>>({});
const message = ref<string | null>(null);

watch(
    () => [props.open, props.tags],
    () => {
        drafts.value = Object.fromEntries(
            props.tags.map((t) => [t.id, t.name]),
        );
    },
    { immediate: true },
);

async function rename(tag: GalleryTagInfo) {
    const name = (drafts.value[tag.id] ?? '').trim();
    if (!name || name === tag.name) return;
    const res = await api<{ merged_into: number | null }>(
        'PATCH',
        `/gallery/tags/${tag.id}`,
        { name },
    );
    message.value = res.ok
        ? res.data?.merged_into
            ? `Merged into “${name}”.`
            : `Renamed to “${name}”.`
        : (res.message ?? 'Could not rename that tag.');
    if (res.ok) emit('changed');
}

async function remove(tag: GalleryTagInfo) {
    if (
        !window.confirm(
            `Delete the tag “${tag.name}”? The photos stay, they just lose this tag.`,
        )
    )
        return;
    if ((await api('DELETE', `/gallery/tags/${tag.id}`)).ok) {
        message.value = `Deleted “${tag.name}”.`;
        emit('changed');
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-w-md">
            <DialogHeader>
                <DialogTitle>Manage tags</DialogTitle>
                <DialogDescription>
                    Fix a typo by renaming. Renaming onto an existing tag merges
                    the two.
                </DialogDescription>
            </DialogHeader>
            <p v-if="!tags.length" class="text-sm text-muted-foreground">
                No tags yet. Add some from a photo's details or with Select →
                Tag.
            </p>
            <ul class="max-h-80 space-y-2 overflow-y-auto">
                <li
                    v-for="t in tags"
                    :key="t.id"
                    class="flex items-center gap-2"
                >
                    <Input
                        v-model="drafts[t.id]"
                        maxlength="40"
                        class="h-9"
                        :aria-label="`Rename tag ${t.name}`"
                        @blur="rename(t)"
                        @keydown.enter.prevent="rename(t)"
                    />
                    <span
                        class="w-8 text-right text-sm text-muted-foreground"
                        >{{ t.count }}</span
                    >
                    <Button
                        variant="ghost"
                        size="icon"
                        class="text-muted-foreground hover:text-destructive"
                        :aria-label="`Delete tag ${t.name}`"
                        @click="remove(t)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </li>
            </ul>
            <p
                v-if="message"
                class="text-sm text-muted-foreground"
                role="status"
            >
                {{ message }}
            </p>
        </DialogContent>
    </Dialog>
</template>
