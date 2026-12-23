<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Check, X } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';

type Step = {
    key: string;
    label: string;
    hint: string;
    href: string;
    done: boolean;
    optional?: boolean;
};

const props = defineProps<{
    data: { steps: Step[]; done: number; total: number };
}>();

const KEY = 'get-started-dismissed';
const hidden = ref(false);
// Collapsed by default: the next step is enough; the full list is one tap away.
const expanded = ref(false);
const visibleSteps = computed(() => {
    if (expanded.value) return props.data.steps;
    const next = props.data.steps.find((s) => !s.done && !s.optional);

    return next ? [next] : [];
});
onMounted(() => {
    try {
        hidden.value = localStorage.getItem(KEY) === '1';
    } catch {
        /* storage unavailable */
    }
});
function dismiss() {
    hidden.value = true;
    try {
        localStorage.setItem(KEY, '1');
    } catch {
        /* ignore */
    }
}
</script>

<template>
    <section
        v-if="!hidden"
        aria-labelledby="get-started"
        class="rounded-lg border bg-card"
    >
        <div class="flex items-start justify-between gap-3 px-4 pt-3">
            <div>
                <h2 id="get-started" class="text-sm font-semibold">
                    Get set up
                </h2>
                <p class="text-xs text-muted-foreground">
                    {{ data.done }} of {{ data.total }} done — a few minutes
                    makes the whole app more useful.
                </p>
            </div>
            <Button
                variant="ghost"
                size="icon"
                class="size-8 shrink-0"
                aria-label="Hide the setup checklist"
                @click="dismiss"
            >
                <X class="size-4" />
            </Button>
        </div>
        <div
            class="mx-4 mt-2 h-1.5 overflow-hidden rounded-full bg-muted"
            role="progressbar"
            :aria-valuenow="data.done"
            :aria-valuemax="data.total"
            aria-label="Setup progress"
        >
            <div
                class="h-full rounded-full bg-primary transition-all"
                :style="{ width: `${(data.done / data.total) * 100}%` }"
            />
        </div>
        <ul class="mt-2 divide-y">
            <li v-for="s in visibleSteps" :key="s.key">
                <Link
                    :href="s.href"
                    class="flex items-start gap-3 px-4 py-2.5 text-sm transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <span
                        class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full border"
                        :class="
                            s.done
                                ? 'border-emerald-500 bg-emerald-500 text-white'
                                : 'border-muted-foreground/40'
                        "
                        aria-hidden="true"
                    >
                        <Check v-if="s.done" class="size-3" />
                    </span>
                    <span class="min-w-0">
                        <span
                            class="font-medium"
                            :class="
                                s.done
                                    ? 'text-muted-foreground line-through'
                                    : ''
                            "
                        >
                            {{ s.label
                            }}<span
                                v-if="s.optional"
                                class="ml-1.5 rounded-full bg-muted px-1.5 py-0.5 text-[10px] font-normal text-muted-foreground"
                                >optional</span
                            ><span class="sr-only">{{
                                s.done ? ' (done)' : ' (to do)'
                            }}</span>
                        </span>
                        <span
                            v-if="!s.done"
                            class="block text-xs text-muted-foreground"
                            >{{ s.hint }}</span
                        >
                    </span>
                </Link>
            </li>
        </ul>
        <button
            type="button"
            class="flex min-h-11 w-full items-center justify-center border-t px-4 text-xs font-medium text-muted-foreground hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
            :aria-expanded="expanded"
            @click="expanded = !expanded"
        >
            {{
                expanded
                    ? 'Show less'
                    : `Show all ${data.steps.length} steps (${data.steps.filter((s) => s.optional).length} optional)`
            }}
        </button>
    </section>
</template>
