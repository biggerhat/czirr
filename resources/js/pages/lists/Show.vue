<script setup lang="ts">
import { Head, router, usePage, usePoll } from '@inertiajs/vue3';
import {
    Check,
    Pencil,
    Pin,
    PinOff,
    Plus,
    ShoppingCart,
    Smartphone,
    Trash2,
    X,
} from '@lucide/vue';
import { ref, computed, onBeforeUnmount, onMounted, watch } from 'vue';
import type { Product } from '@/components/BarcodeScanButton.vue';
import BarcodeScanButton from '@/components/BarcodeScanButton.vue';
import ListModal from '@/components/lists/ListModal.vue';
import PageShell from '@/components/PageShell.vue';
import { Badge } from '@/components/ui/badge';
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
import { useConfirm } from '@/composables/useConfirm';
import { toast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import { vSwipeRow as swipeRowDirective } from '@/lib/swipeRow';
import type { BreadcrumbItem } from '@/types';
import type { FamilyMember } from '@/types/calendar';
import type { FamilyList, FamilyListItem } from '@/types/lists';
import { AISLES, LIST_TYPE_LABELS } from '@/types/lists';

// Flash data only arrives on the first response, so capture it once (the poll replaces props).
const notice = ref<string | null>(
    (usePage().props.flash as { status?: string } | undefined)?.status ?? null,
);

const props = defineProps<{
    list: FamilyList;
    familyMembers: FamilyMember[];
    suggestions?: string[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Lists', href: '/lists' },
    { title: props.list.name },
];

// Live sync: re-fetch just the list every few seconds (pauses in background tabs).
// Realtime (websocket) refreshes this page; poll only when it isn't configured.
usePoll(5000, { only: ['list'] }, { autoStart: !usePage().props.realtime });

// Local copy so checking items feels instant, even on slow store wifi.
const items = ref<FamilyListItem[]>([...(props.list.items ?? [])]);
watch(
    () => props.list.items,
    (v) => (items.value = [...(v ?? [])]),
);

const isShopping = computed(
    () => props.list.type === 'grocery' || props.list.type === 'shopping',
);

const sections = computed(() => {
    if (!isShopping.value) {
        return [{ title: '', items: items.value }];
    }
    const open = items.value.filter((i) => !i.is_completed);
    const byAisle = new Map<string, FamilyListItem[]>();
    for (const item of open) {
        const key = item.category || 'Other';
        byAisle.set(key, [...(byAisle.get(key) ?? []), item]);
    }
    const known = AISLES.filter((a) => byAisle.has(a));
    const custom = [...byAisle.keys()].filter(
        (k) => !(AISLES as readonly string[]).includes(k),
    );
    const result = [...custom, ...known].map((title) => ({
        title,
        items: byAisle.get(title)!,
    }));
    const done = items.value.filter((i) => i.is_completed);
    if (done.length) result.push({ title: 'In cart', items: done });

    return result;
});
// Store mode: big rows, the screen stays on, the clutter goes away.
const storeMode = ref(false);
async function toggleStoreMode() {
    storeMode.value = !storeMode.value;
    if (storeMode.value && wakeSupported && !keepAwake.value) {
        keepAwake.value = true;
        await acquireWake();
    }
}
const completedCount = computed(
    () => items.value.filter((i) => i.is_completed).length,
);
const totalCount = computed(() => items.value.length);

// Keep the screen awake while shopping (the phone otherwise sleeps mid-aisle).
type WakeLockHandle = { release: () => Promise<void> };
const wakeSupported =
    typeof navigator !== 'undefined' && 'wakeLock' in navigator;
const keepAwake = ref(false);
let wakeLock: WakeLockHandle | null = null;
async function acquireWake() {
    try {
        wakeLock = await (
            navigator as unknown as {
                wakeLock: { request: (t: 'screen') => Promise<WakeLockHandle> };
            }
        ).wakeLock.request('screen');
    } catch {
        keepAwake.value = false;
    }
}
async function toggleAwake() {
    keepAwake.value = !keepAwake.value;
    if (keepAwake.value) await acquireWake();
    else {
        await wakeLock?.release();
        wakeLock = null;
    }
}
// The browser drops the lock when the tab is hidden; take it back on return.
const rewake = () => {
    if (keepAwake.value && document.visibilityState === 'visible')
        void acquireWake();
};
onMounted(() => {
    document.addEventListener('visibilitychange', rewake);
    // "Start shopping" from the meal plan opens the list straight in store mode.
    if (new URLSearchParams(window.location.search).get('store') === '1')
        void toggleStoreMode();
});
onBeforeUnmount(() => {
    document.removeEventListener('visibilitychange', rewake);
    void wakeLock?.release();
});

// Inline add
const newItemName = ref('');
const newItemQty = ref('');
const isAdding = ref(false);

// Inline edit
const editingItemId = ref<number | null>(null);
const editName = ref('');
const editQty = ref('');
const editNotes = ref('');
const editAssignee = ref('');
const editDue = ref('');

// Grocery / shopping lists stay simple; to-do style lists can assign items and set due dates.
const canAssign = computed(() => !isShopping.value);
const memberLabel = (id: number | null) => {
    const m = props.familyMembers.find((x) => x.id === id);

    return m ? (m.nickname ?? m.name) : null;
};
const todayIso = () => {
    const d = new Date();

    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};
const isOverdue = (item: FamilyListItem) =>
    !!item.due_on && !item.is_completed && item.due_on < todayIso();
const dueLabel = (iso: string) =>
    new Date(`${iso}T00:00:00`).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
    });
