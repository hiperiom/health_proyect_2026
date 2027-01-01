<script setup lang="ts">
import DoctorLayeredWorkspace from '@/components/doctor_dashboard/DoctorLayeredWorkspace.vue';
import type {
    DoctorBookingItem,
    DoctorDashboardKpis,
    DoctorFacilityContext,
} from '@/types/doctor_dashboard';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            {
                title: 'Consultorio Médico',
                href: '/dashboard/doctor',
            },
        ],
    }),
});

defineProps<{
    clinicToday?: string;
    selectedDate?: string;
    selectedDateFormatted?: string;
    selectedDateWeekdayFormatted?: string;
    facilityContext?: DoctorFacilityContext;
    kpis?: DoctorDashboardKpis;
    consultationBookings?: DoctorBookingItem[];
    managementBookings?: DoctorBookingItem[];
    historyBookings?: DoctorBookingItem[];
}>();
</script>

<template>
    <DoctorLayeredWorkspace
        :clinic-today="clinicToday"
        :selected-date="selectedDate"
        :selected-date-formatted="selectedDateFormatted"
        :selected-date-weekday-formatted="selectedDateWeekdayFormatted"
        :facility-context="facilityContext"
        :kpis="kpis"
        :consultation-bookings="consultationBookings"
        :management-bookings="managementBookings"
        :history-bookings="historyBookings"
        :allow-date-picker="false"
        page-title="Consultorio Médico"
        page-subtitle="Pacientes en consulta, listos para atención y videollamadas del día"
    />
</template>
