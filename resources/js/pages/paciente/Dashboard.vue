<script setup lang="ts">
import { defineAsyncComponent } from 'vue';
import type {
    BookingPenaltyStatus,
    PatientDashboardAppointment,
    PatientDashboardPromotion,
} from '@/types/patient_dashboard';
import type { BookingBeneficiaryOption } from '@/types/patient_relatives';

const PatientDashboardIndex = defineAsyncComponent(
    () => import('@/pages/patient_dashboard/Index.vue'),
);

defineOptions({
    layout: () => ({
        breadcrumbs: [
            {
                title: 'Panel Principal',
                href: '/dashboard/paciente',
            },
        ],
    }),
});

defineProps<{
    initialView?: 'active' | 'completed';
    documentsCount?: number;
    relativesCount?: number;
    eligibleBeneficiaries?: BookingBeneficiaryOption[];
    bookingPenalty?: BookingPenaltyStatus | null;
    appointments?: PatientDashboardAppointment[];
    promotions?: PatientDashboardPromotion[];
}>();
</script>

<template>
    <PatientDashboardIndex
        :initial-view="initialView"
        :documents-count="documentsCount"
        :relatives-count="relativesCount"
        :eligible-beneficiaries="eligibleBeneficiaries"
        :booking-penalty="bookingPenalty"
        :appointments="appointments"
        :promotions="promotions"
    />
</template>
