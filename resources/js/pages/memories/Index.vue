<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    BookHeart,
    Flag,
    ImagePlus,
    MessageCircleHeart,
    Pencil,
    Plus,
    Printer,
    Search,
    Sparkles,
    Trash2,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import MemberAvatar from '@/components/MemberAvatar.vue';
import GalleryPicker from '@/components/memories/GalleryPicker.vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useConfirm } from '@/composables/useConfirm';
import { toast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';
import type {
    MemoryEntry,
    MemoryFilters,
    MemoryKind,
    MemoryPerson,
    MemoryPhoto,
} from '@/types/memories';

const { confirm: ask } = useConfirm();

const props = defineProps<{
    memories: MemoryEntry[];
    total: number;
    limit: number;
    members: MemoryPerson[];
    years: number[];
    filters: MemoryFilters;
    today: string;
    maxPhotos: number;
    canPickPhotos: boolean;
    myMemberId: number | null;
    can: { create: boolean; edit: boolean; delete: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Family', href: '/family' },
    { title: 'Memories' },
];

const KINDS: { key: MemoryKind; label: string; icon: typeof Flag }[] = [
    { key: 'quote', label: 'Said', icon: MessageCircleHeart },
    { key: 'memory', label: 'Memory', icon: BookHeart },
    { key: 'milestone', label: 'Milestone', icon: Flag },
];
const kindMeta = (k: MemoryKind) => KINDS.find((x) => x.key === k)!;

const personById = computed(
    () => new Map(props.members.map((m) => [m.id, m] as const)),
);

// --- filters (kept in the URL so the view can be shared and survives reloads) ----
const search = ref(props.filters.q);
let searchTimer: ReturnType<typeof setTimeout> | undefined;

function visit(patch: Partial<Record<string, string | number | null>>) {
    const next = {
        kind: props.filters.kind,
        member: props.filters.member,
        year: props.filters.year,
        q: props.filters.q || null,
        ...patch,
    };
    const query = Object.fromEntries(
        Object.entries(next).filter(([, v]) => v !== null && v !== ''),
    );
    router.get('/memories', query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

watch(search, (v) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => visit({ q: v.trim() || null }), 300);
});

const filtered = computed(
    () =>
        props.filters.kind !== null ||
        props.filters.member !== null ||
        props.filters.year !== null ||
        props.filters.q !== '',
);

function clearFilters() {
    search.value = '';
    router.get('/memories', {}, { preserveState: true, replace: true });
}

function printPage() {
    window.print();
}

function showMore() {
    visit({ limit: props.limit + 40 });
}

// --- grouping by month ------------------------------------------------------
const groups = computed(() => {
    const out: { key: string; label: string; items: MemoryEntry[] }[] = [];
    for (const m of props.memories) {
        const key = m.happened_on.slice(0, 7);
        let g = out[out.length - 1];
        if (!g || g.key !== key) {
            g = {
                key,
                label: new Date(`${key}-01T00:00:00`).toLocaleDateString(
                    undefined,
                    { month: 'long', year: 'numeric' },
                ),
                items: [],
            };
            out.push(g);
        }
        g.items.push(m);
    }

    return out;
});

function dayLabel(iso: string): string {
    return new Date(`${iso}T00:00:00`).toLocaleDateString(undefined, {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
    });
}

// --- add / edit ---------------------------------------------------------------
const LAST_SPEAKER = 'memories-last-speaker';

const dialogOpen = ref(false);
const editingId = ref<number | null>(null);
const saving = ref(false);
const formError = ref('');
const form = ref({
    kind: 'quote' as MemoryKind,
    speaker: null as number | null,
    title: '',
    body: '',
    date: props.today,
    people: [] as number[],
    photos: [] as MemoryPhoto[],
});

function lastSpeaker(): number | null {
    try {
        const id = Number(localStorage.getItem(LAST_SPEAKER));

        return props.members.some((m) => m.id === id) ? id : null;
    } catch {
        return null;
    }
}

function openAdd(kind: MemoryKind = 'quote') {
    editingId.value = null;
    formError.value = '';
    form.value = {
        kind,
        speaker: lastSpeaker(),
        title: '',
        body: '',
        date: props.today,
        people: [],
        photos: [],
    };
    dialogOpen.value = true;
}

function openEdit(m: MemoryEntry) {
    editingId.value = m.id;
    formError.value = '';
    form.value = {
        kind: m.kind,
        speaker: m.family_member_id,
        title: m.title ?? '',
        body: m.body,
        date: m.happened_on,
        people: [...m.people],
        photos: [...m.photos],
    };
    dialogOpen.value = true;
}

function togglePerson(id: number) {
    const list = form.value.people;
    form.value.people = list.includes(id)
        ? list.filter((p) => p !== id)
        : [...list, id];
}

const canSave = computed(
    () =>
        form.value.body.trim() !== '' &&
        (form.value.kind !== 'quote' || form.value.speaker !== null),
);

async function save() {
    if (!canSave.value) return;
    saving.value = true;
    formError.value = '';
    const f = form.value;
    const body = {
        kind: f.kind,
        family_member_id: f.speaker,
        title: f.kind === 'quote' ? null : f.title.trim() || null,
        body: f.body.trim(),
        happened_on: f.date,
        people: f.kind === 'quote' ? [] : f.people,
        // Only sent when the user can see the gallery, so a save never wipes photos they can't see.
        ...(props.canPickPhotos ? { photos: f.photos.map((p) => p.id) } : {}),
    };
    const res = editingId.value
        ? await api('PUT', `/memories/${editingId.value}`, body)
        : await api('POST', '/memories', body);
    saving.value = false;
    if (!res.ok) {
        formError.value = res.message ?? 'Could not save — check the details.';

        return;
    }
    if (f.kind === 'quote' && f.speaker) {
        try {
            localStorage.setItem(LAST_SPEAKER, String(f.speaker));
        } catch {
            /* storage unavailable */
        }
    }
    dialogOpen.value = false;
    // Offline: it is kept on the device (the api helper already said so) and sent later.
    if (res.queued) return;
    toast.success(editingId.value ? 'Saved' : 'Remembered ✨');
    router.reload();
}

// --- photos -------------------------------------------------------------------
const pickerOpen = ref(false);
const viewing = ref<MemoryPhoto | null>(null);
const viewingOpen = computed({
    get: () => viewing.value !== null,
    set: (open: boolean) => {
        if (!open) viewing.value = null;
    },
});

function removePhoto(id: number) {
    form.value.photos = form.value.photos.filter((p) => p.id !== id);
}

async function remove(m: MemoryEntry) {
    if (!(await ask('Delete this entry? This can’t be undone.'))) return;
    const res = await api('DELETE', `/memories/${m.id}`, undefined, {
        toast: 'Deleted',
    });
    if (res.ok) router.reload();
}
</script>

<template>
    <Head title="Memories" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg" section="family">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Memories
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Things the kids said, little moments and milestones —
                        kept for later.
                    </p>
                </div>
                <div class="flex items-center gap-2 print:hidden">
                    <Button
                        variant="outline"
                        size="icon"
                        aria-label="Print"
                        @click="printPage"
                    >
                        <Printer class="size-4" />
                    </Button>
                    <Button v-if="can.create" @click="openAdd()">
                        <Plus class="mr-1 size-4" /> Add
                    </Button>
                </div>
            </div>

            <!-- Filters -->
            <div
                v-if="total > 0 || filtered"
                class="mt-4 space-y-3 print:hidden"
            >
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        v-model="search"
                        type="search"
                        placeholder="Search memories"
                        aria-label="Search memories"
                        class="pl-9"
                    />
                </div>

                <div
                    class="flex flex-wrap gap-2"
                    role="group"
                    aria-label="Type"
                >
                    <button
                        v-for="k in KINDS"
                        :key="k.key"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm"
                        :class="
                            filters.kind === k.key
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :aria-pressed="filters.kind === k.key"
                        @click="
                            visit({
                                kind: filters.kind === k.key ? null : k.key,
                            })
                        "
                    >
                        <component :is="k.icon" class="size-3.5" />
                        {{ k.label }}
                    </button>
                    <label class="sr-only" for="memory-year">Year</label>
                    <select
                        id="memory-year"
                        class="rounded-full border bg-background px-3 py-1 text-sm"
                        :value="filters.year ?? ''"
                        @change="
                            visit({
                                year:
                                    ($event.target as HTMLSelectElement)
                                        .value || null,
                            })
                        "
                    >
                        <option value="">Any year</option>
                        <option v-for="y in years" :key="y" :value="y">
                            {{ y }}
                        </option>
                    </select>
                </div>

                <div
                    v-if="members.length > 1"
                    class="flex flex-wrap gap-2"
                    role="group"
                    aria-label="Person"
                >
                    <button
                        v-for="m in members"
                        :key="m.id"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-full border py-1 pr-3 pl-1.5 text-sm"
                        :class="
                            filters.member === m.id
                                ? 'border-primary bg-primary/10 text-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :aria-pressed="filters.member === m.id"
                        @click="
                            visit({
                                member: filters.member === m.id ? null : m.id,
                            })
                        "
                    >
                        <MemberAvatar
                            :name="m.name"
                            :color="m.color"
                            :src="m.avatar_url"
                            size="xs"
                        />
                        {{ m.name }}
                    </button>
                </div>
            </div>

            <!-- Empty states -->
            <EmptyState
                v-if="total === 0 && !filtered"
                class="mt-6"
                :icon="Sparkles"
                title="Start your family’s story"
                description="Jot down the funny things the kids say, the little moments and the firsts — you’ll be glad you did."
            >
                <Button v-if="can.create" @click="openAdd('quote')">
                    <MessageCircleHeart class="mr-1 size-4" /> Add something
                    they said
                </Button>
            </EmptyState>
            <EmptyState
                v-else-if="total === 0"
                class="mt-6"
                :icon="Search"
                title="Nothing matches"
                description="Try a different search or clear the filters."
            >
                <Button variant="outline" @click="clearFilters">
                    Clear filters
                </Button>
            </EmptyState>

            <!-- Timeline -->
            <section
                v-for="g in groups"
                :key="g.key"
                class="mt-6"
                :aria-label="g.label"
            >
                <h2
                    class="mb-2 text-sm font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    {{ g.label }}
                </h2>
                <ul class="space-y-3">
                    <li
                        v-for="m in g.items"
                        :key="m.id"
                        class="break-inside-avoid rounded-xl border bg-card p-4"
                    >
                        <div class="flex items-start gap-3">
                            <MemberAvatar
                                v-if="m.speaker"
                                :name="m.speaker.name"
                                :color="m.speaker.color"
                                :src="m.speaker.avatar_url"
                                size="md"
                            />
                            <span
                                v-else
                                class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary"
                                aria-hidden="true"
                            >
                                <component
                                    :is="kindMeta(m.kind).icon"
                                    class="size-5"
                                />
                            </span>

                            <div class="min-w-0 flex-1">
                                <p
                                    v-if="m.title"
                                    class="font-semibold break-words"
                                >
                                    {{ m.title }}
                                </p>
                                <blockquote
                                    v-if="m.kind === 'quote'"
                                    class="border-l-2 border-primary/40 pl-3 text-base break-words whitespace-pre-line"
                                >
                                    “{{ m.body }}”
                                </blockquote>
                                <p
                                    v-else
                                    class="text-sm break-words whitespace-pre-line"
                                >
                                    {{ m.body }}
                                </p>

                                <p
                                    class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground"
                                >
                                    <span v-if="m.speaker" class="font-medium">
                                        {{ m.speaker.name
                                        }}<template v-if="m.age">
                                            , {{ m.age }}</template
                                        >
                                    </span>
                                    <span>{{ dayLabel(m.happened_on) }}</span>
                                    <span
                                        v-if="m.kind !== 'quote'"
                                        class="inline-flex items-center gap-1"
                                    >
                                        <component
                                            :is="kindMeta(m.kind).icon"
                                            class="size-3"
                                        />
                                        {{ kindMeta(m.kind).label }}
                                    </span>
                                </p>

                                <ul
                                    v-if="m.people.length"
                                    class="mt-2 flex flex-wrap gap-1.5"
                                    aria-label="Who was there"
                                >
                                    <li
                                        v-for="id in m.people"
                                        :key="id"
                                        class="inline-flex items-center gap-1 rounded-full bg-muted py-0.5 pr-2 pl-1 text-xs"
                                    >
                                        <MemberAvatar
                                            v-if="personById.get(id)"
                                            :name="personById.get(id)!.name"
                                            :color="personById.get(id)!.color"
                                            :src="
                                                personById.get(id)!.avatar_url
                                            "
                                            size="xs"
                                        />
                                        {{ personById.get(id)?.name }}
                                    </li>
                                </ul>

                                <ul
                                    v-if="m.photos.length"
                                    class="mt-3 flex flex-wrap gap-1.5"
                                    aria-label="Photos"
                                >
                                    <li v-for="ph in m.photos" :key="ph.id">
                                        <button
                                            type="button"
                                            class="block size-16 overflow-hidden rounded-md bg-muted"
                                            aria-label="View photo"
                                            @click="viewing = ph"
                                        >
                                            <img
                                                v-if="ph.thumb_url"
                                                :src="ph.thumb_url"
                                                alt=""
                                                class="size-full object-cover"
                                                loading="lazy"
                                            />
                                        </button>
                                    </li>
                                </ul>
                            </div>

                            <div
                                v-if="can.edit || can.delete"
                                class="flex shrink-0 gap-1 print:hidden"
                            >
                                <Button
                                    v-if="can.edit"
                                    variant="ghost"
                                    size="icon"
                                    class="size-8"
                                    aria-label="Edit"
                                    @click="openEdit(m)"
                                >
                                    <Pencil class="size-4" />
                                </Button>
                                <Button
                                    v-if="can.delete"
                                    variant="ghost"
                                    size="icon"
                                    class="size-8 text-destructive"
                                    aria-label="Delete"
                                    @click="remove(m)"
                                >
                                    <Trash2 class="size-4" />
                                </Button>
                            </div>
                        </div>
                    </li>
                </ul>
            </section>

            <div
                v-if="memories.length < total"
                class="mt-6 text-center print:hidden"
            >
                <Button variant="outline" @click="showMore">
                    Show more ({{ total - memories.length }} left)
                </Button>
            </div>
        </PageShell>

        <Dialog v-model:open="dialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {{ editingId ? 'Edit entry' : 'Add to memories' }}
                    </DialogTitle>
                    <DialogDescription>
                        {{
                            form.kind === 'quote'
                                ? 'Write it down exactly as they said it.'
                                : 'A moment worth keeping.'
                        }}
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="save">
                    <div
                        class="grid grid-cols-3 gap-1 rounded-md border p-0.5 text-sm"
                        role="group"
                        aria-label="Type"
                    >
                        <button
                            v-for="k in KINDS"
                            :key="k.key"
                            type="button"
                            class="rounded px-2 py-1.5"
                            :class="
                                form.kind === k.key
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            :aria-pressed="form.kind === k.key"
                            @click="form.kind = k.key"
                        >
                            {{ k.label }}
                        </button>
                    </div>

                    <div v-if="form.kind === 'quote'" class="space-y-2">
                        <Label>Who said it?</Label>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="m in members"
                                :key="m.id"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-full border py-1 pr-3 pl-1.5 text-sm"
                                :class="
                                    form.speaker === m.id
                                        ? 'border-primary bg-primary/10'
                                        : 'text-muted-foreground'
                                "
                                :aria-pressed="form.speaker === m.id"
                                @click="form.speaker = m.id"
                            >
                                <MemberAvatar
                                    :name="m.name"
                                    :color="m.color"
                                    :src="m.avatar_url"
                                    size="xs"
                                />
                                {{ m.name }}
                            </button>
                        </div>
                    </div>

                    <div v-else class="space-y-2">
                        <Label for="memory-title">Title (optional)</Label>
                        <Input
                            id="memory-title"
                            v-model="form.title"
                            maxlength="150"
                            placeholder="First day at the beach"
                        />
                    </div>

                    <div class="space-y-2">
                        <Label for="memory-body">
                            {{
                                form.kind === 'quote'
                                    ? 'What they said'
                                    : 'What happened'
                            }}
                        </Label>
                        <Textarea
                            id="memory-body"
                            v-model="form.body"
                            rows="4"
                            maxlength="2000"
                            required
                            autofocus
                        />
                    </div>

                    <div class="space-y-2">
                        <Label for="memory-date">When</Label>
                        <Input
                            id="memory-date"
                            v-model="form.date"
                            type="date"
                            :max="today"
                            required
                        />
                    </div>

                    <div v-if="form.kind !== 'quote'" class="space-y-2">
                        <Label>Who was there?</Label>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="m in members"
                                :key="m.id"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-full border py-1 pr-3 pl-1.5 text-sm"
                                :class="
                                    form.people.includes(m.id)
                                        ? 'border-primary bg-primary/10'
                                        : 'text-muted-foreground'
                                "
                                :aria-pressed="form.people.includes(m.id)"
                                @click="togglePerson(m.id)"
                            >
                                <MemberAvatar
                                    :name="m.name"
                                    :color="m.color"
                                    :src="m.avatar_url"
                                    size="xs"
                                />
                                {{ m.name }}
                            </button>
                        </div>
                    </div>

                    <div v-if="canPickPhotos" class="space-y-2">
                        <Label>Photos</Label>
                        <div class="flex flex-wrap items-center gap-2">
                            <div
                                v-for="ph in form.photos"
                                :key="ph.id"
                                class="relative size-16 overflow-hidden rounded-md bg-muted"
                            >
                                <img
                                    v-if="ph.thumb_url"
                                    :src="ph.thumb_url"
                                    alt=""
                                    class="size-full object-cover"
                                />
                                <button
                                    type="button"
                                    class="absolute top-0.5 right-0.5 flex size-6 items-center justify-center rounded-full bg-background/90 text-xs"
                                    aria-label="Remove photo"
                                    @click="removePhoto(ph.id)"
                                >
                                    ✕
                                </button>
                            </div>
                            <Button
                                v-if="form.photos.length < maxPhotos"
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="pickerOpen = true"
                            >
                                <ImagePlus class="mr-1 size-4" />
                                {{
                                    form.photos.length ? 'Change' : 'Add photos'
                                }}
                            </Button>
                        </div>
                    </div>

                    <p
                        v-if="formError"
                        class="text-sm text-destructive"
                        role="alert"
                    >
                        {{ formError }}
                    </p>

                    <DialogFooter>
                        <Button type="submit" :disabled="saving || !canSave">
                            {{ saving ? 'Saving…' : 'Save' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <GalleryPicker
            v-model:open="pickerOpen"
            :selected="form.photos"
            :max="maxPhotos"
            @confirm="form.photos = $event"
        />

        <Dialog v-model:open="viewingOpen">
            <DialogContent class="sm:max-w-3xl">
                <DialogHeader class="sr-only">
                    <DialogTitle>Photo</DialogTitle>
                    <DialogDescription
                        >A larger view of the photo.</DialogDescription
                    >
                </DialogHeader>
                <img
                    v-if="viewing"
                    :src="viewing.url ?? viewing.thumb_url ?? ''"
                    alt=""
                    class="max-h-[75dvh] w-full rounded-lg object-contain"
                />
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
