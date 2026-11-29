<script setup lang="ts">
import {
    ChevronLeft,
    ChevronRight,
    ListChecks,
    Minus,
    Pause,
    Play,
    Plus,
    Timer as TimerIcon,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useWakeLock } from '@/composables/useWakeLock';
import { clock, findTimers, scaleText } from '@/lib/cooking';
import type { Recipe } from '@/types/recipes';

const props = defineProps<{ recipe: Recipe; steps: string[] }>();
const open = defineModel<boolean>('open', { required: true });

const step = ref(0);
const servings = ref(props.recipe.servings || 1);
const showIngredients = ref(false);
const checked = ref<Set<number>>(new Set());
const wake = useWakeLock();

const factor = computed(() =>
    props.recipe.servings ? servings.value / props.recipe.servings : 1,
);
const current = computed(() => props.steps[step.value] ?? '');
const stepTimers = computed(() => findTimers(current.value));

watch(open, (isOpen) => {
    if (isOpen) {
        step.value = 0;
        servings.value = props.recipe.servings || 1;
        checked.value = new Set();
        showIngredients.value = false;
        void wake.request();
    } else {
        void wake.release();
    }
});

function go(delta: number) {
    step.value = Math.min(
        props.steps.length - 1,
        Math.max(0, step.value + delta),
    );
}

function onKey(e: KeyboardEvent) {
    if (!open.value) return;
    if (e.key === 'ArrowRight') go(1);
    else if (e.key === 'ArrowLeft') go(-1);
}
window.addEventListener('keydown', onKey);
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));

function toggle(i: number) {
    const next = new Set(checked.value);
    if (next.has(i)) next.delete(i);
    else next.add(i);
    checked.value = next;
}

// ── timers (run in the background while you move between steps) ───────────
type Timer = {
    id: number;
    label: string;
    left: number;
    running: boolean;
    done: boolean;
};
const timers = ref<Timer[]>([]);
let nextId = 1;
const tick = setInterval(() => {
    for (const t of timers.value) {
        if (!t.running) continue;
        t.left -= 1;
        if (t.left <= 0) {
            t.left = 0;
            t.running = false;
            t.done = true;
            alarm();
        }
    }
}, 1000);
onBeforeUnmount(() => clearInterval(tick));

function startTimer(label: string, seconds: number) {
    timers.value.push({
        id: nextId++,
        label,
        left: seconds,
        running: true,
        done: false,
    });
}

