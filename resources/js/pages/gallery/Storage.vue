<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Download, Film, Image as ImageIcon, Trash2 } from 'lucide-vue-next';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';

const { confirm: ask } = useConfirm();

interface Big {
    id: number;
    name: string;
    type: 'image' | 'video';
    size: number;
    taken_at: string | null;
    thumb_url: string | null;
}

const props = defineProps<{
    totalBytes: number;
    totalCount: number;
    byType: Record<string, { count: number; bytes: number }>;
    byPerson: { name: string; count: number; bytes: number }[];
    largest: Big[];
    unfinished: number;
    can: { delete: boolean; edit: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Gallery', href: '/gallery' },
    { title: 'Storage' },
];

const pretty = (b: number) =>
    b >= 1e9
        ? `${(b / 1e9).toFixed(2)} GB`
        : b >= 1e6
          ? `${(b / 1e6).toFixed(1)} MB`
          : `${Math.max(0, Math.round(b / 1e3))} KB`;

const share = (b: number) =>
    props.totalBytes ? Math.round((b / props.totalBytes) * 100) : 0;

async function remove(item: Big) {
    if (
        !(await ask(
            `Delete “${item.name}” (${pretty(item.size)}) permanently?`,
        ))
    )
        return;
    if (
        (
            await api('DELETE', `/gallery/items/${item.id}`, undefined, {
                toast: 'Deleted',
            })
        ).ok
    )
        router.reload();
}
</script>

<template>
    <Head title="Gallery storage" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h1 class="text-2xl font-semibold tracking-tight">
                    Gallery storage
                </h1>
                <Button
                    v-if="totalCount && can.edit"
                    variant="outline"
                    size="sm"
                    as-child
                >
                    <a href="/gallery/download?backup=1">
                        <Download class="size-4" /> Download full backup
                    </a>
                </Button>
            </div>

            <div class="grid gap-3 sm:grid-cols-3">
                <Card>
                    <CardContent class="p-4">
                        <p class="text-sm text-muted-foreground">Total used</p>
                        <p class="text-2xl font-bold tabular-nums">
                            {{ pretty(totalBytes) }}
                        </p>
                        <p class="text-sm text-muted-foreground">
                            {{ totalCount.toLocaleString() }} items
                        </p>
                    </CardContent>
                </Card>
                <Card
                    v-for="(label, type) in {
                        image: 'Photos',
                        video: 'Videos',
                    }"
                    :key="type"
                >
                    <CardContent class="p-4">
                        <p
                            class="flex items-center gap-1.5 text-sm text-muted-foreground"
                        >
                            <ImageIcon v-if="type === 'image'" class="size-4" />
                            <Film v-else class="size-4" />
                            {{ label }}
                        </p>
                        <p class="text-2xl font-bold tabular-nums">
                            {{ pretty(byType[type]?.bytes ?? 0) }}
                        </p>
                        <p class="text-sm text-muted-foreground">
                            {{ (byType[type]?.count ?? 0).toLocaleString() }}
                            items
                        </p>
                    </CardContent>
                </Card>
            </div>

            <Card v-if="byPerson.length">
                <CardHeader
                    ><CardTitle class="text-base"
                        >Who uploaded</CardTitle
                    ></CardHeader
                >
                <CardContent class="space-y-2">
                    <div v-for="p in byPerson" :key="p.name">
                        <div class="flex justify-between text-sm">
                            <span>{{ p.name }}</span>
                            <span class="text-muted-foreground"
                                >{{ pretty(p.bytes) }} ·
                                {{ p.count }} items</span
                            >
                        </div>
                        <div
                            class="mt-1 h-1.5 overflow-hidden rounded bg-muted"
                            aria-hidden="true"
                        >
                            <div
                                class="h-full bg-primary"
                                :style="{ width: `${share(p.bytes)}%` }"
                            />
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader
                    ><CardTitle class="text-base"
                        >Largest files</CardTitle
                    ></CardHeader
                >
                <CardContent>
                    <p
                        v-if="!largest.length"
                        class="text-sm text-muted-foreground"
                    >
                        Nothing uploaded yet.
                    </p>
                    <ul class="divide-y">
                        <li
                            v-for="i in largest"
                            :key="i.id"
                            class="flex items-center gap-3 py-2"
                        >
                            <img
                                v-if="i.thumb_url"
                                :src="i.thumb_url"
                                alt=""
                                class="size-12 rounded object-cover"
                                loading="lazy"
                            />
                            <span
                                v-else
                                class="flex size-12 items-center justify-center rounded bg-muted"
                            >
                                <Film
                                    v-if="i.type === 'video'"
                                    class="size-5 text-muted-foreground"
                                />
                                <ImageIcon
                                    v-else
                                    class="size-5 text-muted-foreground"
                                />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-sm font-medium"
                                    >{{ i.name }}</span
                                >
                                <span class="text-xs text-muted-foreground">
                                    {{
                                        i.taken_at
                                            ? new Date(
                                                  i.taken_at,
                                              ).toLocaleDateString()
                                            : 'Undated'
                                    }}
                                </span>
                            </span>
                            <span class="text-sm tabular-nums">{{
                                pretty(i.size)
                            }}</span>
                            <Button
                                v-if="can.delete"
                                variant="ghost"
                                size="icon"
                                class="text-muted-foreground hover:text-destructive"
                                :aria-label="`Delete ${i.name}`"
                                @click="remove(i)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </li>
                    </ul>
                    <p
                        v-if="unfinished"
                        class="mt-3 text-xs text-muted-foreground"
                    >
                        {{ unfinished }} unfinished upload{{
                            unfinished === 1 ? '' : 's'
                        }}
                        will be cleaned up automatically.
                    </p>
                </CardContent>
            </Card>
        </PageShell>
    </AppLayout>
</template>
