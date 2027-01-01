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
    Library,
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
} from '@lucide/vue';
import type { Ref } from 'vue';
import { SECTIONS } from '@/lib/sections';
import type { NavItem } from '@/types';

export type NavItemWithPermission = NavItem & {
    permission?: string;
    /** Show when the user has ANY of these (hubs whose tabs have different permissions). */
    anyPermission?: string[];
    group: string;
};

export const groupOrder = [
    'Plan',
    'Food',
    'Chores & fun',
    'People',
    'Home & money',
    'Extras',
    'Admin',
];

// Hub entries (Chores, Game night, Family) cover several pages; their tabs live in lib/sections.ts.
const hubMatch = (key: keyof typeof SECTIONS) => (path: string) =>
    SECTIONS[key].tabs.some((t) => t.match.test(path));

/** Every sidebar entry. `hasNew` drives the "new" dot on What's new. */
export const buildNavItems = (
    hasNew: Ref<boolean>,
): NavItemWithPermission[] => [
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
        hub: 'chores',
    },
    {
        title: 'Game night',
        href: '/games',
        icon: Gamepad2,
        anyPermission: ['lists.view'],
        group: 'Chores & fun',
        active: hubMatch('games'),
        hub: 'games',
    },
    {
        title: 'Bookshelf',
        href: '/books',
        icon: Library,
        permission: 'school.view',
        group: 'Chores & fun',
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
        group: 'People',
        active: hubMatch('family'),
        hub: 'family',
    },
    {
        title: 'Pets',
        href: '/pets',
        icon: PawPrint,
        permission: 'pets.view',
        group: 'People',
    },
    { title: 'Contacts', href: '/contacts', icon: BookUser, group: 'People' },
    {
        title: 'Gallery',
        href: '/gallery',
        icon: Images,
        permission: 'gallery.view',
        group: 'People',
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
        group: 'Extras',
    },
    {
        title: "What's new",
        href: '/whats-new',
        icon: Gift,
        group: 'Extras',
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
