<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Library, Plus, Target } from '@lucide/vue';
import { computed, ref } from 'vue';
import AddBookDialog from '@/components/books/AddBookDialog.vue';
import BookCover from '@/components/books/BookCover.vue';
import BookDialog from '@/components/books/BookDialog.vue';
import StarRating from '@/components/books/StarRating.vue';
import EmptyState from '@/components/EmptyState.vue';
import MemberAvatar from '@/components/MemberAvatar.vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import { matchesOwned, OWNED_FILTERS, STATUS_LABELS } from '@/lib/books';
import type {
    OwnedFilter,
    ShelfBook,
    ShelfEntry,
    ShelfMember,
    ShelfStatus,
} from '@/lib/books';
import type { BreadcrumbItem } from '@/types';

const props = defineProps<{
    members: ShelfMember[];
    books: ShelfBook[];
    entries: ShelfEntry[];
    goals: Record<number, number>;
    me: number | null;
    today: string;
    can: { create: boolean; edit: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Bookshelf', href: '/books' }];

// 0 = the whole family's books.
const who = ref(props.me ?? props.members[0]?.id ?? 0);
const shelf = ref<ShelfStatus>('reading');
const filter = ref('');
const ownedFilter = ref<OwnedFilter>('all');

const manageable = computed(() =>
    props.members.filter(
        (m) => props.can.create && (props.can.edit || m.id === props.me),
    ),
);
const book = (id: number) => props.books.find((b) => b.id === id);
const member = (id: number | null) => props.members.find((m) => m.id === id);

const mine = computed(() =>
    props.entries.filter((e) => e.family_member_id === who.value),
);
const onShelf = computed(() =>
    mine.value.filter((e) => {
        const b = book(e.book_id);

        return (
            e.status === shelf.value &&
            !!b &&
            matchesOwned(b, ownedFilter.value)
        );
    }),
);
const count = (status: ShelfStatus) =>
    mine.value.filter((e) => e.status === status).length;

const year = computed(() => props.today.slice(0, 4));
const finishedThisYear = computed(
    () =>
        mine.value.filter((e) => e.finished_on?.startsWith(year.value)).length,
);
const goal = computed(() => props.goals[who.value] ?? 0);

const familyBooks = computed(() => {
    const q = filter.value.trim().toLowerCase();

    return props.books
        .filter(
            (b) =>
                matchesOwned(b, ownedFilter.value) &&
                (!q ||
                    `${b.title} ${b.author ?? ''}`.toLowerCase().includes(q)),
        )
        .map((b) => {
            const copies = props.entries.filter((e) => e.book_id === b.id);
            const rated = copies.filter((e) => e.rating);

            return {
                book: b,
                readers: copies
                    .map((e) => member(e.family_member_id))
                    .filter((m): m is ShelfMember => !!m),
                stars: rated.length
                    ? Math.round(
                          rated.reduce((sum, e) => sum + e.rating!, 0) /
                              rated.length,
                      )
                    : null,
            };
        })
        .sort((a, b) => (b.stars ?? 0) - (a.stars ?? 0));
});

const reload = () => router.reload({ only: ['books', 'entries', 'goals'] });

// ── one book ──
// `?book=ID` (from Ctrl+K) opens it straight away.
const asked = Number(
    typeof window === 'undefined'
        ? 0
        : new URLSearchParams(window.location.search).get('book'),
);
const openId = ref<number | null>(book(asked) ? asked : null);
const openMember = ref(who.value);
const openBook = computed(() =>
    openId.value === null ? null : (book(openId.value) ?? null),
);
const bookOpen = computed({
    get: () => openBook.value !== null,
    set: (v) => {
        if (!v) openId.value = null;
    },
});

function show(id: number) {
    openMember.value = who.value || props.me || props.members[0]?.id || 0;
    openId.value = id;
}

// ── add and goal ──
const adding = ref(false);
const addFor = computed(
    () =>
        manageable.value.find((m) => m.id === who.value)?.id ??
        manageable.value[0]?.id ??
        0,
);

function added(memberId: number, status: ShelfStatus) {
    who.value = memberId;
    shelf.value = status;
    reload();
}

const goalOpen = ref(false);
const goalTarget = ref<number | ''>('');

function editGoal() {
    goalTarget.value = goal.value || '';
    goalOpen.value = true;
}
async function saveGoal() {
    const res = await api(
        'PUT',
        '/books/goal',
        { family_member_id: who.value, target: Number(goalTarget.value) || 0 },
        { toast: 'Saved' },
    );
    if (res.ok) {
        goalOpen.value = false;
        reload();
    }
}
</script>

<template>
    <Head title="Bookshelf" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Bookshelf
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        What the family is reading, and what's worth passing on.
                    </p>
                </div>
                <Button v-if="manageable.length" @click="adding = true">
                    <Plus class="mr-1 size-4" /> Add a book
                </Button>
            </div>

            <div
                class="flex flex-wrap gap-2"
                role="group"
                aria-label="Whose shelf"
            >
                <button
                    v-for="m in members"
                    :key="m.id"
                    type="button"
                    class="flex min-h-10 items-center gap-2 rounded-full border px-3 text-sm"
                    :class="
                        who === m.id
                            ? 'border-primary bg-primary/10 font-medium'
                            : 'bg-card'
                    "
                    :aria-pressed="who === m.id"
                    @click="who = m.id"
                >
                    <MemberAvatar
                        :name="m.name"
                        :color="m.color"
                        :src="m.avatar_url"
                        size="xs"
                    />
                    {{ m.name }}
                </button>
                <button
                    type="button"
                    class="min-h-10 rounded-full border px-4 text-sm"
                    :class="
                        who === 0
                            ? 'border-primary bg-primary/10 font-medium'
                            : 'bg-card'
                    "
                    :aria-pressed="who === 0"
                    @click="who = 0"
                >
                    All books
                </button>
            </div>

            <template v-if="who">
                <div class="rounded-2xl border bg-card p-4 shadow-card">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm">
                            <span class="font-display text-2xl">{{
                                finishedThisYear
                            }}</span>
                            <template v-if="goal"> of {{ goal }}</template>
                            {{
                                (goal || finishedThisYear) === 1
                                    ? 'book'
                                    : 'books'
                            }}
                            in {{ year }}
                        </p>
                        <Button
                            v-if="manageable.some((m) => m.id === who)"
                            variant="outline"
                            @click="editGoal"
                        >
                            <Target class="mr-1 size-4" />
                            {{ goal ? 'Change goal' : 'Set a goal' }}
                        </Button>
                    </div>
                    <div
                        v-if="goal"
                        class="mt-2 h-2 overflow-hidden rounded-full bg-muted"
                        role="progressbar"
                        aria-label="Reading goal"
                        :aria-valuenow="Math.min(finishedThisYear, goal)"
                        aria-valuemin="0"
                        :aria-valuemax="goal"
                    >
                        <div
                            class="h-full bg-primary"
                            :style="{
                                width: `${Math.min(100, (finishedThisYear / goal) * 100)}%`,
                            }"
                        />
                    </div>
                </div>

                <div
                    role="tablist"
                    class="grid grid-cols-3 rounded-xl border bg-card p-1 shadow-card"
                >
                    <button
                        v-for="(label, key) in STATUS_LABELS"
                        :key="key"
                        role="tab"
                        type="button"
                        :aria-selected="shelf === key"
                        class="min-h-10 rounded-lg px-2 text-sm"
                        :class="
                            shelf === key
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground'
                        "
                        @click="shelf = key"
                    >
                        {{ label }} ({{ count(key) }})
                    </button>
                </div>

                <div
                    class="flex flex-wrap gap-2"
                    role="group"
                    aria-label="Have we got it"
                >
                    <button
                        v-for="(label, key) in OWNED_FILTERS"
                        :key="key"
                        type="button"
                        class="min-h-10 rounded-full border px-4 text-sm"
                        :class="
                            ownedFilter === key
                                ? 'border-primary bg-primary/10 font-medium'
                                : 'bg-card'
                        "
                        :aria-pressed="ownedFilter === key"
                        @click="ownedFilter = key"
                    >
                        {{ label }}
                    </button>
                </div>

                <EmptyState
                    v-if="!onShelf.length"
                    :icon="Library"
                    title="Nothing on this shelf"
                    description="Add a book by searching for its title or scanning the barcode on the back."
                >
                    <Button
                        v-if="manageable.some((m) => m.id === who)"
                        @click="adding = true"
                    >
                        <Plus class="mr-1 size-4" /> Add a book
                    </Button>
                </EmptyState>
                <ul v-else class="grid gap-2 sm:grid-cols-2">
                    <li v-for="e in onShelf" :key="e.id">
                        <button
                            type="button"
                            class="flex h-full w-full gap-3 rounded-2xl border bg-card p-3 text-left shadow-card"
                            @click="show(e.book_id)"
                        >
                            <BookCover
                                :cover-id="book(e.book_id)?.cover_id ?? null"
                                class="w-14"
                            />
                            <span class="min-w-0 flex-1">
                                <span class="block font-medium">{{
                                    book(e.book_id)?.title
                                }}</span>
                                <span
                                    class="block text-sm text-muted-foreground"
                                    >{{ book(e.book_id)?.author }}</span
                                >
                                <StarRating :value="e.rating" />
                                <span
                                    v-if="book(e.book_id)?.owned"
                                    class="block text-sm text-muted-foreground"
                                    >At home</span
                                >
                                <span
                                    v-if="e.recommended_by"
                                    class="block text-sm text-primary"
                                >
                                    Suggested by
                                    {{ member(e.recommended_by)?.name }}
                                </span>
                            </span>
                        </button>
                    </li>
                </ul>
            </template>

            <template v-else>
                <Input
                    v-model="filter"
                    type="search"
                    aria-label="Filter the family's books"
                    placeholder="Filter by title or author"
                />
                <div
                    class="flex flex-wrap gap-2"
                    role="group"
                    aria-label="Have we got it"
                >
                    <button
                        v-for="(label, key) in OWNED_FILTERS"
                        :key="key"
                        type="button"
                        class="min-h-10 rounded-full border px-4 text-sm"
                        :class="
                            ownedFilter === key
                                ? 'border-primary bg-primary/10 font-medium'
                                : 'bg-card'
                        "
                        :aria-pressed="ownedFilter === key"
                        @click="ownedFilter = key"
                    >
                        {{ label }}
                    </button>
                </div>

                <EmptyState
                    v-if="!familyBooks.length"
                    :icon="Library"
                    title="No books yet"
                    description="Books anyone adds to a shelf show up here, best rated first."
                />
                <ul v-else class="grid gap-2 sm:grid-cols-2">
                    <li v-for="f in familyBooks" :key="f.book.id">
                        <button
                            type="button"
                            class="flex h-full w-full gap-3 rounded-2xl border bg-card p-3 text-left shadow-card"
                            @click="show(f.book.id)"
                        >
                            <BookCover
                                :cover-id="f.book.cover_id"
                                class="w-14"
                            />
                            <span class="min-w-0 flex-1">
                                <span class="block font-medium">{{
                                    f.book.title
                                }}</span>
                                <span
                                    class="block text-sm text-muted-foreground"
                                    >{{ f.book.author }}</span
                                >
                                <StarRating :value="f.stars" />
                                <span
                                    v-if="f.book.owned"
                                    class="block text-sm text-muted-foreground"
                                    >At home</span
                                >
                                <span class="mt-1 flex -space-x-1">
                                    <MemberAvatar
                                        v-for="m in f.readers"
                                        :key="m.id"
                                        :name="m.name"
                                        :color="m.color"
                                        :src="m.avatar_url"
                                        size="xs"
                                    />
                                </span>
                            </span>
                        </button>
                    </li>
                </ul>
            </template>
        </PageShell>

        <AddBookDialog
            v-model:open="adding"
            :members="manageable"
            :member-id="addFor"
            :status="shelf"
            @added="added"
        />
        <BookDialog
            v-model:open="bookOpen"
            :book="openBook"
            :member-id="openMember"
            :members="members"
            :entries="entries"
            :me="me"
            :today="today"
            :can-create="can.create"
            :can-edit="can.edit"
            @changed="reload"
        />

        <Dialog v-model:open="goalOpen">
            <DialogContent class="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>Books to read in {{ year }}</DialogTitle>
                    <DialogDescription>
                        Leave it empty to have no goal.
                    </DialogDescription>
                </DialogHeader>
                <form class="flex gap-2" @submit.prevent="saveGoal">
                    <Input
                        v-model.number="goalTarget"
                        type="number"
                        min="0"
                        max="500"
                        inputmode="numeric"
                        aria-label="Number of books"
                    />
                    <Button type="submit">Save</Button>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
