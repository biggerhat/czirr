<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CheckCircle2,
    DatabaseBackup,
    XCircle,
} from '@lucide/vue';
import { ref } from 'vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';

type Check = {
    key: string;
    label: string;
    status: 'ok' | 'warn' | 'fail';
    detail: string;
};

type Report = {
    id: number;
    path: string;
    note: string;
    device: string | null;
    who: string | null;
    at: string | null;
    resolved: boolean;
};

defineProps<{
    reports: Report[];
    checks: Check[];
    backups: { name: string; kb: number; at: string }[];
    now: string;
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'System health' }];

async function resolveReport(id: number) {
    await api('PATCH', `/problem-reports/${id}/resolve`);
    router.reload({ only: ['reports'] });
}
async function removeReport(id: number) {
    await api('DELETE', `/problem-reports/${id}`);
    router.reload({ only: ['reports'] });
}
const running = ref(false);
const message = ref('');

async function backupNow() {
    running.value = true;
    message.value = '';
    const res = await api<{ output: string }>('POST', '/admin/health/backup');
    running.value = false;
    message.value = res.ok
        ? (res.data?.output ?? 'Done.')
        : (res.message ?? 'Backup failed — see the logs.');
    router.reload();
}

type Verdict = {
    ok: boolean;
    name: string;
    created_at: string | null;
    tables: number;
    rows: number;
    rows_now: number;
    problems: string[];
    notes: string[];
};
const checking = ref<string | null>(null);
const verdict = ref<Verdict | null>(null);
const verdictError = ref('');

// Reads the file back and compares it with the live data. Nothing is changed.
async function checkBackup(name: string) {
    checking.value = name;
    verdict.value = null;
    verdictError.value = '';
    const res = await api<Verdict>(
        'POST',
        '/admin/health/backup/verify',
        { name },
        { quiet: true },
    );
    checking.value = null;
    if (res.ok && res.data) verdict.value = res.data;
    else verdictError.value = res.message ?? 'Could not check that backup.';
}

const icon = { ok: CheckCircle2, warn: AlertTriangle, fail: XCircle };
const color = {
    ok: 'text-success',
    warn: 'text-warning',
    fail: 'text-destructive',
};
const word = { ok: 'OK', warn: 'Warning', fail: 'Problem' };

