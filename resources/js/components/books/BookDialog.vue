<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import BookCover from '@/components/books/BookCover.vue';
import StarRating from '@/components/books/StarRating.vue';
import MemberAvatar from '@/components/MemberAvatar.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useConfirm } from '@/composables/useConfirm';
import { api } from '@/lib/api';
import { STATUS_LABELS } from '@/lib/books';
import type {
    ShelfBook,
    ShelfEntry,
    ShelfMember,
    ShelfStatus,
} from '@/lib/books';

const props = defineProps<{
    book: ShelfBook | null;
    /** Whose copy is being looked at. */
    memberId: number;
    members: ShelfMember[];
    entries: ShelfEntry[];
    me: number | null;
    today: string;
    canCreate: boolean;
    canEdit: boolean;
}>();
const emit = defineEmits<{ changed: [] }>();
const open = defineModel<boolean>('open', { required: true });
const { confirm } = useConfirm();

const member = (id: number | null) => props.members.find((m) => m.id === id);
const manages = (id: number) =>
    props.canCreate && (props.canEdit || id === props.me);

const copies = computed(() =>
    props.entries.filter((e) => e.book_id === props.book?.id),
);
const entry = computed(() =>
    copies.value.find((e) => e.family_member_id === props.memberId),
);
const others = computed(() =>
    copies.value.filter((e) => e.family_member_id !== props.memberId),
);
// Anyone but me who doesn't have it yet, or only wants to read it.
const suggestTo = computed(() =>
    props.members.filter((m) => {
        const copy = copies.value.find((e) => e.family_member_id === m.id);

        return m.id !== props.me && (!copy || copy.status === 'want');
    }),
);

const review = ref('');
const finishedOn = ref('');
const minutes = ref<number | ''>('');
const target = ref<number | ''>('');
const error = ref<string | null>(null);

watch(
    [open, () => entry.value?.id],
    () => {
        review.value = entry.value?.review ?? '';
        finishedOn.value = entry.value?.finished_on ?? '';
        minutes.value = '';
        target.value = '';
        error.value = null;
    },
    { immediate: true },
);

async function send(
    method: 'POST' | 'PATCH' | 'DELETE',
    url: string,
    body: unknown,
    toast?: string,
): Promise<boolean> {
    error.value = null;
    const res = await api(method, url, body, { toast });
    if (!res.ok) {
        error.value = res.message ?? 'Could not save that.';

        return false;
    }
    emit('changed');

    return true;
}

const patch = (body: Record<string, unknown>, toast?: string) =>
    send('PATCH', `/books/shelf/${entry.value!.id}`, body, toast);

const setOwned = (owned: boolean) =>
    send('PATCH', `/books/${props.book!.id}/owned`, { owned });

async function addCopy(status: ShelfStatus) {
    const b = props.book!;
    await send(
        'POST',
        '/books',
        {
            family_member_id: props.memberId,
            status,
            title: b.title,
            author: b.author,
        },
        'Added to the shelf',
    );
}

async function remove() {
    if (!(await confirm(`Remove "${props.book!.title}" from this shelf?`)))
        return;
    if (await send('DELETE', `/books/shelf/${entry.value!.id}`, undefined)) {
        open.value = false;
    }
}

async function suggest() {
    const name = member(Number(target.value))?.name;
    if (
        await send(
            'POST',
            `/books/${props.book!.id}/recommend`,
            { family_member_id: target.value },
            `Suggested to ${name}`,
        )
    ) {
        target.value = '';
    }
}

