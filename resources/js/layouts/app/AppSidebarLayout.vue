<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import PageTransition from '@/components/PageTransition.vue';
import PatientMobileBottomNav from '@/components/patient_dashboard/PatientMobileBottomNav.vue';
import { Toaster } from '@/components/ui/sonner';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

type LayoutAuthProps = {
    auth?: {
        user?: {
            name?: string | null;
        } | null;
        activeRole?: {
            slug?: string | null;
        } | null;
    };
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

const page = usePage<LayoutAuthProps>();

const showPatientNav = computed(
    () =>
        (Boolean(page.props.auth?.user) &&
            page.props.auth?.activeRole?.slug === 'paciente') ||
        page.component === 'patient_dashboard/Index' ||
        page.component.startsWith('patient_relatives/') ||
        page.component.startsWith('patient_documents/') ||
        page.component.startsWith('patient_home_care/'),
);
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent
            variant="sidebar"
            class="clinic-overflow-x-clip"
            :class="{ 'clinic-patient-bottom-nav-clearance': showPatientNav }"
        >
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <PageTransition group-settings>
                <slot />
            </PageTransition>
        </AppContent>
        <PatientMobileBottomNav v-if="showPatientNav" />
        <Toaster />
    </AppShell>
</template>
