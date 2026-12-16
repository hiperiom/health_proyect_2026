<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Beaker } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import AttendanceSubNav from '@/components/staff_attendance/AttendanceSubNav.vue';
import type { ActiveDeviceSummary } from '@/components/staff_attendance/StaffClockPwaPanel.vue';
import StaffClockPwaPanel from '@/components/staff_attendance/StaffClockPwaPanel.vue';
import { Badge } from '@/components/ui/badge';
import type {
    AllowedEventOption,
    AttendanceStateValue,
    ClockLogSummary,
} from '@/composables/useAttendancePwa';
import { dashboard } from '@/routes';
import {
    clock as attendanceClockRoute,
    index as attendanceIndexRoute,
} from '@/routes/staff-attendance';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Control de Asistencia',
                href: attendanceIndexRoute().url,
            },
            {
                title: 'Fichaje PWA',
                href: attendanceClockRoute().url,
            },
        ],
    }),
});

const props = defineProps<{
    currentState: AttendanceStateValue;
    currentStateLabel: string;
    allowedEvents: AllowedEventOption[];
    activeDevices: ActiveDeviceSummary[];
    recentLogs: ClockLogSummary[];
    activeRole: {
        slug: string;
        name: string;
    };
    serverTime: string;
}>();
</script>

<template>
    <div class="container-xxl px-3 px-sm-4 py-4">
        <Head title="Fichaje PWA · Control de Asistencia" />

        <div class="d-flex flex-column gap-4">
            <div
                class="d-flex flex-column flex-md-row align-items-md-center justify-content-md-between gap-2"
            >
                <Heading
                    title="Terminal PWA de Fichaje Laboral"
                    description="Escanea el reto QR del tótem, confirma con tu PIN personal y firma criptográficamente con Web Crypto."
                />
                <Badge
                    variant="secondary"
                    class="d-inline-flex align-items-center gap-1 align-self-start align-self-md-center"
                >
                    <Beaker :size="14" aria-hidden="true" />
                    <span>Experimental · PWA Instalable</span>
                </Badge>
            </div>

            <AttendanceSubNav active-tab="clock" />

            <StaffClockPwaPanel
                :current-state="props.currentState"
                :current-state-label="props.currentStateLabel"
                :allowed-events="props.allowedEvents"
                :active-devices="props.activeDevices"
                :recent-logs="props.recentLogs"
                :active-role-name="props.activeRole.name"
            />
        </div>
    </div>
</template>
