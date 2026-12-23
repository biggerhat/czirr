<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import type { Component } from 'vue';
import { computed, nextTick, ref, watch } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    recentHrefs,
    rememberHref,
    usePageSearch,
} from '@/composables/usePageSearch';

type Result = {
    title: string;
    hint?: string | null;
    href: string;
    icon?: Component;
};
type Section = { key: string; label: string; items: Result[] };

const open = defineModel<boolean>('open', { default: false });

const query = ref('');
const sections = ref<Section[]>([]);
const loading = ref(false);
const active = ref(0);
const input = ref<HTMLInputElement | null>(null);

const { pages, grouped, find } = usePageSearch();

const asResult = (
    p: (typeof pages.value)[number],
    withArea = true,
): Result => ({
    title: p.title,
    hint: withArea ? p.area : null,
    href: p.href,
    icon: p.icon,
});

// Pages are matched in the browser, so they answer instantly and also work for one letter.
const shown = computed<Section[]>(() => {
    const q = query.value.trim();
    if (!q) {
        const recent = recentHrefs()
            .map((h) => pages.value.find((p) => p.href === h))
            .filter((p): p is NonNullable<typeof p> => !!p);

        return [
            ...(recent.length
                ? [
                      {
                          key: 'recent',
                          label: 'Recent',
                          items: recent.map((p) => asResult(p)),
                      },
                  ]
                : []),
            ...grouped.value.map((g) => ({
                key: `area-${g.label}`,
                label: g.label,
                items: g.items.map((p) => asResult(p, false)),
            })),
        ];
    }
    const hits = find(q).map((p) => asResult(p));

    return [
        ...(hits.length ? [{ key: 'pages', label: 'Go to', items: hits }] : []),
        ...sections.value,
    ];
});

const flat = computed(() => shown.value.flatMap((s) => s.items));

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

watch(
    open,
    async (isOpen) => {
        if (isOpen) {
            await nextTick();
            input.value?.focus();
        } else {
            query.value = '';
            sections.value = [];
        }
    },
    { immediate: true },
);

function go(result: Result | undefined) {
    if (!result) return;
    open.value = false;
    rememberHref(result.href);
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
                Jump to any page or setting, or search recipes, lists, events,
                chores, contacts and photos.
            </DialogDescription>
            <div class="flex items-center gap-2 border-b px-3">
                <Search class="size-4 shrink-0 text-muted-foreground" />
                <input
                    ref="input"
                    v-model="query"
                    type="text"
                    autocomplete="off"
                    aria-label="Search the whole app"
                    placeholder="Jump to a page, or search recipes, events, photos…"
                    class="h-12 w-full bg-transparent text-sm outline-none placeholder:text-muted-foreground"
                    @keydown="onKey"
                />
            </div>
            <div
                id="search-results"
                class="max-h-[60vh] overflow-y-auto p-2"
                aria-live="polite"
            >
                <p
                    v-if="query.trim() && !loading && !flat.length"
                    class="px-2 py-6 text-center text-sm text-muted-foreground"
                >
                    Nothing found for “{{ query.trim() }}”.
                </p>
                <template v-for="s in shown" :key="s.key">
                    <p
                        class="px-2 pt-2 pb-1 text-xs font-medium text-muted-foreground"
                    >
                        {{ s.label }}
                    </p>
                    <button
                        v-for="r in s.items"
                        :key="r.href + r.title"
                        type="button"
                        :aria-current="
                            indexOf(r) === active ? 'true' : undefined
                        "
                        class="flex w-full items-center justify-between gap-3 rounded-md px-2 py-2 text-left text-sm"
                        :class="indexOf(r) === active ? 'bg-accent' : ''"
                        @mousemove="active = indexOf(r)"
                        @click="go(r)"
                    >
                        <span class="flex min-w-0 items-center gap-2">
                            <component
                                :is="r.icon"
                                v-if="r.icon"
                                class="size-4 shrink-0 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <span class="truncate">{{ r.title }}</span>
                        </span>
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