const editCategory = ref('');

// List edit modal
const showListModal = ref(false);

function xsrfHeaders(): HeadersInit {
    return {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-XSRF-TOKEN': decodeURIComponent(
            document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
        ),
    };
}

function onProductPicked(p: Product) {
    newItemName.value = p.brand
        ? `${p.generic ?? p.name} (${p.brand})`
        : (p.generic ?? p.name);
    newItemQty.value = p.quantity ?? '';
}

async function addItem(quickName?: string) {
    const name = (
        typeof quickName === 'string' ? quickName : newItemName.value
    ).trim();
    if (!name) return;
    isAdding.value = true;

    const quantity =
        typeof quickName === 'string' ? null : newItemQty.value.trim() || null;
    const res = await api('POST', `/lists/${props.list.id}/items`, {
        name,
        quantity,
    });
    if (res.queued) {
        // No signal: show it now; it is sent (and the page refreshed) when the connection returns.
        items.value.push({
            id: -Date.now(),
            family_list_id: props.list.id,
            name,
            is_completed: false,
            quantity,
            notes: null,
            category: null,
            position: items.value.length,
            assigned_member_id: null,
            due_on: null,
            created_at: new Date().toISOString(),
            updated_at: new Date().toISOString(),
        });
    }

    if (typeof quickName !== 'string') {
        newItemName.value = '';
        newItemQty.value = '';
    }
    isAdding.value = false;
    router.reload();
}

async function toggleItem(item: FamilyListItem) {
    if (item.id < 0) {
        toast.info('Saved offline — you can tick it once it has been sent.');

        return;
    }
    item.is_completed = !item.is_completed; // optimistic
    // The end state is sent along, so a tap that waits offline and is replayed can never flip it back.
    const res = await api('PATCH', `/list-items/${item.id}/toggle`, {
        is_completed: item.is_completed,
    });
    if (!res.ok) item.is_completed = !item.is_completed;
    else if (!res.queued) router.reload({ only: ['list'] });
}

function startEdit(item: FamilyListItem) {
    editingItemId.value = item.id;
    editName.value = item.name;
    editQty.value = item.quantity ?? '';
    editNotes.value = item.notes ?? '';
    editCategory.value = item.category ?? '';
    editAssignee.value = item.assigned_member_id
        ? String(item.assigned_member_id)
        : '';
    editDue.value = item.due_on ?? '';
}

function cancelEdit() {
    editingItemId.value = null;
}

async function saveEdit(item: FamilyListItem) {
    await fetch(`/list-items/${item.id}`, {
        method: 'PUT',
        headers: xsrfHeaders(),
        body: JSON.stringify({
            name: editName.value.trim(),
            quantity: editQty.value.trim() || null,
            notes: editNotes.value.trim() || null,
            category: editCategory.value || null,
            ...(canAssign.value
                ? {
                      assigned_member_id: editAssignee.value
                          ? Number(editAssignee.value)
                          : null,
                      due_on: editDue.value || null,
                  }
                : {}),
        }),
    });
    editingItemId.value = null;
    router.reload();
}

const showClearDialog = ref(false);
const isClearing = ref(false);

