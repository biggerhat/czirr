<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    BookOpen,
    Camera,
    ChefHat,
    Clock,
    Copy,
    ExternalLink,
    Minus,
    Pencil,
    Plus,
    Printer,
    ShoppingCart,
    Star,
    Timer,
    Trash2,
    Users,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import CookingMode from '@/components/recipes/CookingMode.vue';
import RichText from '@/components/RichText.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardHeader,
    CardContent,
    CardTitle,
    CardDescription,
    CardAction,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Separator } from '@/components/ui/separator';
import { toast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import { scaleText } from '@/lib/cooking';
import { uploadPhoto } from '@/lib/image';
import { instructionsHtml, stepsFromHtml } from '@/lib/richtext';
import type { BreadcrumbItem } from '@/types';
import type { Recipe, Cookbook } from '@/types/recipes';
import { DIFFICULTY_LABELS, DIFFICULTY_COLORS } from '@/types/recipes';

type Rating = { mine: number | null; average: number | null; count: number };

const props = defineProps<{
    recipe: Recipe;
    cookbooks: Cookbook[];
    rating: Rating;
    photoCount: number | null;
    groceryLists: { id: number; name: string }[];
    can: {
        edit: boolean;
        create: boolean;
        shop: boolean;
        delete: boolean;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Recipes', href: '/recipes' },
    { title: props.recipe.name },
];

const rating = ref<Rating>({ ...props.rating });
const cooking = ref(false);

// ── servings: scales the ingredient list (and what goes on the shopping list) ──
const servings = ref(props.recipe.servings);
const factor = computed(() => servings.value / props.recipe.servings);
const scaled = (quantity: string | null) => scaleText(quantity, factor.value);
const step = (delta: number) => {
    servings.value = Math.min(100, Math.max(1, servings.value + delta));
};

// ── photo: our own upload wins over an imported image link ──
const heroImage = computed(
    () =>
        props.recipe.photo_url ??
        (props.recipe.image_url && /^https?:\/\//i.test(props.recipe.image_url)
            ? props.recipe.image_url
            : null),
);
const uploading = ref(false);

async function addPhoto(e: Event) {
    const input = e.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;
    uploading.value = true;
    const res = await uploadPhoto(`/recipes/${props.recipe.id}/photo`, file);
    uploading.value = false;
    if (res.ok) router.reload({ only: ['recipe'] });
    else toast.error('Could not upload that photo.');
}

async function removePhoto() {
    const res = await api('DELETE', `/recipes/${props.recipe.id}/photo`);
    if (res.ok) router.reload({ only: ['recipe'] });
}

const print = () => window.print();
const duplicate = () => router.post(`/recipes/${props.recipe.id}/duplicate`);

// ── shopping list ──
const listDialog = ref(false);
const listChoice = ref<string>(String(props.groceryLists[0]?.id ?? 'new'));
const adding = ref(false);

async function addToList() {
    adding.value = true;
    const res = await api<{
        list_id: number;
        list_name: string;
        added: number;
        skipped: string[];
    }>('POST', `/recipes/${props.recipe.id}/add-to-list`, {
        list_id: listChoice.value === 'new' ? null : Number(listChoice.value),
        items: props.recipe.ingredients.map((i) => ({
            name: i.name,
            quantity:
                [scaled(i.quantity), i.unit].filter(Boolean).join(' ') || null,
        })),
    });
    adding.value = false;
    if (!res.ok || !res.data) return;
    listDialog.value = false;
    const { added, skipped, list_name } = res.data;
    toast.success(
        `Added ${added} item${added === 1 ? '' : 's'} to “${list_name}”` +
            (skipped.length
                ? ` (left off pantry staples: ${skipped.join(', ')})`
                : ''),
    );
}

async function rate(value: number) {
    // Tapping your current rating clears it.
    const clearing = rating.value.mine === value;
    const res = clearing
        ? await api<Rating>(
              'DELETE',
              `/recipes/${props.recipe.id}/rating`,
              undefined,
              { toast: 'Deleted' },
          )
        : await api<Rating>('PUT', `/recipes/${props.recipe.id}/rating`, {
              rating: value,
          });
    if (res.ok && res.data) rating.value = res.data;
}

// Instructions are rich text (or legacy plain text, shown as numbered steps).
const instructionsBody = computed(() =>
    instructionsHtml(props.recipe.instructions),
);
// Cooking mode wants one action per screen: list items, else paragraphs, else lines.
const cookingSteps = computed(() => stepsFromHtml(props.recipe.instructions));

const hasFooterContent = computed(
    () =>
        props.recipe.notes ||
        props.recipe.source_url ||
        (props.recipe.cookbooks && props.recipe.cookbooks.length > 0),
);
</script>

<template>
    <Head :title="recipe.name" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="mx-auto flex h-full w-full max-w-4xl flex-1 flex-col gap-6 p-4"
        >
            <!-- Hero header card -->
            <Card class="overflow-hidden">
                <div
                    v-if="heroImage"
                    class="relative aspect-video max-h-72 w-full overflow-hidden bg-muted sm:aspect-[21/9]"
                >
                    <img
                        :src="heroImage"
                        :alt="recipe.name"
                        referrerpolicy="no-referrer"
                        class="h-full w-full object-cover"
                        @error="
                            ($event.target as HTMLImageElement).style.display =
                                'none'
                        "
                    />
                    <div
                        v-if="can.edit"
                        class="absolute top-2 right-2 flex gap-1 print:hidden"
                    >
                        <label
                            class="inline-flex min-h-10 cursor-pointer items-center gap-1.5 rounded-md bg-background/90 px-3 text-sm shadow hover:bg-background"
                        >
                            <Camera class="h-4 w-4" />
                            {{
                                uploading
                                    ? 'Uploading…'
                                    : recipe.photo_url
                                      ? 'Change photo'
                                      : 'Use my own photo'
                            }}
                            <input
                                type="file"
                                accept="image/*"
                                class="sr-only"
                                :disabled="uploading"
                                @change="addPhoto"
                            />
                        </label>
                        <button
                            v-if="recipe.photo_url"
                            type="button"
                            class="inline-flex min-h-10 min-w-10 items-center justify-center rounded-md bg-background/90 shadow hover:bg-background"
                            aria-label="Remove photo"
                            @click="removePhoto"
                        >
                            <Trash2 class="h-4 w-4" />
                        </button>
                    </div>
                </div>
                <label
                    v-else-if="can.edit"
                    class="flex min-h-11 cursor-pointer items-center justify-center gap-2 border-b border-dashed bg-muted/30 px-3 text-sm text-muted-foreground hover:bg-muted/50 print:hidden"
                >
                    <Camera class="h-4 w-4" />
                    {{ uploading ? 'Uploading…' : 'Add a photo' }}
                    <input
                        type="file"
                        accept="image/*"
                        class="sr-only"
                        :disabled="uploading"
                        @change="addPhoto"
                    />
                </label>
                <CardHeader>
                    <h1 class="text-2xl leading-none font-semibold">
                        {{ recipe.name }}
                    </h1>
                    <CardDescription v-if="recipe.description">{{
                        recipe.description
                    }}</CardDescription>
                    <div class="flex items-center gap-2">
                        <div
                            class="flex"
                            role="radiogroup"
                            aria-label="Your rating"
                        >
                            <button
                                v-for="n in 5"
                                :key="n"
                                type="button"
                                class="p-0.5"
                                :aria-label="`${n} star${n === 1 ? '' : 's'}`"
                                @click="rate(n)"
                            >
                                <Star
                                    class="h-5 w-5"
                                    :class="
                                        n <= (rating.mine ?? 0)
                                            ? 'fill-yellow-400 text-yellow-400'
                                            : 'text-muted-foreground/40'
                                    "
                                />
                            </button>
                        </div>
                        <span
                            v-if="rating.count"
                            class="text-xs text-muted-foreground"
                        >
                            family avg {{ rating.average }} ({{ rating.count }})
                        </span>
                        <span v-else class="text-xs text-muted-foreground"
                            >Rate this recipe</span
                        >
                        <Link
                            v-if="photoCount"
                            :href="`/gallery?recipe=${recipe.id}`"
                            class="text-xs text-muted-foreground underline underline-offset-2 hover:text-foreground"
                        >
                            {{ photoCount }} photo{{
                                photoCount === 1 ? '' : 's'
                            }}
                        </Link>
                    </div>
                    <div
                        class="col-span-full mt-1 flex flex-wrap gap-2 print:hidden"
                    >
                        <Button
                            v-if="cookingSteps.length"
                            size="sm"
                            @click="cooking = true"
                        >
                            <ChefHat class="mr-1 h-4 w-4" />
                            Start cooking
                        </Button>
                        <Button
                            v-if="can.shop"
                            variant="outline"
                            size="sm"
                            @click="listDialog = true"
                        >
                            <ShoppingCart class="mr-1 h-4 w-4" />
                            Add to list
                        </Button>
                        <Button variant="outline" size="sm" @click="print">
                            <Printer class="mr-1 h-4 w-4" />
                            Print
                        </Button>
                        <Button
                            v-if="can.create"
                            variant="outline"
                            size="sm"
                            @click="duplicate"
                        >
                            <Copy class="mr-1 h-4 w-4" />
                            Save a copy
                        </Button>
                    </div>
                    <CardAction v-if="can.edit" class="print:hidden">
                        <Link :href="`/recipes/${recipe.id}/edit`">
                            <Button variant="outline" size="sm">
                                <Pencil class="mr-1 h-3.5 w-3.5" />
                                Edit
                            </Button>
                        </Link>
                    </CardAction>
                </CardHeader>

                <CardContent class="space-y-4">
                    <!-- Stat tiles -->
                    <div
                        class="grid grid-cols-2 gap-px overflow-hidden rounded-lg border bg-border sm:grid-cols-4"
                    >
                        <div class="flex items-center gap-2 bg-card p-2.5">
                            <Badge
                                :class="DIFFICULTY_COLORS[recipe.difficulty]"
                                variant="secondary"
                            >
                                {{ DIFFICULTY_LABELS[recipe.difficulty] }}
                            </Badge>
                        </div>
                        <div class="flex items-center gap-2 bg-card p-2.5">
                            <Timer
                                class="h-3.5 w-3.5 shrink-0 text-muted-foreground"
                            />
                            <div class="text-sm">
                                <span class="font-medium"
                                    >{{ recipe.prep_time }}m</span
                                >
                                <span class="text-muted-foreground"> prep</span>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 bg-card p-2.5">
                            <Clock
                                class="h-3.5 w-3.5 shrink-0 text-muted-foreground"
                            />
                            <div class="text-sm">
                                <span class="font-medium"
                                    >{{ recipe.cook_time }}m</span
                                >
                                <span class="text-muted-foreground"> cook</span>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 bg-card p-2.5">
                            <Users
                                class="h-3.5 w-3.5 shrink-0 text-muted-foreground"
                            />
                            <div class="text-sm">
                                <span class="font-medium">{{
                                    recipe.servings
                                }}</span>
                                <span class="text-muted-foreground">
                                    {{
                                        recipe.servings === 1
                                            ? 'serving'
                                            : 'servings'
                                    }}</span
                                >
                            </div>
                        </div>
                    </div>

                    <!-- Cuisine + Tags -->
                    <div
                        v-if="
                            recipe.cuisine ||
                            (recipe.tags && recipe.tags.length > 0)
                        "
                        class="flex flex-wrap gap-1.5"
                    >
                        <Badge v-if="recipe.cuisine" variant="outline">{{
                            recipe.cuisine.name
                        }}</Badge>
                        <Badge
                            v-for="tag in recipe.tags"
                            :key="tag.id"
                            variant="outline"
                            class="text-xs"
                        >
                            {{ tag.name }}
                        </Badge>
                    </div>
                </CardContent>
            </Card>

            <!-- Two-column layout: Ingredients + Instructions -->
            <div class="grid gap-6 md:grid-cols-[1fr_2fr]">
                <!-- Ingredients card -->
                <Card>
                    <CardHeader>
                        <CardTitle class="text-lg">Ingredients</CardTitle>
                        <div class="mt-1 flex items-center gap-1 text-sm">
                            <button
                                type="button"
                                class="inline-flex h-10 w-10 items-center justify-center rounded-md border hover:bg-accent disabled:opacity-40 sm:h-8 sm:w-8 print:hidden"
                                aria-label="Fewer servings"
                                :disabled="servings <= 1"
                                @click="step(-1)"
                            >
                                <Minus class="h-3.5 w-3.5" />
                            </button>
                            <span
                                class="min-w-24 text-center"
                                aria-live="polite"
                                >{{ servings }} serving{{
                                    servings === 1 ? '' : 's'
                                }}</span
                            >
                            <button
                                type="button"
                                class="inline-flex h-10 w-10 items-center justify-center rounded-md border hover:bg-accent sm:h-8 sm:w-8 print:hidden"
                                aria-label="More servings"
                                @click="step(1)"
                            >
                                <Plus class="h-3.5 w-3.5" />
                            </button>
                            <button
                                v-if="servings !== recipe.servings"
                                type="button"
                                class="ml-1 text-xs text-muted-foreground underline underline-offset-2 print:hidden"
                                @click="servings = recipe.servings"
                            >
                                reset
                            </button>
                        </div>
                    </CardHeader>
                    <CardContent>
                        <ul class="space-y-2">
                            <li
                                v-for="(
                                    ingredient, index
                                ) in recipe.ingredients"
                                :key="index"
                                class="flex items-baseline justify-between gap-3 text-sm"
                            >
                                <span class="font-medium">
                                    {{ ingredient.name }}
                                    <span
                                        v-if="ingredient.notes"
                                        class="font-normal text-muted-foreground"
                                    >
                                        ({{ ingredient.notes }})</span
                                    >
                                </span>
                                <span
                                    v-if="
                                        ingredient.quantity || ingredient.unit
                                    "
                                    class="shrink-0 text-right text-muted-foreground"
                                >
                                    <span v-if="ingredient.quantity">{{
                                        scaled(ingredient.quantity)
                                    }}</span>
                                    <span v-if="ingredient.unit">{{
                                        ' ' + ingredient.unit
                                    }}</span>
                                </span>
                            </li>
                        </ul>
                    </CardContent>
                </Card>

                <!-- Instructions card -->
                <Card>
                    <CardHeader>
                        <CardTitle class="text-lg">Instructions</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <RichText
                            :html="instructionsBody"
                            steps
                            class="text-sm"
                        />
                    </CardContent>
                </Card>
            </div>

            <!-- Notes, Source, Cookbooks footer card -->
            <Card v-if="hasFooterContent">
                <CardContent class="space-y-4">
                    <!-- Notes -->
                    <div v-if="recipe.notes">
                        <h3 class="mb-1.5 text-sm font-semibold">Notes</h3>
                        <RichText
                            :value="recipe.notes"
                            class="text-sm text-muted-foreground"
                        />
                    </div>

                    <Separator
                        v-if="
                            recipe.notes &&
                            (recipe.source_url ||
                                (recipe.cookbooks &&
                                    recipe.cookbooks.length > 0))
                        "
                    />

                    <!-- Source -->
                    <div v-if="recipe.source_url">
                        <a
                            :href="recipe.source_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1.5 text-sm text-primary hover:underline"
                        >
                            <ExternalLink class="h-3.5 w-3.5" />
                            View source
                        </a>
                    </div>

                    <Separator
                        v-if="
                            recipe.source_url &&
                            recipe.cookbooks &&
                            recipe.cookbooks.length > 0
                        "
                    />

                    <!-- Cookbooks -->
                    <div v-if="recipe.cookbooks && recipe.cookbooks.length > 0">
                        <h3
                            class="mb-1.5 flex items-center gap-1.5 text-sm font-semibold"
                        >
                            <BookOpen class="h-3.5 w-3.5" />
                            In Cookbooks
                        </h3>
                        <div class="flex flex-wrap gap-2">
                            <Link
                                v-for="cookbook in recipe.cookbooks"
                                :key="cookbook.id"
                                :href="`/cookbooks/${cookbook.id}`"
                                class="inline-flex"
                            >
                                <Badge
                                    variant="secondary"
                                    class="cursor-pointer hover:bg-secondary/80"
                                >
                                    {{ cookbook.name }}
                                </Badge>
                            </Link>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
        <Dialog :open="listDialog" @update:open="listDialog = $event">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Add to a shopping list</DialogTitle>
                    <DialogDescription>
                        Adds the ingredients for {{ servings }} serving{{
                            servings === 1 ? '' : 's'
                        }}. Pantry staples and items already on the list are
                        left off.
                    </DialogDescription>
                </DialogHeader>
                <label class="block space-y-1 text-sm">
                    <span class="font-medium">List</span>
                    <select
                        v-model="listChoice"
                        class="w-full rounded-md border bg-background px-3 py-2"
                    >
                        <option
                            v-for="l in groceryLists"
                            :key="l.id"
                            :value="String(l.id)"
                        >
                            {{ l.name }}
                        </option>
                        <option value="new">A new “Groceries” list</option>
                    </select>
                </label>
                <DialogFooter class="gap-2">
                    <Button variant="outline" @click="listDialog = false"
                        >Cancel</Button
                    >
                    <Button :disabled="adding" @click="addToList">{{
                        adding ? 'Adding…' : 'Add ingredients'
                    }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <CookingMode
            v-if="cookingSteps.length"
            v-model:open="cooking"
            :recipe="recipe"
            :steps="cookingSteps"
        />
    </AppLayout>
</template>
