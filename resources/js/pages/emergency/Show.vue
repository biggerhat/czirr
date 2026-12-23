<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Lock, Printer } from '@lucide/vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

defineProps<{
    sections: {
        key: string;
        label: string;
        rows: { label: string; value: string; secret: boolean }[];
    }[];
    people: { name: string; age: number | null; medications: string[] }[];
    pets: {
        name: string;
        species: string | null;
        vet: string;
        allergies: string | null;
        food: string | null;
    }[];
    papers: { title: string; category: string }[];
    secrets: boolean;
    canSecrets: boolean;
    printedAt: string;
}>();

const print = () => window.print();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Family', href: '/family' },
    { title: 'Emergency sheet', href: '/emergency' },
];
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Emergency sheet" />
        <PageShell width="md">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Emergency sheet
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Everything a sitter, grandparent or paramedic needs, on
                        one page. Printed {{ printedAt }}.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2 print:hidden">
                    <Button v-if="canSecrets" as-child variant="outline">
                        <Link
                            :href="
                                secrets ? '/emergency' : '/emergency?secrets=1'
                            "
                        >
                            <Lock class="size-4" aria-hidden="true" />
                            {{
                                secrets
                                    ? 'Hide private lines'
                                    : 'Include private lines'
                            }}
                        </Link>
                    </Button>
                    <Button @click="print">
                        <Printer class="size-4" aria-hidden="true" />
                        Print
                    </Button>
                </div>
            </div>

            <p
                v-if="secrets"
                class="rounded-xl border border-warning/40 bg-warning/10 px-4 py-2 text-sm print:hidden"
            >
                Private lines (door codes, Wi-Fi…) are included. Only print this
                for someone you trust, and shred it afterwards.
            </p>

            <section
                v-for="s in sections"
                :key="s.key"
                class="break-inside-avoid space-y-2"
            >
                <h2 class="font-display text-lg font-semibold">
                    {{ s.label }}
                </h2>
                <dl class="divide-y rounded-xl border bg-card">
                    <div
                        v-for="r in s.rows"
                        :key="r.label"
                        class="grid gap-1 px-4 py-2 text-sm sm:grid-cols-3"
                    >
                        <dt class="font-medium">
                            {{ r.label }}
                            <Lock
                                v-if="r.secret"
                                class="ml-1 inline size-3 text-muted-foreground"
                                aria-label="Private"
                            />
                        </dt>
                        <dd class="whitespace-pre-line sm:col-span-2">
                            {{ r.value }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section v-if="people.length" class="break-inside-avoid space-y-2">
                <h2 class="font-display text-lg font-semibold">
                    People and medicines
                </h2>
                <ul class="divide-y rounded-xl border bg-card">
                    <li
                        v-for="p in people"
                        :key="p.name"
                        class="grid gap-1 px-4 py-2 text-sm sm:grid-cols-3"
                    >
                        <span class="font-medium"
                            >{{ p.name
                            }}<span v-if="p.age !== null" class="font-normal">
                                , {{ p.age }}</span
                            ></span
                        >
                        <span class="sm:col-span-2">{{
                            p.medications.length
                                ? p.medications.join('; ')
                                : 'No regular medicines'
                        }}</span>
                    </li>
                </ul>
            </section>

            <section v-if="pets.length" class="break-inside-avoid space-y-2">
                <h2 class="font-display text-lg font-semibold">Pets</h2>
                <ul class="divide-y rounded-xl border bg-card">
                    <li
                        v-for="p in pets"
                        :key="p.name"
                        class="grid gap-1 px-4 py-2 text-sm sm:grid-cols-3"
                    >
                        <span class="font-medium"
                            >{{ p.name
                            }}<span v-if="p.species" class="font-normal">
                                ({{ p.species }})</span
                            ></span
                        >
                        <span class="sm:col-span-2">
                            <span v-if="p.vet">Vet: {{ p.vet }}. </span>
                            <span v-if="p.food">Food: {{ p.food }}. </span>
                            <span v-if="p.allergies"
                                >Allergies: {{ p.allergies }}.</span
                            >
                        </span>
                    </li>
                </ul>
            </section>

            <section v-if="papers.length" class="break-inside-avoid space-y-2">
                <h2 class="font-display text-lg font-semibold">
                    Important papers on file
                </h2>
                <p class="text-xs text-muted-foreground">
                    Titles only. The files stay behind the password in the
                    family app.
                </p>
                <ul class="divide-y rounded-xl border bg-card">
                    <li
                        v-for="d in papers"
                        :key="d.title + d.category"
                        class="flex justify-between gap-3 px-4 py-2 text-sm"
                    >
                        <span>{{ d.title }}</span>
                        <span class="text-muted-foreground capitalize">{{
                            d.category
                        }}</span>
                    </li>
                </ul>
            </section>

            <p
                v-if="!sections.length && !people.length && !pets.length"
                class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
            >
                Nothing to show yet. Add emergency contacts and medical notes on
                the Info page and they will appear here.
            </p>
        </PageShell>
    </AppLayout>
</template>
