<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    CalendarDays,
    CalendarPlus,
    CalendarSync,
    ChevronRight,
    CloudSun,
    Download,
    HeartPulse,
    Plug,
    SlidersHorizontal,
    UserCog,
    UserPlus,
} from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import type { BreadcrumbItem } from '@/types';

const { can } = usePermissions();

const breadcrumbItems: BreadcrumbItem[] = [
    { title: 'Household', href: '/settings/household' },
];

type Row = {
    title: string;
    blurb: string;
    href: string;
    icon: typeof CalendarDays;
    /** A file download, not a page. */
    download?: boolean;
    show?: boolean;
};

const groups: { label: string; rows: Row[] }[] = [
    {
        label: 'What everyone sees',
        rows: [
            {
                title: 'Family menu',
                blurb: 'Untick the pages your family does not use to slim the menu down',
                href: '/settings/appearance',
                icon: SlidersHorizontal,
            },
            {
                title: 'Weather location',
                blurb: 'Pick your town on the dashboard weather card',
                href: '/dashboard',
                icon: CloudSun,
            },
        ],
    },
    {
        label: 'Calendar',
        rows: [
            {
                title: 'Public holidays',
                blurb: 'Open the calendar’s filter menu and choose “Holidays…”',
                href: '/calendar',
                icon: CalendarDays,
            },
            {
                title: 'Google Calendar sync',
                blurb: 'Keep the family calendar and a Google calendar in step, both ways',
                href: '/calendar/google',
                icon: CalendarSync,
                show: can('events.view'),
            },
            {
                title: 'Calendar subscriptions',
                blurb: 'Show school or sports calendars next to ours',
                href: '/calendar/subscriptions',
                icon: CalendarPlus,
                show: can('events.view'),
            },
        ],
    },
    {
        label: 'People',
        rows: [
            {
                title: 'Invite someone',
                blurb: 'Make an invite link on the Family page',
                href: '/family',
                icon: UserPlus,
                show: can('family.create'),
            },
            {
                title: 'Roles & permissions',
                blurb: 'Decide who can see and change what',
                href: '/family/roles',
                icon: UserCog,
                show: can('roles.manage'),
            },
        ],
    },
    {
        label: 'Data & connections',
        rows: [
            {
                title: 'Download my data',
                blurb: 'Everything we keep, as one file',
                href: '/settings/export',
                icon: Download,
                download: true,
            },
            {
                title: 'Integrations',
                blurb: 'API tokens for Home Assistant, Siri Shortcuts and more',
                href: '/settings/integrations',
                icon: Plug,
            },
            {
                title: 'System health',
                blurb: 'Backups, scheduler and queue status',
                href: '/admin/health',
                icon: HeartPulse,
                show: can('roles.manage'),
            },
        ],
    },
];
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbItems">
        <Head title="Household settings" />

        <SettingsLayout>
            <div class="space-y-6">
                <Heading
                    variant="small"
                    title="Household"
                    description="Settings that apply to the whole family, gathered in one place"
                />

                <section v-for="g in groups" :key="g.label" class="space-y-2">
                    <h3
                        class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        {{ g.label }}
                    </h3>
                    <ul class="divide-y rounded-xl border bg-card shadow-card">
                        <template v-for="r in g.rows" :key="r.title">
                            <li v-if="r.show !== false">
                                <component
                                    :is="r.download ? 'a' : Link"
                                    :href="r.href"
                                    class="flex min-h-14 items-center gap-3 px-4 py-3 transition-colors first:rounded-t-xl last:rounded-b-xl hover:bg-accent/60 focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    <span
                                        class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                                    >
                                        <component
                                            :is="r.icon"
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span
                                            class="block text-sm font-medium"
                                            >{{ r.title }}</span
                                        >
                                        <span
                                            class="block text-xs text-muted-foreground"
                                            >{{ r.blurb }}</span
                                        >
                                    </span>
                                    <ChevronRight
                                        class="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </component>
                            </li>
                        </template>
                    </ul>
                </section>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
