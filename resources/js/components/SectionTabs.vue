<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronsUpDown } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useSidebar } from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useHiddenNav } from '@/composables/useHiddenNav';
import { useHubsInSidebar } from '@/composables/useHubsInSidebar';
import { usePermissions } from '@/composables/usePermissions';
import { SECTIONS, type SectionKey, type SectionTab } from '@/lib/sections';

const props = defineProps<{ section: SectionKey }>();

const { currentUrl } = useCurrentUrl();
const { can } = usePermissions();
const { isHidden } = useHiddenNav();

const tabs = computed(() =>
    SECTIONS[props.section].tabs.filter(
        (t) => (!t.permission || can(t.permission)) && !isHidden(t.href),
    ),
);

// On a computer with the sidebar open, the sidebar already folds this hub's pages out, so the in-page switcher is redundant.
const sidebar = useSidebar(null);
const { hubs } = useHubsInSidebar();
const inSidebar = computed(
    () =>
        !!sidebar &&
        !sidebar.isMobile.value &&
        sidebar.state.value === 'expanded' &&
        hubs.value.includes(props.section),
);

const isActive = (t: SectionTab) => t.match.test(currentUrl.value);
const current = computed(() => tabs.value.find(isActive) ?? tabs.value[0]);

// A big hub is clustered into labelled groups (in order of first appearance); a small one stays a single row.
const grouped = computed(() => tabs.value.some((t) => t.group));
const groups = computed(() => {
    const map = new Map<string, SectionTab[]>();
    for (const t of tabs.value) {
        const key = t.group ?? '';
        map.set(key, [...(map.get(key) ?? []), t]);
    }

    return [...map].map(([label, items]) => ({ label, items }));
});

const open = ref(false);
watch(currentUrl, () => (open.value = false));
</script>

<template>
    <!-- Only worth showing when there is somewhere else to go. -->
    <div
        v-if="tabs.length > 1"
        data-print-hide
        :class="inSidebar && 'md:hidden'"
    >
        <!-- Small hubs: one row of pills. -->
        <nav
            v-if="!grouped"
            :aria-label="`${SECTIONS[section].label} sections`"
            class="flex flex-wrap gap-1.5"
        >
            <Link
                v-for="t in tabs"
                :key="t.href"
                :href="t.href"
                :prefetch="['hover', 'click']"
                cache-for="30s"
                class="inline-flex min-h-10 items-center gap-1.5 rounded-full border px-3 py-2 text-sm font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring sm:px-3.5"
                :class="
                    isActive(t)
                        ? 'border-primary bg-primary text-primary-foreground shadow-card'
                        : 'border-border bg-card/70 text-muted-foreground hover:bg-accent hover:text-foreground'
                "
                :aria-current="isActive(t) ? 'page' : undefined"
            >
                <component
                    :is="t.icon"
                    class="hidden size-4 shrink-0 sm:block"
                    aria-hidden="true"
                />
                {{ t.title }}
            </Link>
        </nav>

        <!-- Big hubs on a computer: every page visible at once, in labelled rows. -->
        <nav
            v-if="grouped"
            :aria-label="`${SECTIONS[section].label} sections`"
            class="hidden space-y-2.5 md:block"
        >
            <div
                v-for="g in groups"
                :key="g.label"
                class="flex flex-wrap items-center gap-1.5"
            >
                <span
                    class="w-40 shrink-0 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >{{ g.label }}</span
                >
                <Link
                    v-for="t in g.items"
                    :key="t.href"
                    :href="t.href"
                    :prefetch="['hover', 'click']"
                    cache-for="30s"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-sm font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring"
                    :class="
                        isActive(t)
                            ? 'border-primary bg-primary text-primary-foreground shadow-card'
                            : 'border-border bg-card/70 text-muted-foreground hover:bg-accent hover:text-foreground'
                    "
                    :aria-current="isActive(t) ? 'page' : undefined"
                >
                    <component
                        :is="t.icon"
                        class="size-4 shrink-0"
                        aria-hidden="true"
                    />
                    {{ t.title }}
                </Link>
            </div>
        </nav>

        <!-- Big hubs on a phone: one card showing where you are; tap to pick from everything. -->
        <div v-if="grouped && current" class="md:hidden">
            <button
                type="button"
                class="flex w-full items-center gap-3 rounded-2xl border bg-card px-3 py-2.5 text-left shadow-card transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
                :aria-label="`${SECTIONS[section].label}: ${current.title}. Switch page`"
                aria-haspopup="dialog"
                @click="open = true"
            >
                <span
                    class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                >
                    <component :is="current.icon" class="size-5" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate font-medium">{{
                        SECTIONS[section].label
                    }}</span>
                    <span class="block truncate text-xs text-muted-foreground"
                        >{{ current.title }} · tap to switch pages</span
                    >
                </span>
                <ChevronsUpDown
                    class="size-4 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
            </button>

            <Sheet v-model:open="open">
                <SheetContent class="gap-0 p-0">
                    <SheetHeader class="px-5 pt-5 pb-3">
                        <SheetTitle class="font-display text-xl">{{
                            SECTIONS[section].label
                        }}</SheetTitle>
                        <SheetDescription class="sr-only"
                            >Choose a page in
                            {{ SECTIONS[section].label }}</SheetDescription
                        >
                    </SheetHeader>
                    <div class="space-y-5 px-4 pb-6">
                        <section
                            v-for="g in groups"
                            :key="g.label"
                            :aria-label="g.label"
                        >
                            <h3
                                v-if="g.label"
                                class="mb-2 px-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                            >
                                {{ g.label }}
                            </h3>
                            <ul class="grid grid-cols-2 gap-2">
                                <li v-for="t in g.items" :key="t.href">
                                    <Link
                                        :href="t.href"
                                        class="flex h-full min-h-20 flex-col gap-1.5 rounded-2xl border p-3 transition-colors focus-visible:ring-2 focus-visible:ring-ring"
                                        :class="
                                            isActive(t)
                                                ? 'border-primary bg-primary/10'
                                                : 'bg-card hover:bg-accent'
                                        "
                                        :aria-current="
                                            isActive(t) ? 'page' : undefined
                                        "
                                    >
                                        <span
                                            class="flex size-8 items-center justify-center rounded-lg"
                                            :class="
                                                isActive(t)
                                                    ? 'bg-primary text-primary-foreground'
                                                    : 'bg-primary/10 text-primary'
                                            "
                                        >
                                            <component
                                                :is="t.icon"
                                                class="size-4"
                                            />
                                        </span>
                                        <span
                                            class="text-sm leading-tight font-medium"
                                            >{{ t.title }}</span
                                        >
                                        <span
                                            class="text-xs leading-snug text-muted-foreground"
                                            >{{ t.blurb }}</span
                                        >
                                    </Link>
                                </li>
                            </ul>
                        </section>
                    </div>
                </SheetContent>
            </Sheet>
        </div>
    </div>
</template>
