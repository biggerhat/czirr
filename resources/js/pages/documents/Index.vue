<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    FileText,
    History,
    Lock,
    Paperclip,
    Pencil,
    Plus,
    Search,
    ShieldAlert,
    Trash2,
} from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import MemberAvatar from '@/components/MemberAvatar.vue';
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
import { usePermissions } from '@/composables/usePermissions';
import { toast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';
import type {
    DocumentActivity,
    DocumentCategory,
    DocumentMember,
    DocumentVehicle,
    FamilyDocument,
} from '@/types/documents';

const props = defineProps<{
    documents: FamilyDocument[];
    members: DocumentMember[];
    vehicles: DocumentVehicle[];
    categories: DocumentCategory[];
    twoFactorEnabled: boolean;
}>();

const { can } = usePermissions();
const { confirm: ask } = useConfirm();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Family', href: '/family' },
    { title: 'Documents' },
];

const LABELS: Record<DocumentCategory, string> = {
    identity: 'ID & passports',
    insurance: 'Insurance',
    medical: 'Medical',
    school: 'School',
    travel: 'Travel',
    vehicle: 'Vehicle',
    home: 'Home',
    other: 'Other',
};

const search = ref('');
const category = ref('');
const open = ref(false);
const editing = ref<FamilyDocument | null>(null);
const saving = ref(false);
const errors = ref<Record<string, string>>({});
const form = ref({
    title: '',
    category: 'identity' as DocumentCategory,
    family_member_id: '' as number | '',
    vehicle_id: '' as number | '',
    expires_on: '',
    notes: '',
});
const file = ref<File | null>(null);

const today = new Date();
today.setHours(0, 0, 0, 0);

function daysLeft(d: FamilyDocument): number | null {
    if (!d.expires_on) return null;

    return Math.round(
        (new Date(`${d.expires_on}T00:00:00`).getTime() - today.getTime()) /
            86_400_000,
    );
}

function status(d: FamilyDocument): { text: string; tone: string } | null {
    const n = daysLeft(d);
    if (n === null) return null;
    if (n < 0)
        return { text: `Expired ${-n} days ago`, tone: 'text-destructive' };
    if (n === 0) return { text: 'Expires today', tone: 'text-destructive' };
    if (n <= 60) return { text: `Expires in ${n} days`, tone: 'text-warning' };

    return {
        text: `Expires ${new Date(`${d.expires_on}T00:00:00`).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' })}`,
        tone: 'text-muted-foreground',
    };
}

const vehicleById = computed(
    () => new Map(props.vehicles.map((v) => [v.id, v])),
);
const memberById = computed(() => new Map(props.members.map((m) => [m.id, m])));

const shown = computed(() => {
    const q = search.value.trim().toLowerCase();

    return props.documents.filter(
        (d) =>
            (!category.value || d.category === category.value) &&
            (!q ||
                d.title.toLowerCase().includes(q) ||
                (d.notes ?? '').toLowerCase().includes(q)),
    );
});

function openForm(doc: FamilyDocument | null) {
    editing.value = doc;
    errors.value = {};
    file.value = null;
    form.value = {
        title: doc?.title ?? '',
        category: doc?.category ?? 'identity',
        family_member_id: doc?.family_member_id ?? '',
        vehicle_id: doc?.vehicle_id ?? '',
        expires_on: doc?.expires_on ?? '',
        notes: doc?.notes ?? '',
    };
    open.value = true;
}

async function save() {
    saving.value = true;
    errors.value = {};
    const body = new FormData();
    body.append('title', form.value.title);
    body.append('category', form.value.category);
    body.append('family_member_id', String(form.value.family_member_id));
    body.append('vehicle_id', String(form.value.vehicle_id));
    body.append('expires_on', form.value.expires_on);
    body.append('notes', form.value.notes);
    if (file.value) body.append('file', file.value);

    const res = await fetch(
        editing.value ? `/documents/${editing.value.id}` : '/documents',
        {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(
                    document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
                ),
            },
            body,
        },
    );
    saving.value = false;

    if (res.status === 422) {
        const data = await res.json();
        errors.value = Object.fromEntries(
            Object.entries(data.errors ?? {}).map(([k, v]) => [
                k,
                (v as string[])[0],
            ]),
        );

        return;
    }
    if (!res.ok) {
        toast.error('Could not save that document.');

        return;
    }
    toast.success(editing.value ? 'Document updated' : 'Document saved');
    open.value = false;
    router.reload({ only: ['documents'] });
}

// "Add document" on a vehicle sends you here with ?vehicle=ID: open the form already filed under it.
onMounted(() => {
    const id = Number(new URLSearchParams(location.search).get('vehicle'));
    if (id && vehicleById.value.has(id) && can('documents.create')) {
        openForm(null);
        form.value.category = 'vehicle';
        form.value.vehicle_id = id;
    }
});

