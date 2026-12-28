import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { after, test } from 'node:test';
import { createInertiaApp } from '@inertiajs/vue3';
import vue from '@vitejs/plugin-vue';
import { renderToString } from '@vue/server-renderer';
import { createServer } from 'vite';
import { createSSRApp, h } from 'vue';

const server = await createServer({
    configFile: false,
    cacheDir: path.resolve('node_modules/.vite-test-assistance-dashboard'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const { default: AssistanceDashboard } = await server.ssrLoadModule(
    '/resources/js/pages/assistance_dashboard/Index.vue',
);

const COMPONENT_PATHS = [
    path.resolve('resources/js/pages/assistance_dashboard/Index.vue'),
    path.resolve(
        'resources/js/components/assistance_dashboard/AssistanceAppointmentCard.vue',
    ),
    path.resolve(
        'resources/js/components/assistance_dashboard/BookingDetailSheet.vue',
    ),
    path.resolve(
        'resources/js/components/assistance_dashboard/CancelAppointmentModal.vue',
    ),
    path.resolve(
        'resources/js/components/assistance_dashboard/ConfirmTurnoModal.vue',
    ),
    path.resolve(
        'resources/js/components/assistance_dashboard/RescheduleAppointmentModal.vue',
    ),
];

const TAILWIND_RESIDUAL_SOURCE_PATTERN =
    /(?<![\w-])(?:sm:|md:|lg:|xl:|dark:|hover:|group-hover:|bg-amber-|bg-rose-|bg-muted|bg-card|bg-background|bg-primary\/|text-foreground|text-muted-foreground|text-white\/|text-\[\d+px\]|size-\d|grid-cols-|col-span-|divide-[xy]|flex-col|space-y-|rounded-(?:xl|lg|full)|px-\d|py-\d|h-8|w-\[|opacity-60|tabular-nums|pb-6)(?![\w-])/;

const TAILWIND_RESIDUAL_HTML_PATTERN =
    /(?<![\w-])(?:sm:|md:|lg:|xl:|dark:|hover:|group-hover:|bg-amber-|bg-rose-|bg-muted|bg-card|bg-background|bg-primary\/|text-foreground|text-muted-foreground|text-white\/|text-\[\d+px\]|size-\d|grid-cols-|col-span-|divide-[xy]|flex-col|space-y-|rounded-(?:xl|lg|full)|h-8|w-\[|opacity-60|tabular-nums|pb-6)(?![\w-])/;

const SAMPLE_BOOKINGS = [
    {
        id: 1,
        code: 'CIT-2026-0001',
        appointmentDate: '2026-12-21',
        appointmentTime: '09:00',
        formattedTime: '09:00 AM',
        slotHour: '09',
        status: 'pending_confirmation',
        statusBadge: {
            label: 'Por confirmar',
            tone: 'neutral',
            category: 'pending_arrival',
        },
        patientName: 'Ana Chacón',
        patientFullName: 'Ana Rita Chacón',
        patientPhotoUrl: '/storage/avatars/ana.jpg',
        patientGender: 'F',
        patientGenderLabel: 'Femenino',
        patientAgeLabel: '34 años',
        documentId: 'V-4.700.188',
        specialtyName: 'Cardiología',
        doctorId: 10,
        doctorName: 'Dr. Alejandro Vargas',
        doctorFullName: 'Alejandro José Vargas',
        doctorPhotoUrl: '/storage/avatars/vargas.jpg',
        roomLabel: 'Consultorio 04',
        appointmentDateFormatted: '21/12/2026',
        healthCenterId: 1,
        healthCenterName: 'Clínica Araguaney Central',
        ambulatoryId: 1,
        branchName: 'Sede Principal',
        consultationReason: 'Control',
        arrivalOrder: null,
        dailyCapacity: 7,
        takenArrivalOrders: [1],
        isCheckedIn: false,
        checkedInAt: null,
        callCount: 0,
        calledAt: null,
        isCalled: false,
        isDeferred: false,
        deferredAt: null,
        deferredCount: 0,
        isRescheduled: false,
        rescheduledAt: null,
        canConfirm: true,
        canToggleCheckIn: false,
        canSendToPreconsultation: false,
        canCallPatient: false,
        canMarkDeferred: false,
        canReschedule: true,
        canCancel: true,
        canAssignArrivalOrder: false,
    },
    {
        id: 2,
        code: 'CIT-2026-0002',
        appointmentDate: '2026-12-21',
        appointmentTime: '09:15',
        formattedTime: '09:15 AM',
        slotHour: '09',
        status: 'waiting_attention',
        statusBadge: {
            label: 'Admitido',
            tone: 'primary',
            category: 'checked_in',
        },
        patientName: 'Antonio Goncalves',
        patientFullName: 'Antonio José Goncalves',
        patientPhotoUrl: null,
        patientGender: 'M',
        patientGenderLabel: 'Masculino',
        patientAgeLabel: '42 años',
        documentId: 'V-11.761.309',
        specialtyName: 'Medicina Interna',
        doctorId: 10,
        doctorName: 'Licda. Laura Ortiz',
        doctorFullName: 'Laura Sofía Ortiz',
        doctorPhotoUrl: null,
        roomLabel: 'Consultorio 02',
        appointmentDateFormatted: '21/12/2026',
        healthCenterId: 1,
        healthCenterName: 'Clínica Araguaney Central',
        ambulatoryId: 1,
        branchName: 'Sede Principal',
        consultationReason: 'Motivo confidencial no visible en card',
        arrivalOrder: 1,
        dailyCapacity: 7,
        takenArrivalOrders: [4],
        isCheckedIn: true,
        checkedInAt: '2026-12-21T09:05:00Z',
        callCount: 1,
        calledAt: '2026-12-21T09:10:00Z',
        isCalled: true,
        isDeferred: false,
        deferredAt: null,
        deferredCount: 0,
        isRescheduled: true,
        rescheduledAt: '2026-12-20T14:00:00Z',
        canConfirm: false,
        canToggleCheckIn: true,
        canSendToPreconsultation: true,
        canCallPatient: true,
        canMarkDeferred: true,
        canReschedule: true,
        canCancel: true,
        canAssignArrivalOrder: false,
    },
    {
        id: 3,
        code: 'CIT-2026-0003',
        appointmentDate: '2026-12-21',
        appointmentTime: '09:30',
        formattedTime: '09:30 AM',
        slotHour: '09',
        status: 'confirmed',
        statusBadge: {
            label: 'Confirmada',
            tone: 'neutral',
            category: 'confirmed',
        },
        patientName: 'Valentina Martínez',
        patientPhotoUrl: null,
        documentId: 'V-25.234.567',
        specialtyName: 'Pediatría',
        doctorId: 10,
        doctorName: 'Dra. Elena Silva',
        doctorPhotoUrl: null,
        roomLabel: 'Consultorio 08',
        healthCenterId: 1,
        healthCenterName: 'Clínica Araguaney Central',
        ambulatoryId: 1,
        branchName: 'Sede Principal',
        consultationReason: 'Control',
        arrivalOrder: null,
        dailyCapacity: 7,
        takenArrivalOrders: [1, 4],
        isCheckedIn: false,
        checkedInAt: null,
        callCount: 0,
        calledAt: null,
        isCalled: false,
        isDeferred: false,
        deferredAt: null,
        deferredCount: 0,
        isRescheduled: false,
        rescheduledAt: null,
        confirmedAt: '2026-12-21T13:00:00Z',
        confirmedDateFormatted: '21/12/2026',
        canConfirm: false,
        canToggleCheckIn: true,
        canSendToPreconsultation: false,
        canCallPatient: false,
        canMarkDeferred: false,
        canReschedule: true,
        canCancel: true,
        canAssignArrivalOrder: true,
    },
    {
        id: 4,
        code: 'CIT-2026-0004',
        appointmentDate: '2026-12-21',
        appointmentTime: '09:45',
        formattedTime: '09:45 AM',
        slotHour: '09',
        status: 'preconsultation',
        statusBadge: {
            label: 'En triaje',
            tone: 'success',
            category: 'in_triage',
        },
        patientName: 'Carlos Eduardo Pérez',
        patientPhotoUrl: null,
        documentId: 'V-8.765.432',
        specialtyName: 'Cardiología',
        doctorId: 10,
        doctorName: 'Dr. Alejandro Vargas',
        doctorPhotoUrl: null,
        roomLabel: 'Consultorio 04',
        healthCenterId: 1,
        healthCenterName: 'Clínica Araguaney Central',
        ambulatoryId: 1,
        branchName: 'Sede Principal',
        consultationReason: 'Revisión',
        arrivalOrder: 4,
        dailyCapacity: 7,
        takenArrivalOrders: [1],
        isCheckedIn: true,
        checkedInAt: '2026-12-21T09:15:00Z',
        callCount: 1,
        calledAt: '2026-12-21T09:20:00Z',
        isCalled: false,
        isDeferred: true,
        deferredAt: '2026-12-21T09:22:00Z',
        deferredCount: 1,
        isRescheduled: false,
        rescheduledAt: null,
        confirmedAt: '2026-12-21T13:00:00Z',
        confirmedDateFormatted: '21/12/2026',
        canConfirm: false,
        canToggleCheckIn: false,
        canSendToPreconsultation: false,
        canCallPatient: true,
        canMarkDeferred: false,
        canReschedule: true,
        canCancel: true,
        canAssignArrivalOrder: false,
    },
    {
        id: 5,
        code: 'CIT-2026-0005',
        appointmentDate: '2026-12-21',
        appointmentTime: '14:00',
        formattedTime: '02:00 PM',
        shiftPeriod: 'afternoon',
        shiftLabel: 'Jornada Tarde',
        slotHour: '14',
        status: 'in_consultation',
        statusBadge: {
            label: 'En consulta',
            tone: 'primary',
            category: 'in_consultation',
        },
        patientName: 'María Elena Torres',
        patientPhotoUrl: null,
        documentId: 'V-19.456.123',
        specialtyName: 'Ginecología',
        doctorId: 10,
        doctorName: 'Dra. Rosa Méndez',
        doctorPhotoUrl: null,
        roomLabel: 'Consultorio 01',
        healthCenterId: 1,
        healthCenterName: 'Clínica Araguaney Central',
        ambulatoryId: 1,
        branchName: 'Sede Principal',
        consultationReason: 'Control',
        arrivalOrder: 2,
        dailyCapacity: 7,
        takenArrivalOrders: [1, 4],
        isCheckedIn: true,
        checkedInAt: '2026-12-21T09:20:00Z',
        callCount: 1,
        calledAt: '2026-12-21T09:40:00Z',
        isCalled: false,
        isDeferred: false,
        deferredAt: null,
        deferredCount: 0,
        isRescheduled: false,
        rescheduledAt: null,
        confirmedAt: '2026-12-21T13:00:00Z',
        confirmedDateFormatted: '21/12/2026',
        canConfirm: false,
        canToggleCheckIn: false,
        canSendToPreconsultation: false,
        canCallPatient: false,
        canMarkDeferred: false,
        canReschedule: true,
        canCancel: true,
        canAssignArrivalOrder: false,
    },
];

async function renderDashboard(
    staffName = 'Coordinación Clínica',
    { activeStage = null, bookings = SAMPLE_BOOKINGS } = {},
) {
    const result = await createInertiaApp({
        page: {
            component: 'assistance_dashboard/Index',
            props: {
                auth: {
                    user: {
                        name: staffName,
                    },
                },
                bookings,
                kpis: {
                    pendingCheckins: 1,
                    inWaitingOrPreconsultation: 1,
                    inConsultation: 1,
                    checkedInWithOrder: 1,
                    checkedInTotal: 2,
                    checkedInWithoutOrder: 1,
                    confirmedTotal: 3,
                    confirmedTodayCount: 2,
                    rescheduledTodayCount: 1,
                    cancelledTodayCount: 2,
                    totalActiveDay: 4,
                    availableRooms: 2,
                    totalRooms: 4,
                },
                stageCounts: {
                    pending_confirmation: 1,
                    to_check: 1,
                    preconsultation: 1,
                    cancelled: 0,
                    rescheduled: 1,
                    in_consultation: 0,
                    completed: 0,
                },
                activeStage,
                selectedDate: '2026-12-21',
                clinicToday: '2026-12-21',
                facilityContext: {
                    healthCenterName: 'Clínica Araguaney Central',
                    branchName: 'Sede Principal',
                },
            },
            url: '/assistance-dashboard',
            version: null,
        },
        resolve: () => AssistanceDashboard,
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    return result.body;
}

test('renders semantic structure, 4 KPIs, 3-column card grid, Wayfinder links, and interactive controls', async () => {
    const html = await renderDashboard('Dra. Ana Pérez');

    const h1Matches = html.match(/<h1\b[^>]*>[\s\S]*?<\/h1>/g) ?? [];
    assert.equal(h1Matches.length, 1, 'Debe existir un único <h1> en la vista');
    assert.match(h1Matches[0], /Dashboard Personal Asistencial/);

    assert.match(html, /Clínica Araguaney Central · Sede Principal/);
    assert.doesNotMatch(html, /Centro Operativo/);
    assert.doesNotMatch(html, /Operación continua/);
    assert.doesNotMatch(html, /Check-ins/);
    assert.doesNotMatch(html, /Consultorios libres/);
    assert.doesNotMatch(html, /NaN/);
    assert.match(html, /Chequeados/);
    assert.match(html, /<span[^>]*>2<\/span>[\s\S]*?\/3/);
    assert.match(html, /67% · 1 por chequear/);
    assert.match(html, /Con Turno/);
    assert.match(html, /<span[^>]*>1<\/span>[\s\S]*?\/2/);
    assert.match(html, /1 sin turno/);
    assert.match(html, /En Preconsulta/);
    assert.match(html, /<span[^>]*class="[^"]*assist-kpi-metric[^"]*"[^>]*>\s*1\s*<\/span>[\s\S]*?En Preconsulta/);
    assert.match(html, /En valoración de Enfermería/);
    assert.doesNotMatch(html, /Admitidos y en valoración de enfermería/);
    assert.match(html, /En consulta/);
    assert.match(html, /Paciente en atención médica/);

    // Verify exact KPI card order: Chequeados -> Con Turno -> En Preconsulta -> En consulta
    const idxChequeados = html.search(/Chequeados\s*<\/span>/);
    const idxConTurno = html.search(/Con Turno\s*<\/span>/);
    const idxEnSala = html.search(/En Preconsulta\s*<\/span>/);
    const idxEnConsulta = html.search(/En consulta\s*<\/span>/);
    assert.ok(
        idxChequeados > -1 &&
            idxChequeados < idxConTurno &&
            idxConTurno < idxEnSala &&
            idxEnSala < idxEnConsulta,
        `Expected KPI order: Chequeados (${idxChequeados}) < Con Turno (${idxConTurno}) < En Preconsulta (${idxEnSala}) < En consulta (${idxEnConsulta})`,
    );
    assert.match(html, /role="progressbar"/);
    assert.equal(
        (html.match(/assist-kpi-bg-icon/g) ?? []).length,
        4,
        'Expected background icon in all 4 KPI cards',
    );
    assert.match(html, /assist-nurse-icon/);
    assert.match(html, /lucide-stethoscope/);
    assert.doesNotMatch(html, /Traslados y logística/);
    assert.doesNotMatch(html, /Logística activa/);
    assert.doesNotMatch(html, /Cola de admisión y check-in/);
    assert.match(html, /Gestión de citas médicas\./);
    assert.doesNotMatch(
        html,
        /Admisiones, check-in de pacientes y disponibilidad de consultorios/,
    );
    assert.match(
        html,
        /<h2[^>]*id="assist-checkins-heading"[^>]*>\s*Listado de Pacientes\s*<\/h2>/,
    );
    assert.match(
        html,
        /Todos los pacientes programados para la jornada operativa/,
    );
    assert.match(html, /clinic-tabular/);

    // Card content & controls
    assert.match(html, /Ana Chacón/);
    assert.match(html, /src="\/storage\/avatars\/ana\.jpg"/);
    assert.match(html, /alt="Foto de Ana Chacón"/);
    assert.match(html, /src="\/storage\/avatars\/vargas\.jpg"/);
    assert.match(html, /alt="Foto de Dr\. Alejandro Vargas"/);
    // Card 2 without photos renders initials fallback
    assert.match(html, />\s*AG\s*</);
    assert.match(html, />\s*LO\s*</);
    assert.match(html, /V-4\.700\.188/);
    assert.match(html, /lucide-id-card/);
    assert.match(html, /assist-gender-icon is-female/);
    assert.match(html, /assist-gender-icon is-male/);
    assert.match(html, /Femenino/);
    assert.match(html, /Masculino/);
    assert.match(html, /lucide-cake/);
    assert.match(html, /34 años/);
    assert.match(html, /42 años/);
    assert.match(html, /lucide-door-open/);
    assert.match(html, /Consultorio 04/);
    assert.match(html, /Día de la cita:\s*21\/12\/2026/);
    assert.doesNotMatch(html, /Solicitada el:/);
    assert.match(html, /Licda\. Laura Ortiz/);
    assert.doesNotMatch(html, /Seguros Mercantil/);
    assert.doesNotMatch(html, /Particular/);
    assert.doesNotMatch(html, /Validar seguro/);
    assert.doesNotMatch(html, /assist-coverage-line/);
    assert.doesNotMatch(html, /pending_docs/);
    assert.match(html, /Turno: #2/);
    assert.doesNotMatch(html, /Orden:\s/);
    assert.match(html, /Por Chequear/);
    assert.match(html, /Chequeado/);
    assert.match(html, /Pasar a Preconsulta/);
    assert.match(html, /Acciones para Ana Chacón/);
    const renderedMarkup = html.replace(
        /<script\b[^>]*data-page="app"[^>]*>[\s\S]*?<\/script>/,
        '',
    );
    assert.doesNotMatch(
        renderedMarkup,
        /Motivo confidencial no visible en card/,
    );

    // Card 1 (pending_confirmation, no arrivalOrder): NO select, NO minicard, NO Por Chequear button
    const card1Start = html.indexOf('data-booking-id="1"');
    const card2Start = html.indexOf('data-booking-id="2"');
    const card3Start = html.indexOf('data-booking-id="3"');
    const card4Start = html.indexOf('data-booking-id="4"');
    const card5Start = html.indexOf('data-booking-id="5"');
    const card1Markup = html.slice(card1Start, card2Start);
    const card2Markup = html.slice(card2Start, card3Start);
    const card3Markup = html.slice(card3Start, card4Start);
    const card4Markup = html.slice(card4Start, card5Start);
    const card5Markup = html.slice(card5Start);

    assert.doesNotMatch(card1Markup, /assist-order-select/);
    assert.doesNotMatch(card1Markup, /assist-turno-pill/);
    assert.doesNotMatch(card1Markup, /assist-turno-minicard/);
    assert.doesNotMatch(card1Markup, /assist-checkin-toggle/);
    assert.doesNotMatch(card1Markup, /assist-appt-footer/);
    assert.doesNotMatch(card1Markup, /Confirmada el:/);
    assert.doesNotMatch(card1Markup, /Reprogramada el:/);
    assert.match(card1Markup, /assist-shift-badge[\s\S]*?Jornada Mañana/);
    // Doctor block order: specialty -> doctorName -> consultorio -> Día de la cita:
    const c1Spec = card1Markup.indexOf('assist-specialty-line');
    const c1Doc = card1Markup.indexOf('assist-doctor-name');
    const c1Room = card1Markup.indexOf('assist-room-line');
    const c1Date = card1Markup.indexOf('Día de la cita: 21/12/2026');
    assert.ok(
        c1Spec > -1 && c1Spec < c1Doc && c1Doc < c1Room && c1Room < c1Date,
        `Expected doctor block order: specialty (${c1Spec}) < doctor (${c1Doc}) < room (${c1Room}) < date (${c1Date})`,
    );

    // Card 2 (waiting_attention, arrivalOrder #1 locked, isCalled, isRescheduled): NO select, pill TURNO #1 + Re-llamar button + Reprogramada el
    assert.doesNotMatch(card2Markup, /assist-order-select/);
    assert.match(card2Markup, /assist-turno-pill[\s\S]*?TURNO #1/);
    assert.match(card2Markup, /assist-call-btn[\s\S]*?Re-llamar/);
    assert.match(card2Markup, /Llamado/);
    const c2ApptDate = card2Markup.indexOf('Día de la cita: 21/12/2026');
    const c2ReschedDate = card2Markup.indexOf('Reprogramada el: 20/12/2026');
    assert.ok(
        c2ApptDate > -1 && c2ReschedDate > c2ApptDate,
        `Expected Reprogramada el: 20/12/2026 (${c2ReschedDate}) right after Día de la cita (${c2ApptDate})`,
    );
    assert.match(card2Markup, /assist-checkin-toggle[\s\S]*?Chequeado/);
    assert.match(card2Markup, /assist-appt-footer[\s\S]*?Pasar a Preconsulta/);

    // Card 3 (confirmed, unassigned): editable select excluding taken #1 and #4, NO pill, Por Chequear toggle
    assert.match(card3Markup, /assist-order-select/);
    assert.doesNotMatch(card3Markup, /Turno: #1/);
    assert.match(card3Markup, /Turno: #2/);
    assert.doesNotMatch(card3Markup, /Turno: #4/);
    assert.match(card3Markup, /Turno: #7/);
    assert.doesNotMatch(card3Markup, /Turno: #8/);
    assert.doesNotMatch(card3Markup, /assist-turno-pill/);
    assert.match(card3Markup, /Confirmada el:\s*21\/12\/2026/);
    assert.match(card3Markup, /assist-appt-footer[\s\S]*?Pasar a Preconsulta/);

    // Cards 4 (preconsultation) and 5 (in_consultation): NO footer / NO disabled Pasar a Preconsulta button
    assert.doesNotMatch(card4Markup, /assist-appt-footer/);
    assert.doesNotMatch(card4Markup, />\s*Pasar a Preconsulta\s*</);
    assert.doesNotMatch(card5Markup, /assist-appt-footer/);
    assert.doesNotMatch(card5Markup, />\s*Pasar a Preconsulta\s*</);
    assert.match(card5Markup, /assist-shift-badge[\s\S]*?Jornada Tarde/);

    assert.doesNotMatch(renderedMarkup, /assist-appt-time/);
    assert.doesNotMatch(renderedMarkup, /09:00 AM/);
    assert.equal(
        (renderedMarkup.match(/>\s*Pasar a Preconsulta\s*</g) ?? []).length,
        2,
        'Pasar a Preconsulta solo debe mostrarse en citas Por Chequear',
    );
    assert.match(card3Markup, /assist-checkin-toggle[\s\S]*?Por Chequear/);

    // Card 4 (preconsultation, deferred, canCallPatient): NO select, pill is-deferred TURNO #4 + Llamar button
    assert.doesNotMatch(card4Markup, /assist-order-select/);
    assert.match(card4Markup, /class="[^"]*is-deferred[^"]*assist-turno-pill[^"]*"/);
    assert.match(card4Markup, /TURNO #4/);
    assert.match(card4Markup, /assist-call-btn[\s\S]*?Llamar/);
    assert.match(card4Markup, /Rezagado/);

    // Card 5 (in_consultation, arrivalOrder #2, canCallPatient: false): pill TURNO #2 WITHOUT Llamar button
    assert.doesNotMatch(card5Markup, /assist-order-select/);
    assert.match(card5Markup, /assist-turno-pill[\s\S]*?TURNO #2/);
    assert.doesNotMatch(card5Markup, /assist-call-btn/);

    // Native BS5 controls + explicit accessible labels
    assert.match(html, /<label[^>]*for="assistance-checkin-search"/);
    assert.match(html, /<label[^>]*for="assistance-checkin-filter"/);
    assert.match(html, /<label[^>]*for="assistance-date-picker"/);
    assert.match(html, /href="\/dashboard\/[^"]+\/new-appointment"/);
    assert.match(html, /href="\/dashboard\/[^"]+\/digital-queue"/);

    // No Tailwind residuals in rendered HTML
    assert.doesNotMatch(html, TAILWIND_RESIDUAL_HTML_PATTERN);
});

test('updates patient listing heading dynamically based on activeStage', async () => {
    const confirmationStages = [
        {
            stage: 'pending_confirmation',
            heading: 'Pacientes por Confirmar',
            subtitle: 'Solicitudes pendientes de confirmación para la jornada',
            activeLabel: 'Por Confirmar',
        },
        {
            stage: 'rescheduled',
            heading: 'Citas Reprogramadas',
            subtitle: 'Solicitudes reubicadas en nueva fecha, sucursal u horario',
            activeLabel: 'Reprogramadas hoy',
        },
        {
            stage: 'cancelled',
            heading: 'Citas Canceladas',
            subtitle: 'Solicitudes canceladas con registro de motivo y auditoría',
            activeLabel: 'Canceladas hoy',
        },
    ];

    for (const cfg of confirmationStages) {
        const html = await renderDashboard('Dra. Ana Pérez', {
            activeStage: cfg.stage,
        });
        assert.match(
            html,
            new RegExp(
                `<h2[^>]*id="assist-checkins-heading"[^>]*>\\s*${cfg.heading}\\s*<\\/h2>`,
            ),
        );
        assert.match(html, new RegExp(cfg.subtitle));

        // Confirmation stages render 4 KPI cards: Por Confirmar -> Confirmadas hoy -> Reprogramadas hoy -> Canceladas hoy
        const kpiSectionOpenTag =
            html.match(/<section[^>]*\bassist-kpi-grid\b[^>]*>/)?.[0] ?? '';
        assert.doesNotMatch(kpiSectionOpenTag, /\bis-three-cols\b/);
        assert.equal(
            (html.match(/assist-kpi-bg-icon/g) ?? []).length,
            4,
            `Expected 4 KPI background icons for stage ${cfg.stage}`,
        );

        const idxPorConfirmar = html.search(/Por Confirmar\s*<\/span>/);
        const idxConfirmadasHoy = html.search(/Confirmadas hoy\s*<\/span>/);
        const idxReprogramadas = html.search(/Reprogramadas hoy\s*<\/span>/);
        const idxCanceladas = html.search(/Canceladas hoy\s*<\/span>/);
        assert.ok(
            idxPorConfirmar > -1 &&
                idxPorConfirmar < idxConfirmadasHoy &&
                idxConfirmadasHoy < idxReprogramadas &&
                idxReprogramadas < idxCanceladas,
            `Expected KPI order Por Confirmar < Confirmadas hoy < Reprogramadas hoy < Canceladas hoy for stage ${cfg.stage}`,
        );

        assert.match(html, /lucide-calendar-check/);
        assert.match(html, /lucide-(?:circle-check|check-circle-2)/);
        assert.match(html, /lucide-calendar-sync/);
        assert.match(html, /lucide-(?:circle-x|x-circle)/);

        const kpiSection =
            html.match(/<section[^>]*assist-kpi-grid[\s\S]*?<\/section>/)?.[0] ??
            '';
        assert.match(
            kpiSection,
            /<span[^>]*class="[^"]*assist-kpi-metric[^"]*"[^>]*>\s*2\s*<\/span>[\s\S]*?Confirmadas hoy\s*<\/span>[\s\S]*?Citas confirmadas en la jornada/,
        );
        assert.match(
            kpiSection,
            /<span[^>]*class="[^"]*assist-kpi-metric[^"]*"[^>]*>\s*1\s*<\/span>[\s\S]*?Reprogramadas hoy\s*<\/span>/,
        );
        assert.match(
            kpiSection,
            /<span[^>]*class="[^"]*assist-kpi-metric[^"]*"[^>]*>\s*2\s*<\/span>[\s\S]*?Canceladas hoy\s*<\/span>/,
        );
        const activeBtnMatch = kpiSection.match(
            new RegExp(
                `<button[^>]*class="[^"]*\\bis-active\\b[^"]*"[^>]*aria-pressed="true"[^>]*>[\\s\\S]*?${cfg.activeLabel}\\s*<\\/span>`,
            ),
        );
        assert.ok(
            activeBtnMatch &&
                /\bassist-kpi-card--interactive\b/.test(activeBtnMatch[0]),
            `Expected active pressed KPI card for ${cfg.activeLabel} in stage ${cfg.stage}`,
        );
        assert.doesNotMatch(kpiSection, /Chequeados\s*<\/span>/);
        assert.doesNotMatch(kpiSection, /Con Turno\s*<\/span>/);
        assert.doesNotMatch(kpiSection, /En Preconsulta\s*<\/span>/);
        assert.doesNotMatch(kpiSection, /En consulta\s*<\/span>/);
        assert.doesNotMatch(kpiSection, /assist-nurse-icon/);
        assert.doesNotMatch(kpiSection, /role="progressbar"/);

        // Status filter select is hidden when a sidebar stage is active, search stays visible
        assert.doesNotMatch(html, /id="assistance-checkin-filter"/);
        assert.match(html, /id="assistance-checkin-search"/);

        if (cfg.stage === 'rescheduled') {
            const renderedBody = html.replace(
                /<script\b[^>]*data-page="app"[^>]*>[\s\S]*?<\/script>/,
                '',
            );
            assert.doesNotMatch(renderedBody, /assist-order-select/);
            assert.doesNotMatch(renderedBody, /assist-appt-footer/);
            assert.doesNotMatch(renderedBody, /assist-call-btn/);
            assert.doesNotMatch(renderedBody, /Por Chequear/);
            assert.doesNotMatch(renderedBody, />\s*Pasar a Preconsulta\s*</);
        }

        if (cfg.stage === 'cancelled') {
            const cancelledHtml = await renderDashboard('Dra. Ana Pérez', {
                activeStage: 'cancelled',
                bookings: [
                    {
                        ...SAMPLE_BOOKINGS[1],
                        id: 99,
                        status: 'cancelled',
                        statusBadge: {
                            label: 'Cancelada',
                            tone: 'danger',
                            category: 'cancelled',
                        },
                        confirmedAt: '2026-12-20T12:00:00Z',
                        confirmedDateFormatted: '20/12/2026',
                        isRescheduled: true,
                        rescheduledAt: '2026-12-20T14:00:00Z',
                        rescheduledDateFormatted: '20/12/2026',
                        cancelledAt: '2026-12-21T16:00:00Z',
                        cancelledDateFormatted: '21/12/2026',
                        canConfirm: false,
                        canToggleCheckIn: false,
                        canSendToPreconsultation: false,
                        canCallPatient: false,
                        canMarkDeferred: false,
                        canReschedule: false,
                        canCancel: false,
                        canAssignArrivalOrder: false,
                    },
                ],
            });
            const cancelledBody = cancelledHtml.replace(
                /<script\b[^>]*data-page="app"[^>]*>[\s\S]*?<\/script>/,
                '',
            );
            const idxApptDate = cancelledBody.indexOf(
                'Día de la cita: 21/12/2026',
            );
            const idxCancelDate = cancelledBody.indexOf(
                'Cancelada el: 21/12/2026',
            );
            assert.ok(
                idxApptDate > -1 && idxCancelDate > idxApptDate,
                `Cancelada el: 21/12/2026 (${idxCancelDate}) debe ir debajo de Día de la cita (${idxApptDate})`,
            );
            assert.doesNotMatch(cancelledBody, /Confirmada el:/);
            assert.doesNotMatch(cancelledBody, /Reprogramada el:/);
        }
    }

    const toCheckHtml = await renderDashboard('Dra. Ana Pérez', {
        activeStage: 'to_check',
    });
    assert.match(
        toCheckHtml,
        /<h2[^>]*id="assist-checkins-heading"[^>]*>\s*Pacientes Confirmados\s*<\/h2>/,
    );
    assert.match(
        toCheckHtml,
        /Recepción, verificación de llegada y derivación a preconsulta/,
    );
    assert.doesNotMatch(toCheckHtml, /is-three-cols/);
    assert.equal(
        (toCheckHtml.match(/assist-kpi-bg-icon/g) ?? []).length,
        4,
        'Expected 4 confirmed KPI background icons for stage to_check',
    );
    const toCheckKpiSection =
        toCheckHtml.match(
            /<section[^>]*assist-kpi-grid[\s\S]*?<\/section>/,
        )?.[0] ?? '';

    const idxConfirmadas = toCheckKpiSection.search(/Confirmadas\s*<\/span>/);
    const idxAsistentes = toCheckKpiSection.search(/Asistentes\s*<\/span>/);
    const idxConTurnoTc = toCheckKpiSection.search(/Con turno\s*<\/span>/);
    const idxEnPreTc = toCheckKpiSection.search(/En Preconsulta\s*<\/span>/);
    assert.ok(
        idxConfirmadas > -1 &&
            idxConfirmadas < idxAsistentes &&
            idxAsistentes < idxConTurnoTc &&
            idxConTurnoTc < idxEnPreTc,
        `Expected confirmed KPI order Confirmadas (${idxConfirmadas}) < Asistentes (${idxAsistentes}) < Con turno (${idxConTurnoTc}) < En Preconsulta (${idxEnPreTc})`,
    );

    const activeConfirmadasBtn = toCheckKpiSection.match(
        /<button[^>]*class="[^"]*\bis-active\b[^"]*"[^>]*aria-pressed="true"[^>]*>[\s\S]*?Confirmadas\s*<\/span>/,
    );
    assert.ok(
        activeConfirmadasBtn &&
            /\bassist-kpi-card--interactive\b/.test(activeConfirmadasBtn[0]),
        'Expected active pressed KPI card for Confirmadas in stage to_check',
    );
    assert.match(
        toCheckKpiSection,
        /<span[^>]*class="[^"]*assist-kpi-metric[^"]*"[^>]*>\s*3\s*<\/span>[\s\S]*?Confirmadas\s*<\/span>/,
    );
    assert.match(toCheckKpiSection, /1 cita en bandeja de recepción/);
    assert.match(toCheckKpiSection, /lucide-(?:circle-check|check-circle-2)/);

    assert.match(
        toCheckKpiSection,
        /<span[^>]*>2<\/span>[\s\S]*?\/3[\s\S]*?Asistentes\s*<\/span>/,
    );
    assert.match(toCheckKpiSection, /67% · 1 por llegar/);
    assert.match(toCheckKpiSection, /lucide-user-check/);

    assert.match(
        toCheckKpiSection,
        /<span[^>]*>1<\/span>[\s\S]*?\/2[\s\S]*?Con turno\s*<\/span>/,
    );
    assert.match(toCheckKpiSection, /1 sin turno/);
    assert.match(toCheckKpiSection, /lucide-list-ordered/);

    assert.match(
        toCheckKpiSection,
        /<span[^>]*class="[^"]*assist-kpi-metric[^"]*"[^>]*>\s*1\s*<\/span>[\s\S]*?En Preconsulta\s*<\/span>/,
    );
    assert.match(toCheckKpiSection, /En valoración de Enfermería/);
    assert.match(toCheckKpiSection, /assist-nurse-icon/);
    assert.equal(
        (toCheckKpiSection.match(/role="progressbar"/g) ?? []).length,
        2,
        'Expected progress bars on Asistentes and Con turno KPI cards',
    );

    assert.doesNotMatch(toCheckKpiSection, /Chequeados\s*<\/span>/);
    assert.doesNotMatch(toCheckKpiSection, /En consulta\s*<\/span>/);
    assert.doesNotMatch(toCheckHtml, /id="assistance-checkin-filter"/);
    assert.match(toCheckHtml, /id="assistance-checkin-search"/);
});

test('all assistance dashboard SFCs have zero Tailwind residuals, zero hex literals, zero transition:all, and cover 6 states + reduced motion', async () => {
    for (const filePath of COMPONENT_PATHS) {
        const source = await readFile(filePath, 'utf8');
        const styleMatch = source.match(/<style\s+scoped>([\s\S]*?)<\/style>/);
        assert.ok(styleMatch, `Debe incluir <style scoped> en ${filePath}`);
        const css = styleMatch[1];

        const templateAndScript = source.replace(
            /<style\s+scoped>[\s\S]*?<\/style>/,
            '',
        );
        assert.doesNotMatch(
            templateAndScript,
            TAILWIND_RESIDUAL_SOURCE_PATTERN,
            `Tailwind residual en ${filePath}`,
        );
        assert.doesNotMatch(css, /#[0-9a-fA-F]{3,8}\b/, `Hex fijo en ${filePath}`);
        assert.doesNotMatch(
            css,
            /transition\s*:\s*all\b/,
            `transition: all en ${filePath}`,
        );
        assert.doesNotMatch(
            css,
            /font-size\s*:\s*\d+(?:\.\d+)?px\b/,
            `font-size px rígido en ${filePath}`,
        );
        assert.match(
            css,
            /@media\s*\(prefers-reduced-motion:\s*reduce\)/,
            `Falta prefers-reduced-motion en ${filePath}`,
        );
    }

    const cardSource = await readFile(COMPONENT_PATHS[1], 'utf8');
    assert.match(cardSource, /<template v-if="isCancelledView"\s*\/>/);
    const rescheduledMenuMatch = cardSource.match(
        /<template v-else-if="isRescheduledStage">([\s\S]*?)<\/template>/,
    );
    assert.ok(
        rescheduledMenuMatch,
        'Debe existir bloque de dropdown reducido para la fase Reprogramadas',
    );
    const rescheduledMenu = rescheduledMenuMatch[1];
    assert.match(rescheduledMenu, /Reprogramar/);
    assert.match(rescheduledMenu, /assist-dropdown-item--danger[\s\S]*?Cancelar/);
    assert.doesNotMatch(rescheduledMenu, /Confirmar/);
    assert.doesNotMatch(rescheduledMenu, /Llamar paciente|Volver a llamar/);
    assert.doesNotMatch(rescheduledMenu, /Marcar como rezagado/);

    assert.match(cardSource, /isPendingConfirmationBooking/);
    const pendingMenuMatch = cardSource.match(
        /<template v-else-if="isPendingConfirmationBooking">([\s\S]*?)<\/template>/,
    );
    assert.ok(
        pendingMenuMatch,
        'Debe existir bloque de dropdown reducido para pending_confirmation',
    );
    const pendingMenu = pendingMenuMatch[1];
    assert.match(pendingMenu, /Confirmar/);
    assert.match(pendingMenu, /Reprogramar/);
    assert.match(pendingMenu, /Cancelar/);
    assert.doesNotMatch(pendingMenu, /Llamar paciente|Volver a llamar/);
    assert.doesNotMatch(pendingMenu, /Marcar como rezagado/);
    assert.doesNotMatch(pendingMenu, /DropdownMenuSeparator/);
    assert.match(pendingMenu, /assist-dropdown-item--danger[\s\S]*?Cancelar/);

    const idxPendingEnd = cardSource.indexOf(
        '</template>',
        cardSource.indexOf('<template v-else>'),
    );
    const idxConsultar = cardSource.indexOf('<span>Consultar solicitud</span>');
    const idxSuperadminStart = cardSource.indexOf('<template v-if="canViewAudit">');
    assert.ok(
        idxPendingEnd > -1 &&
            idxConsultar > idxPendingEnd &&
            idxConsultar < idxSuperadminStart,
        `Consultar solicitud debe ir después de Cancelar y antes de Superadministrador (${idxPendingEnd} < ${idxConsultar} < ${idxSuperadminStart})`,
    );
    assert.doesNotMatch(
        cardSource.slice(idxPendingEnd, idxConsultar),
        /<DropdownMenuSeparator\s*\/>/,
        'No debe existir un separador entre Cancelar y Consultar solicitud',
    );

    const superadminMenuMatch = cardSource.match(
        /<template v-if="canViewAudit">([\s\S]*?)<\/template>/,
    );
    assert.ok(
        superadminMenuMatch,
        'La sección de auditoría debe estar protegida con v-if="canViewAudit"',
    );
    assert.match(superadminMenuMatch[1], /<DropdownMenuSeparator\s*\/>/);
    assert.match(superadminMenuMatch[1], /Superadministrador/);
    assert.match(superadminMenuMatch[1], /Ver auditoría/);
    assert.match(superadminMenuMatch[1], /emit\('view-audit'/);
    assert.equal(
        (cardSource.match(/Ver auditoría/g) ?? []).length,
        1,
        'Ver auditoría solo debe aparecer dentro de la sección de superadministrador',
    );

    const detailSheetSource = await readFile(COMPONENT_PATHS[2], 'utf8');
    assert.match(detailSheetSource, /canViewAudit\?: boolean/);
    assert.match(detailSheetSource, /showAuditUi/);
    assert.match(detailSheetSource, /v-if="showAuditUi"[\s\S]*?id="assist-tab-audit"/);
    assert.match(detailSheetSource, /v-if="showAuditUi"[\s\S]*?Ver bitácora completa/);
    assert.match(detailSheetSource, /showAuditUi && activeTab === 'audit'/);
    assert.match(detailSheetSource, /role="tablist"/);
    assert.match(detailSheetSource, /Auditoría/);
    assert.match(detailSheetSource, /assist-audit-chip/);
    assert.match(detailSheetSource, /assist-audit-diff-row/);

    const confirmModalSource = await readFile(COMPONENT_PATHS[4], 'utf8');
    assert.match(confirmModalSource, /no se puede deshacer/i);

    const cancelModalSource = await readFile(COMPONENT_PATHS[3], 'utf8');
    assert.match(cancelModalSource, /COMMON_CANCELLATION_REASONS/);
    assert.match(cancelModalSource, /assist-preset-chip/);

    const rescheduleModalSource = await readFile(COMPONENT_PATHS[5], 'utf8');
    assert.match(rescheduleModalSource, /clinic-dialog-panel--wide/);
    assert.match(rescheduleModalSource, /clinic-dialog-panel--sticky-layout/);
    assert.match(rescheduleModalSource, /assist-resched-header/);
    assert.match(rescheduleModalSource, /assist-resched-body/);
    assert.match(rescheduleModalSource, /assist-resched-footer/);
    assert.match(rescheduleModalSource, /DoctorAvailabilityCalendar/);
    assert.match(rescheduleModalSource, /mode="reschedule"/);
    assert.doesNotMatch(rescheduleModalSource, /Horarios disponibles/);
    assert.doesNotMatch(rescheduleModalSource, /assist-slots-grid/);
    assert.doesNotMatch(rescheduleModalSource, /appointment_time/);
    assert.match(rescheduleModalSource, /appointment_date:\s*selectedDateIso\.value/);
    assert.match(rescheduleModalSource, /AbortController/);

    const calendarSource = await readFile(
        path.resolve(
            'resources/js/components/new_appointment/DoctorAvailabilityCalendar.vue',
        ),
        'utf8',
    );
    assert.match(calendarSource, /mode\?: 'booking' \| 'reschedule'/);
    assert.match(calendarSource, /Cupo disponible/);
    assert.match(
        calendarSource,
        /El número de turno se asigna en recepción al llegar/,
    );

    const indexSource = await readFile(COMPONENT_PATHS[0], 'utf8');
    assert.match(indexSource, /const isSuperuser = computed/);
    assert.match(indexSource, /:can-view-audit="isSuperuser"/);
    assert.match(indexSource, /:active-stage="activeStage"/);
    assert.equal(
        (indexSource.match(/:can-view-audit="isSuperuser"/g) ?? []).length,
        2,
        'isSuperuser debe pasarse tanto a AssistanceAppointmentCard como a BookingDetailSheet',
    );
    assert.doesNotMatch(indexSource, /Traslados y logística/);
    assert.doesNotMatch(indexSource, /Logística activa/);
    assert.doesNotMatch(indexSource, /Centro Operativo/);
    assert.doesNotMatch(indexSource, /Operación continua/);
    assert.doesNotMatch(indexSource, /assistanceDashboardMock/);
    assert.match(indexSource, /grid-template-columns:\s*repeat\(3,\s*minmax\(0,\s*1fr\)\)/);
    assert.match(indexSource, /assist-empty-state/);
    assert.match(indexSource, /clinic-skeleton/);
    assert.match(indexSource, /isRefreshing/);
    assert.match(indexSource, /@media\s*\(prefers-reduced-transparency:\s*reduce\)/);
    assert.match(
        indexSource,
        /@supports\s+not\s*\(backdrop-filter:\s*blur\(1px\)\)/,
    );

    const clinicCss = await readFile(
        path.resolve('resources/css/clinic-bs5.css'),
        'utf8',
    );
    assert.match(
        clinicCss,
        /--clinic-ease-smooth\s*:/,
        'clinic-bs5.css debe definir --clinic-ease-smooth para evitar transiciones IACVT',
    );
    assert.match(
        clinicCss,
        /--clinic-shadow-sm\s*:/,
        'clinic-bs5.css debe definir --clinic-shadow-sm para evitar transiciones IACVT',
    );
    assert.match(clinicCss, /--clinic-gender-female\s*:/);
    assert.match(clinicCss, /--clinic-gender-male\s*:/);
    assert.match(
        clinicCss,
        /\.clinic-dialog-panel\s*\{[\s\S]*?display:\s*grid;/,
    );
    assert.match(
        clinicCss,
        /\.clinic-dialog-panel\.clinic-dialog-panel--wide\s*\{[\s\S]*?58rem/,
    );
    assert.match(
        clinicCss,
        /\.clinic-dialog-panel\.clinic-dialog-panel--sticky-layout\s*\{[\s\S]*?display:\s*flex;/,
    );

    const dialogContentSource = await readFile(
        path.resolve('resources/js/components/ui/dialog/DialogContent.vue'),
        'utf8',
    );
    assert.doesNotMatch(
        dialogContentSource,
        /\bd-grid\b/,
        'DialogContent.vue no debe fijar d-grid para no bloquear layouts flex en @layer clinic',
    );
});

test('digital queue view is strictly event- and observer-driven with zero setInterval or setTimeout', async () => {
    const source = await readFile(
        path.resolve('resources/js/pages/digital_queue/Index.vue'),
        'utf8',
    );

    assert.doesNotMatch(
        source,
        /\bsetInterval\b/,
        'digital_queue/Index.vue no debe usar setInterval',
    );
    assert.doesNotMatch(
        source,
        /\bsetTimeout\b/,
        'digital_queue/Index.vue no debe usar setTimeout',
    );
    assert.match(source, /new EventSource\b/);
    assert.match(source, /queue-updated/);
    assert.match(source, /BroadcastChannel/);
    assert.match(source, /animationend/);
});
