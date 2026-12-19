<script setup lang="ts">
import { ref, computed, watch } from 'vue';
import RichTextEditor from '@/components/RichTextEditor.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type { FamilyMember } from '@/types/calendar';
import type { Chore } from '@/types/chores';

const props = defineProps<{
    chore: Chore | null;
    open: boolean;
    familyMembers: FamilyMember[];
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    saved: [];
}>();

const isEditing = computed(() => !!props.chore);
const isSaving = ref(false);
const errors = ref<Record<string, string[]>>({});

const name = ref('');
const description = ref<string | null>(null);
const isActive = ref(true);
const points = ref(10);
const requiresApproval = ref(false);
const rotatesWeekly = ref(false);
const rotationPaused = ref(false);
/** Pool in rotation order (the order they were ticked). */
const rotationIds = ref<number[]>([]);

function togglePool(id: number) {
    rotationIds.value = rotationIds.value.includes(id)
        ? rotationIds.value.filter((m) => m !== id)
        : [...rotationIds.value, id];
}
const memberName = (id: number) =>
    props.familyMembers.find((m) => m.id === id)?.nickname ??
    props.familyMembers.find((m) => m.id === id)?.name ??
    '';

watch(
    () => props.open,
    (open) => {
        if (!open) return;
        errors.value = {};

        if (props.chore) {
            name.value = props.chore.name;
            description.value = props.chore.description ?? null;
            isActive.value = props.chore.is_active;
            points.value = props.chore.points;
            requiresApproval.value = props.chore.requires_approval ?? false;
            rotatesWeekly.value = props.chore.rotates_weekly ?? false;
            rotationPaused.value = props.chore.rotation_paused ?? false;
            rotationIds.value = (props.chore.rotation_members ?? []).map(
                (m) => m.id,
            );
        } else {
            name.value = '';
            description.value = null;
            isActive.value = true;
            points.value = 10;
            requiresApproval.value = false;
            rotatesWeekly.value = false;
            rotationPaused.value = false;
            rotationIds.value = [];
        }
    },
);

