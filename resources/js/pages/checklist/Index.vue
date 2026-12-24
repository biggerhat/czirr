<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { GraduationCap, ListTodo, Plus, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import MemberAvatar from '@/components/MemberAvatar.vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';

type Member = {
    id: number;
    name: string;
    color: string | null;
    avatar_url: string | null;
    left: number;
};
type Row = { id: number; title: string; done: boolean };

const props = defineProps<{
    members: Member[];
    selected: number | null;
    items: Row[];
    all_items: { id: number; title: string; days: number[] | null }[];
    school: { id: number; title: string; kind: string; when: string }[];
    today: string;
    can: { edit: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Chores', href: '/chores' },
    { title: 'Checklist' },
];
const { confirm } = useConfirm();

const rows = ref<Row[]>(props.items.map((r) => ({ ...r })));
watch(
    () => props.items,
    (v) => (rows.value = v.map((r) => ({ ...r }))),
);
const doneCount = computed(() => rows.value.filter((r) => r.done).length);
const allDone = computed(
    () => rows.value.length > 0 && doneCount.value === rows.value.length,
);

function go(id: number) {
    router.get(
        '/checklist',
        { member: id },
        { preserveScroll: true, preserveState: false },
    );
}

async function tick(r: Row, done: boolean) {
    r.done = done; // optimistic; the request states the end result, so a repeat is harmless
    const res = await api('POST', `/checklist/items/${r.id}/tick`, { done });
    if (!res.ok) r.done = !done;
    else router.reload({ only: ['members'] });
}

// ── editing the list (parents) ──────────────────────────────────────────────
const editing = ref(false);
const title = ref('');
const days = ref<number[]>([]);
const DAY_NAMES = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

function toggleDay(d: number) {
    days.value = days.value.includes(d)
        ? days.value.filter((x) => x !== d)
        : [...days.value, d].sort();
}
const dayLabel = (d: number[] | null) =>
    !d || d.length === 0 || d.length === 7
        ? 'Every day'
        : d.map((x) => DAY_NAMES[x - 1]).join(', ');

async function add() {
    if (!title.value.trim() || !props.selected) return;
    const res = await api('POST', '/checklist/items', {
        family_member_id: props.selected,
        title: title.value.trim(),
        days: days.value.length && days.value.length < 7 ? days.value : null,
    });
    if (res.ok) {
        title.value = '';
        router.reload();
    }
}

async function remove(id: number, name: string) {
    if (!(await confirm(`Remove "${name}" from the checklist?`))) return;
    const res = await api('DELETE', `/checklist/items/${id}`, undefined, {
        toast: 'Removed',
    });
    if (res.ok) router.reload();
}
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Checklist" />
        <PageShell width="md" section="chores">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h1
                        class="flex items-center gap-2 text-2xl font-semibold tracking-tight"
                    >
                        <ListTodo class="size-6 text-primary" /> Before we leave
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Each person's list for today. Tick things off as they go
                        in the bag.
                    </p>
                </div>
                <Button
                    v-if="can.edit && members.length"
                    variant="outline"
                    size="sm"
                    @click="editing = !editing"
                >
                    {{ editing ? 'Done' : 'Edit lists' }}
                </Button>
            </div>

            <EmptyState
                v-if="!members.length"
                :icon="ListTodo"
                title="Add family members first"
                description="Each person gets their own checklist."
            >
                <Button as-child size="sm"
                    ><Link href="/family">Go to Members</Link></Button
                >
            </EmptyState>

            <template v-else>
                <div
                    class="mt-4 flex gap-2 overflow-x-auto pb-1"
                    role="tablist"
                    aria-label="Whose list"
                >
                    <button
                        v-for="m in members"
                        :key="m.id"
                        type="button"
                        role="tab"
                        :aria-selected="m.id === selected"
                        class="flex shrink-0 items-center gap-2 rounded-full border px-3 py-1.5 text-sm"
                        :class="
                            m.id === selected
                                ? 'border-primary bg-primary/10 font-medium text-primary'
                                : 'bg-card'
                        "
                        @click="go(m.id)"
                    >
                        <MemberAvatar
                            :name="m.name"
                            :color="m.color"
                            :src="m.avatar_url"
                            size="sm"
                        />
                        {{ m.name }}
                        <span
                            v-if="m.left"
                            class="rounded-full bg-primary px-1.5 text-xs text-primary-foreground"
                            >{{ m.left }}</span
                        >
                    </button>
                </div>

                <section
                    class="mt-4 space-y-3 rounded-2xl border bg-card p-4 shadow-card"
                    aria-label="Today's checklist"
                >
                    <p
                        v-if="allDone"
                        class="rounded-xl bg-success/10 px-3 py-2 text-sm font-medium text-success"
                    >
                        All packed. Ready to go!
                    </p>
                    <p
                        v-else-if="rows.length"
                        class="text-sm text-muted-foreground"
                    >
                        {{ doneCount }} of {{ rows.length }} done
                    </p>

                    <ul v-if="rows.length" class="space-y-1">
                        <li v-for="r in rows" :key="r.id">
                            <label
                                class="flex min-h-12 cursor-pointer items-center gap-3 rounded-xl px-2 py-1 hover:bg-muted/50"
                            >
                                <Checkbox
                                    :model-value="r.done"
                                    :aria-label="`${r.title} done`"
                                    @update:model-value="
                                        tick(r, $event === true)
                                    "
                                />
                                <span
                                    class="text-base"
                                    :class="
                                        r.done
                                            ? 'text-muted-foreground line-through'
                                            : ''
                                    "
                                    >{{ r.title }}</span
                                >
                            </label>
                        </li>
                    </ul>
                    <p
                        v-else-if="!school.length"
                        class="text-sm text-muted-foreground"
                    >
                        Nothing on today's list.
                        <template v-if="can.edit"
                            >Use “Edit lists” to add lunch, a library book or a
                            gym bag.</template
                        >
                    </p>

                    <ul v-if="school.length" class="space-y-1 border-t pt-3">
                        <li
                            v-for="s in school"
                            :key="s.id"
                            class="flex items-center gap-2 text-sm"
                        >
                            <GraduationCap
                                class="size-4 shrink-0 text-muted-foreground"
                            />
                            <span
                                >{{
                                    s.kind === 'form' ? 'Form' : 'Homework'
                                }}
                                due {{ s.when }}: {{ s.title }}</span
                            >
                            <Link
                                href="/school"
                                class="ml-auto text-xs text-primary underline"
                                >School</Link
                            >
                        </li>
                    </ul>
                </section>

                <section
                    v-if="editing && can.edit"
                    class="mt-4 space-y-3 rounded-2xl border bg-card p-4 shadow-card"
                    aria-label="Edit this list"
                >
                    <h2 class="text-sm font-semibold">This person's list</h2>
                    <ul class="space-y-1 text-sm">
                        <li
                            v-for="i in all_items"
                            :key="i.id"
                            class="flex items-center justify-between gap-2"
                        >
                            <span
                                >{{ i.title }}
                                <span class="text-muted-foreground"
                                    >· {{ dayLabel(i.days) }}</span
                                ></span
                            >
                            <Button
                                variant="ghost"
                                size="icon"
                                :aria-label="`Remove ${i.title}`"
                                @click="remove(i.id, i.title)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </li>
                    </ul>
                    <form class="space-y-2" @submit.prevent="add">
                        <Input
                            v-model="title"
                            maxlength="80"
                            placeholder="Lunch box, library book, gym bag…"
                            aria-label="New checklist item"
                        />
                        <div
                            class="flex flex-wrap gap-1"
                            role="group"
                            aria-label="Days"
                        >
                            <button
                                v-for="(n, i) in DAY_NAMES"
                                :key="n"
                                type="button"
                                class="rounded-full border px-2.5 py-1 text-xs"
                                :class="
                                    days.includes(i + 1)
                                        ? 'border-primary bg-primary/10 text-primary'
                                        : ''
                                "
                                :aria-pressed="days.includes(i + 1)"
                                @click="toggleDay(i + 1)"
                            >
                                {{ n }}
                            </button>
                            <span
                                class="self-center text-xs text-muted-foreground"
                                >{{
                                    days.length ? '' : 'none picked = every day'
                                }}</span
                            >
                        </div>
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="!title.trim()"
                        >
                            <Plus class="mr-1 size-4" /> Add to list
                        </Button>
                    </form>
                </section>
            </template>
        </PageShell>
    </AppLayout>
</template>
