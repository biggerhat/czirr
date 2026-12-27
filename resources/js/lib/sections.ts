import {
    Footprints,
    NotebookPen,
    Award,
    Bird,
    Brain,
    CalendarCheck,
    CircleHelp,
    ClipboardList,
    Dices,
    Grid3x3,
    FileText,
    Gift,
    GraduationCap,
    KeyRound,
    ListChecks,
    ListTodo,
    MapPin,
    Pill,
    PiggyBank,
    Ruler,
    Sparkles,
    SpellCheck,
    Stethoscope,
    Swords,
    Trophy,
    Users,
} from '@lucide/vue';
import type { Component } from 'vue';

/**
 * Hub sections: groups of related pages that share one sidebar entry and a tab bar.
 * `match` decides which tab (and which sidebar entry) is active for the current path.
 * `icon` and `blurb` feed the section switcher; `group` (optional) clusters a big hub into labelled rows.
 */
export type SectionTab = {
    title: string;
    href: string;
    match: RegExp;
    permission?: string;
    icon: Component;
    blurb: string;
    group?: string;
};

export type SectionKey = 'chores' | 'games' | 'family';

export const SECTIONS: Record<
    SectionKey,
    { label: string; tabs: SectionTab[] }
> = {
    chores: {
        label: 'Chores',
        tabs: [
            {
                title: 'Chores',
                href: '/chores',
                group: 'Day to day',
                match: /^\/chores(\/|$)/,
                icon: ListChecks,
                blurb: 'Who does what, and when',
            },
            {
                title: 'Scoreboard',
                href: '/scoreboard',
                icon: Trophy,
                blurb: 'Points and streaks',
                group: 'Progress',
                match: /^\/scoreboard(\/|$)/,
                permission: 'chores.view',
            },
            {
                title: 'Report card',
                href: '/report-card',
                icon: NotebookPen,
                blurb: 'A printable week for each person',
                group: 'Progress',
                match: /^\/report-card(\/|$)/,
                permission: 'chores.view',
            },
            {
                title: 'Movement',
                href: '/movement',
                icon: Footprints,
                blurb: 'Move together toward a family goal',
                group: 'Progress',
                match: /^\/movement(\/|$)/,
                permission: 'chores.view',
            },
            {
                title: 'Checklist',
                href: '/checklist',
                icon: ListTodo,
                blurb: 'Before we leave the house',
                group: 'Day to day',
                match: /^\/checklist(\/|$)/,
                permission: 'chores.view',
            },
            {
                title: 'Rewards',
                href: '/rewards',
                icon: Award,
                blurb: 'Spend points on rewards',
                group: 'Rewards & money',
                match: /^\/rewards(\/|$)/,
                permission: 'chores.view',
            },
            {
                title: 'Savings',
                href: '/savings',
                icon: PiggyBank,
                blurb: 'Savings and goals',
                group: 'Rewards & money',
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
                icon: ClipboardList,
                group: 'Play together',
                blurb: 'Keep score for any game',
                match: /^\/games(\/\d+.*)?$/,
                permission: 'lists.view',
            },
            {
                title: 'Yahtzee',
                href: '/yahtzee',
                match: /^\/yahtzee(\/|$)/,
                icon: Dices,
                group: 'Play together',
                blurb: 'Roll with the family',
            },
            {
                title: 'Duels',
                href: '/games/duels',
                icon: Swords,
                group: 'Play together',
                blurb: 'Head-to-head games',
                match: /^\/games\/duels(\/|$)/,
                permission: 'lists.view',
            },
            {
                title: 'Trivia',
                href: '/games/trivia',
                icon: CircleHelp,
                group: 'Learn & explore',
                blurb: 'Quiz the family',
                match: /^\/games\/trivia(\/|$)/,
                permission: 'lists.view',
            },
            {
                title: 'Memory',
                href: '/games/memory',
                icon: Brain,
                group: 'Play together',
                blurb: 'Match the pairs',
                match: /^\/games\/memory(\/|$)/,
                permission: 'lists.view',
            },
            {
                title: 'Spelling',
                href: '/games/spelling',
                icon: SpellCheck,
                blurb: 'Practise the weekly list',
                group: 'Learn & explore',
                match: /^\/games\/spelling(\/|$)/,
                permission: 'lists.view',
            },
            {
                title: 'Nature bingo',
                href: '/games/nature',
                icon: Bird,
                blurb: 'Spot what lives nearby',
                group: 'Learn & explore',
                match: /^\/games\/nature(\/|$)/,
                permission: 'lists.view',
            },
            {
                title: 'Sudoku',
                href: '/games/sudoku',
                icon: Grid3x3,
                blurb: 'Puzzles from Mini to Expert',
                group: 'Learn & explore',
                match: /^\/games\/sudoku(\/|$)/,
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
                icon: Users,
                blurb: 'Everyone in the household',
                group: 'Family life',
                match: /^\/family(\/|$)/,
                permission: 'family.view',
            },
            {
                title: 'Meeting',
                href: '/meeting',
                icon: CalendarCheck,
                blurb: 'The week ahead, together',
                group: 'Family life',
                match: /^\/meeting(\/|$)/,
                permission: 'family.view',
            },
            {
                title: 'Info',
                href: '/info',
                icon: ClipboardList,
                blurb: 'Wi-Fi, doctors, emergency numbers',
                group: 'Family life',
                match: /^\/info(\/|$)/,
                permission: 'family.view',
            },
            {
                title: 'Memories',
                href: '/memories',
                icon: Sparkles,
                blurb: 'Things said and moments kept',
                group: 'Family life',
                match: /^\/memories(\/|$)/,
                permission: 'memories.view',
            },
            {
                title: 'School',
                href: '/school',
                icon: GraduationCap,
                blurb: 'Homework, forms and reading',
                group: 'Health & school',
                match: /^\/school(\/|$)/,
                permission: 'school.view',
            },
            {
                title: 'Gifts',
                href: '/gifts',
                icon: Gift,
                blurb: 'Gift ideas, kept secret',
                group: 'Plans & paperwork',
                match: /^\/gifts(\/|$)/,
                permission: 'gifts.view',
            },
            {
                title: 'Places',
                href: '/places',
                icon: MapPin,
                blurb: 'Parks, trails and places to try',
                group: 'Plans & paperwork',
                match: /^\/places(\/|$)/,
                permission: 'places.view',
            },
            {
                title: 'Documents',
                href: '/documents',
                icon: FileText,
                blurb: 'Passports, insurance, records',
                group: 'Plans & paperwork',
                match: /^\/documents(\/|$)/,
                permission: 'documents.view',
            },
            {
                title: 'Passwords',
                href: '/vault',
                icon: KeyRound,
                blurb: 'Shared logins, behind a PIN',
                group: 'Plans & paperwork',
                match: /^\/vault(\/|$)/,
                permission: 'documents.view',
            },
            {
                title: 'Growth',
                href: '/growth',
                icon: Ruler,
                blurb: 'Height, weight and charts',
                group: 'Health & school',
                match: /^\/growth(\/|$)/,
                permission: 'growth.view',
            },
            {
                title: 'Records',
                href: '/health-records',
                icon: Stethoscope,
                blurb: 'Checkups, vaccines, visits',
                group: 'Health & school',
                match: /^\/health-records(\/|$)/,
                permission: 'growth.view',
            },
            {
                title: 'Medications',
                href: '/health',
                icon: Pill,
                blurb: 'Doses and reminders',
                group: 'Health & school',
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
