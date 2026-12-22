<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    BookUser,
    CalendarDays,
    Car,
    ClipboardList,
    CookingPot,
    Gamepad2,
    Gift,
    HeartPulse,
    Images,
    LayoutGrid,
    ListChecks,
    MessagesSquare,
    PartyPopper,
    PawPrint,
    Refrigerator,
    Sparkles,
    Sun,
    Tv,
    Users,
    UtensilsCrossed,
    Wallet,
    Wrench,
} from 'lucide-vue-next';
import { computed } from 'vue';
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
import { usePermissions } from '@/composables/usePermissions';
import { useWhatsNew } from '@/composables/useWhatsNew';
import { SIMPLE_TITLES } from '@/lib/navCatalog';
import { SECTIONS } from '@/lib/sections';
import { type NavItem } from '@/types';
import AppLogo from './AppLogo.vue';

const { can, canAny } = usePermissions();

type NavItemWithPermission = NavItem & {
    permission?: string;
    /** Show when the user has ANY of these (hubs whose tabs have different permissions). */
    anyPermission?: string[];
    group: string;
};

const groupOrder = [
    'Plan',
    'Food',
    'Chores & fun',
    'Family',
    'Home & money',
    'Admin',
];

// Hub entries (Chores, Game night, Family) cover several pages; their tabs live in lib/sections.ts.
const hubMatch = (key: keyof typeof SECTIONS) => (path: string) =>
    SECTIONS[key].tabs.some((t) => t.match.test(path));

const allNavItems: NavItemWithPermission[] = [
    { title: 'Dashboard', href: '/dashboard', icon: LayoutGrid, group: 'Plan' },
    { title: 'Calendar', href: '/calendar', icon: CalendarDays, group: 'Plan' },
    {
        title: 'Gatherings',
        href: '/gatherings',
        icon: PartyPopper,
        permission: 'events.view',
        group: 'Plan',
    },
    {
        title: 'My Day',
        href: '/my-day',
        icon: Sun,
        permission: 'chores.view',
        group: 'Plan',
    },
    {
        title: 'Board',
        href: '/board',
        icon: MessagesSquare,
        permission: 'lists.view',
        group: 'Plan',
    },
    { title: 'Lists', href: '/lists', icon: ListChecks, group: 'Plan' },
    {
        title: 'Rides',
        href: '/rides',
        icon: Car,
        permission: 'events.view',
        group: 'Plan',
    },
    { title: 'Wall display', href: '/display', icon: Tv, group: 'Plan' },

    {
        title: 'Meal Plans',
        href: '/meal-plans',
        icon: UtensilsCrossed,
        group: 'Food',
    },
    { title: 'Recipes', href: '/recipes', icon: CookingPot, group: 'Food' },
    {
        title: 'Pantry',
        href: '/pantry',
        icon: Refrigerator,
        permission: 'meal-plans.view',
        group: 'Food',
    },

    {
        title: 'Chores',
        href: '/chores',
        icon: ClipboardList,
        group: 'Chores & fun',
        active: hubMatch('chores'),
    },
    {
        title: 'Game night',
        href: '/games',
        icon: Gamepad2,
        anyPermission: ['lists.view'],
        group: 'Chores & fun',
        active: hubMatch('games'),
    },

    {
        title: 'Family',
        href: '/family',
        icon: Users,
        anyPermission: [
            'family.view',
            'growth.view',
            'memories.view',
            'gifts.view',
            'school.view',
            'places.view',
        ],
        group: 'Family',
        active: hubMatch('family'),
    },
    {
        title: 'Pets',
        href: '/pets',
        icon: PawPrint,
        permission: 'pets.view',
        group: 'Family',
    },
    { title: 'Contacts', href: '/contacts', icon: BookUser, group: 'Family' },
    {
        title: 'Gallery',
        href: '/gallery',
        icon: Images,
        permission: 'gallery.view',
        group: 'Family',
    },
    {
        title: 'Budget',
        href: '/budgeting',
        icon: Wallet,
        permission: 'budgeting.view',
        group: 'Home & money',
    },
    {
        title: 'Maintenance',
        href: '/maintenance',
        icon: Wrench,
        permission: 'chores.view',
        group: 'Home & money',
    },
    {
        title: 'Vehicles',
        href: '/vehicles',
        icon: Car,
        permission: 'vehicles.view',
        group: 'Home & money',
    },
    {
        title: 'Year in review',
        href: '/year-in-review',
        icon: Sparkles,
        group: 'Family',
    },
    {
        title: "What's new",
        href: '/whats-new',
        icon: Gift,
        group: 'Family',
        dot: () => hasNew.value,
    },

    {
        title: 'System health',
        href: '/admin/health',
        icon: HeartPulse,
        permission: 'roles.manage',
        group: 'Admin',
    },
];

const page = usePage();
const { hasNew } = useWhatsNew();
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
                    (!kidMode.value || KID_TITLES.includes(item.title)) &&
                    (!simpleMenu.value || SIMPLE_TITLES.includes(item.title)) &&
                    (!item.permission || can(item.permission)) &&
                    (!item.anyPermission || canAny(item.anyPermission)),
            ),
        }))
        .filter((g) => g.items.length > 0),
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
