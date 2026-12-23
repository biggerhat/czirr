<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    BookOpen,
    CookingPot,
    Pencil,
    Plus,
    Search,
    Trash2,
    X,
} from '@lucide/vue';
import { ref, computed } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import PageShell from '@/components/PageShell.vue';
import RecipeCard from '@/components/recipes/RecipeCard.vue';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import type { Recipe, RecipeDifficulty, RecipeTag } from '@/types/recipes';
import { DIFFICULTY_LABELS } from '@/types/recipes';

const props = defineProps<{
    recipes: Recipe[];
    tags: RecipeTag[];
    can: {
        create: boolean;
        edit: boolean;
        delete: boolean;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Recipes' }];

// Search
const searchQuery = ref('');

// Tag filter
const selectedTagIds = ref<Set<number>>(new Set());

function toggleTag(tagId: number) {
    const next = new Set(selectedTagIds.value);
    if (next.has(tagId)) {
        next.delete(tagId);
    } else {
        next.add(tagId);
    }
    selectedTagIds.value = next;
}

function clearFilters() {
    searchQuery.value = '';
    selectedTagIds.value = new Set();
}

const hasActiveFilters = computed(
    () => searchQuery.value.trim() !== '' || selectedTagIds.value.size > 0,
);

// Sort & group
type SortOption =
    'name' | 'updated' | 'difficulty' | 'total_time' | 'cuisine' | 'tags';
type GroupOption = 'none' | 'difficulty' | 'cuisine';

const sortBy = ref<SortOption>('updated');
const groupBy = ref<GroupOption>('none');

const SORT_LABELS: Record<SortOption, string> = {
    updated: 'Recent',
    name: 'Name',
    difficulty: 'Difficulty',
    total_time: 'Total Time',
    cuisine: 'Cuisine',
    tags: 'Tags',
};

const GROUP_LABELS: Record<GroupOption, string> = {
    none: 'None',
    difficulty: 'Difficulty',
    cuisine: 'Cuisine',
};

const difficultyOrder: Record<RecipeDifficulty, number> = {
    easy: 0,
    medium: 1,
    hard: 2,
};

// Filter → Sort → Group pipeline
const filteredRecipes = computed(() => {
    let recipes = props.recipes;

    const query = searchQuery.value.trim().toLowerCase();
    if (query) {
        recipes = recipes.filter(
            (r) =>
                r.name.toLowerCase().includes(query) ||
                r.description?.toLowerCase().includes(query) ||
                r.tags?.some((t) => t.name.toLowerCase().includes(query)),
        );
    }

    if (selectedTagIds.value.size > 0) {
        recipes = recipes.filter((r) =>
            r.tags?.some((t) => selectedTagIds.value.has(t.id)),
        );
    }

    return recipes;
});

const sortedRecipes = computed(() => {
    const recipes = [...filteredRecipes.value];

    recipes.sort((a, b) => {
        switch (sortBy.value) {
            case 'name':
                return a.name.localeCompare(b.name);
            case 'difficulty':
                return (
                    difficultyOrder[a.difficulty] -
                    difficultyOrder[b.difficulty]
                );
            case 'total_time':
                return a.prep_time + a.cook_time - (b.prep_time + b.cook_time);
            case 'cuisine':
                return (a.cuisine?.name ?? '').localeCompare(
                    b.cuisine?.name ?? '',
                );
            case 'tags':
                return (
                    a.tags
                        ?.map((t) => t.name)
                        .sort()
                        .join(', ') ?? ''
                ).localeCompare(
                    b.tags
                        ?.map((t) => t.name)
                        .sort()
                        .join(', ') ?? '',
                );
            case 'updated':
            default:
                return (
                    new Date(b.updated_at).getTime() -
                    new Date(a.updated_at).getTime()
                );
        }
    });

    return recipes;
});

type RecipeGroup = { label: string; recipes: Recipe[] };

const groupedRecipes = computed((): RecipeGroup[] => {
    if (groupBy.value === 'none') {
        return [{ label: '', recipes: sortedRecipes.value }];
    }

    const map = new Map<string, Recipe[]>();

    for (const recipe of sortedRecipes.value) {
        let key: string;
        if (groupBy.value === 'difficulty') {
            key = DIFFICULTY_LABELS[recipe.difficulty];
        } else {
            key = recipe.cuisine?.name || 'Uncategorized';
        }
        if (!map.has(key)) map.set(key, []);
        map.get(key)!.push(recipe);
    }

    // For difficulty, sort groups by difficulty order
    if (groupBy.value === 'difficulty') {
        const order = ['Easy', 'Medium', 'Hard'];
        return order
            .filter((label) => map.has(label))
            .map((label) => ({ label, recipes: map.get(label)! }));
    }

    // For cuisine, sort groups alphabetically
    return [...map.entries()]
        .sort(([a], [b]) => {
            if (a === 'Uncategorized') return 1;
            if (b === 'Uncategorized') return -1;
            return a.localeCompare(b);
        })
        .map(([label, recipes]) => ({ label, recipes }));
});

// Delete
const showDeleteDialog = ref(false);
const deletingRecipe = ref<Recipe | null>(null);
const isDeleting = ref(false);

function openDelete(recipe: Recipe) {
    deletingRecipe.value = recipe;
    showDeleteDialog.value = true;
}

async function confirmDelete() {
    if (!deletingRecipe.value) return;
    isDeleting.value = true;

    await fetch(`/recipes/${deletingRecipe.value.id}`, {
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
</script>

<template>
    <Head title="Recipes" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="full">
            <!-- Header -->
            <div class="flex items-center justify-between">
                <h1 class="text-2xl font-semibold tracking-tight">Recipes</h1>
                <div class="flex items-center gap-2">
                    <Link href="/cookbooks">
                        <Button variant="outline" size="sm">
                            <BookOpen class="mr-1 h-4 w-4" />
                            Cookbooks
                        </Button>
                    </Link>
                    <Link v-if="can.create" href="/recipes/create">
                        <Button size="sm">
                            <Plus class="mr-1 h-4 w-4" />
                            New Recipe
                        </Button>
                    </Link>
                </div>
            </div>

            <!-- Search & filters -->
            <div v-if="recipes.length > 0" class="space-y-3">
                <!-- Search bar -->
                <div class="relative">
                    <Search
                        class="absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        v-model="searchQuery"
                        placeholder="Search recipes or tags…"
                        class="pr-9 pl-9"
                    />
                    <button
                        aria-label="Cancel"
                        v-if="searchQuery"
                        class="absolute top-1/2 right-2.5 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                        @click="searchQuery = ''"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <!-- Tag filter -->
                <div
                    v-if="tags.length > 0"
                    class="-mx-4 flex flex-nowrap items-center gap-1.5 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0 sm:pb-0"
                >
                    <span class="mr-1 shrink-0 text-sm text-muted-foreground"
                        >Tags</span
                    >
                    <Badge
                        v-for="tag in tags"
                        :key="tag.id"
                        :variant="
                            selectedTagIds.has(tag.id) ? 'default' : 'outline'
                        "
                        class="shrink-0 cursor-pointer text-xs"
                        role="button"
                        tabindex="0"
                        :aria-pressed="selectedTagIds.has(tag.id)"
                        @click="toggleTag(tag.id)"
                        @keydown.enter.prevent="toggleTag(tag.id)"
                        @keydown.space.prevent="toggleTag(tag.id)"
                    >
                        {{ tag.name }}
                    </Badge>
                    <button
                        v-if="hasActiveFilters"
                        class="ml-1 shrink-0 text-xs text-muted-foreground hover:text-foreground"
                        @click="clearFilters"
                    >
                        Clear filters
                    </button>
                </div>

                <!-- Sort, Group & count -->
                <div class="flex flex-row flex-wrap items-center gap-3">
                    <div
                        class="flex min-w-0 flex-1 items-center gap-2 sm:flex-none"
                    >
                        <span class="shrink-0 text-sm text-muted-foreground"
                            >Sort</span
                        >
                        <Select v-model="sortBy">
                            <SelectTrigger
                                class="h-8 w-full min-w-0 text-sm sm:w-[200px]"
                                aria-label="Sort recipes"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="(label, value) in SORT_LABELS"
                                    :key="value"
                                    :value="value"
                                >
                                    {{ label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div
                        class="flex min-w-0 flex-1 items-center gap-2 sm:flex-none"
                    >
                        <span class="shrink-0 text-sm text-muted-foreground"
                            >Group</span
                        >
                        <Select v-model="groupBy">
                            <SelectTrigger
                                class="h-8 w-full min-w-0 text-sm sm:w-[140px]"
                                aria-label="Group recipes"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="(label, value) in GROUP_LABELS"
                                    :key="value"
                                    :value="value"
                                >
                                    {{ label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <span
                        class="ml-auto hidden text-sm text-muted-foreground sm:inline"
                    >
                        {{ filteredRecipes.length }}
                        {{
                            filteredRecipes.length === 1 ? 'recipe' : 'recipes'
                        }}
                        <span v-if="filteredRecipes.length !== recipes.length">
                            of {{ recipes.length }}</span
                        >
                    </span>
                </div>
            </div>

            <!-- Empty state -->
            <EmptyState
                v-if="recipes.length === 0"
                :icon="CookingPot"
                title="No recipes yet"
                description="Save the family favourites here — paste a link from a recipe site and we'll import it for you."
            >
                <Link v-if="can.create" href="/recipes/create"
                    ><Button>New recipe</Button></Link
                >
            </EmptyState>

            <!-- No results after filtering -->
            <div
                v-else-if="filteredRecipes.length === 0"
                class="rounded-lg border border-dashed p-8 text-center"
            >
                <Search class="mx-auto mb-2 h-8 w-8 text-muted-foreground/30" />
                <p class="text-sm text-muted-foreground">
                    No recipes match your filters.
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    Try a different search or
                    <button
                        class="text-primary hover:underline"
                        @click="clearFilters"
                    >
                        clear filters</button
                    >.
                </p>
            </div>

            <!-- Grouped recipe grid -->
            <template v-else>
                <div
                    v-for="group in groupedRecipes"
                    :key="group.label"
                    class="space-y-3"
                >
                    <h3
                        v-if="group.label"
                        class="text-sm font-medium text-muted-foreground"
                    >
                        {{ group.label }}
                    </h3>
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <Link
                            v-for="recipe in group.recipes"
                            :key="recipe.id"
                            :href="`/recipes/${recipe.id}`"
                            class="card-hover group relative overflow-hidden rounded-xl border bg-card shadow-card hover:border-primary/50"
                        >
                            <img
                                v-if="
                                    recipe.photo_url ||
                                    (recipe.image_url &&
                                        /^https?:\/\//i.test(recipe.image_url))
                                "
                                :src="
                                    recipe.photo_url ??
                                    recipe.image_url ??
                                    undefined
                                "
                                :alt="recipe.name"
                                loading="lazy"
                                referrerpolicy="no-referrer"
                                class="h-36 w-full object-cover"
                                @error="
                                    (
                                        $event.target as HTMLImageElement
                                    ).style.display = 'none'
                                "
                            />
                            <div
                                class="p-4"
                                :class="
                                    (can.edit || can.delete) && 'pr-24 sm:pr-4'
                                "
                            >
                                <RecipeCard :recipe="recipe" />
                            </div>
                            <!-- Actions float over the corner: hover/focus on desktop, always shown on touch -->
                            <div
                                v-if="can.edit || can.delete"
                                class="absolute top-2 right-2 flex items-center gap-0.5 rounded-md border bg-background/95 p-0.5 opacity-0 shadow-sm transition-opacity group-focus-within:opacity-100 group-hover:opacity-100 [@media(hover:none)]:opacity-100"
                            >
                                <Link
                                    v-if="can.edit"
                                    :href="`/recipes/${recipe.id}/edit`"
                                    :aria-label="`Edit ${recipe.name}`"
                                    @click.stop
                                >
                                    <Button
                                        aria-label="Edit"
                                        variant="ghost"
                                        size="icon"
                                        class="h-8 w-8"
                                    >
                                        <Pencil class="h-3.5 w-3.5" />
                                    </Button>
                                </Link>
                                <Button
                                    aria-label="Delete"
                                    v-if="can.delete"
                                    variant="ghost"
                                    size="icon"
                                    class="h-8 w-8 text-muted-foreground hover:text-destructive hover:text-muted-foreground"
                                    @click.prevent="openDelete(recipe)"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </Button>
                            </div>
                        </Link>
                    </div>
                </div>
            </template>

            <!-- Delete dialog -->
            <Dialog
                :open="showDeleteDialog"
                @update:open="showDeleteDialog = $event"
            >
                <DialogContent class="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Delete recipe?</DialogTitle>
                        <DialogDescription>
                            This will permanently delete "{{
                                deletingRecipe?.name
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
        </PageShell>
    </AppLayout>
</template>
