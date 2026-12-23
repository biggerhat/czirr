<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { PartyPopper, Target, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useConfirm } from '@/composables/useConfirm';
import { api } from '@/lib/api';

export type FamilyGoal = {
    id: number;
    title: string;
    reward: string | null;
    target: number;
    points: number;
    percent: number;
    done: boolean;
};

const props = defineProps<{
    goal: FamilyGoal | null;
    canManage?: boolean;
}>();

const { confirm } = useConfirm();
const adding = ref(false);
const title = ref('');
const target = ref('');
const reward = ref('');
const saving = ref(false);

async function save() {
    if (!title.value.trim() || !Number(target.value)) return;
    saving.value = true;
    const res = await api('POST', '/family-goals', {
        title: title.value.trim(),
        target_points: Number(target.value),
        reward: reward.value.trim() || null,
    });
    saving.value = false;
    if (res.ok) {
        adding.value = false;
        title.value = target.value = reward.value = '';
        router.reload();
    }
}

async function remove() {
    if (!props.goal) return;
    if (!(await confirm('Remove this family goal?'))) return;
    if ((await api('DELETE', `/family-goals/${props.goal.id}`)).ok)
        router.reload();
}
</script>

<template>
    <section
        v-if="goal || canManage"
        class="rounded-xl border bg-card p-4 shadow-card"
        aria-label="Family goal"
    >
        <template v-if="goal">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <div
                        class="flex items-center gap-2 font-display font-semibold"
                    >
                        <component
                            :is="goal.done ? PartyPopper : Target"
                            class="h-5 w-5 shrink-0 text-primary"
                        />
                        <span class="truncate">{{ goal.title }}</span>
                    </div>
                    <p v-if="goal.reward" class="text-sm text-muted-foreground">
                        {{ goal.done ? 'Time for' : 'Reward' }}:
                        {{ goal.reward }}
                    </p>
                </div>
                <Button
                    v-if="canManage"
                    variant="ghost"
                    size="icon"
                    aria-label="Remove goal"
                    @click="remove"
                >
                    <Trash2 class="h-4 w-4" />
                </Button>
            </div>
            <div
                class="mt-3 h-3 overflow-hidden rounded-full bg-muted"
                role="progressbar"
                :aria-valuenow="goal.percent"
                aria-valuemin="0"
                aria-valuemax="100"
                :aria-label="`${goal.title} progress`"
            >
                <div
                    class="h-full rounded-full bg-primary transition-all duration-500"
                    :style="{ width: `${goal.percent}%` }"
                />
            </div>
            <p class="mt-1 text-sm text-muted-foreground">
                {{
                    goal.done
                        ? 'You did it together! 🎉'
                        : `${goal.points} of ${goal.target} points, together`
                }}
            </p>
        </template>

        <template v-else-if="canManage && !adding">
            <div class="flex items-center justify-between gap-3">
                <p class="text-sm text-muted-foreground">
                    Set a goal the whole family works towards together with
                    chore points.
                </p>
                <Button size="sm" variant="outline" @click="adding = true">
                    Set a family goal
                </Button>
            </div>
        </template>

        <form v-if="adding" class="space-y-2" @submit.prevent="save">
            <Input
                v-model="title"
                placeholder="Goal (e.g. Pizza night)"
                required
                maxlength="120"
                aria-label="Goal"
            />
            <div class="flex gap-2">
                <Input
                    v-model="target"
                    type="number"
                    min="1"
                    placeholder="Points"
                    required
                    aria-label="Target points"
                    class="w-28"
                />
                <Input
                    v-model="reward"
                    placeholder="Reward (optional)"
                    maxlength="200"
                    aria-label="Reward"
                />
            </div>
            <div class="flex justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="adding = false"
                    >Cancel</Button
                >
                <Button type="submit" size="sm" :disabled="saving"
                    >Start goal</Button
                >
            </div>
        </form>

        <div v-if="goal?.done && canManage && !adding" class="mt-3">
            <Button size="sm" variant="outline" @click="adding = true">
                Set a new goal
            </Button>
        </div>
    </section>
</template>
