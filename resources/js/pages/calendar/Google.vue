<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { CalendarSync, Link2Off, RefreshCw } from '@lucide/vue';
import { computed, ref } from 'vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

const props = defineProps<{
    configured: boolean;
    redirectUri: string;
    canManage: boolean;
    connection: {
        email: string | null;
        last_synced_at: string | null;
        last_error: string | null;
    } | null;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Calendar', href: '/calendar' },
    { title: 'Google Calendar', href: '/calendar/google' },
];

const page = usePage();
const status = computed(
    () => (page.props as { flash?: { status?: string } }).flash?.status ?? null,
);
const { confirm } = useConfirm();
const busy = ref(false);

const lastSynced = computed(() =>
    props.connection?.last_synced_at
        ? new Date(props.connection.last_synced_at).toLocaleString()
        : 'not yet',
);

function syncNow() {
    busy.value = true;
    router.post(
        '/calendar/google/sync',
        {},
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
}

async function disconnect() {
    if (
        !(await confirm(
            'Disconnect Google Calendar? Your events stay in both places, but they will stop updating each other.',
        ))
    )
        return;
    router.delete('/calendar/google');
}
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Google Calendar" />
        <PageShell width="md">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    Google Calendar
                </h1>
                <p class="text-sm text-muted-foreground">
                    Keep the family calendar and one Google calendar in step,
                    both ways.
                </p>
            </div>

            <p
                v-if="status"
                role="status"
                class="rounded-xl border bg-primary/5 px-4 py-3 text-sm"
            >
                {{ status }}
            </p>

            <section
                v-if="connection"
                class="space-y-4 rounded-2xl border bg-card p-5 shadow-card"
            >
                <div class="flex items-start gap-3">
                    <span
                        class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                    >
                        <CalendarSync class="size-5" aria-hidden="true" />
                    </span>
                    <div class="min-w-0">
                        <h2 class="font-display text-lg font-semibold">
                            Connected
                        </h2>
                        <p class="truncate text-sm text-muted-foreground">
                            {{ connection.email ?? 'Your Google account' }}
                            · last synced {{ lastSynced }}
                        </p>
                    </div>
                </div>
                <p
                    v-if="connection.last_error"
                    role="alert"
                    class="rounded-lg bg-destructive/10 px-3 py-2 text-sm text-destructive"
                >
                    {{ connection.last_error }}
                </p>
                <ul
                    class="list-disc space-y-1 pl-5 text-sm text-muted-foreground"
                >
                    <li>It syncs by itself every 15 minutes.</li>
                    <li>
                        New, changed and deleted events go both ways. If the
                        same event was changed in both places, the family
                        calendar wins.
                    </li>
                    <li>
                        Changing just one date of a repeating event is not
                        copied across yet.
                    </li>
                </ul>
                <div v-if="canManage" class="flex flex-wrap gap-2">
                    <Button :disabled="busy" @click="syncNow">
                        <RefreshCw class="size-4" aria-hidden="true" />
                        {{ busy ? 'Syncing…' : 'Sync now' }}
                    </Button>
                    <Button variant="outline" @click="disconnect">
                        <Link2Off class="size-4" aria-hidden="true" />
                        Disconnect
                    </Button>
                </div>
            </section>

            <section
                v-else-if="configured"
                class="space-y-4 rounded-2xl border bg-card p-5 shadow-card"
            >
                <h2 class="font-display text-lg font-semibold">
                    Not connected
                </h2>
                <p class="text-sm text-muted-foreground">
                    Sign in with the Google account whose calendar the family
                    should share. We only ask to see and change calendar events,
                    never your email or contacts.
                </p>
                <Button v-if="canManage" as="a" href="/calendar/google/connect">
                    Connect Google Calendar
                </Button>
                <p v-else class="text-sm text-muted-foreground">
                    Ask someone who manages the family to connect it.
                </p>
            </section>

            <section
                v-else
                class="space-y-3 rounded-2xl border bg-card p-5 shadow-card"
            >
                <h2 class="font-display text-lg font-semibold">
                    One-time setup needed
                </h2>
                <p class="text-sm text-muted-foreground">
                    Google needs an app registration before anyone can sign in.
                    Whoever runs this app does it once:
                </p>
                <ol
                    class="list-decimal space-y-1 pl-5 text-sm text-muted-foreground"
                >
                    <li>
                        In Google Cloud Console, create a project and turn on
                        the Google Calendar API.
                    </li>
                    <li>
                        Create an OAuth client of type “Web application” with
                        this redirect address:
                        <code class="rounded bg-muted px-1 break-all">{{
                            redirectUri
                        }}</code>
                    </li>
                    <li>
                        Put its ID and secret in the server settings as
                        <code class="rounded bg-muted px-1"
                            >GOOGLE_CLIENT_ID</code
                        >
                        and
                        <code class="rounded bg-muted px-1"
                            >GOOGLE_CLIENT_SECRET</code
                        >, then reload this page.
                    </li>
                </ol>
            </section>
        </PageShell>
    </AppLayout>
</template>
