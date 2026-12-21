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
import { useConfirm } from '@/composables/useConfirm';
import { api } from '@/lib/api';
import type { GalleryPerson, GalleryTagInfo } from '@/types/gallery';

const { confirm: ask } = useConfirm();

const props = defineProps<{
    open: boolean;
    tags: GalleryTagInfo[];
    people: GalleryPerson[];
}>();
const emit = defineEmits<{ 'update:open': [value: boolean]; changed: [] }>();

const drafts = ref<Record<number, string>>({});
const personDrafts = ref<Record<number, string>>({});
const message = ref<string | null>(null);

watch(
    () => [props.open, props.tags, props.people],
    () => {
        drafts.value = Object.fromEntries(
            props.tags.map((t) => [t.id, t.name]),
        );
        personDrafts.value = Object.fromEntries(
            props.people.map((p) => [p.id, p.name]),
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
        !(await ask(
            `Delete the tag “${tag.name}”? The photos stay, they just lose this tag.`,
        ))
    )
        return;
    if (
        (
            await api('DELETE', `/gallery/tags/${tag.id}`, undefined, {
                toast: 'Deleted',
            })
        ).ok
    ) {
        message.value = `Deleted “${tag.name}”.`;
        emit('changed');
    }
}

async function renamePerson(person: GalleryPerson) {
    const name = (personDrafts.value[person.id] ?? '').trim();
    if (!name || name === person.name) return;
    const res = await api<{ merged_into: number | null }>(
        'PATCH',
        `/gallery/people/${person.id}`,
        { name },
    );
    message.value = res.ok
        ? res.data?.merged_into
            ? `Merged into “${name}”.`
            : `Renamed to “${name}”.`
        : (res.message ?? 'Could not rename that person.');
    if (res.ok) emit('changed');
}

async function removePerson(person: GalleryPerson) {
    if (
        !(await ask(
            `Remove “${person.name}”? The photos stay, they just lose this person.`,
        ))
    )
        return;
    if (
        (
            await api('DELETE', `/gallery/people/${person.id}`, undefined, {
                toast: 'Deleted',
            })
        ).ok
    ) {
        message.value = `Removed “${person.name}”.`;
        emit('changed');
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-w-md">
            <DialogHeader>
                <DialogTitle>Manage tags &amp; people</DialogTitle>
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
            <template v-if="people.length">
                <h3 class="text-sm font-medium">People (not in the family)</h3>
                <ul class="max-h-52 space-y-2 overflow-y-auto">
                    <li
                        v-for="p in people"
                        :key="p.id"
                        class="flex items-center gap-2"
                    >
                        <Input
                            v-model="personDrafts[p.id]"
                            maxlength="60"
                            class="h-9"
                            :aria-label="`Rename person ${p.name}`"
                            @blur="renamePerson(p)"
                            @keydown.enter.prevent="renamePerson(p)"
                        />
                        <span
                            class="w-8 text-right text-sm text-muted-foreground"
                            >{{ p.count }}</span
                        >
                        <Button
                            variant="ghost"
                            size="icon"
                            class="text-muted-foreground hover:text-destructive"
                            :aria-label="`Remove person ${p.name}`"
                            @click="removePerson(p)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </li>
                </ul>
            </template>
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
