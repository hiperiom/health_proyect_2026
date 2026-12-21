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
        requestedAtFormatted: '18/12/2026',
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
        requestedAtFormatted: '19/12/2026',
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
    { activeStage = null } = {},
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
                bookings: SAMPLE_BOOKINGS,
                kpis: {
                    pendingCheckins: 1,
                    inWaitingOrPreconsultation: 1,
                    inConsultation: 1,
                    checkedInWithOrder: 1,
                    checkedInTotal: 2,
                    checkedInWithoutOrder: 1,
                    confirmedTotal: 3,
                    totalActiveDay: 4,
                    availableRooms: 2,
                    totalRooms: 4,
                },
                stageCounts: {
                    pending_confirmation: 1,
                    to_check: 1,
                    preconsultation: 0,
                    cancelled: 0,
                    rescheduled: 1,
                    in_consultation: 0,
                    completed: 0,
                },
                activeStage,
                selectedDate: '2026-12-21',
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
    assert.match(html, /Solicitada el:\s*18\/12\/2026/);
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
    assert.match(card1Markup, /assist-shift-badge[\s\S]*?Jornada Mañana/);
    // Doctor block order: specialty -> doctorName -> consultorio -> Solicitada el:
    const c1Spec = card1Markup.indexOf('assist-specialty-line');
    const c1Doc = card1Markup.indexOf('assist-doctor-name');
    const c1Room = card1Markup.indexOf('assist-room-line');
    const c1Req = card1Markup.indexOf('Solicitada el: 18/12/2026');
    assert.ok(
        c1Spec > -1 && c1Spec < c1Doc && c1Doc < c1Room && c1Room < c1Req,
        `Expected doctor block order: specialty (${c1Spec}) < doctor (${c1Doc}) < room (${c1Room}) < requested (${c1Req})`,
    );

    // Card 2 (waiting_attention, arrivalOrder #1 locked, isCalled): NO select, pill TURNO #1 + Re-llamar button
    assert.doesNotMatch(card2Markup, /assist-order-select/);
    assert.match(card2Markup, /assist-turno-pill[\s\S]*?TURNO #1/);
    assert.match(card2Markup, /assist-call-btn[\s\S]*?Re-llamar/);
    assert.match(card2Markup, /Llamado/);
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
    assert.match(html, /href="\/new-appointment"/);
    assert.match(html, /href="\/digital-queue"/);

    // No Tailwind residuals in rendered HTML
    assert.doesNotMatch(html, TAILWIND_RESIDUAL_HTML_PATTERN);
});

test('updates patient listing heading dynamically based on activeStage', async () => {
    const pendingHtml = await renderDashboard('Dra. Ana Pérez', {
        activeStage: 'pending_confirmation',
    });
    assert.match(
        pendingHtml,
        /<h2[^>]*id="assist-checkins-heading"[^>]*>\s*Pacientes por Confirmar\s*<\/h2>/,
    );
    assert.match(
        pendingHtml,
        /Solicitudes pendientes de confirmación para la jornada/,
    );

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
    assert.match(cardSource, /Ver auditoría/);
    assert.match(cardSource, /emit\('view-audit'/);

    const detailSheetSource = await readFile(COMPONENT_PATHS[2], 'utf8');
    assert.match(detailSheetSource, /role="tablist"/);
    assert.match(detailSheetSource, /Auditoría/);
    assert.match(detailSheetSource, /Ver bitácora completa/);
    assert.match(detailSheetSource, /assist-audit-chip/);
    assert.match(detailSheetSource, /assist-audit-diff-row/);

    const confirmModalSource = await readFile(COMPONENT_PATHS[4], 'utf8');
    assert.match(confirmModalSource, /no se puede deshacer/i);

    const cancelModalSource = await readFile(COMPONENT_PATHS[3], 'utf8');
    assert.match(cancelModalSource, /COMMON_CANCELLATION_REASONS/);
    assert.match(cancelModalSource, /assist-preset-chip/);

    const indexSource = await readFile(COMPONENT_PATHS[0], 'utf8');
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
