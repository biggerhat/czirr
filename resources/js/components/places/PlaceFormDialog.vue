<script setup lang="ts">
import { Heart } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AddressCheckButton from '@/components/AddressCheckButton.vue';
import type { AddressMatch } from '@/components/AddressCheckButton.vue';
import StarRating from '@/components/places/StarRating.vue';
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
import { Textarea } from '@/components/ui/textarea';
import { api } from '@/lib/api';
import { CATEGORY_META } from '@/lib/places';
import type { PlaceCategory, PlaceDetail, PlaceStatus } from '@/types/places';

const props = defineProps<{
    categories: PlaceCategory[];
    amenities: Record<string, string>;
    /** When set the dialog edits this place, otherwise it adds a new one. */
    place?: PlaceDetail | null;
}>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ saved: [id: number] }>();

const blank = () => ({
    name: '',
    category: 'park' as PlaceCategory,
    status: 'want' as PlaceStatus,
    is_favorite: false,
    rating: null as number | null,
    address: '',
    lat: null as number | null,
    lon: null as number | null,
    best_for: '',
    amenities: [] as string[],
    notes: '',
});
const form = ref(blank());
const saving = ref(false);
const error = ref('');

watch(open, (isOpen) => {
    if (!isOpen) return;
    error.value = '';
    const p = props.place;
    form.value = p
        ? {
              name: p.name,
              category: p.category,
              status: p.status,
              is_favorite: p.is_favorite,
              rating: p.rating,
              address: p.address ?? '',
              lat: p.lat,
              lon: p.lon,
              best_for: p.best_for ?? '',
              amenities: [...p.amenities],
              notes: p.notes ?? '',
          }
        : blank();
});

const isEdit = computed(() => !!props.place);

// Coordinates belong to the exact address that was checked: editing the text by hand throws them away.
const checkedAddress = ref<string | null>(null);
watch(open, (isOpen) => {
    if (isOpen)
        checkedAddress.value =
            props.place?.lat != null ? (props.place.address ?? null) : null;
});
watch(
    () => form.value.address,
    (a) => {
        if (a !== checkedAddress.value) {
            form.value.lat = null;
            form.value.lon = null;
        }
    },
);
function addressPicked(m: AddressMatch) {
    checkedAddress.value = m.formatted;
    form.value.address = m.formatted;
    form.value.lat = m.lat;
    form.value.lon = m.lon;
}

function toggleAmenity(key: string) {
    const list = form.value.amenities;
    form.value.amenities = list.includes(key)
        ? list.filter((k) => k !== key)
        : [...list, key];
}