function alarm() {
    try {
        navigator.vibrate?.([300, 150, 300, 150, 300]);
        const Ctx =
            window.AudioContext ??
            (window as unknown as { webkitAudioContext: typeof AudioContext })
                .webkitAudioContext;
        const ctx = new Ctx();
        for (let i = 0; i < 3; i++) {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.frequency.value = 880;
            gain.gain.value = 0.2;
            osc.connect(gain).connect(ctx.destination);
            osc.start(ctx.currentTime + i * 0.4);
            osc.stop(ctx.currentTime + i * 0.4 + 0.25);
        }
    } catch {
        /* audio not allowed — the on-screen timer still turns red */
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="flex h-dvh max-h-dvh w-screen max-w-none flex-col gap-4 rounded-none p-4 sm:max-w-none sm:p-8"
            :show-close-button="false"
        >
            <DialogTitle class="sr-only">Cooking {{ recipe.name }}</DialogTitle>
            <DialogDescription class="sr-only">
                Step-by-step cooking view. Use the arrow keys or the buttons to
                change step.
            </DialogDescription>

            <header class="flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <div class="truncate text-lg font-semibold">
                        {{ recipe.name }}
                    </div>
                    <div class="text-sm text-muted-foreground">
                        Step {{ step + 1 }} of {{ steps.length }}
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <div
                        class="flex items-center gap-1 rounded-md border px-1"
                        role="group"
                        aria-label="Servings"
                    >
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-8"
                            aria-label="Fewer servings"
                            :disabled="servings <= 1"
                            @click="servings--"
                        >
                            <Minus class="size-4" />
                        </Button>
                        <span class="min-w-14 text-center text-sm">
                            {{ servings }} serving{{
                                servings === 1 ? '' : 's'
                            }}
                        </span>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-8"
                            aria-label="More servings"
                            @click="servings++"
                        >
                            <Plus class="size-4" />
                        </Button>
                    </div>
                    <Button
                        variant="outline"
                        size="sm"
                        :aria-pressed="showIngredients"
                        @click="showIngredients = !showIngredients"
                    >
                        <ListChecks class="mr-1 size-4" /> Ingredients
                    </Button>
                    <Button
                        variant="ghost"
                        size="icon"
                        aria-label="Exit cooking mode"
                        @click="open = false"
                    >
                        <X class="size-5" />
                    </Button>
                </div>
            </header>

            <div
                class="h-1.5 overflow-hidden rounded-full bg-muted"
                role="progressbar"
                :aria-valuenow="step + 1"
                :aria-valuemax="steps.length"
                aria-label="Progress"
            >
                <div
                    class="h-full bg-primary transition-all"
                    :style="{ width: `${((step + 1) / steps.length) * 100}%` }"
                />
            </div>

            <div class="flex min-h-0 flex-1 gap-6 overflow-y-auto">
                <aside
                    v-if="showIngredients"
                    class="w-64 shrink-0 space-y-2 overflow-y-auto border-r pr-4 text-base"
                    aria-label="Ingredients"
                >
                    <label
                        v-for="(ing, i) in recipe.ingredients"
                        :key="i"
                        class="flex cursor-pointer items-start gap-2"
                        :class="
                            checked.has(i)
                                ? 'text-muted-foreground line-through'
                                : ''
                        "
                    >
                        <input
                            type="checkbox"
                            class="mt-1.5"
                            :checked="checked.has(i)"
                            @change="toggle(i)"
                        />
                        <span>
                            <strong
                                >{{ scaleText(ing.quantity, factor) }}
                                {{ ing.unit }}</strong
                            >
                            {{ ing.name }}
                            <span v-if="ing.notes" class="text-muted-foreground"
                                >({{ ing.notes }})</span
                            >
                        </span>
                    </label>
                </aside>

                <main class="flex flex-1 flex-col justify-center gap-6">
                    <p
                        class="text-2xl leading-snug whitespace-pre-line sm:text-4xl sm:leading-snug"
                    >
                        {{ current }}
                    </p>

                    <div v-if="stepTimers.length" class="flex flex-wrap gap-2">
                        <Button
                            v-for="(t, i) in stepTimers"
                            :key="i"
                            variant="secondary"
                            @click="startTimer(t.label, t.seconds)"
                        >
                            <TimerIcon class="mr-1 size-4" /> Start
                            {{ clock(t.seconds) }} timer
                        </Button>
                    </div>
                </main>
            </div>

            <div
                v-if="timers.length"
                class="flex flex-wrap gap-2"
                aria-live="polite"
            >
                <div
                    v-for="t in timers"
                    :key="t.id"
                    class="flex items-center gap-2 rounded-lg border px-3 py-1.5 text-sm"
                    :class="
                        t.done
                            ? 'animate-pulse border-destructive bg-destructive/10 text-destructive'
                            : ''
                    "
                >
                    <span class="font-mono text-lg tabular-nums">{{
                        t.done ? 'Done!' : clock(t.left)
                    }}</span>
                    <span class="text-muted-foreground">{{ t.label }}</span>
                    <Button
                        v-if="!t.done"
                        variant="ghost"
                        size="icon"
                        class="size-7"
                        :aria-label="t.running ? 'Pause timer' : 'Resume timer'"
                        @click="t.running = !t.running"
                    >
                        <Pause v-if="t.running" class="size-3.5" />
                        <Play v-else class="size-3.5" />
                    </Button>
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-7"
                        aria-label="Remove timer"
                        @click="timers = timers.filter((x) => x.id !== t.id)"
                    >
                        <X class="size-3.5" />
                    </Button>
                </div>
            </div>

            <footer class="flex items-center justify-between gap-3">
                <Button
                    size="lg"
                    variant="outline"
                    class="h-14 flex-1 text-lg"
                    :disabled="step === 0"
                    @click="go(-1)"
                >
                    <ChevronLeft class="mr-1 size-5" /> Back
                </Button>
                <Button
                    v-if="step < steps.length - 1"
                    size="lg"
                    class="h-14 flex-1 text-lg"
                    @click="go(1)"
                >
                    Next <ChevronRight class="ml-1 size-5" />
                </Button>
                <Button
                    v-else
                    size="lg"
                    class="h-14 flex-1 text-lg"
                    @click="open = false"
                >
                    Finished — enjoy!
                </Button>
            </footer>
        </DialogContent>
    </Dialog>
</template>
