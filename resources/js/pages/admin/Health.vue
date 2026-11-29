<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CheckCircle2,
    DatabaseBackup,
    XCircle,
} from 'lucide-vue-next';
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

defineProps<{
    checks: Check[];
    backups: { name: string; kb: number; at: string }[];
    now: string;
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'System health' }];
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

const icon = { ok: CheckCircle2, warn: AlertTriangle, fail: XCircle };
const color = {
    ok: 'text-emerald-600 dark:text-emerald-400',
    warn: 'text-amber-600 dark:text-amber-400',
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
                <h1 class="text-2xl font-semibold tracking-tight">System health</h1>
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
                        </tr>
                    </tbody>
                </table>
                <p v-else class="text-sm text-muted-foreground">
                    No backups yet.
                </p>

                <details class="rounded-lg border p-3 text-sm">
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
