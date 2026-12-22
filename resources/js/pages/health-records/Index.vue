<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { HeartPulse, Plus, Printer, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import MemberAvatar from '@/components/MemberAvatar.vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';

type Rec = {
    id: number;
    family_member_id: number;
    kind: string;
    title: string;
    occurred_on: string;
    provider: string | null;
    next_due_on: string | null;
    notes: string | null;
    overdue?: boolean;
};

const props = defineProps<{
    today: string;
    members: {
        id: number;
        name: string;
        color: string | null;
        avatar_url: string | null;
        birthdate: string | null;
    }[];
    records: Rec[];
    due: Rec[];
    kinds: string[];
    can: { create: boolean; delete: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Family', href: '/family' },
    { title: 'Records' },
];
const { confirm } = useConfirm();

const KIND_LABEL: Record<string, string> = {
    vaccine: 'Vaccine',
    checkup: 'Check-up',
    dental: 'Dental',
    vision: 'Vision',
    specialist: 'Specialist',
    illness: 'Illness / injury',
    other: 'Other',
};
const TITLES: Record<string, string[]> = {
    vaccine: ['Flu shot', 'MMR', 'Tdap', 'DTaP', 'Polio', 'Chickenpox'],
    checkup: ['Annual check-up', 'Well-child visit', 'Sports physical'],
    dental: ['Dental cleaning', 'Dental exam'],
    vision: ['Eye exam'],
};

const who = ref<number | null>(props.members[0]?.id ?? null);
const person = computed(() => props.members.find((m) => m.id === who.value));
const mine = computed(() =>
    props.records.filter((r) => r.family_member_id === who.value),
);
const myDue = computed(() =>
    props.due.filter((r) => r.family_member_id === who.value),
);
const day = (d: string) =>
    new Date(`${d}T12:00:00`).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
const countFor = (id: number) =>
    props.due.filter((r) => r.family_member_id === id && r.overdue).length;

const open = ref(false);
const saving = ref(false);
const error = ref<string | null>(null);
const form = ref({
    kind: 'checkup',
    title: '',
    occurred_on: props.today,
    provider: '',
    next_due_on: '',
    notes: '',
});
function openAdd(kind = 'checkup') {
    error.value = null;
    form.value = {
        kind,
        title: '',
        occurred_on: props.today,
        provider: '',
        next_due_on: '',
        notes: '',
    };
    open.value = true;
}
async function save() {
    saving.value = true;
    error.value = null;
    const f = form.value;
    const res = await api('POST', '/health-records', {
        family_member_id: who.value,
        kind: f.kind,
        title: f.title,
        occurred_on: f.occurred_on,
        provider: f.provider || null,
        next_due_on: f.next_due_on || null,
        notes: f.notes || null,
    });
    saving.value = false;
    if (!res.ok) {
        error.value = res.message ?? 'Could not save that.';
        return;
    }
    open.value = false;
    router.reload({ only: ['records', 'due'] });
}
async function remove(r: Rec) {
    if (!(await confirm(`Delete "${r.title}"?`))) return;
    const res = await api('DELETE', `/health-records/${r.id}`, undefined, {
        toast: 'Deleted',
    });
    if (res.ok) router.reload({ only: ['records', 'due'] });
}
function print() {
    window.print();
}
</script>

<template>
    <Head title="Health records" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg" section="family">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Health records
                    </h1>
                    <p class="text-sm text-muted-foreground print:hidden">
                        Vaccines, check-ups and visits for each person, with
                        what's due next.
                    </p>
                </div>
                <div class="flex gap-2 print:hidden">
                    <Button variant="outline" @click="print">
                        <Printer class="mr-1 size-4" /> Print
                    </Button>
                    <Button v-if="can.create && person" @click="openAdd()">
                        <Plus class="mr-1 size-4" /> Add a record
                    </Button>
                </div>
            </div>

            <div
                class="flex flex-wrap gap-2 print:hidden"
                role="tablist"
                aria-label="Person"
            >
                <button
                    v-for="m in members"
                    :key="m.id"
                    type="button"
                    role="tab"
                    :aria-selected="who === m.id"
                    class="flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm"
                    :class="
                        who === m.id
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'bg-card'
                    "
                    @click="who = m.id"
                >
                    <MemberAvatar
                        :name="m.name"
                        :color="m.color"
                        :src="m.avatar_url"
                        size="xs"
                    />
                    {{ m.name }}
                    <span
                        v-if="countFor(m.id)"
                        class="rounded-full bg-destructive px-1.5 text-xs text-white"
                        >{{ countFor(m.id) }}</span
                    >
                </button>
            </div>

            <EmptyState
                v-if="!members.length"
                :icon="HeartPulse"
                title="Add your family first"
                description="Records belong to a person. Add family members on the Members tab."
            />

            <template v-else-if="person">
                <h2
                    class="hidden font-display text-xl font-semibold print:block"
                >
                    {{ person.name }}
                    <span v-if="person.birthdate" class="text-sm font-normal"
                        >· born {{ day(person.birthdate) }}</span
                    >
                </h2>

                <section
                    v-if="myDue.length"
                    aria-label="Due next"
                    class="rounded-2xl border bg-card p-4 shadow-card"
                >
                    <h2 class="mb-2 text-sm font-semibold">Due next</h2>
                    <ul class="space-y-1 text-sm">
                        <li
                            v-for="d in myDue"
                            :key="d.id"
                            class="flex justify-between gap-2 rounded-lg px-2 py-1"
                            :class="
                                d.overdue
                                    ? 'bg-destructive/10 text-destructive'
                                    : 'bg-muted/60'
                            "
                        >
                            <span class="font-medium">{{ d.title }}</span>
                            <span
                                >{{ d.overdue ? 'Overdue · ' : ''
                                }}{{ day(d.next_due_on!) }}</span
                            >
                        </li>
                    </ul>
                </section>

                <div
                    v-if="can.create"
                    class="flex flex-wrap gap-1.5 print:hidden"
                >
                    <Button
                        size="sm"
                        variant="outline"
                        @click="openAdd('vaccine')"
                        >Vaccine</Button
                    >
                    <Button
                        size="sm"
                        variant="outline"
                        @click="openAdd('checkup')"
                        >Check-up</Button
                    >
                    <Button
                        size="sm"
                        variant="outline"
                        @click="openAdd('dental')"
                        >Dental</Button
                    >
                    <Button
                        size="sm"
                        variant="outline"
                        @click="openAdd('vision')"
                        >Vision</Button
                    >
                </div>

                <EmptyState
                    v-if="!mine.length"
                    :icon="HeartPulse"
                    :title="`No records for ${person.name} yet`"
                    description="Log vaccines and visits as they happen, and set when the next one is due."
                />
                <ul v-else class="space-y-2">
                    <li
                        v-for="r in mine"
                        :key="r.id"
                        class="flex items-start gap-3 rounded-2xl border bg-card p-3 shadow-card print:break-inside-avoid print:shadow-none"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">{{ r.title }}</p>
                            <p class="text-sm text-muted-foreground">
                                {{ KIND_LABEL[r.kind] ?? r.kind }} ·
                                {{ day(r.occurred_on)
                                }}<template v-if="r.provider">
                                    · {{ r.provider }}</template
                                ><template v-if="r.next_due_on">
                                    · next {{ day(r.next_due_on) }}</template
                                >
                            </p>
                            <p
                                v-if="r.notes"
                                class="mt-1 text-sm whitespace-pre-line text-muted-foreground"
                            >
                                {{ r.notes }}
                            </p>
                        </div>
                        <Button
                            v-if="can.delete"
                            variant="ghost"
                            size="icon"
                            class="print:hidden"
                            :aria-label="`Delete ${r.title}`"
                            @click="remove(r)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </li>
                </ul>
            </template>
        </PageShell>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Add a record · {{ person?.name }}</DialogTitle>
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="save">
                    <label class="block space-y-1 text-sm font-medium">
                        Type
                        <select
                            v-model="form.kind"
                            class="w-full rounded-md border border-input bg-background px-3 py-2"
                        >
                            <option v-for="k in kinds" :key="k" :value="k">
                                {{ KIND_LABEL[k] ?? k }}
                            </option>
                        </select>
                    </label>
                    <label class="block space-y-1 text-sm font-medium">
                        What
                        <Input
                            v-model="form.title"
                            maxlength="120"
                            required
                            list="health-titles"
                            placeholder="Annual check-up"
                        />
                        <datalist id="health-titles">
                            <option
                                v-for="t in TITLES[form.kind] ?? []"
                                :key="t"
                                :value="t"
                            />
                        </datalist>
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="block space-y-1 text-sm font-medium">
                            Date
                            <Input
                                v-model="form.occurred_on"
                                type="date"
                                required
                            />
                        </label>
                        <label class="block space-y-1 text-sm font-medium">
                            Next due
                            <Input v-model="form.next_due_on" type="date" />
                        </label>
                    </div>
                    <label class="block space-y-1 text-sm font-medium">
                        Doctor / clinic
                        <Input v-model="form.provider" maxlength="120" />
                    </label>
                    <label class="block space-y-1 text-sm font-medium">
                        Notes
                        <Textarea
                            v-model="form.notes"
                            rows="2"
                            maxlength="1500"
                        />
                    </label>
                    <p
                        v-if="error"
                        class="text-sm text-destructive"
                        role="alert"
                    >
                        {{ error }}
                    </p>
                    <DialogFooter>
                        <Button type="submit" :disabled="saving">{{
                            saving ? 'Saving…' : 'Save'
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
