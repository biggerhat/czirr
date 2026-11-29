<script setup lang="ts">
import { Check, Copy, Link2, Trash2 } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useConfirm } from '@/composables/useConfirm';
import { api } from '@/lib/api';
import type { GalleryShareInfo } from '@/types/gallery';

const { confirm: ask } = useConfirm();

const props = defineProps<{
    open: boolean;
    /** What is being shared: an album, or the selected items. */
    albumId: number | null;
    albumName: string | null;
    itemIds: number[];
    shares: GalleryShareInfo[];
}>();
const emit = defineEmits<{ 'update:open': [value: boolean]; changed: [] }>();

const days = ref<string>('30');
const allowDownload = ref(true);
const link = ref<string | null>(null);
const copied = ref(false);
const error = ref<string | null>(null);
const busy = ref(false);

watch(
    () => props.open,
    (o) => {
        if (o) {
            link.value = null;
            copied.value = false;
            error.value = null;
        }
    },
);

const canCreate = () => props.albumId !== null || props.itemIds.length > 0;

async function create() {
    if (busy.value || !canCreate()) return;
    busy.value = true;
    error.value = null;
    const res = await api<{ url: string }>('POST', '/gallery/shares', {
        album_id: props.albumId,
        ids: props.albumId ? undefined : props.itemIds,
        expires_days: days.value === 'never' ? null : Number(days.value),
        allow_download: allowDownload.value,
    });
    busy.value = false;
    if (res.ok && res.data) {
        link.value = res.data.url;
        emit('changed');
    } else error.value = res.message ?? 'Could not create the link.';
}

async function copy() {
    if (!link.value) return;
    try {
        await navigator.clipboard.writeText(link.value);
        copied.value = true;
    } catch {
        error.value = 'Copy failed. Select the link and copy it by hand.';
    }
}

async function revoke(s: GalleryShareInfo) {
    if (
        !(await ask(
            `Turn off the link “${s.name}”? Anyone who has it will lose access.`,
        ))
    )
        return;
    if ((await api('DELETE', `/gallery/shares/${s.id}`, undefined, { toast: 'Deleted' })).ok) emit('changed');
}

const when = (iso: string) =>
    new Date(iso).toLocaleDateString(undefined, { dateStyle: 'medium' });
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-w-lg">
            <DialogHeader>
                <DialogTitle>Share with a link</DialogTitle>
                <DialogDescription>
                    Anyone with the link can view, no account needed. Locations
                    are never shown.
                </DialogDescription>
            </DialogHeader>

            <div v-if="canCreate()" class="space-y-3">
                <p class="text-sm font-medium">
                    {{
                        albumId
                            ? `Album: ${albumName}`
                            : `${itemIds.length} selected item${itemIds.length === 1 ? '' : 's'}`
                    }}
                </p>
                <div class="flex flex-wrap items-center gap-3 text-sm">
                    <label class="flex items-center gap-2">
                        Expires
                        <select
                            v-model="days"
                            class="h-9 rounded-md border bg-background px-2"
                        >
                            <option value="7">in 7 days</option>
                            <option value="30">in 30 days</option>
                            <option value="90">in 90 days</option>
                            <option value="never">never</option>
                        </select>
                    </label>
                    <label class="flex items-center gap-1.5">
                        <input v-model="allowDownload" type="checkbox" /> Allow
                        downloads
                    </label>
                </div>
                <Button :disabled="busy" @click="create"
                    ><Link2 class="size-4" /> Create link</Button
                >
                <div
                    v-if="link"
                    class="flex items-center gap-2 rounded-md border bg-muted/40 p-2"
                >
                    <input
                        :value="link"
                        readonly
                        class="min-w-0 flex-1 bg-transparent text-sm outline-none"
                        aria-label="Share link"
                        @focus="($event.target as HTMLInputElement).select()"
                    />
                    <Button size="sm" variant="outline" @click="copy">
                        <Check v-if="copied" class="size-4" />
                        <Copy v-else class="size-4" />
                        {{ copied ? 'Copied' : 'Copy' }}
                    </Button>
                </div>
                <p v-if="link" class="text-xs text-muted-foreground">
                    Save it now: for safety the link can't be shown again later
                    (you can always make a new one).
                </p>
                <p
                    v-if="error"
                    class="text-sm text-red-700 dark:text-red-400"
                    role="alert"
                >
                    {{ error }}
                </p>
            </div>
            <p v-else class="text-sm text-muted-foreground">
                Open an album, or select some photos, then choose Share.
            </p>

            <div v-if="shares.length" class="border-t pt-3">
                <p class="mb-2 text-sm font-medium">Active links</p>
                <ul class="max-h-48 space-y-1.5 overflow-y-auto text-sm">
                    <li
                        v-for="s in shares"
                        :key="s.id"
                        class="flex items-center justify-between gap-2"
                    >
                        <span class="min-w-0">
                            <span class="block truncate">{{ s.name }}</span>
                            <span class="text-xs text-muted-foreground">
                                {{
                                    s.expired
                                        ? 'Expired'
                                        : s.expires_at
                                          ? `Until ${when(s.expires_at)}`
                                          : 'No expiry'
                                }}
                                · {{ s.views }} view{{
                                    s.views === 1 ? '' : 's'
                                }}
                                <template v-if="s.item_count !== null">
                                    · {{ s.item_count }} items</template
                                >
                            </span>
                        </span>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="text-muted-foreground hover:text-destructive"
                            :aria-label="`Turn off link ${s.name}`"
                            @click="revoke(s)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </li>
                </ul>
            </div>
        </DialogContent>
    </Dialog>
</template>
