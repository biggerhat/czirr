<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    Copy,
    Eye,
    EyeOff,
    Pencil,
    Plus,
    Printer,
    Trash2,
} from 'lucide-vue-next';
import { computed, nextTick, ref } from 'vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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

const { confirm: ask } = useConfirm();

type Entry = {
    id: number;
    section: string;
    label: string;
    value: string;
    is_secret: boolean;
};

const props = defineProps<{
    sections: Record<string, string>;
    entries: Entry[];
    can: { create: boolean; edit: boolean; delete: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Family', href: '/family' },
    { title: 'Info' },
];

const SUGGESTIONS: Record<string, { label: string; secret?: boolean }[]> = {
    emergency: [
        { label: 'Mom — cell' },
        { label: 'Dad — cell' },
        { label: 'Grandparents' },
        { label: 'Neighbor' },
    ],
    medical: [
        { label: 'Pediatrician' },
        { label: 'Allergies' },
        { label: 'Medications' },
        { label: 'Insurance member ID', secret: true },
    ],
    school: [
        { label: 'School office' },
        { label: 'Teacher' },
        { label: 'Bus number & time' },
    ],
    home: [
        { label: 'Wi-Fi network' },
        { label: 'Wi-Fi password', secret: true },
        { label: 'Garage door code', secret: true },
        { label: 'Alarm code', secret: true },
        { label: 'Trash & recycling day' },
    ],
    pets: [{ label: 'Vet' }, { label: 'Food & feeding' }],
    other: [],
};

const bySection = computed(() =>
    Object.entries(props.sections).map(([key, title]) => ({
        key,
        title,
        entries: props.entries.filter((e) => e.section === key),
    })),
);

const revealed = ref<Set<number>>(new Set());
function reveal(id: number) {
    const next = new Set(revealed.value);
    if (next.has(id)) next.delete(id);
    else next.add(id);
    revealed.value = next;
}

const copied = ref<number | null>(null);
async function copy(e: Entry) {
    try {
        await navigator.clipboard.writeText(e.value);
        copied.value = e.id;
        setTimeout(() => (copied.value = null), 1500);
    } catch {
        /* clipboard blocked */
    }
}

// Passwords and codes print as dots unless you say otherwise — paper is easy to leave lying around.
async function print() {
    const secrets = props.entries.filter((e) => e.is_secret);
    const before = new Set(revealed.value);
    if (
        secrets.length &&
        (await ask('Include the hidden passwords and codes on the printout?', {
            title: 'Print',
            confirmText: 'Include them',
            destructive: false,
        }))
    ) {
        revealed.value = new Set(secrets.map((e) => e.id));
    }
    await nextTick();
    window.print();
    revealed.value = before;
}
const printedOn = new Date().toLocaleDateString(undefined, {
    dateStyle: 'long',
});

const open = ref(false);
const editingId = ref<number | null>(null);
const form = ref({ section: 'home', label: '', value: '', is_secret: false });
const error = ref('');
const saving = ref(false);

function openNew(section = 'home', label = '', secret = false) {
    editingId.value = null;
    form.value = { section, label, value: '', is_secret: secret };
    error.value = '';
    open.value = true;
}
function openEdit(e: Entry) {
    editingId.value = e.id;
    form.value = {
        section: e.section,
        label: e.label,
        value: e.value,
        is_secret: e.is_secret,
    };
    error.value = '';
    open.value = true;
}

async function save() {
    saving.value = true;
    error.value = '';
    const res = editingId.value
        ? await api('PUT', `/info/${editingId.value}`, form.value)
        : await api('POST', '/info', form.value);
    saving.value = false;
    if (res.ok) {
        toast.success('Saved');
        open.value = false;
        router.reload({ only: ['entries'] });
    } else {
        error.value = res.message ?? 'Could not save.';
    }
}

async function remove(e: Entry) {
    if (!(await ask(`Delete "${e.label}"?`))) return;
    if (
        (await api('DELETE', `/info/${e.id}`, undefined, { toast: 'Deleted' }))
            .ok
    )
        router.reload({ only: ['entries'] });
}

const missing = (section: string) =>
    (SUGGESTIONS[section] ?? []).filter(
        (s) =>
            !props.entries.some(
                (e) =>
                    e.section === section &&
                    e.label.toLowerCase() === s.label.toLowerCase(),
            ),
    );
</script>

<template>
    <Head title="Family info" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg" section="family">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Family info
                    </h1>
                    <p class="hidden text-xs text-muted-foreground print:block">
                        Printed {{ printedOn }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        The cheat sheet for babysitters and grandparents —
                        Wi-Fi, doctors, allergies, codes.
                    </p>
                </div>
                <div class="flex gap-2 print:hidden">
                    <Button variant="outline" @click="print">
                        <Printer class="mr-1 size-4" /> Print
                    </Button>
                    <Button v-if="can.create" @click="openNew()">
                        <Plus class="mr-1 size-4" /> Add
                    </Button>
                </div>
            </div>

            <section
                v-for="s in bySection"
                :key="s.key"
                :aria-label="s.title"
                class="space-y-2"
            >
                <div class="flex items-center justify-between">
                    <h2
                        class="text-sm font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        {{ s.title }}
                    </h2>
                </div>

                <ul v-if="s.entries.length" class="divide-y rounded-lg border">
                    <li
                        v-for="e in s.entries"
                        :key="e.id"
                        class="flex items-start gap-3 p-3"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="text-sm text-muted-foreground">
                                {{ e.label }}
                            </div>
                            <div class="break-words whitespace-pre-line">
                                <template
                                    v-if="e.is_secret && !revealed.has(e.id)"
                                    >••••••••</template
                                >
                                <template v-else>{{ e.value }}</template>
                            </div>
                        </div>
                        <div class="flex shrink-0 items-center print:hidden">
                            <Button
                                v-if="e.is_secret"
                                variant="ghost"
                                size="icon"
                                :aria-label="
                                    revealed.has(e.id)
                                        ? `Hide ${e.label}`
                                        : `Show ${e.label}`
                                "
                                @click="reveal(e.id)"
                            >
                                <EyeOff
                                    v-if="revealed.has(e.id)"
                                    class="size-4"
                                />
                                <Eye v-else class="size-4" />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                :aria-label="`Copy ${e.label}`"
                                @click="copy(e)"
                            >
                                <span v-if="copied === e.id" class="text-xs"
                                    >Copied</span
                                >
                                <Copy v-else class="size-4" />
                            </Button>
                            <Button
                                v-if="can.edit"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Edit ${e.label}`"
                                @click="openEdit(e)"
                            >
                                <Pencil class="size-4" />
                            </Button>
                            <Button
                                v-if="can.delete"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Delete ${e.label}`"
                                @click="remove(e)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                    </li>
                </ul>
                <p
                    v-else-if="!can.create"
                    class="text-sm text-muted-foreground"
                >
                    Nothing here yet.
                </p>

                <div
                    v-if="can.create && missing(s.key).length"
                    class="flex flex-wrap gap-2 print:hidden"
                >
                    <button
                        v-for="m in missing(s.key)"
                        :key="m.label"
                        type="button"
                        class="rounded-full border border-dashed px-3 py-1 text-xs text-muted-foreground hover:bg-accent hover:text-foreground"
                        @click="openNew(s.key, m.label, m.secret)"
                    >
                        + {{ m.label }}
                    </button>
                </div>
            </section>
        </PageShell>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle
                        >{{ editingId ? 'Edit' : 'Add' }} info</DialogTitle
                    >
                    <DialogDescription
                        >Visible to everyone with access to
                        Family.</DialogDescription
                    >
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="save">
                    <div class="space-y-1">
                        <Label for="fi-section">Section</Label>
                        <select
                            id="fi-section"
                            v-model="form.section"
                            class="h-9 w-full rounded-md border bg-background px-2 text-sm"
                        >
                            <option
                                v-for="(title, key) in sections"
                                :key="key"
                                :value="key"
                            >
                                {{ title }}
                            </option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <Label for="fi-label">Label</Label>
                        <Input
                            id="fi-label"
                            v-model="form.label"
                            required
                            maxlength="120"
                            placeholder="e.g. Pediatrician"
                        />
                    </div>
                    <div class="space-y-1">
                        <Label for="fi-value">Details</Label>
                        <Textarea
                            id="fi-value"
                            v-model="form.value"
                            required
                            rows="3"
                            maxlength="2000"
                        />
                    </div>
                    <div class="flex items-center gap-2">
                        <Checkbox
                            id="fi-secret"
                            :model-value="form.is_secret"
                            @update:model-value="form.is_secret = !!$event"
                        />
                        <Label for="fi-secret" class="cursor-pointer"
                            >Hide until tapped (passwords, codes)</Label
                        >
                    </div>
                    <p v-if="error" class="text-sm text-destructive">
                        {{ error }}
                    </p>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="open = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="saving">{{
                            saving ? 'Saving…' : 'Save'
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
