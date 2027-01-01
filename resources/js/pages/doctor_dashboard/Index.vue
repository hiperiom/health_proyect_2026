<script setup lang="ts">
import DoctorLayeredWorkspace from '@/components/doctor_dashboard/DoctorLayeredWorkspace.vue';
import { dashboard } from '@/routes';
import { index as doctorDashboardIndexRoute } from '@/routes/doctor-dashboard';
import type {
    DoctorBookingItem,
    DoctorDashboardKpis,
    DoctorFacilityContext,
} from '@/types/doctor_dashboard';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Dashboard Doctores',
                href: doctorDashboardIndexRoute().url,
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
        :allow-date-picker="true"
        page-title="Dashboard Doctores"
        page-subtitle="Agenda médica por fecha, gestión de estatus y acceso directo a telemedicina y consulta"
    />
</template>
