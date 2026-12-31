<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppContent from '@/components/AppContent.vue';
import AppMobileBottomNav from '@/components/AppMobileBottomNav.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import PageTransition from '@/components/PageTransition.vue';
import PatientMobileBottomNav from '@/components/patient_dashboard/PatientMobileBottomNav.vue';
import { Toaster } from '@/components/ui/sonner';
import { useSidebarRolePreview } from '@/composables/useSidebarRolePreview';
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
const { isSuperuser, activePreviewRole } = useSidebarRolePreview();

const showPatientNav = computed(
    () =>
        (Boolean(page.props.auth?.user) &&
            page.props.auth?.activeRole?.slug === 'paciente') ||
        (isSuperuser.value && activePreviewRole.value?.slug === 'paciente') ||
        page.component === 'patient_dashboard/Index' ||
        page.component.startsWith('patient_relatives/') ||
        page.component.startsWith('patient_documents/') ||
        page.component.startsWith('patient_home_care/'),
);

const showRoleBottomNav = computed(
    () => Boolean(page.props.auth?.user) && !showPatientNav.value,
);

const contentClass = computed<string>(() => {
    if (showPatientNav.value) {
        return 'clinic-overflow-x-clip clinic-patient-bottom-nav-clearance';
    }

    if (showRoleBottomNav.value) {
        return 'clinic-overflow-x-clip clinic-mobile-bottom-nav-clearance';
    }

    return 'clinic-overflow-x-clip';
});
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent variant="sidebar" :class="contentClass">
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <PageTransition group-settings>
                <slot />
            </PageTransition>
        </AppContent>
        <PatientMobileBottomNav v-if="showPatientNav" />
        <AppMobileBottomNav v-else-if="showRoleBottomNav" />
        <Toaster />
    </AppShell>
</template>