async function save() {
    isSaving.value = true;
    errors.value = {};

    const body = {
        name: name.value,
        description: description.value || null,
        is_active: isActive.value,
        points: points.value,
        requires_approval: requiresApproval.value,
        rotates_weekly: rotatesWeekly.value,
        rotation_paused: rotationPaused.value,
        rotation_member_ids: rotationIds.value,
    };

    try {
        const url = isEditing.value ? `/chores/${props.chore!.id}` : '/chores';
        const method = isEditing.value ? 'PUT' : 'POST';

        const response = await fetch(url, {
            method,
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': decodeURIComponent(
                    document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
                ),
            },
            body: JSON.stringify(body),
        });

        if (response.ok) {
            emit('saved');
            emit('update:open', false);
        } else if (response.status === 422) {
            const data = await response.json();
            errors.value = data.errors ?? {};
        } else {
            errors.value = {
                name: [`Save failed (${response.status}). Please try again.`],
            };
        }
    } finally {
        isSaving.value = false;
    }
}
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent side="right" class="flex flex-col overflow-y-auto">
            <SheetHeader>
                <SheetTitle>{{
                    isEditing ? 'Edit Chore' : 'New Chore'
                }}</SheetTitle>
            </SheetHeader>

            <form @submit.prevent="save" class="flex flex-1 flex-col">
                <div class="flex-1 space-y-4 px-4">
                    <div class="space-y-2">
                        <Label for="chore-name">Name</Label>
                        <Input
                            id="chore-name"
                            v-model="name"
                            placeholder="e.g. Take out trash"
                            required
                        />
                        <p v-if="errors.name" class="text-sm text-destructive">
                            {{ errors.name[0] }}
                        </p>
                    </div>

                    <div class="space-y-2">
                        <Label for="chore-description">Description</Label>
                        <RichTextEditor
                            id="chore-description"
                            v-model="description"
                            label="Description"
                            min-height="6rem"
                            placeholder="Optional details, e.g. steps to do it properly"
                        />
                        <p
                            v-if="errors.description"
                            class="text-sm text-destructive"
                        >
                            {{ errors.description[0] }}
                        </p>
                    </div>

                    <div class="space-y-2">
                        <Label for="chore-points">Points</Label>
                        <Input
                            id="chore-points"
                            v-model.number="points"
                            type="number"
                            min="1"
                            max="1000"
                        />
                        <p
                            v-if="errors.points"
                            class="text-sm text-destructive"
                        >
                            {{ errors.points[0] }}
                        </p>
                    </div>

                    <div class="flex items-center gap-2">
                        <Checkbox
                            id="chore-active"
                            :model-value="isActive"
                            @update:model-value="isActive = $event as boolean"
                        />
                        <Label for="chore-active" class="cursor-pointer"
                            >Active</Label
                        >
                    </div>

                    <div class="flex items-start gap-2">
                        <Checkbox
                            id="chore-approval"
                            class="mt-0.5"
                            :model-value="requiresApproval"
                            @update:model-value="
                                requiresApproval = $event as boolean
                            "
                        />
                        <div>
                            <Label for="chore-approval" class="cursor-pointer"
                                >Needs parent approval</Label
                            >
                            <p class="text-xs text-muted-foreground">
                                Kids' completions wait for a parent to approve
                                before the points count.
                            </p>
                        </div>
                    </div>

                    <div class="space-y-3 rounded-lg border p-3">
                        <div class="flex items-start gap-2">
                            <Checkbox
                                id="chore-rotate"
                                class="mt-0.5"
                                :model-value="rotatesWeekly"
                                @update:model-value="
                                    rotatesWeekly = $event as boolean
                                "
                            />
                            <div>
                                <Label for="chore-rotate" class="cursor-pointer"
                                    >Rotate weekly</Label
                                >
                                <p class="text-xs text-muted-foreground">
                                    Every Monday each person on this chore
                                    passes it to the next person in the
                                    rotation, keeping the same days.
                                </p>
                            </div>
                        </div>

                        <fieldset v-if="rotatesWeekly" class="space-y-2">
                            <legend class="text-sm">
                                Rotate between (tick in order)
                            </legend>
                            <div
                                v-for="m in familyMembers"
                                :key="m.id"
                                class="flex items-center gap-2"
                            >
                                <Checkbox
                                    :id="`pool-${m.id}`"
                                    :model-value="rotationIds.includes(m.id)"
                                    @update:model-value="togglePool(m.id)"
                                />
                                <Label
                                    :for="`pool-${m.id}`"
                                    class="cursor-pointer"
                                    >{{ m.nickname ?? m.name }}</Label
                                >
                                <span
                                    v-if="rotationIds.includes(m.id)"
                                    class="text-xs text-muted-foreground"
                                    >#{{ rotationIds.indexOf(m.id) + 1 }}</span
                                >
                            </div>
                            <p
                                v-if="rotationIds.length >= 2"
                                class="text-xs text-muted-foreground"
                            >
                                Order:
                                {{ rotationIds.map(memberName).join(' → ') }}
                                → back to {{ memberName(rotationIds[0]) }}.
                            </p>
                            <p
                                v-else
                                class="text-xs text-amber-700 dark:text-amber-400"
                            >
                                Pick at least two people or nothing will rotate.
                            </p>
                            <p
                                v-if="errors['rotation_member_ids.0']"
                                class="text-sm text-destructive"
                            >
                                {{ errors['rotation_member_ids.0'][0] }}
                            </p>

                            <div class="flex items-center gap-2 pt-1">
                                <Checkbox
                                    id="chore-rotate-pause"
                                    :model-value="rotationPaused"
                                    @update:model-value="
                                        rotationPaused = $event as boolean
                                    "
                                />
                                <Label
                                    for="chore-rotate-pause"
                                    class="cursor-pointer"
                                    >Pause rotation (holidays)</Label
                                >
                            </div>
                        </fieldset>
                    </div>
                </div>

                <SheetFooter>
                    <div class="flex w-full gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            class="flex-1"
                            @click="$emit('update:open', false)"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            class="flex-1"
                            :disabled="isSaving"
                        >
                            {{
                                isSaving
                                    ? 'Saving...'
                                    : isEditing
                                      ? 'Update'
                                      : 'Create'
                            }}
                        </Button>
                    </div>
                </SheetFooter>
            </form>
        </SheetContent>
    </Sheet>
</template>
