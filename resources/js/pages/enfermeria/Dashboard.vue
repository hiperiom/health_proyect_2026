<script setup lang="ts">
import ClinicalRoleDashboardView from '@/components/dashboards/ClinicalRoleDashboardView.vue';
import type {
    ClinicalMetrics,
    ClinicalRecentPatient,
} from '@/components/dashboards/ClinicalRoleDashboardView.vue';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            {
                title: 'Panel Principal',
                href: '/dashboard/enfermeria',
            },
        ],
    }),
});

defineProps<{
    clinicalMetrics?: ClinicalMetrics;
    recentPatients?: ClinicalRecentPatient[];
}>();
</script>

<template>
    <ClinicalRoleDashboardView
        :clinical-metrics="clinicalMetrics"
        :recent-patients="recentPatients"
    />
</template>
