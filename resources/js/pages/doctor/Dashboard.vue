<script setup lang="ts">
import DoctorHomeWorkspace from '@/components/doctor_dashboard/home/DoctorHomeWorkspace.vue';
import type {
    DoctorCalendarMonth,
    DoctorHistoryRange,
    DoctorHomeBookingItem,
    DoctorHomeFacilityContext,
    DoctorHomeKpis,
    DoctorUpcomingActivity,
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
    historyRange?: DoctorHistoryRange;
    facilityContext?: DoctorHomeFacilityContext;
    kpis?: DoctorHomeKpis;
    consultationBookings?: DoctorHomeBookingItem[];
    managementBookings?: DoctorHomeBookingItem[];
    historyBookings?: DoctorHomeBookingItem[];
    calendarMonth?: DoctorCalendarMonth;
    upcomingActivities?: DoctorUpcomingActivity[];
}>();
</script>

<template>
    <DoctorHomeWorkspace
        :clinic-today="clinicToday"
        :selected-date="selectedDate"
        :selected-date-formatted="selectedDateFormatted"
        :selected-date-weekday-formatted="selectedDateWeekdayFormatted"
        :history-range="historyRange"
        :facility-context="facilityContext"
        :kpis="kpis"
        :consultation-bookings="consultationBookings"
        :management-bookings="managementBookings"
        :history-bookings="historyBookings"
        :calendar-month="calendarMonth"
        :upcoming-activities="upcomingActivities"
    />
</template>
