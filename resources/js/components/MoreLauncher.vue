<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useHiddenNav } from '@/composables/useHiddenNav';
import { rememberHref, usePageSearch } from '@/composables/usePageSearch';
import type { PageEntry } from '@/lib/pageCatalog';

const open = defineModel<boolean>('open', { default: false });

const { grouped, find } = usePageSearch();
const { currentUrl } = useCurrentUrl();
const { isHidden } = useHiddenNav();
const query = ref('');

watch(open, (o) => {
    if (!o) query.value = '';
});

// One tile per destination, even when a page is listed under two names.
const groups = computed(() => {
    const seen = new Set<string>();
    const dedupe = (items: PageEntry[]) =>
        items.filter((p) => !seen.has(p.href) && !!seen.add(p.href));
    const q = query.value.trim();
    if (q) return [{ label: 'Matches', items: dedupe(find(q, 24)) }];

    return (
        grouped.value
            // Browsing respects the family's hidden pages; typing still finds them.
            .map((g) => ({
                label: g.label,
                items: dedupe(g.items.filter((p) => !isHidden(p.href))),
            }))
            .filter((g) => g.items.length)
    );
});

const isActive = (href: string) =>
    currentUrl.value === href || currentUrl.value.startsWith(`${href}/`);

function pick(p: PageEntry) {
    rememberHref(p.href);
    open.value = false;
}
</script>

<template>
    <Sheet v-model:open="open">
        <SheetContent side="bottom" class="max-h-[88dvh] gap-0 p-0">
            <SheetHeader class="px-5 pt-5 pb-3">
                <SheetTitle class="font-display text-xl">Everything</SheetTitle>
                <SheetDescription class="sr-only">
                    Every page in the app. Type to filter.
                </SheetDescription>
            </SheetHeader>
            <div class="px-4 pb-3">
                <label
                    class="flex items-center gap-2 rounded-xl border bg-card px-3"
                >
                    <Search
                        class="size-4 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <input
                        v-model="query"
                        type="search"
                        autocomplete="off"
                        aria-label="Find a page"
                        placeholder="Find a page, e.g. budget or passwords"
                        class="h-11 w-full bg-transparent text-sm outline-none placeholder:text-muted-foreground"
                    />
                </label>
            </div>
            <div class="space-y-5 overflow-y-auto px-4 pb-8">
                <p
                    v-if="!groups.some((g) => g.items.length)"
                    class="py-6 text-center text-sm text-muted-foreground"
                >
                    No page matches “{{ query.trim() }}”.
                </p>
                <section
                    v-for="g in groups"
                    :key="g.label"
                    :aria-label="g.label"
                >
                    <h3
                        v-if="g.items.length"
                        class="mb-2 px-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        {{ g.label }}
                    </h3>
                    <ul class="grid grid-cols-3 gap-2">
                        <li v-for="p in g.items" :key="p.href">
                            <Link
                                :href="p.href"
                                class="flex h-full min-h-20 flex-col items-center justify-center gap-1.5 rounded-2xl border px-1.5 py-2.5 text-center text-xs font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring"
                                :class="
                                    isActive(p.href)
                                        ? 'border-primary bg-primary/10'
                                        : 'bg-card hover:bg-accent'
                                "
                                :aria-current="
                                    isActive(p.href) ? 'page' : undefined
                                "
                                @click="pick(p)"
                            >
                                <component
                                    :is="p.icon"
                                    v-if="p.icon"
                                    class="size-5 text-primary"
                                    aria-hidden="true"
                                />
                                <span class="leading-tight">{{ p.title }}</span>
                            </Link>
                        </li>
                    </ul>
                </section>
            </div>
        </SheetContent>
    </Sheet>
</template>
