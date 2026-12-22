<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { PartyPopper, Plus } from 'lucide-vue-next';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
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
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';

type Row = {
    id: number;
    title: string;
    when: string;
    location: string | null;
    yes_count: number;
    guest_count: number;
};

defineProps<{
    upcoming: Row[];
    past: Row[];
    can: { create: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Gatherings' }];

const open = ref(false);
const saving = ref(false);
const error = ref<string | null>(null);
const form = ref({
    title: '',
    starts_local: '',
    location: '',
    host_name: '',
    description: '',
    potluck: false,
});

function openNew() {
    error.value = null;
    const d = new Date(Date.now() + 7 * 864e5);
    d.setHours(17, 0, 0, 0);
    const pad = (n: number) => String(n).padStart(2, '0');
    form.value = {
        title: '',
        starts_local: `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T17:00`,
        location: '',
        host_name: '',
        description: '',
        potluck: false,
    };
    open.value = true;
}

async function save() {
    saving.value = true;
    error.value = null;
    const f = form.value;
    const res = await api('POST', '/gatherings', {
        title: f.title,
        starts_local: f.starts_local,
        location: f.location || null,
        host_name: f.host_name || null,
        description: f.description || null,
        potluck: f.potluck,
    });
    saving.value = false;
    if (!res.ok) {
        error.value = res.message ?? 'Could not save that.';
        return;
    }
    open.value = false;
    router.visit(`/gatherings/${(res.data as { id: number }).id}`);
}
</script>

<template>
    <Head title="Gatherings" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Gatherings
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Parties and get-togethers: guest list, RSVPs and who's
                        bringing what.
                    </p>
                </div>
                <Button v-if="can.create" @click="openNew">
                    <Plus class="mr-1 size-4" /> Plan a gathering
                </Button>
            </div>

            <EmptyState
                v-if="!upcoming.length && !past.length"
                :icon="PartyPopper"
                title="No gatherings yet"
                description="Plan a birthday or a barbecue, share one link for RSVPs, and let people sign up for the potluck."
            >
                <Button v-if="can.create" @click="openNew">
                    <Plus class="mr-1 size-4" /> Plan the first one
                </Button>
            </EmptyState>

            <section v-if="upcoming.length" aria-label="Upcoming">
                <h2 class="mb-2 text-sm font-semibold">Coming up</h2>
                <ul class="space-y-2">
                    <li v-for="g in upcoming" :key="g.id">
                        <Link
                            :href="`/gatherings/${g.id}`"
                            class="block rounded-2xl border bg-card p-4 shadow-card hover:shadow-lift"
                        >
                            <p class="font-display text-lg font-semibold">
                                {{ g.title }}
                            </p>
                            <p class="text-sm text-muted-foreground">
                                {{ g.when
                                }}<template v-if="g.location">
                                    · {{ g.location }}</template
                                >
                            </p>
                            <p class="mt-1 text-sm">
                                {{ g.yes_count }} yes of {{ g.guest_count }}
                                invited
                            </p>
                        </Link>
                    </li>
                </ul>
            </section>

            <section v-if="past.length" aria-label="Past">
                <h2 class="mb-2 text-sm font-semibold text-muted-foreground">
                    Past
                </h2>
                <ul class="space-y-2">
                    <li v-for="g in past" :key="g.id">
                        <Link
                            :href="`/gatherings/${g.id}`"
                            class="block rounded-2xl border bg-card/60 p-3 text-sm"
                        >
                            <span class="font-medium">{{ g.title }}</span>
                            <span class="text-muted-foreground">
                                · {{ g.when }}</span
                            >
                        </Link>
                    </li>
                </ul>
            </section>
        </PageShell>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Plan a gathering</DialogTitle>
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="save">
                    <label class="block space-y-1 text-sm font-medium">
                        What is it?
                        <Input
                            v-model="form.title"
                            maxlength="120"
                            required
                            placeholder="Mia's 7th birthday"
                        />
                    </label>
                    <label class="block space-y-1 text-sm font-medium">
                        When
                        <Input
                            v-model="form.starts_local"
                            type="datetime-local"
                            required
                        />
                    </label>
                    <label class="block space-y-1 text-sm font-medium">
                        Where
                        <Input v-model="form.location" maxlength="200" />
                    </label>
                    <label class="block space-y-1 text-sm font-medium">
                        Host name shown to guests
                        <Input
                            v-model="form.host_name"
                            maxlength="80"
                            placeholder="The Czirrs"
                        />
                    </label>
                    <label class="block space-y-1 text-sm font-medium">
                        Details
                        <Textarea
                            v-model="form.description"
                            rows="2"
                            maxlength="1500"
                        />
                    </label>
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="form.potluck"
                            type="checkbox"
                            class="size-4"
                        />
                        Potluck: guests sign up for dishes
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
                            saving ? 'Saving…' : 'Create'
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
