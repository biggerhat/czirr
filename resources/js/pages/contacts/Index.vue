<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    Mail,
    MapPin,
    Pencil,
    Phone,
    Plus,
    Search,
    Trash2,
    Users,
} from 'lucide-vue-next';
import { ref } from 'vue';
import ContactModal from '@/components/contacts/ContactModal.vue';
import PageShell from '@/components/PageShell.vue';
import RichText from '@/components/RichText.vue';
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
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import type { Contact } from '@/types/contacts';

const props = defineProps<{
    contacts: Contact[];
    search: string;
    can: {
        create: boolean;
        edit: boolean;
        delete: boolean;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Contacts' }];

const searchQuery = ref(props.search);
let searchTimeout: ReturnType<typeof setTimeout> | null = null;

function onSearch() {
    if (searchTimeout) clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        router.get(
            '/contacts',
            searchQuery.value ? { search: searchQuery.value } : {},
            {
                preserveState: true,
                replace: true,
            },
        );
    }, 300);
}

const showModal = ref(false);
const editingContact = ref<Contact | null>(null);

function openCreate() {
    editingContact.value = null;
    showModal.value = true;
}

function openEdit(contact: Contact) {
    editingContact.value = contact;
    showModal.value = true;
}

function onSaved() {
    router.reload();
}

const showDeleteDialog = ref(false);
const deletingContact = ref<Contact | null>(null);
const isDeleting = ref(false);

function openDelete(contact: Contact) {
    deletingContact.value = contact;
    showDeleteDialog.value = true;
}

async function confirmDelete() {
    if (!deletingContact.value) return;
    isDeleting.value = true;

    await fetch(`/contacts/${deletingContact.value.id}`, {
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

function formatName(contact: Contact): string {
    return [contact.first_name, contact.last_name].filter(Boolean).join(' ');
}

function formatLocation(contact: Contact): string {
    return [contact.city, contact.state].filter(Boolean).join(', ');
}
</script>

<template>
    <Head title="Contacts" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="full">
            <!-- Header -->
            <div
                class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <h1 class="text-2xl font-semibold tracking-tight">
                    Address Book
                </h1>
                <div class="flex w-full items-center gap-2 sm:w-auto">
                    <div class="relative flex-1 sm:flex-initial">
                        <Search
                            class="absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="searchQuery"
                            placeholder="Search contacts..."
                            class="w-full pl-9 sm:w-[250px]"
                            @input="onSearch"
                        />
                    </div>
                    <Button
                        v-if="can.create"
                        size="sm"
                        class="shrink-0"
                        @click="openCreate"
                    >
                        <Plus class="mr-1 h-4 w-4" />
                        Add Contact
                    </Button>
                </div>
            </div>

            <!-- Empty state -->
            <div
                v-if="contacts.length === 0"
                class="rounded-lg border border-dashed p-8 text-center"
            >
                <template v-if="search">
                    <Search
                        class="mx-auto mb-2 h-8 w-8 text-muted-foreground/30"
                    />
                    <p class="text-sm text-muted-foreground">
                        No contacts match "{{ search }}".
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Try a different search term.
                    </p>
                </template>
                <template v-else>
                    <Users
                        class="mx-auto mb-2 h-8 w-8 text-muted-foreground/30"
                    />
                    <p class="text-sm text-muted-foreground">
                        No contacts yet.
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Click "Add Contact" to get started.
                    </p>
                </template>
            </div>

            <!-- Contact cards -->
            <div v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div
                    v-for="contact in contacts"
                    :key="contact.id"
                    class="space-y-2 rounded-2xl border bg-card p-4 shadow-card transition-colors hover:border-primary/50"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="font-medium">{{ formatName(contact) }}</div>
                        <div
                            v-if="can.edit || can.delete"
                            class="flex shrink-0 items-center gap-1"
                        >
                            <Button
                                aria-label="Edit"
                                v-if="can.edit"
                                variant="ghost"
                                size="icon"
                                class="h-8 w-8"
                                @click="openEdit(contact)"
                            >
                                <Pencil class="h-3.5 w-3.5" />
                            </Button>
                            <Button
                                aria-label="Delete"
                                v-if="can.delete"
                                variant="ghost"
                                size="icon"
                                class="h-8 w-8 text-muted-foreground hover:text-destructive"
                                @click="openDelete(contact)"
                            >
                                <Trash2 class="h-3.5 w-3.5" />
                            </Button>
                        </div>
                    </div>
                    <div class="space-y-1 text-sm text-muted-foreground">
                        <div
                            v-if="contact.phone"
                            class="flex items-center gap-2"
                        >
                            <Phone class="h-3.5 w-3.5 shrink-0" />
                            {{ contact.phone }}
                        </div>
                        <div
                            v-if="contact.email"
                            class="flex items-center gap-2"
                        >
                            <Mail class="h-3.5 w-3.5 shrink-0" />
                            <span class="break-all">{{ contact.email }}</span>
                        </div>
                        <div
                            v-if="formatLocation(contact)"
                            class="flex items-center gap-2"
                        >
                            <MapPin class="h-3.5 w-3.5 shrink-0" />
                            {{ formatLocation(contact) }}
                        </div>
                        <RichText
                            v-if="contact.notes"
                            :value="contact.notes"
                            class="line-clamp-4 pt-1 text-xs"
                        />
                    </div>
                </div>
            </div>

            <!-- Delete dialog -->
            <Dialog
                :open="showDeleteDialog"
                @update:open="showDeleteDialog = $event"
            >
                <DialogContent class="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Delete contact?</DialogTitle>
                        <DialogDescription>
                            This will permanently delete "{{
                                deletingContact
                                    ? formatName(deletingContact)
                                    : ''
                            }}". This cannot be undone.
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

            <!-- Modal -->
            <ContactModal
                :contact="editingContact"
                :open="showModal"
                @update:open="showModal = $event"
                @saved="onSaved"
            />
        </PageShell>
    </AppLayout>
</template>