const when = (iso: string) =>
    new Date(iso).toLocaleString(undefined, {
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
</script>

<template>
    <Head title="System health" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    System health
                </h1>
                <p class="text-sm text-muted-foreground">
                    A quick check that the things running quietly in the
                    background still are.
                </p>
            </div>

            <ul class="divide-y rounded-lg border">
                <li
                    v-for="c in checks"
                    :key="c.key"
                    class="flex items-start gap-3 p-3"
                >
                    <component
                        :is="icon[c.status]"
                        class="mt-0.5 size-5 shrink-0"
                        :class="color[c.status]"
                        aria-hidden="true"
                    />
                    <div class="min-w-0">
                        <div class="font-medium">
                            {{ c.label }}
                            <span class="sr-only">: {{ word[c.status] }}</span>
                        </div>
                        <div class="text-sm text-muted-foreground">
                            {{ c.detail }}
                        </div>
                    </div>
                </li>
            </ul>

            <section class="space-y-3" aria-labelledby="bk">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="bk" class="text-lg font-semibold">
                        Database backups
                    </h2>
                    <Button :disabled="running" @click="backupNow">
                        <DatabaseBackup class="mr-1 size-4" />
                        {{ running ? 'Backing up…' : 'Back up now' }}
                    </Button>
                </div>
                <p
                    v-if="message"
                    class="text-sm text-muted-foreground"
                    role="status"
                >
                    {{ message }}
                </p>

                <table v-if="backups.length" class="w-full text-sm">
                    <caption class="sr-only">
                        Recent backups
                    </caption>
                    <thead class="text-left text-xs text-muted-foreground">
                        <tr>
                            <th scope="col" class="py-1">File</th>
                            <th scope="col" class="py-1">When</th>
                            <th scope="col" class="py-1 text-right">Size</th>
                            <th scope="col" class="py-1 text-right">
                                <span class="sr-only">Check</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="b in backups" :key="b.name" class="border-t">
                            <td class="py-1.5 font-mono text-xs">
                                {{ b.name }}
                            </td>
                            <td class="py-1.5">{{ when(b.at) }}</td>
                            <td class="py-1.5 text-right tabular-nums">
                                {{ b.kb }} KB
                            </td>
                            <td class="py-1.5 text-right">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    :disabled="checking !== null"
                                    :aria-label="`Check ${b.name}`"
                                    @click="checkBackup(b.name)"
                                >
                                    {{
                                        checking === b.name
                                            ? 'Checking…'
                                            : 'Check'
                                    }}
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-else class="text-sm text-muted-foreground">
                    No backups yet.
                </p>

                <div
                    v-if="verdict || verdictError"
                    class="rounded-xl border bg-card p-3 text-sm"
                    role="status"
                    aria-live="polite"
                >
                    <p v-if="verdictError">{{ verdictError }}</p>
                    <template v-else-if="verdict">
                        <p
                            class="font-medium"
                            :class="
                                verdict.ok ? 'text-success' : 'text-destructive'
                            "
                        >
                            {{
                                verdict.ok
                                    ? 'This backup reads back cleanly.'
                                    : 'This backup has a problem.'
                            }}
                        </p>
                        <p class="mt-1 text-muted-foreground">
                            {{ verdict.name }}:
                            {{ verdict.rows.toLocaleString() }} rows in
                            {{ verdict.tables }} tables. The database holds
                            {{ verdict.rows_now.toLocaleString() }} rows now.
                        </p>
                        <ul
                            v-if="
                                verdict.problems.length || verdict.notes.length
                            "
                            class="mt-2 list-disc space-y-1 pl-5"
                        >
                            <li v-for="p in verdict.problems" :key="p">
                                {{ p }}
                            </li>
                            <li v-for="n in verdict.notes" :key="n">{{ n }}</li>
                        </ul>
                        <p class="mt-2 text-xs text-muted-foreground">
                            Checking only reads the file; nothing is restored or
                            changed.
                        </p>
                    </template>
                </div>

                <div class="space-y-2 rounded-xl border bg-card p-3 text-sm">
                    <h2 class="font-medium">Reported problems</h2>
                    <p
                        v-if="reports.length === 0"
                        class="text-muted-foreground"
                    >
                        Nothing reported. Anyone can send a note from the
                        account menu, "Something looks wrong".
                    </p>
                    <ul v-else class="space-y-2">
                        <li
                            v-for="r in reports"
                            :key="r.id"
                            class="rounded-lg border p-2"
                        >
                            <p
                                :class="
                                    r.resolved
                                        ? 'text-muted-foreground line-through'
                                        : ''
                                "
                            >
                                {{ r.note }}
                            </p>
                            <p class="mt-1 text-xs text-muted-foreground">
                                {{ r.who ?? 'Someone' }} on
                                <code>{{ r.path }}</code>
                                <template v-if="r.at">
                                    ·
                                    {{ new Date(r.at).toLocaleString() }}
                                </template>
                            </p>
                            <p
                                v-if="r.device"
                                class="truncate text-xs text-muted-foreground"
                            >
                                {{ r.device }}
                            </p>
                            <div class="mt-1.5 flex gap-2">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    @click="resolveReport(r.id)"
                                >
                                    {{ r.resolved ? 'Reopen' : 'Mark fixed' }}
                                </Button>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    @click="removeReport(r.id)"
                                >
                                    Delete
                                </Button>
                            </div>
                        </li>
                    </ul>
                </div>

                <details class="rounded-xl border bg-card p-3 text-sm">
                    <summary class="cursor-pointer font-medium">
                        How to restore
                    </summary>
                    <p class="mt-2 text-muted-foreground">
                        Backups are written nightly to the photo bucket under
                        <code>backups/</code> (the newest 14 are kept). To
                        restore on a server with the app installed and migrated,
                        run <code>php artisan db:restore</code> (newest backup)
                        or
                        <code
                            >php artisan db:restore
                            backups/backup-YYYYMMDD-HHMMSS.jsonl.gz</code
                        >, then <code>php artisan cache:clear</code>. This
                        replaces the current data.
                    </p>
                </details>
            </section>
        </PageShell>
    </AppLayout>
</template>
