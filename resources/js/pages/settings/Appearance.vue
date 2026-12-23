<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AccentPicker from '@/components/AccentPicker.vue';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import DisplayPrefs from '@/components/DisplayPrefs.vue';
import FamilyMenuPrefs from '@/components/FamilyMenuPrefs.vue';
import Heading from '@/components/Heading.vue';
import MenuPrefs from '@/components/MenuPrefs.vue';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { edit } from '@/routes/appearance';
import { type BreadcrumbItem } from '@/types';

const { can } = usePermissions();

const breadcrumbItems: BreadcrumbItem[] = [
    {
        title: 'Appearance settings',
        href: edit().url,
    },
];
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbItems">
        <Head title="Appearance settings" />

        <h1 class="sr-only">Appearance Settings</h1>

        <SettingsLayout>
            <div class="space-y-6">
                <Heading
                    variant="small"
                    title="Appearance settings"
                    description="Update your account's appearance settings"
                />
                <AppearanceTabs />
                <AccentPicker />
                <MenuPrefs />
                <FamilyMenuPrefs v-if="can('family.edit')" />
                <DisplayPrefs />
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
