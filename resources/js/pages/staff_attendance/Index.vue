<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Beaker } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import AttendanceSubNav from '@/components/staff_attendance/AttendanceSubNav.vue';
import type {
    AttendanceLogRow,
    DiscrepancyAlertRow,
} from '@/components/staff_attendance/AuditLogAndAlertsPanel.vue';
import AuditLogAndAlertsPanel from '@/components/staff_attendance/AuditLogAndAlertsPanel.vue';
import type {
    BoundDeviceRow,
    PendingTokenRow,
    StaffMemberOption,
} from '@/components/staff_attendance/EnrollmentManagerPanel.vue';
import EnrollmentManagerPanel from '@/components/staff_attendance/EnrollmentManagerPanel.vue';
import { Badge } from '@/components/ui/badge';
import { dashboard } from '@/routes';
import { index as attendanceIndexRoute } from '@/routes/staff-attendance';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Control de Asistencia',
                href: attendanceIndexRoute().url,
            },
        ],
    }),
});

const props = defineProps<{
    canManage: boolean;
    staffUsers: StaffMemberOption[];
    devices: BoundDeviceRow[];
    pendingTokens: PendingTokenRow[];
    logs: AttendanceLogRow[];
    alerts: DiscrepancyAlertRow[];
    serviceAreas: string[];
    serverTime: string;
}>();
</script>

<template>
    <div class="container-xxl px-3 px-sm-4 py-4">
        <Head title="Control de Asistencia · Gestión y Bitácora" />

        <div class="d-flex flex-column gap-4">
            <div
                class="d-flex flex-column flex-md-row align-items-md-center justify-content-md-between gap-2"
            >
                <Heading
                    title="Control de Asistencia y Acceso Criptográfico"
                    description="Enrolamiento ECDSA P-256 sin biometría, bitácora inmutable (append-only) y alertas clínicas asíncronas."
                />
                <Badge
                    variant="secondary"
                    class="d-inline-flex align-items-center gap-1 align-self-start align-self-md-center"
                >
                    <Beaker :size="14" aria-hidden="true" />
                    <span>Experimental · PWA + Web Crypto</span>
                </Badge>
            </div>

            <AttendanceSubNav active-tab="audit" />

            <EnrollmentManagerPanel
                :can-manage="props.canManage"
                :staff-users="props.staffUsers"
                :devices="props.devices"
                :pending-tokens="props.pendingTokens"
                :service-areas="props.serviceAreas"
            />

            <AuditLogAndAlertsPanel
                :can-manage="props.canManage"
                :logs="props.logs"
                :alerts="props.alerts"
            />
        </div>
    </div>
</template>
