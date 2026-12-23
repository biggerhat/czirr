<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';

import { computed, watchEffect } from 'vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useHiddenNav } from '@/composables/useHiddenNav';
import { useHubsInSidebar } from '@/composables/useHubsInSidebar';
import { usePermissions } from '@/composables/usePermissions';
import { useWhatsNew } from '@/composables/useWhatsNew';
import { SIMPLE_TITLES } from '@/lib/navCatalog';
import { buildNavItems, groupOrder } from '@/lib/navItems';
import { type NavItem } from '@/types';
import AppLogo from './AppLogo.vue';

const { can, canAny } = usePermissions();
const { isHidden } = useHiddenNav();

const page = usePage();
const { hasNew } = useWhatsNew();
const allNavItems = buildNavItems(hasNew);
const kidMode = computed(
    () => (page.props as { kidMode?: boolean }).kidMode === true,
);
// Kid mode keeps the places a child actually uses, flat and friendly.
const KID_TITLES = [
    'My Day',
    'Calendar',
    'Chores',
    'Game night',
    'Gallery',
    'Lists',
    'Pets',
];

const simpleMenu = computed(
    () =>
        !kidMode.value &&
        (page.props as { navPrefs?: { simple: boolean } }).navPrefs?.simple ===
            true,
);

const navGroups = computed(() =>
    groupOrder
        .map((label) => ({
            label,
            items: allNavItems.filter(
                (item) =>
                    item.group === label &&
                    !isHidden(String(item.href)) &&
                    (!kidMode.value || KID_TITLES.includes(item.title)) &&
                    (!simpleMenu.value || SIMPLE_TITLES.includes(item.title)) &&
                    (!item.permission || can(item.permission)) &&
                    (!item.anyPermission || canAny(item.anyPermission)),
            ),
        }))
        .filter((g) => g.items.length > 0),
);

const sidebarHubs = useHubsInSidebar();
watchEffect(() =>
    sidebarHubs.set(
        navGroups.value
            .flatMap((g) => g.items)
            .map((i) => i.hub)
            .filter((h): h is NonNullable<typeof h> => !!h),
    ),
);

const footerNavItems: NavItem[] = [
    // {
    //     title: 'Github Repo',
    //     href: 'https://github.com/laravel/vue-starter-kit',
    //     icon: Folder,
    // },
    // {
    //     title: 'Documentation',
    //     href: 'https://laravel.com/docs/starter-kits#vue',
    //     icon: BookOpen,
    // },
];
</script>

<template>
    <Sidebar
        collapsible="icon"
        variant="inset"
        role="complementary"
        aria-label="Sidebar"
    >
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link href="/">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain
                v-for="g in navGroups"
                :key="g.label"
                :label="g.label"
                :items="g.items"
            />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
