<script setup lang="ts">
import { ref, watch } from 'vue';

const props = defineProps<{ choreId: number }>();

type Week = {
    week_of: string;
    days: { day: number; names: string[] }[];
};

const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const weeks = ref<Week[]>([]);
const loading = ref(false);

function label(d: string): string {
    return new Date(`${d}T12:00:00`).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
    });
}

watch(
    () => props.choreId,
    async (id) => {
        loading.value = true;
        try {
            const res = await fetch(`/chores/${id}/rotation`, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            weeks.value = res.ok ? ((await res.json()).weeks ?? []) : [];
        } catch {
            weeks.value = [];
        }
        loading.value = false;
    },
    { immediate: true },
);
</script>

<template>
    <section
        v-if="weeks.length"
        class="rounded-lg border p-3 text-sm"
        aria-labelledby="rotation-preview-title"
    >
        <h3 id="rotation-preview-title" class="font-medium">Coming up</h3>
        <p class="text-xs text-muted-foreground">
            Who holds this after each Monday's hand-over.
        </p>
        <ul class="mt-2 space-y-1.5">
            <li v-for="w in weeks" :key="w.week_of">
                <span class="font-medium">From {{ label(w.week_of) }}:</span>
                {{ ' ' }}
                <span class="text-muted-foreground">
                    {{
                        w.days
                            .map((d) => `${DAYS[d.day]} ${d.names.join(', ')}`)
                            .join(' · ')
                    }}
                </span>
            </li>
        </ul>
    </section>
    <p v-else-if="loading" class="sr-only">Loading rotation</p>
</template>
