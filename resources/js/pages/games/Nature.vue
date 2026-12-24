<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Bird, Check, MapPin } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import { confetti } from '@/lib/celebrate';
import type { BreadcrumbItem } from '@/types';

type Species = {
    id: number;
    name: string;
    scientific: string | null;
    photo: string;
    credit: string | null;
    count: number;
    seen_on: string | null;
    seen_by: string | null;
};

const props = defineProps<{
    configured: boolean;
    location: string | null;
    groups: { key: string; label: string }[];
    members: { id: number; name: string }[];
    me: number | null;
    lifeList: number;
    canSet: boolean;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Game night', href: '/games' },
    { title: 'Nature bingo' },
];

const group = ref(props.groups[0]?.key ?? 'birds');
const species = ref<Species[]>([]);
const loading = ref(false);
const error = ref('');
const who = ref<number | ''>(props.me ?? '');
const life = ref(props.lifeList);

const seenCount = computed(() => species.value.filter((s) => s.seen_on).length);
const monthName = new Date().toLocaleDateString(undefined, { month: 'long' });

async function load() {
    loading.value = true;
    error.value = '';
    const res = await fetch(`/games/nature/species?group=${group.value}`, {
        headers: { Accept: 'application/json' },
    }).catch(() => null);
    const data = res ? await res.json().catch(() => null) : null;
    loading.value = false;
    if (res?.ok && data?.species) species.value = data.species;
    else {
        species.value = [];
        error.value = data?.message ?? "Couldn't load the list. Try again.";
    }
}

function pick(key: string) {
    group.value = key;
    load();
}

async function toggle(s: Species) {
    const seen = !s.seen_on;
    const res = await api<{ seen: boolean; seen_on?: string }>(
        'POST',
        '/games/nature/sightings',
        {
            taxon_id: s.id,
            group: group.value,
            seen,
            family_member_id: who.value || null,
        },
    );
    if (!res.ok) return;
    s.seen_on = seen
        ? (res.data?.seen_on ?? new Date().toISOString().slice(0, 10))
        : null;
    s.seen_by = seen
        ? (props.members.find((m) => m.id === who.value)?.name ?? null)
        : null;
    life.value += seen ? 1 : -1;
    if (seen) {
        confetti(undefined, 40);
        if (seenCount.value === species.value.length) confetti();
    }
}

onMounted(() => {
    if (props.configured) load();
});
</script>

<template>
    <Head title="Nature bingo" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="md" section="games">
            <h1
                class="flex items-center gap-2 text-2xl font-semibold tracking-tight"
            >
                <Bird class="size-6 text-primary" /> Nature bingo
            </h1>
            <p class="text-sm text-muted-foreground">
                What's most often seen near
                {{ location ?? 'home' }} in {{ monthName }}. Spot one, tap it.
            </p>

            <EmptyState
                v-if="!configured"
                :icon="MapPin"
                title="Set your town first"
                description="Nature bingo needs the family's weather location to know what lives nearby."
            >
                <Button v-if="canSet" as-child size="sm"
                    ><Link href="/dashboard">Choose a location</Link></Button
                >
            </EmptyState>

            <template v-else>
                <div class="mt-3 flex items-center justify-between gap-2">
                    <div
                        class="flex gap-2 overflow-x-auto pb-1"
                        role="tablist"
                        aria-label="What to look for"
                    >
                        <button
                            v-for="g in groups"
                            :key="g.key"
                            type="button"
                            role="tab"
                            :aria-selected="g.key === group"
                            class="shrink-0 rounded-full border px-3 py-1.5 text-sm"
                            :class="
                                g.key === group
                                    ? 'border-primary bg-primary/10 font-medium text-primary'
                                    : 'bg-card'
                            "
                            @click="pick(g.key)"
                        >
                            {{ g.label }}
                        </button>
                    </div>
                </div>

                <div
                    class="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm"
                >
                    <p>
                        <span class="font-semibold"
                            >{{ seenCount }} of {{ species.length }}</span
                        >
                        spotted this month ·
                        <span class="text-muted-foreground"
                            >{{ life }} in your life list</span
                        >
                    </p>
                    <label
                        v-if="members.length"
                        class="flex items-center gap-2"
                    >
                        <span class="text-muted-foreground">Spotted by</span>
                        <select
                            v-model="who"
                            class="h-9 rounded-md border bg-background px-2"
                        >
                            <option value="">Someone</option>
                            <option
                                v-for="m in members"
                                :key="m.id"
                                :value="m.id"
                            >
                                {{ m.name }}
                            </option>
                        </select>
                    </label>
                </div>

                <p v-if="loading" class="mt-4 text-sm text-muted-foreground">
                    Finding what lives nearby…
                </p>
                <p v-else-if="error" class="mt-4 text-sm" role="alert">
                    {{ error }}
                    <Button variant="link" size="sm" @click="load"
                        >Retry</Button
                    >
                </p>
                <p
                    v-else-if="!species.length"
                    class="mt-4 text-sm text-muted-foreground"
                >
                    Nothing listed for this group near you right now.
                </p>

                <ul
                    v-else
                    class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3"
                    aria-label="Species to spot"
                >
                    <li v-for="s in species" :key="s.id">
                        <button
                            type="button"
                            class="group relative block w-full overflow-hidden rounded-2xl border bg-card text-left shadow-card"
                            :class="s.seen_on ? 'border-success' : ''"
                            :aria-pressed="!!s.seen_on"
                            :aria-label="`${s.name}${s.seen_on ? ', spotted' : ''}`"
                            :title="s.credit ?? undefined"
                            @click="toggle(s)"
                        >
                            <img
                                :src="s.photo"
                                :alt="s.name"
                                loading="lazy"
                                class="aspect-square w-full object-cover"
                                :class="s.seen_on ? '' : 'opacity-90'"
                            />
                            <span
                                v-if="s.seen_on"
                                class="absolute top-2 right-2 flex size-7 items-center justify-center rounded-full bg-success text-white"
                                ><Check class="size-4" aria-hidden="true"
                            /></span>
                            <span class="block p-2">
                                <span class="block text-sm font-medium">{{
                                    s.name
                                }}</span>
                                <span
                                    v-if="s.seen_on"
                                    class="block text-xs text-muted-foreground"
                                    >Spotted
                                    {{
                                        new Date(
                                            `${s.seen_on}T00:00:00`,
                                        ).toLocaleDateString(undefined, {
                                            month: 'short',
                                            day: 'numeric',
                                        })
                                    }}<template v-if="s.seen_by">
                                        by {{ s.seen_by }}</template
                                    ></span
                                >
                                <span
                                    v-else
                                    class="block text-xs text-muted-foreground italic"
                                    >{{ s.scientific }}</span
                                >
                            </span>
                        </button>
                    </li>
                </ul>
                <p class="mt-4 text-xs text-muted-foreground">
                    Species and photos from iNaturalist contributors (hover or
                    long-press a photo for its credit). Only your town's
                    approximate location is sent.
                </p>
            </template>
        </PageShell>
    </AppLayout>
</template>
