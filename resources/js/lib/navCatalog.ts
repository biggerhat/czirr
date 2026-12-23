import {
    CalendarDays,
    CookingPot,
    HeartHandshake,
    Images,
    LayoutGrid,
    ListChecks,
    PawPrint,
    Sun,
    UtensilsCrossed,
    Wallet,
    Sparkles,
} from '@lucide/vue';
import type { Component } from 'vue';

export type TabChoice = {
    title: string;
    href: string;
    icon: Component;
    permission?: string;
};

/** Pages a person may pin as a phone bottom tab (must match App\Support\NavPrefs::TABS). */
export const TAB_CHOICES: TabChoice[] = [
    { title: 'Dashboard', href: '/dashboard', icon: LayoutGrid },
    { title: 'Calendar', href: '/calendar', icon: CalendarDays },
    { title: 'My Day', href: '/my-day', icon: Sun, permission: 'chores.view' },
    { title: 'Lists', href: '/lists', icon: ListChecks },
    {
        title: 'Chores',
        href: '/chores',
        icon: HeartHandshake,
        permission: 'chores.view',
    },
    {
        title: 'Gallery',
        href: '/gallery',
        icon: Images,
        permission: 'gallery.view',
    },
    { title: 'Recipes', href: '/recipes', icon: CookingPot },
    { title: 'Meal Plans', href: '/meal-plans', icon: UtensilsCrossed },
    {
        title: 'Budget',
        href: '/budgeting',
        icon: Wallet,
        permission: 'budgeting.view',
    },
    {
        title: 'Memories',
        href: '/memories',
        icon: Sparkles,
        permission: 'memories.view',
    },
    { title: 'Pets', href: '/pets', icon: PawPrint, permission: 'pets.view' },
];

export const MAX_TABS = 4;

/** The everyday places the "simple menu" keeps in the sidebar. */
export const SIMPLE_TITLES = [
    'Dashboard',
    'Calendar',
    'My Day',
    'Lists',
    'Gallery',
    'Recipes',
    'Meal Plans',
];
