<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ClipboardList,
    Pencil,
    Pin,
    PinOff,
    Plane,
    Plus,
    ShoppingCart,
    ShoppingBag,
    CheckSquare,
    Heart,
    List,
    MoreHorizontal,
    Trash2,
} from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import ListModal from '@/components/lists/ListModal.vue';
import TripDialog from '@/components/lists/TripDialog.vue';
import PageShell from '@/components/PageShell.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import type { FamilyMember } from '@/types/calendar';
import type { FamilyList, ListType } from '@/types/lists';
import { LIST_TYPE_LABELS, LIST_VISIBILITY_LABELS } from '@/types/lists';

defineProps<{
    lists: FamilyList[];
    familyMembers: FamilyMember[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Lists' }];

const typeIcons: Record<ListType, typeof ShoppingCart> = {
    grocery: ShoppingCart,
    shopping: ShoppingBag,
    todo: CheckSquare,
    wishlist: Heart,
    custom: List,
};

const showModal = ref(false);
const showTrip = ref(false);
const editingList = ref<FamilyList | null>(null);

function openCreate() {
    editingList.value = null;
    showModal.value = true;
}

function openEdit(list: FamilyList) {
    editingList.value = list;
    showModal.value = true;
}

function onSaved() {
    router.reload();
}

const showDeleteDialog = ref(false);
const deletingList = ref<FamilyList | null>(null);
const isDeleting = ref(false);

function openDelete(list: FamilyList) {
    deletingList.value = list;
    showDeleteDialog.value = true;
}

async function confirmDelete() {
    if (!deletingList.value) return;
    isDeleting.value = true;

    await fetch(`/lists/${deletingList.value.id}`, {
        method: 'DELETE',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': decodeURIComponent(
                document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
            ),
        },
    });
    isDeleting.value = false;
    showDeleteDialog.value = false;
    router.reload();
}

async function togglePin(list: FamilyList) {
    await fetch(`/lists/${list.id}/pin`, {
        method: 'PATCH',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': decodeURIComponent(
                document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
            ),
        },
    });
    router.reload();
}
</script>

<template>
    <Head title="Lists" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="full">
            <!-- Header -->
            <div class="flex items-center justify-between">
                <h1 class="text-2xl font-semibold tracking-tight">Lists</h1>
                <div class="flex gap-2">
                    <Button
                        size="sm"
                        variant="outline"
                        @click="showTrip = true"
                    >
                        <Plane class="mr-1 h-4 w-4" />
                        Plan a trip
                    </Button>
                    <Button size="sm" @click="openCreate">
                        <Plus class="mr-1 h-4 w-4" />
                        New List
                    </Button>
                </div>
            </div>

            <!-- Empty state -->
            <EmptyState
                v-if="lists.length === 0"
                :icon="ClipboardList"
                title="No lists yet"
                description="Groceries, to-dos, packing lists, wish lists — everyone can add to them and tick things off."
            >
                <Button @click="openCreate">New list</Button>
                <Button variant="outline" @click="showTrip = true"
                    >Plan a trip</Button
                >
            </EmptyState>

            <!-- Card grid -->
            <div v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <Link
                    v-for="list in lists"
                    :key="list.id"
                    :href="`/lists/${list.id}`"
                    class="card-hover space-y-3 rounded-2xl border bg-card p-4 shadow-card hover:border-primary/50"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex min-w-0 flex-1 items-center gap-2">
                            <component
                                :is="typeIcons[list.type]"
                                class="h-4 w-4 shrink-0 text-muted-foreground"
                            />
                            <span
                                class="truncate font-display text-base font-semibold"
                                >{{ list.name }}</span
                            >
                        </div>
                        <DropdownMenu>
                            <DropdownMenuTrigger as-child>
                                <Button
                                    aria-label="List actions"
                                    variant="ghost"
                                    size="icon"
                                    class="h-8 w-8 shrink-0"
                                    @click.prevent
                                >
                                    <MoreHorizontal class="h-4 w-4" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                <DropdownMenuItem @select="togglePin(list)">
                                    <PinOff
                                        v-if="list.is_pinned"
                                        class="h-4 w-4"
                                    />
                                    <Pin v-else class="h-4 w-4" />
                                    {{
                                        list.is_pinned
                                            ? 'Unpin from dashboard'
                                            : 'Pin to dashboard'
                                    }}
                                </DropdownMenuItem>
                                <DropdownMenuItem @select="openEdit(list)">
                                    <Pencil class="h-4 w-4" /> Edit
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    class="text-destructive focus:text-destructive"
                                    @select="openDelete(list)"
                                >
                                    <Trash2 class="h-4 w-4" /> Delete
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>

                    <div class="flex items-center gap-2">
                        <Badge variant="secondary">{{
                            LIST_TYPE_LABELS[list.type]
                        }}</Badge>
                        <Badge variant="outline">{{
                            LIST_VISIBILITY_LABELS[list.visibility]
                        }}</Badge>
                        <Badge
                            v-if="list.is_pinned"
                            variant="outline"
                            class="gap-1 border-primary/40 text-primary"
                        >
                            <Pin class="h-3 w-3" /> Pinned
                        </Badge>
                    </div>

                    <!-- Item preview -->
                    <ul
                        v-if="list.items && list.items.length > 0"
                        class="space-y-1"
                    >
                        <li
                            v-for="item in list.items"
                            :key="item.id"
                            class="flex items-center gap-1.5 text-sm text-muted-foreground"
                        >
                            <span
                                class="size-1 shrink-0 rounded-full"
                                :class="
                                    item.is_completed
                                        ? 'bg-primary'
                                        : 'bg-muted-foreground/40'
                                "
                            />
                            <span
                                class="truncate"
                                :class="item.is_completed ? 'line-through' : ''"
                            >
                                {{ item.name
                                }}<span v-if="item.quantity">
                                    ({{ item.quantity }})</span
                                >
                            </span>
                        </li>
                        <li
                            v-if="(list.items_count ?? 0) > list.items.length"
                            class="text-xs text-muted-foreground"
                        >
                            +{{ (list.items_count ?? 0) - list.items.length }}
                            more
                        </li>
                    </ul>
                    <div v-else class="text-sm text-muted-foreground">
                        No items yet
                    </div>
                </Link>
            </div>

            <!-- Delete dialog -->
            <Dialog
                :open="showDeleteDialog"
                @update:open="showDeleteDialog = $event"
            >
                <DialogContent class="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Delete list?</DialogTitle>
                        <DialogDescription>
                            This will permanently delete "{{
                                deletingList?.name
                            }}" and all its items. This cannot be undone.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter class="gap-2">
                        <Button
                            variant="outline"
                            @click="showDeleteDialog = false"
                            >Cancel</Button
                        >
                        <Button
                            variant="destructive"
                            :disabled="isDeleting"
                            @click="confirmDelete"
                        >
                            {{ isDeleting ? 'Deleting...' : 'Delete' }}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <TripDialog
                v-model:open="showTrip"
                :family-members="familyMembers"
            />

            <!-- Modal -->
            <ListModal
                :list="editingList"
                :family-members="familyMembers"
                :open="showModal"
                @update:open="showModal = $event"
                @saved="onSaved"
            />
        </PageShell>
    </AppLayout>
</template>