// ── access trail ──
const trailOpen = ref(false);
const trail = ref<DocumentActivity[] | null>(null);
const ACTIONS: Record<DocumentActivity['action'], string> = {
    opened: 'opened',
    added: 'added',
    replaced: 'replaced the file of',
    edited: 'edited',
    deleted: 'deleted',
};
async function openTrail() {
    trailOpen.value = true;
    trail.value = null;
    const res = await fetch('/documents/activity', {
        headers: { Accept: 'application/json' },
    });
    trail.value = res.ok ? await res.json() : [];
}

async function remove(doc: FamilyDocument) {
    if (!(await ask(`Delete "${doc.title}"? The file is removed too.`))) return;
    const res = await api('DELETE', `/documents/${doc.id}`, undefined, {
        toast: 'Deleted',
    });
    if (res.ok) router.reload({ only: ['documents'] });
}
</script>

<template>
    <Head title="Documents" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg" section="family">
            <div class="space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Documents
                    </h1>
                    <div class="flex gap-2">
                        <Button variant="outline" @click="openTrail">
                            <History class="mr-1 h-4 w-4" /> Activity
                        </Button>
                        <Button
                            v-if="can('documents.create')"
                            @click="openForm(null)"
                        >
                            <Plus class="mr-1 h-4 w-4" /> Add
                        </Button>
                    </div>
                </div>
                <p
                    class="flex items-start gap-1.5 text-sm text-muted-foreground"
                >
                    <Lock class="mt-0.5 h-4 w-4 shrink-0" />
                    Passports, insurance cards, records — private to parents,
                    encrypted, and you're asked for your password before a file
                    opens. Every open is logged under Activity.
                </p>
                <div
                    v-if="!twoFactorEnabled"
                    class="flex items-start gap-2 rounded-xl border border-warning/40 bg-warning/10 p-3 text-sm"
                    role="note"
                >
                    <ShieldAlert class="mt-0.5 h-4 w-4 shrink-0 text-warning" />
                    <p>
                        Your account has no two-factor sign-in yet. For papers
                        like these it's worth turning on.
                        <Link
                            href="/settings/two-factor"
                            class="font-medium text-primary underline-offset-2 hover:underline"
                            >Set it up</Link
                        >
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div class="relative min-w-40 flex-1">
                        <Search
                            class="absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground"
                        />
                        <Input
                            v-model="search"
                            class="pl-8"
                            placeholder="Search documents"
                            aria-label="Search documents"
                        />
                    </div>
                    <label class="sr-only" for="doc-category">Category</label>
                    <select
                        id="doc-category"
                        v-model="category"
                        class="rounded-md border bg-background px-3 py-2 text-sm"
                    >
                        <option value="">All types</option>
                        <option v-for="c in categories" :key="c" :value="c">
                            {{ LABELS[c] }}
                        </option>
                    </select>
                </div>

                <EmptyState
                    v-if="documents.length === 0"
                    :icon="FileText"
                    title="Nothing here yet"
                    description="Add a passport, insurance card or vaccination record and we'll remind you before it expires."
                >
                    <Button
                        v-if="can('documents.create')"
                        @click="openForm(null)"
                    >
                        Add a document
                    </Button>
                </EmptyState>

                <p
                    v-else-if="shown.length === 0"
                    class="py-6 text-center text-sm text-muted-foreground"
                >
                    No documents match.
                </p>

                <ul v-else class="space-y-2">
                    <li
                        v-for="d in shown"
                        :key="d.id"
                        class="flex items-start gap-3 rounded-xl border bg-card p-3"
                    >
                        <MemberAvatar
                            v-if="
                                d.family_member_id &&
                                memberById.get(d.family_member_id)
                            "
                            :name="memberById.get(d.family_member_id)!.name"
                            :color="memberById.get(d.family_member_id)!.color"
                            :src="
                                memberById.get(d.family_member_id)!.avatar_url
                            "
                        />
                        <FileText
                            v-else
                            class="mt-1 h-6 w-6 text-muted-foreground"
                        />
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">{{ d.title }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ LABELS[d.category] }}
                                <template
                                    v-if="
                                        d.family_member_id &&
                                        memberById.get(d.family_member_id)
                                    "
                                >
                                    ·
                                    {{
                                        memberById.get(d.family_member_id)!
                                            .nickname ||
                                        memberById.get(d.family_member_id)!.name
                                    }}
                                </template>
                                <template
                                    v-if="
                                        d.vehicle_id &&
                                        vehicleById.get(d.vehicle_id)
                                    "
                                >
                                    · {{ vehicleById.get(d.vehicle_id)!.name }}
                                </template>
                            </p>
                            <p
                                v-if="status(d)"
                                class="text-xs"
                                :class="status(d)!.tone"
                            >
                                {{ status(d)!.text }}
                            </p>
                            <p
                                v-if="d.notes"
                                class="mt-1 text-sm whitespace-pre-line text-muted-foreground"
                            >
                                {{ d.notes }}
                            </p>
                            <a
                                v-if="d.has_file"
                                :href="`/documents/${d.id}/file`"
                                target="_blank"
                                rel="noopener"
                                class="mt-1 inline-flex items-center gap-1 text-sm text-primary underline-offset-2 hover:underline"
                            >
                                <Paperclip class="h-3.5 w-3.5" />
                                {{ d.original_name || 'Open file' }}
                            </a>
                        </div>
                        <div class="flex shrink-0">
                            <Button
                                v-if="can('documents.edit')"
                                variant="ghost"
                                size="icon"
                                class="h-8 w-8"
                                :aria-label="`Edit ${d.title}`"
                                @click="openForm(d)"
                            >
                                <Pencil class="h-4 w-4" />
                            </Button>
                            <Button
                                v-if="can('documents.delete')"
                                variant="ghost"
                                size="icon"
                                class="h-8 w-8"
                                :aria-label="`Delete ${d.title}`"
                                @click="remove(d)"
                            >
                                <Trash2 class="h-4 w-4" />
                            </Button>
                        </div>
                    </li>
                </ul>
            </div>

            <Dialog v-model:open="trailOpen">
                <DialogContent class="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Activity</DialogTitle>
                        <DialogDescription>
                            Who opened or changed a document, newest first. Kept
                            for a year.
                        </DialogDescription>
                    </DialogHeader>
                    <p
                        v-if="trail === null"
                        class="text-sm text-muted-foreground"
                    >
                        Loading…
                    </p>
                    <p
                        v-else-if="trail.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        Nothing yet.
                    </p>
                    <ul v-else class="max-h-96 space-y-2 overflow-y-auto">
                        <li v-for="a in trail" :key="a.id" class="text-sm">
                            <span class="font-medium">{{ a.who }}</span>
                            {{ ACTIONS[a.action] }}
                            <span class="font-medium">{{ a.title }}</span>
                            <span class="block text-xs text-muted-foreground">{{
                                new Date(a.at).toLocaleString(undefined, {
                                    month: 'short',
                                    day: 'numeric',
                                    hour: 'numeric',
                                    minute: '2-digit',
                                })
                            }}</span>
                        </li>
                    </ul>
                </DialogContent>
            </Dialog>

            <Dialog v-model:open="open">
                <DialogContent class="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{{
                            editing ? 'Edit document' : 'Add a document'
                        }}</DialogTitle>
                        <DialogDescription>
                            A file is optional — notes like a policy number are
                            fine on their own.
                        </DialogDescription>
                    </DialogHeader>
                    <form class="space-y-3" @submit.prevent="save">
                        <div class="space-y-1">
                            <Label for="doc-title">Title</Label>
                            <Input
                                id="doc-title"
                                v-model="form.title"
                                required
                            />
                            <p
                                v-if="errors.title"
                                class="text-sm text-destructive"
                            >
                                {{ errors.title }}
                            </p>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div class="space-y-1">
                                <Label for="doc-cat">Type</Label>
                                <select
                                    id="doc-cat"
                                    v-model="form.category"
                                    class="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                >
                                    <option
                                        v-for="c in categories"
                                        :key="c"
                                        :value="c"
                                    >
                                        {{ LABELS[c] }}
                                    </option>
                                </select>
                            </div>
                            <div class="space-y-1">
                                <Label for="doc-who">Whose</Label>
                                <select
                                    id="doc-who"
                                    v-model="form.family_member_id"
                                    class="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                >
                                    <option value="">Everyone</option>
                                    <option
                                        v-for="m in members"
                                        :key="m.id"
                                        :value="m.id"
                                    >
                                        {{ m.nickname || m.name }}
                                    </option>
                                </select>
                            </div>
                        </div>
                        <div v-if="vehicles.length" class="space-y-1">
                            <Label for="doc-veh">Vehicle (optional)</Label>
                            <select
                                id="doc-veh"
                                v-model="form.vehicle_id"
                                class="w-full rounded-md border bg-background px-3 py-2 text-sm"
                            >
                                <option value="">None</option>
                                <option
                                    v-for="v in vehicles"
                                    :key="v.id"
                                    :value="v.id"
                                >
                                    {{ v.name }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-1">
                            <Label for="doc-exp">Expires (optional)</Label>
                            <Input
                                id="doc-exp"
                                v-model="form.expires_on"
                                type="date"
                            />
                            <p
                                v-if="errors.expires_on"
                                class="text-sm text-destructive"
                            >
                                {{ errors.expires_on }}
                            </p>
                        </div>
                        <div class="space-y-1">
                            <Label for="doc-notes">Notes</Label>
                            <Textarea
                                id="doc-notes"
                                v-model="form.notes"
                                rows="3"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="doc-file">
                                {{
                                    editing?.has_file ? 'Replace file' : 'File'
                                }}
                                (PDF or photo, up to 10 MB)
                            </Label>
                            <Input
                                id="doc-file"
                                type="file"
                                accept="application/pdf,image/*"
                                @change="
                                    file =
                                        ($event.target as HTMLInputElement)
                                            .files?.[0] ?? null
                                "
                            />
                            <p
                                v-if="errors.file"
                                class="text-sm text-destructive"
                            >
                                {{ errors.file }}
                            </p>
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                @click="open = false"
                            >
                                Cancel
                            </Button>
                            <Button type="submit" :disabled="saving">
                                {{ saving ? 'Saving…' : 'Save' }}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </PageShell>
    </AppLayout>
</template>
