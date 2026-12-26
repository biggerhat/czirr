<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { onMounted } from 'vue';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import ConfirmHost from '@/components/ConfirmHost.vue';
import MobileTabBar from '@/components/MobileTabBar.vue';
import OfflineBanner from '@/components/OfflineBanner.vue';
import OfflineQueueBanner from '@/components/OfflineQueueBanner.vue';
import PullIndicator from '@/components/PullIndicator.vue';
import QuickAdd from '@/components/QuickAdd.vue';
import ReportProblemDialog from '@/components/ReportProblemDialog.vue';
import ShortcutsDialog from '@/components/ShortcutsDialog.vue';
import Toaster from '@/components/Toaster.vue';
import { useOfflineSync } from '@/composables/useOfflineSync';
import { useRealtime } from '@/composables/useRealtime';
import { useShortcuts } from '@/composables/useShortcuts';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

// Chores, digests and "today" use the account timezone. New accounts default to
// UTC, so adopt the browser's timezone once (the server never overrides a
// timezone that was chosen on purpose).
const page = usePage();
useRealtime();
useShortcuts();
const { sync } = useOfflineSync();

onMounted(async () => {
    try {
        const current = page.props.auth?.user?.timezone as string | undefined;
        const browser = Intl.DateTimeFormat().resolvedOptions().timeZone;

        if (
            (current && current !== 'UTC') ||
            !browser ||
            browser === 'UTC' ||
            sessionStorage.getItem('tz-detected')
        ) {
            return;
        }

        sessionStorage.setItem('tz-detected', '1');
        const res = await api('POST', '/settings/timezone/detect', {
            timezone: browser,
        });
        if (res.ok) {
            router.reload({ only: ['auth'] });
        }
    } catch {
        // Best effort only.
    }
});
</script>

<template>
    <AppShell variant="sidebar">
        <a
            href="#main-content"
            class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[70] focus:rounded-md focus:border focus:bg-background focus:px-3 focus:py-2 focus:text-sm focus:shadow-md"
        >
            Skip to content
        </a>
        <AppSidebar />
        <!-- pb-28 on phones keeps the last row clear of the tab bar and the + button -->
        <AppContent variant="sidebar" class="overflow-x-hidden pb-28 md:pb-0">
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <OfflineQueueBanner @sync="sync()" />
            <slot />
        </AppContent>
        <OfflineBanner />
        <MobileTabBar />
        <QuickAdd />
        <PullIndicator />
        <ConfirmHost />
        <ShortcutsDialog />
        <ReportProblemDialog />
        <Toaster />
    </AppShell>
</template>
