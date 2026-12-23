<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Footprints, PawPrint, Pill, Plus, Utensils } from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { toast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import {
    daysUntil,
    petAge,
    shortDate,
    SPECIES_LABEL,
    timeAgo,
} from '@/lib/pets';
import type { BreadcrumbItem } from '@/types';

type PetCard = {
    id: number;
    name: string;
    species: string;
    breed: string | null;
    birthdate: string | null;
    is_active: boolean;
    photo_url: string | null;
    feeding_times: string[] | null;
    fed_today: number;
    walked_today: number;
    last_fed_at: string | null;
    meds_waiting: number;
    next_due: { title: string; on: string } | null;
};

const props = defineProps<{
    pets: PetCard[];
    species: string[];
    today: string;
    can: { create: boolean; edit: boolean; delete: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Pets', href: '/pets' }];
const reload = () => router.reload({ only: ['pets'] });

async function quick(p: PetCard, kind: 'feeding' | 'walk') {
    const res = await api('POST', `/pets/${p.id}/logs`, { kind });
    if (res.ok) {
        toast.success(
            kind === 'feeding' ? `${p.name} fed` : `${p.name} walked`,
        );
        reload();
    }
}

// ── add a pet ──────────────────────────────────────────────────────────────
const open = ref(false);
const form = ref({ name: '', species: 'dog', breed: '', birthdate: '' });
const error = ref('');
const saving = ref(false);

function openNew() {
    form.value = { name: '', species: 'dog', breed: '', birthdate: '' };
    error.value = '';
    open.value = true;
}

async function save() {
    saving.value = true;
    error.value = '';
    const res = await api<{ id: number }>('POST', '/pets', {
        ...form.value,
        breed: form.value.breed || null,
        birthdate: form.value.birthdate || null,
    });
    saving.value = false;
    if (res.ok && res.data) {
        open.value = false;
        router.visit(`/pets/${res.data.id}`);
    } else {
        error.value = res.message ?? 'Could not save — check the details.';
    }
}

const due = (p: PetCard) =>
    p.next_due ? daysUntil(p.next_due.on, props.today) : null;
</script>

<template>
    <Head title="Pets" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="xl">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">Pets</h1>
                    <p class="text-sm text-muted-foreground">
                        Meals, walks, vet visits and medicine — in one place for
                        the whole family.
                    </p>
                </div>
                <Button v-if="can.create" @click="openNew"
                    ><Plus class="mr-1 size-4" /> Add a pet</Button
                >
            </div>

            <ul v-if="pets.length" class="grid gap-4 sm:grid-cols-2">
                <li
                    v-for="p in pets"
                    :key="p.id"
                    class="flex flex-col gap-3 rounded-xl border p-4"
                    :class="{ 'opacity-70': !p.is_active }"
                >
                    <Link
                        :href="`/pets/${p.id}`"
                        :prefetch="['hover', 'click']"
                        cache-for="30s"
                        class="flex items-center gap-3 rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <img
                            v-if="p.photo_url"
                            :src="p.photo_url"
                            :alt="p.name"
                            class="size-16 shrink-0 rounded-full object-cover"
                        />
                        <span
                            v-else
                            class="flex size-16 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary"
                            aria-hidden="true"
                        >
                            <PawPrint class="size-8" />
                        </span>
                        <span class="min-w-0">
                            <span
                                class="block truncate font-display text-xl font-semibold"
                                >{{ p.name }}</span
                            >
                            <span class="block text-sm text-muted-foreground">
                                {{ p.breed || SPECIES_LABEL[p.species]
                                }}<template v-if="petAge(p.birthdate)">
                                    · {{ petAge(p.birthdate) }}</template
                                >
                            </span>
                            <Badge v-if="!p.is_active" variant="outline"
                                >paused</Badge
                            >
                        </span>
                    </Link>

                    <div class="flex flex-wrap gap-1.5 text-xs">
                        <Badge variant="secondary">
                            Fed {{ p.fed_today }}× today<template
                                v-if="p.feeding_times?.length"
                            >
                                of {{ p.feeding_times.length }}</template
                            >
                        </Badge>
                        <Badge v-if="p.walked_today" variant="secondary"
                            >Walked {{ p.walked_today }}×</Badge
                        >
                        <Badge v-if="p.meds_waiting" variant="destructive">
                            <Pill class="mr-1 size-3" />
                            {{ p.meds_waiting }} dose{{
                                p.meds_waiting === 1 ? '' : 's'
                            }}
                            to give
                        </Badge>
                        <Badge
                            v-if="p.next_due && due(p)! <= 30"
                            :variant="due(p)! < 0 ? 'destructive' : 'outline'"
                        >
                            {{ p.next_due.title }}
                            {{
                                due(p)! < 0
                                    ? 'overdue'
                                    : `due ${shortDate(p.next_due.on)}`
                            }}
                        </Badge>
                    </div>
                    <p
                        v-if="p.last_fed_at"
                        class="text-xs text-muted-foreground"
                    >
                        Last fed {{ timeAgo(p.last_fed_at) }}
                    </p>

                    <div v-if="can.create && p.is_active" class="flex gap-2">
                        <Button
                            variant="outline"
                            class="min-h-11 flex-1"
                            @click="quick(p, 'feeding')"
                        >
                            <Utensils class="mr-1.5 size-4" /> Fed
                        </Button>
                        <Button
                            v-if="['dog', 'other'].includes(p.species)"
                            variant="outline"
                            class="min-h-11 flex-1"
                            @click="quick(p, 'walk')"
                        >
                            <Footprints class="mr-1.5 size-4" /> Walked
                        </Button>
                    </div>
                </li>
            </ul>
            <EmptyState
                v-else
                :icon="PawPrint"
                title="No pets yet"
                description="Add a pet to track meals, walks, vaccines, vet visits, medicine and weight — with reminders for the grown-ups."
            >
                <Button v-if="can.create" @click="openNew">Add a pet</Button>
            </EmptyState>
        </PageShell>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Add a pet</DialogTitle>
                    <DialogDescription
                        >Just the basics — you can add the rest on their
                        page.</DialogDescription
                    >
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="save">
                    <div class="space-y-1">
                        <Label for="pt-name">Name</Label>
                        <Input
                            id="pt-name"
                            v-model="form.name"
                            required
                            maxlength="80"
                        />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label for="pt-species">Kind of pet</Label>
                            <select
                                id="pt-species"
                                v-model="form.species"
                                class="h-9 w-full rounded-md border bg-background px-2 text-sm"
                            >
                                <option
                                    v-for="s in species"
                                    :key="s"
                                    :value="s"
                                >
                                    {{ SPECIES_LABEL[s] }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-1">
                            <Label for="pt-breed">Breed</Label>
                            <Input
                                id="pt-breed"
                                v-model="form.breed"
                                maxlength="80"
                            />
                        </div>
                    </div>
                    <div class="space-y-1">
                        <Label for="pt-birth">Birthday (optional)</Label>
                        <Input
                            id="pt-birth"
                            v-model="form.birthdate"
                            type="date"
                            :max="today"
                        />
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
                            saving ? 'Saving…' : 'Add pet'
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
