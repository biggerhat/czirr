<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    BookUser,
    Copy,
    Eye,
    EyeOff,
    Pencil,
    Phone,
    Plus,
    Printer,
    Trash2,
    UserPlus,
} from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import PageShell from '@/components/PageShell.vue';
import RichText from '@/components/RichText.vue';
import RichTextEditor from '@/components/RichTextEditor.vue';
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
import { useConfirm } from '@/composables/useConfirm';
import { toast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import { htmlToText } from '@/lib/richtext';
import type { BreadcrumbItem } from '@/types';

const { confirm: ask } = useConfirm();

type Entry = {
    id: number;
    section: string;
    label: string;
    value: string;
    is_secret: boolean;
    contact_id: number | null;
    contact: ContactCard | null;
};

type ContactCard = {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    address: string | null;
};

const props = defineProps<{
    sections: Record<string, string>;
    entries: Entry[];
    contacts: ContactCard[];
    can: {
        create: boolean;
        edit: boolean;
        delete: boolean;
        contacts: boolean;
        saveContact: boolean;
    };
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
        await navigator.clipboard.writeText(htmlToText(e.value));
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
const form = ref<{
    section: string;
    label: string;
    value: string | null;
    is_secret: boolean;
    contact_id: number | null;
}>({
    section: 'home',
    label: '',
    value: '',
    is_secret: false,
    contact_id: null,
});
const fromContact = ref(false);
const error = ref('');
const saving = ref(false);

function openNew(section = 'home', label = '', secret = false) {
    editingId.value = null;
    form.value = {
        section,
        label,
        value: '',
        is_secret: secret,
        contact_id: null,
    };
    fromContact.value = false;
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
        contact_id: e.contact_id,
    };
    fromContact.value = e.contact_id !== null && props.can.contacts;
    error.value = '';
    open.value = true;
}

async function save() {
    saving.value = true;
    error.value = '';
    const body = fromContact.value
        ? {
              section: form.value.section,
              label: form.value.label,
              is_secret: form.value.is_secret,
              contact_id: form.value.contact_id,
          }
        : { ...form.value, contact_id: null };
    const res = editingId.value
        ? await api('PUT', `/info/${editingId.value}`, body)
        : await api('POST', '/info', body);
    saving.value = false;
    if (res.ok) {
        toast.success('Saved');
        open.value = false;
        router.reload({ only: ['entries'] });
    } else {
        error.value = res.message ?? 'Could not save.';
    }
}

function pickContact(id: number | null) {
    form.value.contact_id = id;
    const c = props.contacts.find((x) => x.id === id);
    if (c && !form.value.label.trim()) form.value.label = c.name;
}

// "Add to Contacts": the person checks the name/phone we guessed from the typed line.
const cOpen = ref(false);
const cEntry = ref<Entry | null>(null);
const cForm = ref({ first_name: '', last_name: '', phone: '', email: '' });
const cError = ref('');
const cSaving = ref(false);

function openSaveContact(e: Entry) {
    cEntry.value = e;
    const name = e.label.split(/\s+[—–-]\s+/)[0].trim();
    const [first, ...rest] = name.split(/\s+/);
    const digits = e.value.replace(/\D/g, '');
    cForm.value = {
        first_name: first ?? '',
        last_name: rest.join(' '),
        phone: digits.length >= 7 && e.value.length <= 40 ? e.value : '',
        email: /^\S+@\S+\.\S+$/.test(e.value.trim()) ? e.value.trim() : '',
    };
    cError.value = '';
    cOpen.value = true;
}

async function saveContact() {
    if (!cEntry.value) return;
    cSaving.value = true;
    cError.value = '';
    const res = await api('POST', `/info/${cEntry.value.id}/contact`, {
        ...cForm.value,
        notes: cForm.value.phone ? null : cEntry.value.value,
    });
    cSaving.value = false;
    if (res.ok) {
        toast.success('Added to Contacts');
        cOpen.value = false;
        router.reload({ only: ['entries', 'contacts'] });
    } else {
        cError.value = res.message ?? 'Could not save.';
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
                    <Button as-child variant="outline">
                        <Link href="/emergency">Emergency sheet</Link>
                    </Button>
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
                            <div
                                v-if="e.contact"
                                class="space-y-0.5 break-words"
                            >
                                <div class="font-medium">
                                    {{ e.contact.name }}
                                    <a
                                        href="/contacts"
                                        class="ml-1 inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-xs font-normal text-muted-foreground print:hidden"
                                        ><BookUser class="size-3" /> In
                                        Contacts</a
                                    >
                                </div>
                                <a
                                    v-if="e.contact.phone"
                                    :href="`tel:${e.contact.phone}`"
                                    class="block text-primary underline-offset-2 hover:underline print:text-foreground print:no-underline"
                                    >{{ e.contact.phone }}</a
                                >
                                <a
                                    v-if="e.contact.email"
                                    :href="`mailto:${e.contact.email}`"
                                    class="block text-sm text-primary underline-offset-2 hover:underline print:text-foreground print:no-underline"
                                    >{{ e.contact.email }}</a
                                >
                                <div
                                    v-if="e.contact.address"
                                    class="text-sm text-muted-foreground"
                                >
                                    {{ e.contact.address }}
                                </div>
                            </div>
                            <div v-else class="break-words">
                                <template
                                    v-if="e.is_secret && !revealed.has(e.id)"
                                    >••••••••</template
                                >
                                <RichText v-else :value="e.value" />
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
                                v-if="e.contact?.phone"
                                as="a"
                                :href="`tel:${e.contact.phone}`"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Call ${e.contact.name}`"
                            >
                                <Phone class="size-4" />
                            </Button>
                            <Button
                                v-if="can.saveContact && !e.contact_id"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Add ${e.label} to Contacts`"
                                title="Add to Contacts"
                                @click="openSaveContact(e)"
                            >
                                <UserPlus class="size-4" />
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
                    <div
                        v-if="can.contacts"
                        class="flex gap-1 rounded-lg bg-muted p-1"
                        role="tablist"
                        aria-label="Where do the details come from?"
                    >
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="!fromContact"
                            class="flex-1 rounded-md px-3 py-1.5 text-sm"
                            :class="
                                !fromContact
                                    ? 'bg-background shadow-sm'
                                    : 'text-muted-foreground'
                            "
                            @click="fromContact = false"
                        >
                            Type it in
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="fromContact"
                            class="flex-1 rounded-md px-3 py-1.5 text-sm"
                            :class="
                                fromContact
                                    ? 'bg-background shadow-sm'
                                    : 'text-muted-foreground'
                            "
                            @click="fromContact = true"
                        >
                            From Contacts
                        </button>
                    </div>
                    <div v-if="fromContact" class="space-y-1">
                        <Label for="fi-contact">Contact</Label>
                        <select
                            id="fi-contact"
                            :value="form.contact_id ?? ''"
                            required
                            class="h-10 w-full rounded-lg border bg-card/60 px-2 text-base md:h-9 md:text-sm"
                            @change="
                                pickContact(
                                    Number(
                                        ($event.target as HTMLSelectElement)
                                            .value,
                                    ) || null,
                                )
                            "
                        >
                            <option value="" disabled>Choose someone…</option>
                            <option
                                v-for="c in contacts"
                                :key="c.id"
                                :value="c.id"
                            >
                                {{ c.name }}{{ c.phone ? ` — ${c.phone}` : '' }}
                            </option>
                        </select>
                        <p class="text-xs text-muted-foreground">
                            Their phone, email and address stay in sync with the
                            Contacts book.
                        </p>
                    </div>
                    <div v-else class="space-y-1">
                        <Label for="fi-value">Details</Label>
                        <RichTextEditor
                            id="fi-value"
                            v-model="form.value"
                            label="Details"
                            min-height="7rem"
                        />
                    </div>
                    <div v-if="!fromContact" class="flex items-center gap-2">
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
        <Dialog v-model:open="cOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Add to Contacts</DialogTitle>
                    <DialogDescription
                        >Saves a new contact and links this line to it. Check
                        the details first.</DialogDescription
                    >
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="saveContact">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label for="ci-first">First name</Label>
                            <Input
                                id="ci-first"
                                v-model="cForm.first_name"
                                required
                                maxlength="255"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="ci-last">Last name</Label>
                            <Input
                                id="ci-last"
                                v-model="cForm.last_name"
                                maxlength="255"
                            />
                        </div>
                    </div>
                    <div class="space-y-1">
                        <Label for="ci-phone">Phone</Label>
                        <Input
                            id="ci-phone"
                            v-model="cForm.phone"
                            type="tel"
                            maxlength="255"
                        />
                    </div>
                    <div class="space-y-1">
                        <Label for="ci-email">Email</Label>
                        <Input
                            id="ci-email"
                            v-model="cForm.email"
                            type="email"
                            maxlength="255"
                        />
                    </div>
                    <p v-if="cError" class="text-sm text-destructive">
                        {{ cError }}
                    </p>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="cOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="cSaving">{{
                            cSaving ? 'Saving…' : 'Add to Contacts'
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
