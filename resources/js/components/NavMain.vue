<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { nextTick, reactive, watch } from 'vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuAction,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useHiddenNav } from '@/composables/useHiddenNav';
import { usePermissions } from '@/composables/usePermissions';
import { SECTIONS, type SectionTab } from '@/lib/sections';
import { type NavItem } from '@/types';

const props = defineProps<{
    items: NavItem[];
    label?: string;
}>();

const { currentUrl } = useCurrentUrl();
const { can } = usePermissions();
const { isHidden } = useHiddenNav();

// Active on the page itself and on anything beneath it (/recipes/12 keeps Recipes lit).
function isActive(item: NavItem): boolean {
    const path = currentUrl.value;
    if (item.active) return item.active(path);
    const href = typeof item.href === 'string' ? item.href : item.href.url;

    return path === href || path.startsWith(`${href}/`);
}

/** The hub's pages this person may see, clustered by the hub's own groups. */
function subGroups(item: NavItem) {
    if (!item.hub) return [];
    const tabs = SECTIONS[item.hub].tabs.filter(
        (t) => (!t.permission || can(t.permission)) && !isHidden(t.href),
    );
    const map = new Map<string, SectionTab[]>();
    for (const t of tabs)
        map.set(t.group ?? '', [...(map.get(t.group ?? '') ?? []), t]);

    return [...map].map(([label, list]) => ({ label, list }));
}

const pageCount = (item: NavItem) =>
    subGroups(item).reduce((n, g) => n + g.list.length, 0);

// A hub unfolds by itself when you are inside it; the arrow folds it back or opens it any time.
const open = reactive<Record<string, boolean>>({});
const hubEls: Record<string, HTMLElement | undefined> = {};

// The sidebar is long, so bring an opened hub's pages into view instead of leaving them below the fold.
function reveal(hub: string) {
    void nextTick(() =>
        setTimeout(
            () =>
                hubEls[hub]?.scrollIntoView({
                    block: 'nearest',
                    behavior: 'smooth',
                }),
            220,
        ),
    );
}

watch(
    [currentUrl, () => props.items],
    () => {
        for (const item of props.items)
            if (item.hub && isActive(item)) {
                const wasOpen = open[item.hub];
                open[item.hub] = true;
                if (!wasOpen) reveal(item.hub);
            }
    },
    { immediate: true },
);
</script>

<template>
    <SidebarGroup class="px-2 py-1">
        <SidebarGroupLabel>{{ label ?? 'Platform' }}</SidebarGroupLabel>
        <nav :aria-label="label ?? 'Main'">
            <SidebarMenu>
                <template v-for="item in items" :key="item.title">
                    <!-- A hub with several pages: the entry, plus a fold-out list of its pages. -->
                    <Collapsible
                        v-if="item.hub && pageCount(item) > 1"
                        v-model:open="open[item.hub]"
                        as-child
                        class="group/collapsible"
                    >
                        <SidebarMenuItem
                            :ref="
                                (el: any) =>
                                    (hubEls[item.hub!] = el?.$el ?? undefined)
                            "
                        >
                            <SidebarMenuButton
                                as-child
                                :is-active="isActive(item)"
                                :tooltip="item.title"
                            >
                                <Link
                                    :href="item.href"
                                    prefetch
                                    cache-for="30s"
                                >
                                    <component :is="item.icon" />
                                    <span>{{ item.title }}</span>
                                </Link>
                            </SidebarMenuButton>
                            <CollapsibleTrigger as-child>
                                <SidebarMenuAction
                                    @click="!open[item.hub] && reveal(item.hub)"
                                    class="transition-transform group-data-[state=open]/collapsible:rotate-90"
                                    :aria-label="`${open[item.hub] ? 'Hide' : 'Show'} ${item.title} pages`"
                                >
                                    <ChevronRight />
                                </SidebarMenuAction>
                            </CollapsibleTrigger>
                            <CollapsibleContent>
                                <SidebarMenuSub>
                                    <template
                                        v-for="g in subGroups(item)"
                                        :key="g.label"
                                    >
                                        <li
                                            v-if="g.label"
                                            class="px-2 pt-2 pb-0.5 text-[11px] font-semibold tracking-wide text-sidebar-foreground/80 uppercase"
                                        >
                                            {{ g.label }}
                                        </li>
                                        <SidebarMenuSubItem
                                            v-for="t in g.list"
                                            :key="t.href"
                                        >
                                            <SidebarMenuSubButton
                                                as-child
                                                :is-active="
                                                    t.match.test(currentUrl)
                                                "
                                            >
                                                <Link
                                                    :href="t.href"
                                                    prefetch
                                                    cache-for="30s"
                                                >
                                                    <component :is="t.icon" />
                                                    <span>{{ t.title }}</span>
                                                </Link>
                                            </SidebarMenuSubButton>
                                        </SidebarMenuSubItem>
                                    </template>
                                </SidebarMenuSub>
                            </CollapsibleContent>
                        </SidebarMenuItem>
                    </Collapsible>

                    <SidebarMenuItem v-else>
                        <SidebarMenuButton
                            as-child
                            :is-active="isActive(item)"
                            :tooltip="item.title"
                        >
                            <Link :href="item.href" prefetch cache-for="30s">
                                <component :is="item.icon" />
                                <span>{{ item.title }}</span>
                                <span
                                    v-if="item.dot?.()"
                                    class="ml-auto size-2 rounded-full bg-primary"
                                    role="img"
                                    aria-label="New"
                                />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </template>
            </SidebarMenu>
        </nav>
    </SidebarGroup>
</template>
