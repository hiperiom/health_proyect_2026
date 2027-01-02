import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { after, test } from 'node:test';
import {
    AlertTriangle,
    BadgeCheck,
    CalendarCheck2,
    CalendarSync,
    CheckCircle2,
    CircleDashed,
    ClipboardCheck,
    Clock,
    DoorOpen,
    Hourglass,
    Megaphone,
    SkipForward,
    Stethoscope,
    TimerOff,
    UserCheck,
    UserX,
    XCircle,
} from '@lucide/vue';
import vue from '@vitejs/plugin-vue';
import { renderToString } from '@vue/server-renderer';
import { createServer } from 'vite';
import { createSSRApp, h } from 'vue';

const server = await createServer({
    configFile: false,
    cacheDir: path.resolve('node_modules/.vite-test-appointment-status-badge'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const {
    resolveAppointmentStatusIcon,
    resolveAppointmentStatusTone,
} = await server.ssrLoadModule('/resources/js/lib/appointmentStatus.ts');

const { default: AppointmentStatusBadge } = await server.ssrLoadModule(
    '/resources/js/components/appointments/AppointmentStatusBadge.vue',
);
const { default: PatientAppointmentCard } = await server.ssrLoadModule(
    '/resources/js/components/patient_dashboard/PatientAppointmentCard.vue',
);
const { default: DoctorLayeredPatientCard } = await server.ssrLoadModule(
    '/resources/js/components/doctor_dashboard/DoctorLayeredPatientCard.vue',
);
const { default: AssistanceLayeredPatientCard } = await server.ssrLoadModule(
    '/resources/js/components/assistance_dashboard/AssistanceLayeredPatientCard.vue',
);
const { TooltipProvider } = await server.ssrLoadModule(
    '/resources/js/components/ui/tooltip/index.ts',
);

const TAILWIND_RESIDUAL_SOURCE_PATTERN =
    /(?<![\w-])(?:sm:|md:|lg:|xl:|dark:|hover:|group-hover:|bg-amber-|bg-rose-|bg-muted|bg-card|bg-background|bg-primary\/|text-foreground|text-muted-foreground|text-white\/|text-\[\d+px\]|size-\d|grid-cols-|col-span-|divide-[xy]|flex-col|space-y-|rounded-(?:xl|lg|full)|px-\d|py-\d|h-8|w-\[|opacity-60|tabular-nums|pb-6)(?![\w-])/;

async function renderComponent(component, props = {}, wrapTooltip = false) {
    const app = createSSRApp({
        render: () =>
            wrapTooltip
                ? h(TooltipProvider, null, {
                      default: () => h(component, props),
                  })
                : h(component, props),
    });

    return renderToString(app);
}

test('resolveAppointmentStatusIcon maps all 10 official statuses and contextual labels', () => {
    const officialCases = [
        ['pending_confirmation', 'Por confirmar', Clock],
        ['confirmed', 'Confirmada', CalendarCheck2],
        ['waiting_attention', 'En espera de atención', Hourglass],
        ['preconsultation', 'En preconsulta', ClipboardCheck],
        ['ready_for_consultation', 'Lista para consulta', BadgeCheck],
        ['in_consultation', 'En consulta', Stethoscope],
        ['completed', 'Finalizada', CheckCircle2],
        ['cancelled', 'Cancelada', XCircle],
        ['no_show', 'No asistió', UserX],
        ['expired', 'Expirada', TimerOff],
    ];

    for (const [status, label, expectedIcon] of officialCases) {
        const iconByStatus = resolveAppointmentStatusIcon(status, label);
        assert.equal(
            iconByStatus,
            expectedIcon,
            `Expected exact icon for official status ${status}`,
        );
        assert.notEqual(iconByStatus, CircleDashed);

        const iconByLabelOnly = resolveAppointmentStatusIcon(null, label);
        assert.equal(
            iconByLabelOnly,
            expectedIcon,
            `Expected exact icon for label-only "${label}"`,
        );
    }

    const contextualCases = [
        ['confirmed', 'Admitido', UserCheck],
        ['confirmed', 'En sala', DoorOpen],
        ['preconsultation', 'En triaje', ClipboardCheck],
        ['confirmed', 'Reprogramada', CalendarSync],
        ['waiting_attention', 'Rezagado ×2', SkipForward],
        ['waiting_attention', 'Llamado', Megaphone],
        ['waiting_attention', 'En llamado', Megaphone],
        ['pending_confirmation', 'Conflicto agenda', AlertTriangle],
        ['confirmed', 'Pendiente', Clock],
    ];

    for (const [status, label, expectedIcon] of contextualCases) {
        const resolved = resolveAppointmentStatusIcon(status, label);
        assert.equal(
            resolved,
            expectedIcon,
            `Expected contextual icon for (${status}, "${label}")`,
        );
        assert.notEqual(resolved, CircleDashed);
    }

    assert.equal(
        resolveAppointmentStatusIcon('unknown_state', 'Estatus desconocido'),
        CircleDashed,
    );
});

test('resolveAppointmentStatusTone preserves explicit tones and infers official fallbacks', () => {
    assert.equal(resolveAppointmentStatusTone('primary', 'expired'), 'primary');
    assert.equal(resolveAppointmentStatusTone('success', null), 'success');
    assert.equal(resolveAppointmentStatusTone('warning', null), 'warning');
    assert.equal(resolveAppointmentStatusTone('danger', null), 'danger');
    assert.equal(resolveAppointmentStatusTone('info', null), 'info');
    assert.equal(resolveAppointmentStatusTone('secondary', 'confirmed'), 'neutral');
    assert.equal(resolveAppointmentStatusTone(null, 'pending_confirmation'), 'warning');
    assert.equal(resolveAppointmentStatusTone(null, 'confirmed'), 'primary');
    assert.equal(resolveAppointmentStatusTone(null, 'waiting_attention'), 'info');
    assert.equal(resolveAppointmentStatusTone(null, 'in_consultation'), 'success');
    assert.equal(resolveAppointmentStatusTone(null, 'cancelled'), 'danger');
    assert.equal(resolveAppointmentStatusTone(null, 'expired'), 'neutral');
});

test('AppointmentStatusBadge renders SVG icon, label, and all semantic tones', async () => {
    const tones = ['primary', 'success', 'warning', 'danger', 'info', 'neutral'];

    for (const tone of tones) {
        const html = await renderComponent(AppointmentStatusBadge, {
            label: 'Confirmada',
            status: 'confirmed',
            tone,
        });

        assert.match(html, new RegExp(`appt-status-badge--${tone}`));
        assert.match(html, /<svg\b[^>]*aria-hidden="true"/);
        assert.match(html, /Confirmada/);
    }

    const compactHtml = await renderComponent(AppointmentStatusBadge, {
        label: 'En consulta',
        status: 'in_consultation',
        size: 'sm',
    });
    assert.match(compactHtml, /appt-status-badge--sm/);
    assert.match(compactHtml, /appt-status-badge--success/);
    assert.match(compactHtml, /En consulta/);
});

test('AppointmentStatusBadge conforms to clinic-ui CSS guardrails', async () => {
    const filePath = path.resolve(
        'resources/js/components/appointments/AppointmentStatusBadge.vue',
    );
    const source = await readFile(filePath, 'utf8');
    const styleMatch = source.match(/<style\s+scoped>([\s\S]*?)<\/style>/);
    assert.ok(styleMatch, 'AppointmentStatusBadge must include <style scoped>');
    const css = styleMatch[1];
    const templateAndScript = source.replace(
        /<style\s+scoped>[\s\S]*?<\/style>/,
        '',
    );

    assert.doesNotMatch(templateAndScript, TAILWIND_RESIDUAL_SOURCE_PATTERN);
    assert.doesNotMatch(css, /#[0-9a-fA-F]{3,8}\b/);
    assert.doesNotMatch(css, /transition\s*:\s*all\b/);
    assert.doesNotMatch(css, /font-size\s*:\s*\d+(?:\.\d+)?px\b/);
    assert.match(css, /@media\s*\(prefers-reduced-motion:\s*reduce\)/);
});

test('PatientAppointmentCard renders AppointmentStatusBadge with icon for active status', async () => {
    const html = await renderComponent(PatientAppointmentCard, {
        appointment: {
            id: '201',
            bookingId: 201,
            code: 'CIT-2026-0201',
            modality: 'presencial',
            status: 'scheduled',
            rawStatus: 'confirmed',
            statusLabel: 'Confirmada',
            statusTone: 'primary',
            badgeLabel: 'Presencial',
            title: 'Consulta Cardiología',
            provider: 'Dr. Carlos Rivas',
            dateTime: '22 Dic 2026',
        },
        ratingLabels: {
            1: 'Muy mala',
            2: 'Mala',
            3: 'Regular',
            4: 'Buena',
            5: 'Excelente',
        },
    });

    assert.match(
        html,
        /appt-status-badge--primary[\s\S]*?<svg\b[^>]*aria-hidden="true"[\s\S]*?Confirmada/,
    );
    assert.match(html, /CIT-2026-0201/);
});

test('DoctorLayeredPatientCard renders AppointmentStatusBadge and status chip icons', async () => {
    const html = await renderComponent(DoctorLayeredPatientCard, {
        booking: {
            id: 301,
            code: 'CIT-2026-0301',
            appointmentDate: '2026-12-22',
            appointmentDateFormatted: '22/12/2026',
            isToday: true,
            isFuture: false,
            appointmentTime: '09:00',
            formattedTime: '09:00 AM',
            shiftLabel: 'Mañana',
            status: 'preconsultation',
            statusLabel: 'En preconsulta',
            statusBadge: {
                label: 'En preconsulta',
                tone: 'warning',
                category: 'preconsultation',
            },
            modality: 'in_person',
            modalityLabel: 'Presencial',
            isVideo: false,
            patientUserId: 10,
            patientName: 'Lucía Fernández',
            patientFullName: 'Lucía Fernández',
            patientPhotoUrl: null,
            documentId: 'V-20.111.222',
            specialtyName: 'Pediatría',
            doctorId: 5,
            doctorName: 'Dra. Elena Silva',
            roomLabel: 'Consultorio 03',
            healthCenterName: 'Sede Central',
            branchName: 'Principal',
            consultationReason: 'Control',
            arrivalOrder: 2,
            queueNumber: 2,
            isCheckedIn: true,
            telemedicineSessionId: null,
            telemedicineStatus: null,
            canOpenVideoRoom: false,
            canOpenConsultation: true,
            canAssignConfirmed: true,
            canAssignPreconsultation: false,
            canAssignInConsultation: true,
            canComplete: false,
        },
        tab: 'management',
    });

    assert.match(
        html,
        /appt-status-badge--warning[\s\S]*?<svg\b[^>]*aria-hidden="true"[\s\S]*?En preconsulta/,
    );
    assert.match(html, /doctor-chip-btn[\s\S]*?<svg\b[^>]*aria-hidden="true"[\s\S]*?Confirmada/);
    assert.match(html, /doctor-chip-btn[\s\S]*?<svg\b[^>]*aria-hidden="true"[\s\S]*?Preconsulta/);
    assert.match(html, /doctor-chip-btn[\s\S]*?<svg\b[^>]*aria-hidden="true"[\s\S]*?Consulta/);
});

test('AssistanceLayeredPatientCard renders contextual AppointmentStatusBadge with icon', async () => {
    const html = await renderComponent(
        AssistanceLayeredPatientCard,
        {
            booking: {
                id: 401,
                code: 'CIT-2026-0401',
                appointmentDate: '2026-12-22',
                appointmentTime: '08:30',
                formattedTime: '08:30 AM',
                slotHour: '08',
                status: 'confirmed',
                statusBadge: {
                    label: 'Confirmada',
                    tone: 'primary',
                    category: 'confirmed',
                },
                patientName: 'Mateo Díaz',
                patientPhotoUrl: null,
                documentId: 'V-15.444.555',
                specialtyName: 'Medicina Interna',
                doctorId: 3,
                doctorName: 'Dr. Jorge Peña',
                roomLabel: 'Consultorio 01',
                healthCenterId: 1,
                healthCenterName: 'Sede Central',
                ambulatoryId: 1,
                branchName: 'Principal',
                consultationReason: 'Control',
                arrivalOrder: 1,
                dailyCapacity: 10,
                takenArrivalOrders: [1],
                isCheckedIn: true,
                checkedInAt: null,
                callCount: 0,
                calledAt: null,
                isCalled: false,
                isDeferred: false,
                deferredAt: null,
                deferredCount: 0,
                isRescheduled: false,
                rescheduledAt: null,
                canConfirm: false,
                canToggleCheckIn: false,
                canSendToPreconsultation: false,
                canCallPatient: false,
                canMarkDeferred: false,
                canReschedule: true,
                canCancel: true,
                canAssignArrivalOrder: false,
                profileCompletion: 100,
                missingFields: [],
                totalProfileFields: 13,
            },
            tab: 'agenda',
        },
        true,
    );

    assert.match(
        html,
        /appt-status-badge--success[\s\S]*?<svg\b[^>]*aria-hidden="true"[\s\S]*?En sala/,
    );
});
