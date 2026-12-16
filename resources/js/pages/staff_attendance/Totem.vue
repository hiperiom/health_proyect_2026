<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Beaker } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import AttendanceSubNav from '@/components/staff_attendance/AttendanceSubNav.vue';
import TotemQrDisplay from '@/components/staff_attendance/TotemQrDisplay.vue';
import { Badge } from '@/components/ui/badge';
import { dashboard } from '@/routes';
import {
    index as attendanceIndexRoute,
    totem as attendanceTotemRoute,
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
                title: 'Tótem QR Dinámico',
                href: attendanceTotemRoute().url,
            },
        ],
    }),
});

const props = defineProps<{
    serviceAreas: string[];
    activeFacility: {
        health_center_id: number | null;
        health_center_name: string | null;
        ambulatory_id: number | null;
        ambulatory_name: string | null;
    };
    defaultTotemCode: string;
    serverTime: string;
}>();
</script>

<template>
    <div class="container-xxl px-3 px-sm-4 py-4">
        <Head title="Tótem QR Dinámico · Control de Asistencia" />

        <div class="d-flex flex-column gap-4">
            <div
                class="d-flex flex-column flex-md-row align-items-md-center justify-content-md-between gap-2"
            >
                <Heading
                    title="Tótem de Retos QR Dinámicos"
                    description="Generación periódica de nonces efímeros de un solo uso firmados y validados contra la hora del servidor."
                />
                <Badge
                    variant="secondary"
                    class="d-inline-flex align-items-center gap-1 align-self-start align-self-md-center"
                >
                    <Beaker :size="14" aria-hidden="true" />
                    <span>Experimental · Tótem Efímero</span>
                </Badge>
            </div>

            <AttendanceSubNav active-tab="totem" />

            <TotemQrDisplay
                :service-areas="props.serviceAreas"
                :default-totem-code="props.defaultTotemCode"
                :health-center-id="props.activeFacility.health_center_id"
                :health-center-name="props.activeFacility.health_center_name"
                :ambulatory-id="props.activeFacility.ambulatory_id"
                :ambulatory-name="props.activeFacility.ambulatory_name"
            />
        </div>
    </div>
</template>