async function save() {
    if (!form.value.name.trim()) return;
    saving.value = true;
    error.value = '';
    const f = form.value;
    const body = {
        name: f.name.trim(),
        category: f.category,
        status: f.status,
        is_favorite: f.is_favorite,
        rating: f.status === 'been' ? f.rating : null,
        address: f.address.trim() || null,
        lat: f.address.trim() ? f.lat : null,
        lon: f.address.trim() ? f.lon : null,
        best_for: f.best_for.trim() || null,
        amenities: f.amenities,
        notes: f.notes.trim() || null,
    };
    const res = props.place
        ? await api<{ id: number }>('PUT', `/places/${props.place.id}`, body)
        : await api<{ id: number }>('POST', '/places', body);
    saving.value = false;
    if (!res.ok) {
        error.value = res.message ?? 'Could not save — check the details.';

        return;
    }
    open.value = false;
    emit('saved', res.data?.id ?? props.place?.id ?? 0);
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>{{
                    isEdit ? 'Edit place' : 'Add a place'
                }}</DialogTitle>
                <DialogDescription>
                    Somewhere worth remembering — add photos, links and visits
                    afterwards.
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-4" @submit.prevent="save">
                <div class="space-y-2">
                    <Label for="place-name">Name</Label>
                    <Input
                        id="place-name"
                        v-model="form.name"
                        maxlength="120"
                        required
                        autofocus
                        placeholder="Maple Park"
                    />
                </div>

                <div class="space-y-2">
                    <Label>Kind of place</Label>
                    <div
                        class="flex flex-wrap gap-2"
                        role="group"
                        aria-label="Kind of place"
                    >
                        <button
                            v-for="c in categories"
                            :key="c"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm"
                            :class="
                                form.category === c
                                    ? 'border-primary bg-primary/10'
                                    : 'text-muted-foreground'
                            "
                            :aria-pressed="form.category === c"
                            @click="form.category = c"
                        >
                            <component
                                :is="CATEGORY_META[c].icon"
                                class="size-3.5"
                            />
                            {{ CATEGORY_META[c].label }}
                        </button>
                    </div>
                </div>

                <div class="space-y-2">
                    <div
                        class="grid grid-cols-2 gap-1 rounded-md border p-0.5 text-sm"
                        role="group"
                        aria-label="Status"
                    >
                        <button
                            v-for="s in [
                                { k: 'want', l: 'Want to go' },
                                { k: 'been', l: 'Been there' },
                            ] as const"
                            :key="s.k"
                            type="button"
                            class="rounded px-2 py-1.5"
                            :class="
                                form.status === s.k
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            :aria-pressed="form.status === s.k"
                            @click="form.status = s.k"
                        >
                            {{ s.l }}
                        </button>
                    </div>
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <StarRating
                            v-if="form.status === 'been'"
                            v-model="form.rating"
                            editable
                        />
                        <span v-else class="text-xs text-muted-foreground">
                            Rate it after you’ve been.
                        </span>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm"
                            :class="
                                form.is_favorite
                                    ? 'border-primary bg-primary/10'
                                    : 'text-muted-foreground'
                            "
                            :aria-pressed="form.is_favorite"
                            @click="form.is_favorite = !form.is_favorite"
                        >
                            <Heart
                                class="size-3.5"
                                :class="
                                    form.is_favorite
                                        ? 'fill-current text-primary'
                                        : ''
                                "
                            />
                            Favourite
                        </button>
                    </div>
                </div>

                <div class="space-y-2">
                    <Label for="place-address">Address or area</Label>
                    <Input
                        id="place-address"
                        v-model="form.address"
                        maxlength="255"
                        placeholder="12 Maple St, or “north side of the lake”"
                    />
                    <AddressCheckButton
                        :query="form.address"
                        @picked="addressPicked"
                    />
                </div>

                <div class="space-y-2">
                    <Label for="place-best">Best for</Label>
                    <Input
                        id="place-best"
                        v-model="form.best_for"
                        maxlength="200"
                        placeholder="Toddlers — go before 10am"
                    />
                </div>

                <div class="space-y-2">
                    <Label>Good to know</Label>
                    <div
                        class="flex flex-wrap gap-2"
                        role="group"
                        aria-label="Good to know"
                    >
                        <button
                            v-for="(label, key) in amenities"
                            :key="key"
                            type="button"
                            class="rounded-full border px-3 py-1 text-sm"
                            :class="
                                form.amenities.includes(key)
                                    ? 'border-primary bg-primary/10'
                                    : 'text-muted-foreground'
                            "
                            :aria-pressed="form.amenities.includes(key)"
                            @click="toggleAmenity(key)"
                        >
                            {{ label }}
                        </button>
                    </div>
                </div>

                <div class="space-y-2">
                    <Label for="place-notes">Notes</Label>
                    <Textarea
                        id="place-notes"
                        v-model="form.notes"
                        rows="4"
                        maxlength="5000"
                        placeholder="Parking is on the east side; the big slide gets hot in summer…"
                    />
                </div>

                <p v-if="error" class="text-sm text-destructive" role="alert">
                    {{ error }}
                </p>

                <DialogFooter>
                    <Button
                        type="submit"
                        :disabled="saving || !form.name.trim()"
                    >
                        {{ saving ? 'Saving…' : 'Save' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
