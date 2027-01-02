<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import BarcodeScanButton from '@/components/BarcodeScanButton.vue';
import BookCover from '@/components/books/BookCover.vue';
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
import { api } from '@/lib/api';
import { STATUS_LABELS } from '@/lib/books';
import type { FoundBook, ShelfMember, ShelfStatus } from '@/lib/books';

const props = defineProps<{
    members: ShelfMember[];
    memberId: number;
    status: ShelfStatus;
}>();
const emit = defineEmits<{ added: [memberId: number, status: ShelfStatus] }>();
const open = defineModel<boolean>('open', { required: true });

const who = ref(props.memberId);
const owned = ref(false);
const shelf = ref<ShelfStatus>(props.status);
const term = ref('');
const results = ref<FoundBook[]>([]);
const note = ref<string | null>(null);
const error = ref<string | null>(null);
const saving = ref(false);
const byHand = ref(false);
const author = ref('');
let timer: ReturnType<typeof setTimeout> | undefined;

watch(open, (isOpen) => {
    if (!isOpen) return;
    who.value = props.memberId;
    owned.value = false;
    shelf.value = props.status;
    term.value = '';
    author.value = '';
    results.value = [];
    note.value = null;
    error.value = null;
    byHand.value = false;
});

watch(term, (value) => {
    clearTimeout(timer);
    error.value = null;
    const q = value.trim();
    if (byHand.value || q.length < 3) {
        results.value = [];
        note.value = null;

        return;
    }
    note.value = 'Searching…';
    timer = setTimeout(async () => {
        const res = await fetch(`/books/search?q=${encodeURIComponent(q)}`, {
            headers: { Accept: 'application/json' },
        }).catch(() => null);
        const data = await res?.json().catch(() => null);
        if (term.value.trim() !== q) return;
        results.value = res?.ok ? (data?.books ?? []) : [];
        note.value = !res?.ok
            ? (data?.message ?? "Couldn't search. Add the book by hand.")
            : results.value.length
              ? null
              : 'Nothing found. Add the book by hand.';
    }, 350);
});

const canAddByHand = computed(() => term.value.trim().length > 0);

async function add(book: Partial<FoundBook> & { title: string }) {
    if (saving.value) return;
    saving.value = true;
    error.value = null;
    const res = await api(
        'POST',
        '/books',
        {
            ...book,
            family_member_id: who.value,
            status: shelf.value,
            owned: owned.value,
        },
        { toast: 'Added to the shelf' },
    );
    saving.value = false;
    if (!res.ok) {
        error.value = res.message ?? 'Could not add that book.';

        return;
    }
    open.value = false;
    emit('added', who.value, shelf.value);
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Add a book</DialogTitle>
                <DialogDescription>
                    Search by title, author or ISBN. Only what you type is sent
                    to Open Library.
                </DialogDescription>
            </DialogHeader>

            <div class="grid grid-cols-2 gap-2">
                <div class="space-y-1">
                    <Label for="book-who">Whose shelf</Label>
                    <select
                        id="book-who"
                        v-model="who"
                        class="h-10 w-full rounded-md border bg-background px-2 text-sm"
                    >
                        <option v-for="m in members" :key="m.id" :value="m.id">
                            {{ m.name }}
                        </option>
                    </select>
                </div>
                <div class="space-y-1">
                    <Label for="book-shelf">Shelf</Label>
                    <select
                        id="book-shelf"
                        v-model="shelf"
                        class="h-10 w-full rounded-md border bg-background px-2 text-sm"
                    >
                        <option
                            v-for="(label, key) in STATUS_LABELS"
                            :key="key"
                            :value="key"
                        >
                            {{ label }}
                        </option>
                    </select>
                </div>
            </div>

            <label class="flex min-h-10 items-center gap-2 text-sm">
                <input v-model="owned" type="checkbox" class="size-4" />
                We have a copy at home
            </label>

            <div class="flex items-center gap-2">
                <Input
                    v-model="term"
                    :aria-label="
                        byHand ? 'Book title' : 'Title, author or ISBN'
                    "
                    :placeholder="
                        byHand ? 'Book title' : 'Title, author or ISBN'
                    "
                    autocomplete="off"
                    maxlength="80"
                />
                <BarcodeScanButton
                    v-if="!byHand"
                    raw
                    @code="(digits) => (term = digits)"
                />
            </div>

            <template v-if="byHand">
                <Input
                    v-model="author"
                    aria-label="Author (optional)"
                    placeholder="Author (optional)"
                    maxlength="150"
                />
                <Button
                    :disabled="saving || !canAddByHand"
                    @click="
                        add({
                            title: term.trim(),
                            author: author.trim() || null,
                        })
                    "
                >
                    Add book
                </Button>
            </template>

            <template v-else>
                <p v-if="note" class="text-sm text-muted-foreground">
                    {{ note }}
                </p>
                <ul v-if="results.length" class="space-y-1">
                    <li v-for="(b, i) in results" :key="i">
                        <button
                            type="button"
                            class="flex w-full items-center gap-3 rounded-xl border bg-card p-2 text-left hover:bg-accent"
                            :disabled="saving"
                            @click="add(b)"
                        >
                            <BookCover :cover-id="b.cover_id" class="w-10" />
                            <span class="min-w-0">
                                <span class="block font-medium">{{
                                    b.title
                                }}</span>
                                <span
                                    class="block text-sm text-muted-foreground"
                                >
                                    {{
                                        [b.author, b.year]
                                            .filter(Boolean)
                                            .join(' · ')
                                    }}
                                </span>
                            </span>
                        </button>
                    </li>
                </ul>
            </template>

            <p v-if="error" class="text-sm text-destructive" role="alert">
                {{ error }}
            </p>
            <button
                type="button"
                class="min-h-10 self-start text-sm text-primary underline"
                @click="
                    byHand = !byHand;
                    results = [];
                    note = null;
                "
            >
                {{ byHand ? 'Search instead' : 'Add it by hand' }}
            </button>
        </DialogContent>
    </Dialog>
</template>
