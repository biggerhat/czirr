import {
    Bell,
    BookOpen,
    CalendarDays,
    CalendarPlus,
    CalendarSync,
    CloudSun,
    Download,
    Home,
    KeyRound,
    Lock,
    Palette,
    Plug,
    Siren,
    ShieldCheck,
    SlidersHorizontal,
    User,
    UserCog,
} from '@lucide/vue';
import { ref } from 'vue';
import type { Component } from 'vue';
import { buildNavItems } from '@/lib/navItems';
import { SECTIONS } from '@/lib/sections';

/** One place you can jump to: the Ctrl+K "Go to" list and the phone "More" launcher both read this. */
export type PageEntry = {
    title: string;
    href: string;
    icon?: Component;
    /** Where it lives, shown as the hint and used to group the launcher. */
    area: string;
    /** One line on what it is for. */
    blurb?: string;
    /** Extra words people may type (synonyms). */
    keywords?: string;
    permission?: string;
    anyPermission?: string[];
};

// The sidebar entries that are hubs are covered by their own pages below.
const SKIP = new Set(['/family', '/chores', '/games']);

const AREA_LABEL: Record<string, string> = {
    chores: 'Chores',
    games: 'Game night',
    family: 'Family',
};

// A page can live in a hub (Savings is a Chores tab) yet belong with the money pages in the launcher.
const AREA_OVERRIDE: Record<string, string> = {
    '/savings': 'Home & money',
};

const KEYWORDS: Record<string, string> = {
    '/dashboard': 'home overview heads up',
    '/budgeting': 'money bills expenses income spending receipts',
    '/vault': 'passwords logins secrets pin',
    '/documents': 'passports insurance papers ssn files',
    '/gallery': 'photos pictures videos albums',
    '/meal-plans': 'dinner menu groceries week',
    '/recipes': 'cook food cookbook',
    '/pantry': 'staples groceries cupboard',
    '/vehicles': 'car cars recall mileage',
    '/maintenance': 'house home repairs filters',
    '/pets': 'dog cat vet',
    '/contacts': 'phone numbers address book',
    '/health': 'meds medicine doses',
    '/health-records': 'doctor vaccines checkup dentist',
    '/savings': 'allowance goals piggy bank',
    '/rewards': 'points prizes redeem',
    '/info': 'wifi emergency cheat sheet',
    '/display': 'kiosk tv wall screen',
    '/whats-new': 'changelog updates release notes',
    '/admin/health': 'backups queue scheduler status',
    '/rides': 'carpool pickup drive',
    '/school': 'homework reading forms',
    '/books': 'books library reading goodreads reviews recommend isbn',
    '/meeting': 'weekly agenda family meeting',
    '/memories': 'journal quotes milestones',
    '/places': 'parks trails restaurants wishlist',
    '/gifts': 'presents birthdays christmas',
};

