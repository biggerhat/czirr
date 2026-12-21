<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { CalendarSync, Plus, RefreshCw, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useConfirm } from '@/composables/useConfirm';
import { toast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { EVENT_COLORS } from '@/lib/calendar';
import type { BreadcrumbItem } from '@/types';

type Subscription = {
    id: number;
    name: string;
    url: string;
    color: string;
    events_count: number;
    last_synced_at: string | null;
    last_error: string | null;
};

defineProps<{
    subscriptions: Subscription[];
    colors: string[];
    canManage: boolean;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Calendar', href: '/calendar' },
    { title: 'Subscriptions' },
];

const { confirm: ask } = useConfirm();

const open = ref(false);
const form = ref({ name: '', url: '', color: 'violet' });
const errors = ref<Record<string, string>>({});
const busy = ref<number | 'new' | null>(null);

function reset() {
    form.value = { name: '', url: '', color: 'violet' };
    errors.value = {};
}

function flash(page: { props: Record<string, unknown> }, fallback: string) {
    const f = page.props.flash as { status?: string } | undefined;
    toast.success(f?.status ?? fallback);
}

function add() {
    busy.value = 'new';
    router.post('/calendar/subscriptions', form.value, {
        preserveScroll: true,
        onSuccess: (page) => {
            flash(page, 'Subscribed');
            open.value = false;
            reset();
        },
        onError: (e) => (errors.value = e),
        onFinish: () => (busy.value = null),
    });
}

function refresh(s: Subscription) {
    busy.value = s.id;
    router.post(
        `/calendar/subscriptions/${s.id}/sync`,
        {},
        {
            preserveScroll: true,
            onSuccess: (page) => flash(page, 'Updated'),
            onError: (e) => toast.error(Object.values(e)[0] ?? 'Failed'),
            onFinish: () => (busy.value = null),
        },
    );
}

async function remove(s: Subscription) {
    if (
        !(await ask(
            `Unsubscribe from "${s.name}"? Its ${s.events_count} events will be removed from your calendar.`,
        ))
    )
        return;
    router.delete(`/calendar/subscriptions/${s.id}`, {
        preserveScroll: true,
        onSuccess: (page) => flash(page, 'Unsubscribed'),
    });
}

function when(iso: string | null): string {
    return iso
        ? new Date(iso).toLocaleString(undefined, {
              month: 'short',
              day: 'numeric',
              hour: 'numeric',
              minute: '2-digit',
          })
        : 'not yet';
}
</script>

<template>
    <Head title="Subscribed calendars" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="md">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Subscribed calendars
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        School, sports and holiday calendars, kept up to date
                        automatically (hourly). They show on the family calendar
                        and can't be edited here.
                    </p>
                </div>
                <Button v-if="canManage" size="sm" @click="open = true">
                    <Plus class="mr-1 h-4 w-4" /> Add
                </Button>
            </div>

            <EmptyState
                v-if="subscriptions.length === 0"
                class="mt-6"
                :icon="CalendarSync"
                title="No subscriptions yet"
                description="Paste the .ics or webcal link a school, team or holiday calendar gives you, and its events appear here."
            >
                <Button v-if="canManage" size="sm" @click="open = true">
                    <Plus class="mr-1 h-4 w-4" /> Add a calendar
                </Button>
            </EmptyState>

            <ul v-else class="mt-6 space-y-3">
                <li
                    v-for="s in subscriptions"
                    :key="s.id"
                    class="rounded-xl border bg-card p-4"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="flex items-center gap-2 font-medium">
                                <span
                                    class="size-3 shrink-0 rounded-full"
                                    :class="
                                        EVENT_COLORS[
                                            s.color as keyof typeof EVENT_COLORS
                                        ]?.dot
                                    "
                                />
                                <span class="truncate">{{ s.name }}</span>
                            </p>
                            <p class="mt-1 text-xs text-muted-foreground">
                                {{ s.events_count }}
                                {{
                                    s.events_count === 1 ? 'event' : 'events'
                                }}
                                · updated
                                {{ when(s.last_synced_at) }}
                            </p>
                            <p
                                v-if="s.last_error"
                                class="mt-1 text-xs text-destructive"
                                role="alert"
                            >
                                Last refresh failed: {{ s.last_error }}
                            </p>
                        </div>
                        <div v-if="canManage" class="flex shrink-0 gap-1">
                            <Button
                                variant="outline"
                                size="icon"
                                :disabled="busy === s.id"
                                :aria-label="`Refresh ${s.name} now`"
                                @click="refresh(s)"
                            >
                                <RefreshCw
                                    class="h-4 w-4"
                                    :class="{ 'animate-spin': busy === s.id }"
                                />
                            </Button>
                            <Button
                                variant="outline"
                                size="icon"
                                :aria-label="`Unsubscribe from ${s.name}`"
                                @click="remove(s)"
                            >
                                <Trash2 class="h-4 w-4" />
                            </Button>
                        </div>
                    </div>
                </li>
            </ul>

            <Dialog v-model:open="open" @update:open="(v) => !v && reset()">
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Subscribe to a calendar</DialogTitle>
                        <DialogDescription>
                            Most schools and teams have a "subscribe" or "iCal"
                            link. Google calendars use the "secret address in
                            iCal format".
                        </DialogDescription>
                    </DialogHeader>
                    <form class="space-y-4" @submit.prevent="add">
                        <div class="space-y-1.5">
                            <Label for="sub-name">Name</Label>
                            <Input
                                id="sub-name"
                                v-model="form.name"
                                maxlength="100"
                                placeholder="Lincoln Elementary"
                                required
                            />
                            <p
                                v-if="errors.name"
                                class="text-xs text-destructive"
                            >
                                {{ errors.name }}
                            </p>
                        </div>
                        <div class="space-y-1.5">
                            <Label for="sub-url">Calendar link</Label>
                            <Input
                                id="sub-url"
                                v-model="form.url"
                                type="url"
                                inputmode="url"
                                placeholder="https://… or webcal://…"
                                required
                            />
                            <p
                                v-if="errors.url"
                                class="text-xs text-destructive"
                                role="alert"
                            >
                                {{ errors.url }}
                            </p>
                        </div>
                        <fieldset class="space-y-1.5">
                            <legend class="text-sm font-medium">Colour</legend>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-for="c in colors"
                                    :key="c"
                                    type="button"
                                    class="size-8 rounded-full ring-offset-2 ring-offset-background"
                                    :class="[
                                        EVENT_COLORS[
                                            c as keyof typeof EVENT_COLORS
                                        ]?.dot,
                                        form.color === c
                                            ? 'ring-2 ring-primary'
                                            : '',
                                    ]"
                                    :aria-label="c"
                                    :aria-pressed="form.color === c"
                                    @click="form.color = c"
                                />
                            </div>
                        </fieldset>
                        <DialogFooter>
                            <Button type="submit" :disabled="busy === 'new'">
                                {{ busy === 'new' ? 'Fetching…' : 'Subscribe' }}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </PageShell>
    </AppLayout>
</template>