async function clearCompleted() {
    isClearing.value = true;
    await fetch(`/lists/${props.list.id}/items/completed`, {
        method: 'DELETE',
        headers: xsrfHeaders(),
    });
    isClearing.value = false;
    showClearDialog.value = false;
    router.reload();
}

const { confirm: ask } = useConfirm();
const vSwipeRow = swipeRowDirective;

// Swipe-to-delete asks first: a stray swipe shouldn't remove someone's item.
async function swipeDelete(item: FamilyListItem) {
    if (await ask(`Remove "${item.name}" from the list?`))
        await deleteItem(item);
}

async function deleteItem(item: FamilyListItem) {
    await fetch(`/list-items/${item.id}`, {
        method: 'DELETE',
        headers: xsrfHeaders(),
    });
    router.reload();
}

async function togglePin() {
    await fetch(`/lists/${props.list.id}/pin`, {
        method: 'PATCH',
        headers: xsrfHeaders(),
    });
    router.reload();
}

function onListSaved() {
    router.reload();
}
</script>

<template>
    <Head :title="list.name" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="full">
            <h1 class="sr-only">{{ list.name }}</h1>
            <!-- One-off note from the server (e.g. pantry staples left off a generated list) -->
            <div
                v-if="notice"
                class="flex items-start gap-2 rounded-md border border-emerald-500/40 bg-emerald-50 p-3 text-sm dark:bg-emerald-950/30"
                role="status"
            >
                <span class="flex-1">{{ notice }}</span>
                <button
                    type="button"
                    class="rounded p-0.5 hover:bg-background"
                    aria-label="Dismiss"
                    @click="notice = null"
                >
                    <X class="h-4 w-4" />
                </button>
            </div>
            <!-- Header -->
            <div
                class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-center gap-3">
                    <h2 class="text-lg font-semibold">{{ list.name }}</h2>
                    <Badge variant="secondary">{{
                        LIST_TYPE_LABELS[list.type]
                    }}</Badge>
                </div>
                <div
                    class="flex items-center gap-2 text-sm text-muted-foreground"
                >
                    <span v-if="totalCount > 0"
                        >{{ completedCount }}/{{ totalCount }} done</span
                    >
                    <Button
                        v-if="isShopping"
                        size="sm"
                        :variant="storeMode ? 'default' : 'outline'"
                        :aria-pressed="storeMode"
                        @click="toggleStoreMode"
                    >
                        <ShoppingCart class="mr-1 h-3.5 w-3.5" />
                        {{ storeMode ? 'Leave store mode' : 'Store mode' }}
                    </Button>
                    <Button
                        v-if="completedCount > 0 && !storeMode"
                        size="sm"
                        variant="outline"
                        @click="showClearDialog = true"
                    >
                        Clear Checked
                    </Button>
                    <Button
                        v-if="isShopping && wakeSupported && !storeMode"
                        size="sm"
                        :variant="keepAwake ? 'default' : 'outline'"
                        :aria-pressed="keepAwake"
                        @click="toggleAwake"
                    >
                        <Smartphone class="mr-1 h-3.5 w-3.5" />
                        {{ keepAwake ? 'Screen stays on' : 'Keep screen on' }}
                    </Button>
                    <Button
                        v-if="!storeMode"
                        size="sm"
                        variant="outline"
                        @click="togglePin"
                    >
                        <Pin v-if="!list.is_pinned" class="mr-1 h-3.5 w-3.5" />
                        <PinOff v-else class="mr-1 h-3.5 w-3.5" />
                        {{ list.is_pinned ? 'Unpin' : 'Pin' }}
                    </Button>
                    <Button
                        v-if="!storeMode"
                        size="sm"
                        variant="outline"
                        @click="showListModal = true"
                    >
                        <Pencil class="mr-1 h-3.5 w-3.5" />
                        Edit List
                    </Button>
                </div>
            </div>

            <!-- Progress bar -->
            <div
                v-if="totalCount > 0"
                class="h-2 overflow-hidden rounded-full bg-muted"
            >
                <div
                    class="h-full bg-primary transition-all duration-300"
                    :style="{
                        width: `${(completedCount / totalCount) * 100}%`,
                    }"
                />
            </div>

            <!-- Items -->
            <div class="rounded-lg border">
                <!-- Empty state -->
                <div
                    v-if="items.length === 0 && !newItemName"
                    class="p-8 text-center text-muted-foreground"
                >
                    No items yet. Add your first item below.
                </div>

                <!-- Item list -->
                <div v-if="items.length > 0">
                    <div v-for="section in sections" :key="section.title">
                        <div
                            v-if="section.title"
                            class="bg-muted/50 px-4 py-1.5 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            {{ section.title }}
                            <span class="font-normal"
                                >({{ section.items.length }})</span
                            >
                        </div>
                        <div class="divide-y">
                            <div
                                v-for="item in section.items"
                                :key="item.id"
                                v-swipe-row="{
                                    right: () => toggleItem(item),
                                    left: () => swipeDelete(item),
                                    disabled: editingItemId === item.id,
                                }"
                                class="flex cursor-pointer items-center gap-3 px-4"
                                :class="storeMode ? 'py-5' : 'py-3'"
                                @click="
                                    editingItemId !== item.id &&
                                    toggleItem(item)
                                "
                            >
                                <!-- Normal display mode -->
                                <template v-if="editingItemId !== item.id">
                                    <Checkbox
                                        :class="storeMode ? 'size-7' : 'size-5'"
                                        :aria-label="`Mark ${item.name} ${item.is_completed ? 'not done' : 'done'}`"
                                        :model-value="item.is_completed"
                                        @click.stop
                                        @update:model-value="toggleItem(item)"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <span
                                            :class="
                                                storeMode
                                                    ? 'text-lg'
                                                    : 'text-sm'
                                            "
                                            :style="
                                                item.is_completed
                                                    ? {
                                                          textDecoration:
                                                              'line-through',
                                                          color: 'var(--color-muted-foreground)',
                                                      }
                                                    : {}
                                            "
                                        >
                                            {{ item.name
                                            }}<span
                                                v-if="item.quantity"
                                                class="text-muted-foreground"
                                            >
                                                ({{ item.quantity }})</span
                                            >
                                        </span>
                                        <p
                                            v-if="item.notes"
                                            class="mt-0.5 text-xs text-muted-foreground"
                                            :style="
                                                item.is_completed
                                                    ? {
                                                          textDecoration:
                                                              'line-through',
                                                      }
                                                    : {}
                                            "
                                        >
                                            {{ item.notes }}
                                        </p>
                                        <div
                                            v-if="
                                                item.assigned_member_id ||
                                                item.due_on
                                            "
                                            class="mt-1 flex flex-wrap gap-1.5 text-xs"
                                        >
                                            <span
                                                v-if="item.assigned_member_id"
                                                class="rounded-full bg-secondary px-2 py-0.5"
                                            >
                                                {{
                                                    memberLabel(
                                                        item.assigned_member_id,
                                                    )
                                                }}
                                            </span>
                                            <span
                                                v-if="item.due_on"
                                                class="rounded-full px-2 py-0.5"
                                                :class="
                                                    isOverdue(item)
                                                        ? 'bg-destructive/10 font-medium text-destructive'
                                                        : 'bg-secondary'
                                                "
                                            >
                                                {{
                                                    isOverdue(item)
                                                        ? 'Overdue · '
                                                        : 'Due '
                                                }}{{ dueLabel(item.due_on) }}
                                            </span>
                                        </div>
                                    </div>
                                    <Button
                                        aria-label="Edit"
                                        variant="ghost"
                                        size="icon"
                                        class="h-8 w-8 shrink-0"
                                        @click.stop="startEdit(item)"
                                    >
                                        <Pencil class="h-3 w-3" />
                                    </Button>
                                    <Button
                                        aria-label="Delete item"
                                        variant="ghost"
                                        size="icon"
                                        class="h-8 w-8 shrink-0 text-muted-foreground hover:text-destructive"
                                        @click.stop="deleteItem(item)"
                                    >
                                        <Trash2 class="h-3 w-3" />
                                    </Button>
                                </template>

                                <!-- Inline edit mode -->
                                <template v-else>
                                    <div class="flex flex-1 flex-col gap-2">
                                        <div class="flex items-center gap-2">
                                            <Input
                                                v-model="editName"
                                                placeholder="Item name"
                                                class="h-8 text-sm"
                                                @keydown.enter="saveEdit(item)"
                                                @keydown.escape="cancelEdit"
                                            />
                                            <Input
                                                v-model="editQty"
                                                placeholder="Qty"
                                                class="h-8 w-16 text-sm sm:w-20"
                                                @keydown.enter="saveEdit(item)"
                                                @keydown.escape="cancelEdit"
                                            />
                                        </div>
                                        <select
                                            v-if="isShopping"
                                            v-model="editCategory"
                                            class="h-8 rounded-md border bg-background px-2 text-sm"
                                        >
                                            <option value="">
                                                Aisle: auto
                                            </option>
                                            <option
                                                v-for="a in AISLES"
                                                :key="a"
                                                :value="a"
                                            >
                                                {{ a }}
                                            </option>
                                        </select>
                                        <div
                                            v-if="canAssign"
                                            class="flex flex-wrap gap-2"
                                        >
                                            <select
                                                v-model="editAssignee"
                                                aria-label="Assigned to"
                                                class="h-8 rounded-md border bg-background px-2 text-sm"
                                            >
                                                <option value="">Anyone</option>
                                                <option
                                                    v-for="m in familyMembers"
                                                    :key="m.id"
                                                    :value="String(m.id)"
                                                >
                                                    {{ m.nickname ?? m.name }}
                                                </option>
                                            </select>
                                            <Input
                                                v-model="editDue"
                                                type="date"
                                                aria-label="Due date"
                                                class="h-8 w-auto text-sm"
                                            />
                                        </div>
                                        <Input
                                            v-model="editNotes"
                                            placeholder="Notes (optional)"
                                            class="h-8 text-sm"
                                            @keydown.enter="saveEdit(item)"
                                            @keydown.escape="cancelEdit"
                                        />
                                    </div>
                                    <Button
                                        aria-label="Save"
                                        variant="ghost"
                                        size="icon"
                                        class="h-8 w-8 shrink-0"
                                        @click="saveEdit(item)"
                                    >
                                        <Check class="h-3 w-3" />
                                    </Button>
                                    <Button
                                        aria-label="Cancel"
                                        variant="ghost"
                                        size="icon"
                                        class="h-8 w-8 shrink-0"
                                        @click="cancelEdit"
                                    >
                                        <X class="h-3 w-3" />
                                    </Button>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Quick-add suggestions -->
                <div
                    v-if="suggestions?.length"
                    class="flex flex-wrap items-center gap-2 border-t px-4 py-3"
                >
                    <span class="text-xs text-muted-foreground"
                        >Bought before:</span
                    >
                    <button
                        v-for="name in suggestions"
                        :key="name"
                        type="button"
                        class="rounded-full border px-3 py-1 text-xs hover:bg-muted"
                        @click="addItem(name)"
                    >
                        + {{ name }}
                    </button>
                </div>

                <!-- Inline add row -->
                <div class="flex items-center gap-3 border-t px-4 py-3">
                    <Plus class="h-4 w-4 shrink-0 text-muted-foreground" />
                    <BarcodeScanButton @picked="onProductPicked" />
                    <Input
                        v-model="newItemName"
                        placeholder="Add item..."
                        class="h-8 flex-1 text-sm"
                        @keydown.enter="addItem()"
                    />
                    <Input
                        v-model="newItemQty"
                        placeholder="Qty"
                        class="h-8 w-16 text-sm sm:w-20"
                        @keydown.enter="addItem()"
                    />
                    <Button
                        size="sm"
                        :disabled="!newItemName.trim() || isAdding"
                        @click="addItem()"
                    >
                        Add
                    </Button>
                </div>
            </div>

            <!-- Clear checked dialog -->
            <Dialog
                :open="showClearDialog"
                @update:open="showClearDialog = $event"
            >
                <DialogContent class="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Clear checked items?</DialogTitle>
                        <DialogDescription>
                            This will remove {{ completedCount }} checked
                            {{ completedCount === 1 ? 'item' : 'items' }} from
                            the list. This cannot be undone.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter class="gap-2">
                        <Button
                            variant="outline"
                            @click="showClearDialog = false"
                            >Cancel</Button
                        >
                        <Button
                            variant="destructive"
                            :disabled="isClearing"
                            @click="clearCompleted"
                        >
                            {{ isClearing ? 'Clearing...' : 'Clear Items' }}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <!-- List edit modal -->
            <ListModal
                :list="list"
                :family-members="familyMembers"
                :open="showListModal"
                @update:open="showListModal = $event"
                @saved="onListSaved"
            />
        </PageShell>
    </AppLayout>
</template>