const extras: PageEntry[] = [
    {
        title: 'Cookbooks',
        href: '/cookbooks',
        icon: BookOpen,
        area: 'Food',
        blurb: 'Recipe collections',
        keywords: 'recipes collections',
    },
    {
        title: 'Emergency sheet',
        href: '/emergency',
        icon: Siren,
        area: 'Family',
        blurb: 'One printable page for sitters and grandparents',
        keywords:
            'babysitter sitter print allergies medicine contacts paramedic',
        permission: 'family.view',
    },
    {
        title: 'Calendar subscriptions',
        href: '/calendar/subscriptions',
        icon: CalendarPlus,
        area: 'Calendar',
        blurb: 'Show outside calendars (school, sports) in ours',
        keywords: 'ics feed google outlook import school sports',
        permission: 'events.view',
    },
    {
        title: 'Google Calendar sync',
        href: '/calendar/google',
        icon: CalendarSync,
        area: 'Calendar',
        blurb: 'Two-way sync with a Google calendar',
        keywords: 'google gmail sync connect import export',
        permission: 'events.view',
    },
    {
        title: 'Notifications',
        href: '/notifications',
        icon: Bell,
        area: 'Plan',
        blurb: 'Everything we have told you',
        keywords: 'inbox alerts',
    },
    {
        title: 'Household settings',
        href: '/settings/household',
        icon: Home,
        area: 'Settings',
        blurb: 'Menu, holidays, weather, roles and invites for everyone',
        keywords:
            'family admin hide menu holidays country weather location roles invite export subscriptions',
        permission: 'family.edit',
    },
    {
        title: 'Public holidays',
        href: '/calendar',
        icon: CalendarDays,
        area: 'Settings',
        blurb: 'Calendar filter menu → Holidays…',
        keywords: 'holiday country bank',
        permission: 'family.edit',
    },
    {
        title: 'Family menu',
        href: '/settings/appearance',
        icon: SlidersHorizontal,
        area: 'Settings',
        blurb: 'Hide pages the family does not use',
        keywords: 'hide sidebar slim features checkboxes',
        permission: 'family.edit',
    },
    {
        title: 'Appearance',
        href: '/settings/appearance',
        icon: Palette,
        area: 'Settings',
        blurb: 'Colour, dark mode, text size, phone tabs',
        keywords: 'theme dark accent text size animations tabs simple menu',
    },
    {
        title: 'Profile',
        href: '/settings/profile',
        icon: User,
        area: 'Settings',
        blurb: 'Your name and email',
        keywords: 'account delete',
    },
    {
        title: 'Password',
        href: '/settings/password',
        icon: Lock,
        area: 'Settings',
        blurb: 'Change your sign-in password',
    },
    {
        title: 'Two-factor sign-in',
        href: '/settings/two-factor',
        icon: ShieldCheck,
        area: 'Settings',
        blurb: 'An extra code when you sign in',
        keywords: '2fa authenticator security',
    },
    {
        title: 'Notification settings',
        href: '/settings/notifications',
        icon: Bell,
        area: 'Settings',
        blurb: 'Email digest, push, quiet times, calendar feed',
        keywords: 'push email digest recap timezone calendar feed reminders',
    },
    {
        title: 'Integrations',
        href: '/settings/integrations',
        icon: Plug,
        area: 'Settings',
        blurb: 'API tokens and webhooks',
        keywords: 'api token shortcuts siri webhook',
    },
    {
        title: 'Roles & permissions',
        href: '/family/roles',
        icon: UserCog,
        area: 'Settings',
        blurb: 'Who can see and change what',
        keywords: 'admin parent child access',
        permission: 'roles.manage',
    },
    {
        title: 'Weather location',
        href: '/dashboard',
        icon: CloudSun,
        area: 'Settings',
        blurb: 'Set from the weather card on the dashboard',
        keywords: 'forecast city',
        permission: 'family.edit',
    },
    {
        title: 'Vault PIN',
        href: '/vault',
        icon: KeyRound,
        area: 'Settings',
        blurb: 'Create or reset your PIN for passwords',
        keywords: 'unlock',
        permission: 'documents.view',
    },
    {
        title: 'Download my data',
        href: '/settings/household',
        icon: Download,
        area: 'Settings',
        blurb: 'Export everything we keep',
        keywords: 'export backup',
    },
];

const hasNew = ref(false);

/** Every page, once. Permission filtering is left to the caller (use `visiblePages`). */
export function allPages(): PageEntry[] {
    const seen = new Set<string>();
    const list: PageEntry[] = [];
    const add = (p: PageEntry) => {
        const key = `${p.href}|${p.title}`;
        if (seen.has(key)) return;
        seen.add(key);
        list.push({ ...p, keywords: p.keywords ?? KEYWORDS[p.href] });
    };

    for (const i of buildNavItems(hasNew)) {
        if (SKIP.has(i.href as string)) continue;
        add({
            title: i.title,
            href: i.href as string,
            icon: i.icon,
            area: i.group,
            permission: i.permission,
            anyPermission: i.anyPermission,
        });
    }
    for (const [key, section] of Object.entries(SECTIONS)) {
        for (const t of section.tabs)
            add({
                title: t.title,
                href: t.href,
                icon: t.icon,
                area: AREA_OVERRIDE[t.href] ?? AREA_LABEL[key] ?? section.label,
                blurb: t.blurb,
                permission: t.permission,
            });
    }
    extras.forEach(add);

    return list;
}
