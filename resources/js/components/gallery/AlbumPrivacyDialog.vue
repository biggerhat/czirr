<script setup lang="ts">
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
import { api } from '@/lib/api';
import type { Album, GalleryMember } from '@/types/gallery';

const props = defineProps<{
    open: boolean;
    album: Album | null;
    members: GalleryMember[];
}>();
const emit = defineEmits<{ 'update:open': [value: boolean]; changed: [] }>();

const restricted = ref(false);
const chosen = ref<number[]>([]);
const error = ref<string | null>(null);
const saving = ref(false);

watch(
    () => [props.open, props.album],
    () => {
        restricted.value = props.album?.restricted ?? false;
        chosen.value = [...(props.album?.member_ids ?? [])];
        error.value = null;
    },
    { immediate: true },
);

const toggle = (id: number) =>
    (chosen.value = chosen.value.includes(id)
        ? chosen.value.filter((m) => m !== id)
        : [...chosen.value, id]);

async function save() {
    if (!props.album) return;
    saving.value = true;
    error.value = null;
    const res = await api('PATCH', `/gallery/albums/${props.album.id}`, {
        restricted: restricted.value,
        member_ids: chosen.value,
    });
    saving.value = false;
    if (!res.ok) {
        error.value = res.message ?? 'Could not save that.';
        return;
    }
    emit('changed');
    emit('update:open', false);
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-w-md">
            <DialogHeader>
                <DialogTitle>Who can see “{{ album?.name }}”?</DialogTitle>
                <DialogDescription>
                    A private album, its photos and any public links to it are
                    hidden from everyone else. The family owner and whoever
                    created the album can always see it.
                </DialogDescription>
            </DialogHeader>
            <label class="flex items-center gap-2 text-sm">
                <input v-model="restricted" type="checkbox" class="size-4" />
                Only some people can see this album
            </label>
            <fieldset v-if="restricted" class="space-y-2">
                <legend class="text-sm text-muted-foreground">
                    People who can see it
                </legend>
                <label
                    v-for="m in members"
                    :key="m.id"
                    class="flex items-center gap-2 text-sm"
                >
                    <input
                        type="checkbox"
                        class="size-4"
                        :checked="chosen.includes(m.id)"
                        @change="toggle(m.id)"
                    />
                    {{ m.name }}
                </label>
                <p
                    v-if="restricted && !members.length"
                    class="text-sm text-muted-foreground"
                >
                    Add family members first.
                </p>
            </fieldset>
            <p v-if="error" class="text-sm text-red-700 dark:text-red-400">
                {{ error }}
            </p>
            <DialogFooter>
                <Button variant="outline" @click="emit('update:open', false)"
                    >Cancel</Button
                >
                <Button :disabled="saving" @click="save">Save</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
