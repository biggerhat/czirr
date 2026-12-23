/**
 * Hub sections: groups of related pages that share one sidebar entry and a tab bar.
 * `match` decides which tab (and which sidebar entry) is active for the current path.
 */
export type SectionTab = {
    title: string;
    href: string;
    match: RegExp;
    permission?: string;
};

export type SectionKey = 'chores' | 'games' | 'family';

export const SECTIONS: Record<
    SectionKey,
    { label: string; tabs: SectionTab[] }
> = {
    chores: {
        label: 'Chores',
        tabs: [
            { title: 'Chores', href: '/chores', match: /^\/chores(\/|$)/ },
            {
                title: 'Scoreboard',
                href: '/scoreboard',
                match: /^\/scoreboard(\/|$)/,
                permission: 'chores.view',
            },
            {
                title: 'Rewards',
                href: '/rewards',
                match: /^\/rewards(\/|$)/,
                permission: 'chores.view',
            },
            {
                title: 'Savings',
                href: '/savings',
                match: /^\/savings(\/|$)/,
                permission: 'chores.view',
            },
        ],
    },
    games: {
        label: 'Game night',
        tabs: [
            {
                title: 'Scorekeeper',
                href: '/games',
                match: /^\/games(\/\d+.*)?$/,
                permission: 'lists.view',
            },
            { title: 'Yahtzee', href: '/yahtzee', match: /^\/yahtzee(\/|$)/ },
            {
                title: 'Duels',
                href: '/games/duels',
                match: /^\/games\/duels(\/|$)/,
                permission: 'lists.view',
            },
            {
                title: 'Memory',
                href: '/games/memory',
                match: /^\/games\/memory(\/|$)/,
                permission: 'lists.view',
            },
        ],
    },
    family: {
        label: 'Family',
        tabs: [
            {
                title: 'Members',
                href: '/family',
                match: /^\/family(\/|$)/,
                permission: 'family.view',
            },
            {
                title: 'Meeting',
                href: '/meeting',
                match: /^\/meeting(\/|$)/,
                permission: 'family.view',
            },
            {
                title: 'Info',
                href: '/info',
                match: /^\/info(\/|$)/,
                permission: 'family.view',
            },
            {
                title: 'Memories',
                href: '/memories',
                match: /^\/memories(\/|$)/,
                permission: 'memories.view',
            },
            {
                title: 'School',
                href: '/school',
                match: /^\/school(\/|$)/,
                permission: 'school.view',
            },
            {
                title: 'Gifts',
                href: '/gifts',
                match: /^\/gifts(\/|$)/,
                permission: 'gifts.view',
            },
            {
                title: 'Places',
                href: '/places',
                match: /^\/places(\/|$)/,
                permission: 'places.view',
            },
            {
                title: 'Documents',
                href: '/documents',
                match: /^\/documents(\/|$)/,
                permission: 'documents.view',
            },
            {
                title: 'Passwords',
                href: '/vault',
                match: /^\/vault(\/|$)/,
                permission: 'documents.view',
            },
            {
                title: 'Growth',
                href: '/growth',
                match: /^\/growth(\/|$)/,
                permission: 'growth.view',
            },
            {
                title: 'Records',
                href: '/health-records',
                match: /^\/health-records(\/|$)/,
                permission: 'growth.view',
            },
            {
                title: 'Medications',
                href: '/health',
                match: /^\/health(\/|$)/,
                permission: 'growth.view',
            },
        ],
    },
};

/** Which section (if any) a path belongs to. */
export function sectionFor(path: string): SectionKey | null {
    for (const [key, s] of Object.entries(SECTIONS)) {
        if (s.tabs.some((t) => t.match.test(path))) return key as SectionKey;
    }

    return null;
}