// Saves a normal reading-log entry on the School page, so points and approval work as usual.
async function logReading() {
    if (
        await send(
            'POST',
            '/school/reading',
            {
                family_member_id: props.memberId,
                title: props.book!.title.slice(0, 150),
                read_on: props.today,
                minutes: minutes.value || null,
            },
            'Added to the reading log',
        )
    ) {
        minutes.value = '';
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent v-if="book" class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>{{ book.title }}</DialogTitle>
                <DialogDescription>
                    {{
                        [book.author, book.year].filter(Boolean).join(' · ') ||
                        'Family bookshelf'
                    }}
                </DialogDescription>
            </DialogHeader>

            <div class="flex gap-3">
                <BookCover :cover-id="book.cover_id" class="w-20" />
                <div class="min-w-0 flex-1 space-y-2">
                    <p class="text-sm font-medium">
                        {{ member(memberId)?.name }}'s shelf
                    </p>
                    <p
                        v-if="entry?.recommended_by"
                        class="text-sm text-muted-foreground"
                    >
                        Suggested by {{ member(entry.recommended_by)?.name }}
                    </p>
                    <div
                        v-if="manages(memberId)"
                        class="flex flex-wrap gap-1"
                        role="group"
                        aria-label="Shelf"
                    >
                        <Button
                            v-for="(label, key) in STATUS_LABELS"
                            :key="key"
                            size="sm"
                            class="h-10"
                            :variant="
                                entry?.status === key ? 'default' : 'outline'
                            "
                            :aria-pressed="entry?.status === key"
                            @click="
                                entry ? patch({ status: key }) : addCopy(key)
                            "
                        >
                            {{ label }}
                        </Button>
                    </div>
                    <p v-else class="text-sm text-muted-foreground">
                        {{
                            entry
                                ? STATUS_LABELS[entry.status]
                                : 'Not on this shelf'
                        }}
                    </p>
                </div>
            </div>

            <label
                v-if="canCreate"
                class="flex min-h-10 items-center gap-2 text-sm"
            >
                <input
                    type="checkbox"
                    class="size-4"
                    :checked="book.owned"
                    @change="
                        setOwned(($event.target as HTMLInputElement).checked)
                    "
                />
                We have a copy at home
            </label>
            <p v-else-if="book.owned" class="text-sm text-muted-foreground">
                We have a copy at home.
            </p>

            <template v-if="entry && manages(memberId)">
                <div v-if="entry.status !== 'want'" class="space-y-2">
                    <StarRating
                        editable
                        :value="entry.rating"
                        @pick="(rating) => patch({ rating })"
                    />
                    <Label for="book-review"
                        >What did you think? (the family can read it)</Label
                    >
                    <Textarea
                        id="book-review"
                        v-model="review"
                        maxlength="1000"
                        rows="3"
                    />
                    <div class="flex flex-wrap items-end gap-2">
                        <div
                            v-if="entry.status === 'finished'"
                            class="space-y-1"
                        >
                            <Label for="book-finished">Finished on</Label>
                            <Input
                                id="book-finished"
                                v-model="finishedOn"
                                type="date"
                                :max="today"
                            />
                        </div>
                        <Button
                            variant="outline"
                            @click="
                                patch(
                                    {
                                        review: review.trim() || null,
                                        ...(entry.status === 'finished'
                                            ? {
                                                  finished_on:
                                                      finishedOn || null,
                                              }
                                            : {}),
                                    },
                                    'Saved',
                                )
                            "
                        >
                            Save
                        </Button>
                    </div>
                </div>

                <form
                    v-if="entry.status === 'reading'"
                    class="flex items-end gap-2 rounded-xl border p-3"
                    @submit.prevent="logReading"
                >
                    <div class="flex-1 space-y-1">
                        <Label for="book-minutes">Minutes read today</Label>
                        <Input
                            id="book-minutes"
                            v-model.number="minutes"
                            type="number"
                            min="1"
                            max="600"
                            inputmode="numeric"
                        />
                    </div>
                    <Button type="submit" variant="outline" :disabled="!minutes"
                        >Log reading</Button
                    >
                </form>
            </template>

            <div v-if="others.length" class="space-y-2">
                <h2 class="text-sm font-semibold">In the family</h2>
                <ul class="space-y-2">
                    <li v-for="o in others" :key="o.id" class="flex gap-2">
                        <MemberAvatar
                            v-if="member(o.family_member_id)"
                            :name="member(o.family_member_id)!.name"
                            :color="member(o.family_member_id)!.color"
                            :src="member(o.family_member_id)!.avatar_url"
                            size="xs"
                        />
                        <div class="min-w-0 text-sm">
                            <p class="flex flex-wrap items-center gap-x-2">
                                <span class="font-medium">{{
                                    member(o.family_member_id)?.name
                                }}</span>
                                <span class="text-muted-foreground">{{
                                    STATUS_LABELS[o.status]
                                }}</span>
                                <StarRating :value="o.rating" />
                            </p>
                            <p v-if="o.review" class="whitespace-pre-line">
                                {{ o.review }}
                            </p>
                        </div>
                    </li>
                </ul>
            </div>

            <form
                v-if="canCreate && suggestTo.length"
                class="flex items-end gap-2"
                @submit.prevent="suggest"
            >
                <div class="flex-1 space-y-1">
                    <Label for="book-suggest">Suggest it to someone</Label>
                    <select
                        id="book-suggest"
                        v-model="target"
                        class="h-10 w-full rounded-md border bg-background px-2 text-sm"
                    >
                        <option value="">Pick a person</option>
                        <option
                            v-for="m in suggestTo"
                            :key="m.id"
                            :value="m.id"
                        >
                            {{ m.name }}
                        </option>
                    </select>
                </div>
                <Button type="submit" variant="outline" :disabled="!target"
                    >Suggest</Button
                >
            </form>

            <p v-if="error" class="text-sm text-destructive" role="alert">
                {{ error }}
            </p>
            <Button
                v-if="entry && manages(memberId)"
                variant="ghost"
                class="self-start text-destructive"
                @click="remove"
            >
                Remove from this shelf
            </Button>
        </DialogContent>
    </Dialog>
</template>
