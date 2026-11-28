<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Search } from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';

type Result = { title: string; hint?: string | null; href: string };
type Section = { key: string; label: string; items: Result[] };

const open = defineModel<boolean>('open', { default: false });

const query = ref('');
const sections = ref<Section[]>([]);
const loading = ref(false);
const active = ref(0);
const input = ref<HTMLInputElement | null>(null);

const flat = computed(() => sections.value.flatMap((s) => s.items));

let timer: ReturnType<typeof setTimeout> | undefined;
let controller: AbortController | undefined;

watch(query, (q) => {
    clearTimeout(timer);
    controller?.abort();
    active.value = 0;
    if (q.trim().length < 2) {
        sections.value = [];
        loading.value = false;
        return;
    }
    loading.value = true;
    timer = setTimeout(async () => {
        controller = new AbortController();
        try {
            const res = await fetch(
                `/search?q=${encodeURIComponent(q.trim())}`,
                {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                },
            );
            if (res.ok) sections.value = (await res.json()).sections;
            loading.value = false;
        } catch {
            // aborted by a newer keystroke
        }
    }, 200);
});

watch(open, async (isOpen) => {
    if (isOpen) {
        await nextTick();
        input.value?.focus();
    } else {
        query.value = '';
        sections.value = [];
    }
}, { immediate: true });

function go(result: Result | undefined) {
    if (!result) return;
    open.value = false;
    router.visit(result.href);
}

function onKey(e: KeyboardEvent) {
    if (e.key === 'ArrowDown') {
        e.preventDefault();
        active.value = Math.min(active.value + 1, flat.value.length - 1);
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        active.value = Math.max(active.value - 1, 0);
    } else if (e.key === 'Enter') {
        e.preventDefault();
        go(flat.value[active.value]);
    }
}

const indexOf = (result: Result) => flat.value.indexOf(result);
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="top-[20%] translate-y-0 gap-0 p-0 sm:max-w-lg">
            <DialogTitle class="sr-only">Search</DialogTitle>
            <DialogDescription class="sr-only">
                Search recipes, lists, events, chores, contacts and photos.
            </DialogDescription>
            <div class="flex items-center gap-2 border-b px-3">
                <Search class="size-4 shrink-0 text-muted-foreground" />
                <input
                    ref="input"
                    v-model="query"
                    type="search"
                    role="combobox"
                    aria-label="Search the whole app"
                    aria-controls="search-results"
                    :aria-expanded="flat.length > 0"
                    placeholder="Search recipes, lists, events, photos…"
                    class="h-12 w-full bg-transparent text-sm outline-none placeholder:text-muted-foreground"
                    @keydown="onKey"
                />
            </div>
            <div
                id="search-results"
                role="listbox"
                class="max-h-80 overflow-y-auto p-2"
                aria-live="polite"
            >
                <p
                    v-if="query.trim().length < 2"
                    class="px-2 py-6 text-center text-sm text-muted-foreground"
                >
                    Type at least two letters.
                </p>
                <p
                    v-else-if="!loading && !flat.length"
                    class="px-2 py-6 text-center text-sm text-muted-foreground"
                >
                    Nothing found for “{{ query.trim() }}”.
                </p>
                <template v-for="s in sections" :key="s.key">
                    <p
                        class="px-2 pt-2 pb-1 text-xs font-medium text-muted-foreground"
                    >
                        {{ s.label }}
                    </p>
                    <button
                        v-for="r in s.items"
                        :key="r.href + r.title"
                        type="button"
                        role="option"
                        :aria-selected="indexOf(r) === active"
                        class="flex w-full items-center justify-between gap-3 rounded-md px-2 py-2 text-left text-sm"
                        :class="indexOf(r) === active ? 'bg-accent' : ''"
                        @mousemove="active = indexOf(r)"
                        @click="go(r)"
                    >
                        <span class="truncate">{{ r.title }}</span>
                        <span
                            v-if="r.hint"
                            class="shrink-0 text-xs text-muted-foreground"
                            >{{ r.hint }}</span
                        >
                    </button>
                </template>
            </div>
        </DialogContent>
    </Dialog>
</template>
