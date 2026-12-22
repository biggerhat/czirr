<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChefHat, Plus, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import type { Product } from '@/components/BarcodeScanButton.vue';
import BarcodeScanButton from '@/components/BarcodeScanButton.vue';
import PageShell from '@/components/PageShell.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';

interface Item {
    id: number;
    name: string;
}

const props = defineProps<{ items: Item[]; can: { edit: boolean } }>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Pantry' }];

const COMMON = [
    'Salt',
    'Black pepper',
    'Olive oil',
    'Vegetable oil',
    'Flour',
    'Sugar',
    'Baking powder',
    'Baking soda',
    'Vanilla extract',
    'Soy sauce',
    'Vinegar',
    'Garlic powder',
    'Onion powder',
    'Paprika',
    'Cumin',
    'Cinnamon',
    'Oregano',
    'Rice',
    'Pasta',
];

const name = ref('');
const busy = ref(false);

const have = computed(
    () => new Set(props.items.map((i) => i.name.toLowerCase())),
);
const suggestions = computed(() =>
    COMMON.filter((c) => !have.value.has(c.toLowerCase())),
);

const reload = () => router.reload({ only: ['items'] });

// "What can I cook?" — rank recipes by what's already at home plus what you type.
interface Match {
    id: number;
    name: string;
    total: number;
    uses: number;
    missing: string[];
    missing_count: number;
    minutes: number;
}
const fridge = ref('');
const matches = ref<Match[] | null>(null);
const searching = ref(false);
async function findRecipes() {
    searching.value = true;
    const res = await fetch(
        `/pantry/cook-with?have=${encodeURIComponent(fridge.value)}`,
        {
            headers: { Accept: 'application/json' },
        },
    );
    matches.value = res.ok ? await res.json() : [];
    searching.value = false;
}

// Staples are matched by name, so prefer the generic name ("Peanut butter") over the brand-specific one.
function onProductPicked(p: Product) {
    name.value = p.generic ?? p.name;
}

async function add(names: string[]) {
    if (busy.value || names.length === 0) return;
    busy.value = true;
    await api('POST', '/pantry', { names });
    busy.value = false;
    name.value = '';
    reload();
}

async function remove(item: Item) {
    if (
        (
            await api('DELETE', `/pantry/${item.id}`, undefined, {
                toast: 'Deleted',
            })
        ).ok
    )
        reload();
}
</script>

<template>
    <Head title="Pantry" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    Pantry staples
                </h1>
                <p class="text-sm text-muted-foreground">
                    Things you always have at home. When you build a grocery
                    list from the meal plan, these are left off. Matching is
                    exact — add "brown sugar" separately if you keep it too.
                </p>
            </div>

            <form
                v-if="can.edit"
                class="flex gap-2"
                @submit.prevent="add([name])"
            >
                <BarcodeScanButton @picked="onProductPicked" />
                <Input
                    v-model="name"
                    maxlength="100"
                    placeholder="Add a staple…"
                />
                <Button type="submit" :disabled="busy || !name.trim()">
                    <Plus class="mr-1 h-4 w-4" /> Add
                </Button>
            </form>

            <div
                v-if="items.length === 0"
                class="py-6 text-center text-muted-foreground"
            >
                No staples yet.
            </div>
            <div v-else class="flex flex-wrap gap-2">
                <Badge
                    v-for="item in items"
                    :key="item.id"
                    variant="secondary"
                    class="gap-1 py-1 pr-1 pl-3 text-sm"
                >
                    {{ item.name }}
                    <button
                        v-if="can.edit"
                        type="button"
                        class="rounded-full p-0.5 hover:bg-background"
                        :aria-label="`Remove ${item.name}`"
                        @click="remove(item)"
                    >
                        <X class="h-3.5 w-3.5" />
                    </button>
                </Badge>
            </div>

            <section
                class="space-y-3 rounded-2xl border bg-card p-4 shadow-card"
                aria-labelledby="cook-h"
            >
                <h2 id="cook-h" class="flex items-center gap-2 font-semibold">
                    <ChefHat class="h-4 w-4" aria-hidden="true" /> What can I
                    cook?
                </h2>
                <form class="flex gap-2" @submit.prevent="findRecipes">
                    <Input
                        v-model="fridge"
                        maxlength="500"
                        placeholder="What's in the fridge? e.g. chicken, rice, broccoli"
                        aria-label="Ingredients you have today"
                    />
                    <Button type="submit" :disabled="searching">Find</Button>
                </form>
                <p class="text-xs text-muted-foreground">
                    Counts your pantry staples too. Leave it empty to see what
                    the staples alone get you close to.
                </p>
                <p
                    v-if="matches && matches.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    No matching recipes yet.
                </p>
                <ul v-if="matches?.length" class="divide-y">
                    <li v-for="m in matches" :key="m.id" class="py-2 text-sm">
                        <Link
                            :href="`/recipes/${m.id}`"
                            class="font-medium underline-offset-2 hover:underline"
                        >
                            {{ m.name }}
                        </Link>
                        <span v-if="m.minutes" class="text-muted-foreground">
                            · {{ m.minutes }} min</span
                        >
                        <div v-if="m.missing_count === 0" class="text-success">
                            You have everything!
                        </div>
                        <div v-else class="text-muted-foreground">
                            Need {{ m.missing_count }}: {{ m.missing.join(', ')
                            }}<span v-if="m.missing_count > m.missing.length"
                                >…</span
                            >
                        </div>
                    </li>
                </ul>
            </section>

            <div v-if="can.edit && suggestions.length" class="space-y-2">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-medium">Common staples</h2>
                    <Button
                        variant="ghost"
                        size="sm"
                        :disabled="busy"
                        @click="add(suggestions)"
                    >
                        Add all
                    </Button>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-for="s in suggestions"
                        :key="s"
                        variant="outline"
                        size="sm"
                        class="h-7"
                        :disabled="busy"
                        @click="add([s])"
                    >
                        + {{ s }}
                    </Button>
                </div>
            </div>
        </PageShell>
    </AppLayout>
</template>
