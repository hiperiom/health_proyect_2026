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
    cacheDir: path.resolve('node_modules/.vite-test-dashboard-ui'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const { default: AsistencialDashboard } = await server.ssrLoadModule(
    '/resources/js/pages/asistencial/Dashboard.vue',
);
const { default: DoctorDashboard } = await server.ssrLoadModule(
    '/resources/js/pages/doctor/Dashboard.vue',
);
const { default: GenericDashboard } = await server.ssrLoadModule(
    '/resources/js/pages/Dashboard.vue',
);

const DASHBOARD_PATHS = [
    path.resolve('resources/js/pages/asistencial/Dashboard.vue'),
    path.resolve('resources/js/pages/Dashboard.vue'),
    path.resolve('resources/js/components/dashboards/AdminRoleDashboardView.vue'),
    path.resolve('resources/js/components/dashboards/ClinicalRoleDashboardView.vue'),
    path.resolve('resources/js/pages/dashboards/RoleDashboard.vue'),
];

const LAYERED_COMPONENT_PATHS = [
    path.resolve('resources/js/components/assistance_dashboard/AssistanceLayeredPatientCard.vue'),
    path.resolve('resources/js/components/assistance_dashboard/ConfirmArrivalTurnModal.vue'),
    path.resolve('resources/js/components/doctor_dashboard/DoctorLayeredPatientCard.vue'),
    path.resolve('resources/js/components/doctor_dashboard/DoctorLayeredWorkspace.vue'),
];

const ROLE_WRAPPER_PATHS = [
    path.resolve('resources/js/pages/superusuario/Dashboard.vue'),
    path.resolve('resources/js/pages/administrador/Dashboard.vue'),
    path.resolve('resources/js/pages/doctor/Dashboard.vue'),
    path.resolve('resources/js/pages/doctor_dashboard/Index.vue'),
    path.resolve('resources/js/pages/enfermeria/Dashboard.vue'),
    path.resolve('resources/js/pages/paciente/Dashboard.vue'),
];

const TAILWIND_RESIDUAL_SOURCE_PATTERN =
    /(?<![\w-])(?:sm:|md:|lg:|xl:|dark:|hover:|group-hover:|bg-emerald|bg-sky|bg-rose|bg-amber|bg-muted|bg-card|bg-background|bg-primary\/|text-foreground|text-muted-foreground|text-white\/|text-\[\d+px\]|size-\d|grid-cols-|col-span-|divide-[xy]|flex-col|space-y-|rounded-(?:xl|lg|full)|px-\d|py-\d|tabular-nums)(?![\w-])/;

const TAILWIND_RESIDUAL_HTML_PATTERN =
    /(?<![\w-])(?:sm:|md:|lg:|xl:|dark:|hover:|group-hover:|bg-emerald|bg-sky|bg-rose|bg-amber|bg-muted|bg-card|bg-background|bg-primary\/|text-foreground|text-muted-foreground|text-white\/|text-\[\d+px\]|size-\d|grid-cols-|col-span-|divide-[xy]|flex-col|space-y-|rounded-(?:xl|lg|full)|tabular-nums)(?![\w-])/;

async function renderPage(component, componentName, pageProps, sharedAuth = {}) {
    const { body } = await createInertiaApp({
        page: {
            component: componentName,
            props: {
                name: 'MedicalApp',
                auth: {
                    user: { name: 'María Gómez', email: 'maria@clinic.test' },
                    activeRole: { slug: 'asistencial', name: 'Personal Asistencial' },
                    accessibleModules: ['assistance-dashboard', 'users'],
                    moduleDisplayNames: {
                        'assistance-dashboard': 'Dashboard Personal Asistencial',
                        users: 'Usuarios',
                    },
                    ...sharedAuth,
                },
                ...pageProps,
            },
            url: '/dashboard/asistencial',
            version: 'test',
        },
        resolve: () => ({ default: component }),
        setup({ App, props, plugin }) {
            return createSSRApp({ render: () => h(App, props) }).use(plugin);
        },
        render: renderToString,
    });

    return body.replace(
        /<script\b[^>]*data-page="app"[^>]*>[\s\S]*?<\/script>/i,
        '',
    );
}

test('asistencial/Dashboard renders layered KPIs, 3 tabs, Bootstrap 3-column card grid, ordering, representative, and respects role separation', async () => {
    const html = await renderPage(AsistencialDashboard, 'asistencial/Dashboard', {
        clinicToday: '2026-12-27',
        clinicTodayFormatted: '27/12/2026',
        clinicTodayWeekdayFormatted: 'Dom. 27/12/2026',
        facilityContext: {
            healthCenterName: 'Centro Médico Metropolitano',
            branchName: 'Sede Central Chacao',
        },
        kpis: {
            todayTotal: 2,
            confirmedToday: 2,
            pendingArrivalToday: 1,
            onlinePendingCount: 3,
            assignedTurns: 1,
            pendingProfileDataCount: 1,
            attendees: 1,
            completedPatients: 0,
        },
        doctorOptions: [
            { id: 10, name: 'Dr. Andrés Blanco', specialtyName: 'Pediatría' },
        ],
        agendaBookings: [
            {
                id: 202,
                code: 'CIT-202',
                appointmentDate: '2026-12-27',
                appointmentDateFormatted: '27/12/2026',
                appointmentTime: '08:00',
                formattedTime: '08:00 AM',
                slotHour: '08',
                status: 'confirmed',
                statusBadge: { label: 'Confirmada', tone: 'neutral', category: 'confirmed' },
                patientName: 'Ranses Jiménez',
                patientFullName: 'Ranses Jiménez',
                patientPhotoUrl: null,
                patientGender: 'M',
                patientGenderLabel: 'Masculino',
                patientAgeLabel: '29 años',
                documentId: 'V-19865232',
                specialtyName: 'Medicina Interna',
                doctorId: 11,
                doctorName: 'Dr. Jorge Castro',
                doctorPhotoUrl: null,
                roomLabel: 'Consultorio 2',
                healthCenterId: 1,
                healthCenterName: 'Centro Médico Metropolitano',
                ambulatoryId: 1,
                branchName: 'Sede Central Chacao',
                consultationReason: null,
                arrivalOrder: null,
                dailyCapacity: 4,
                takenArrivalOrders: [],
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
                isMinor: false,
                representativeName: null,
                representativeDocument: null,
                profileCompletion: 62,
                missingFields: ['Fotografía', 'Dirección'],
                totalProfileFields: 13,
            },
            {
                id: 201,
                code: 'CIT-201',
                appointmentDate: '2026-12-27',
                appointmentDateFormatted: '27/12/2026',
                appointmentTime: '09:00',
                formattedTime: '09:00 AM',
                slotHour: '09',
                status: 'waiting_attention',
                statusBadge: { label: 'Admitido', tone: 'primary', category: 'checked_in' },
                patientName: 'Carlos Martínez',
                patientFullName: 'Carlos Martínez',
                patientPhotoUrl: null,
                patientGender: 'M',
                patientGenderLabel: 'Masculino',
                patientAgeLabel: '< 1 mes',
                documentId: 'Sin documento',
                specialtyName: 'Pediatría',
                doctorId: 10,
                doctorName: 'Dr. Andrés Blanco',
                doctorPhotoUrl: null,
                roomLabel: 'Consultorio 1',
                healthCenterId: 1,
                healthCenterName: 'Centro Médico Metropolitano',
                ambulatoryId: 1,
                branchName: 'Sede Central Chacao',
                consultationReason: null,
                arrivalOrder: 1,
                dailyCapacity: 4,
                takenArrivalOrders: [1],
                isCheckedIn: true,
                checkedInAt: '2026-12-27T12:00:00Z',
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
                canSendToPreconsultation: true,
                canCallPatient: true,
                canMarkDeferred: false,
                canReschedule: true,
                canCancel: true,
                canAssignArrivalOrder: false,
                isMinor: true,
                representativeName: 'Ana Martínez',
                representativeDocument: 'V-22014771',
                profileCompletion: 100,
                missingFields: [],
                totalProfileFields: 13,
            },
        ],
        onlinePendingBookings: [],
        historyBookings: [],
    }, {
        accessibleModules: [
            'assistance-dashboard',
            'patient-registration',
            'emergency-care',
            'users',
        ],
    });

    // Verify header vertical order: title -> ambulatory only -> day and date (no health center name)
    const headerMatch = html.match(/<header[^>]*assist-layered-header[^>]*>([\s\S]*?)<\/header>/);
    assert.ok(headerMatch, 'Expected contextual header');
    const headerHtml = headerMatch[1];
    const titlePos = headerHtml.indexOf('Atención al Paciente');
    const branchPos = headerHtml.indexOf('Sede Central Chacao');
    const datePos = headerHtml.indexOf('Dom. 27/12/2026');
    assert.ok(
        titlePos >= 0 && branchPos > titlePos && datePos > branchPos,
        'Header order must be: title -> ambulatory -> day/date',
    );
    assert.doesNotMatch(headerHtml, /Atención al Paciente · Sede Central Chacao/);
    assert.doesNotMatch(headerHtml, /Centro Médico Metropolitano/);

    // Verify header refresh button is icon-only with Reka tooltip and aria-label
    assert.match(headerHtml, /id="assist-refresh-btn"/);
    assert.match(headerHtml, /class="assist-layered-icon-btn"/);
    assert.match(headerHtml, /aria-label="Actualizar"/);
    assert.doesNotMatch(headerHtml, />Actualizar</);

    // Verify Nuevo ingreso dropdown trigger replaces the two separate header links
    assert.match(headerHtml, /id="assist-new-intake-trigger"/);
    assert.match(headerHtml, /Nuevo ingreso/);
    assert.doesNotMatch(headerHtml, /href="[^"]*emergency-care"/);
    assert.doesNotMatch(headerHtml, /href="[^"]*patient-registration"/);

    const dashboardSource = await readFile(
        path.resolve('resources/js/pages/asistencial/Dashboard.vue'),
        'utf8',
    );
    assert.match(
        dashboardSource,
        /<TooltipTrigger as-child>\s*<button[\s\S]*?id="assist-refresh-btn"[\s\S]*?<\/TooltipTrigger>\s*<TooltipContent/,
    );
    assert.match(
        dashboardSource,
        /id="assist-new-intake-trigger"[\s\S]*?registerPatientUrl[\s\S]*?Nuevo Paciente[\s\S]*?emergencyCareUrl[\s\S]*?Atención de Emergencia/,
    );

    assert.match(html, /Citas de Hoy/);
    assert.match(html, /Por Confirmar \(Online\)/);
    assert.match(html, /Turnos Otorgados/);
    assert.match(html, /Pendientes por Datos/);
    assert.match(html, /Agenda de Hoy y Turnos \(2\)/);
    assert.match(html, /Por Confirmar Online/);
    assert.match(html, /Historial y Cambios \(0\)/);
    assert.match(html, /col-12 col-md-6 col-xl-4/);

    // Verify strict ordering inside the card grid: TURNO #1 (id=201) appears BEFORE Por llegar (id=202)
    const gridHtml = html.slice(html.indexOf('aria-label="Listado de pacientes"'));
    const turnoPos = gridHtml.indexOf('TURNO #1');
    const pendingPos = gridHtml.indexOf('Por llegar');
    assert.ok(turnoPos > 0 && pendingPos > turnoPos, 'Assigned turn card must render before pending arrival card');

    // Representative block and completion bars
    assert.match(html, /Carlos Martínez/);
    assert.match(html, /\(Menor de edad\)/);
    assert.match(html, /Ana Martínez/);
    assert.match(html, /V-22014771/);
    assert.match(html, /Dr\. Andrés Blanco/);
    assert.match(html, /\(Pediatría\)/);
    assert.match(html, /100%/);
    assert.match(html, /62%/);
    assert.match(html, /Ver Ficha/);
    assert.match(html, /Marcar Llegada y Asignar Turno/);

    // Role separation: NO Enfermería / Doctor buttons
    assert.doesNotMatch(html, /Re-llamar|>Llamar<|Pasar a Preconsulta|Pasar a Consultorio/);
    assert.doesNotMatch(html, TAILWIND_RESIDUAL_HTML_PATTERN);
});

test('asistencial/Dashboard renders empty state when there are no bookings', async () => {
    const html = await renderPage(AsistencialDashboard, 'asistencial/Dashboard', {
        clinicToday: '2026-12-27',
        clinicTodayFormatted: '27/12/2026',
        kpis: {
            todayTotal: 0,
            confirmedToday: 0,
            pendingArrivalToday: 0,
            onlinePendingCount: 0,
            assignedTurns: 0,
            pendingProfileDataCount: 0,
            attendees: 0,
            completedPatients: 0,
        },
        agendaBookings: [],
        onlinePendingBookings: [],
        historyBookings: [],
    }, {
        accessibleModules: [
            'assistance-dashboard',
            'patient-registration',
            'emergency-care',
            'users',
        ],
    });

    assert.match(html, /Sin pacientes para mostrar/);
    assert.match(html, /Actualizar/);
});

test('Dashboard.vue renders admin, clinical, and patient modes cleanly with watermark KPIs and zero Tailwind classes', async () => {
    const adminHtml = await renderPage(
        GenericDashboard,
        'Dashboard',
        {
            dashboardMode: 'admin',
            metrics: {
                totalUsers: 24,
                activeUsers: 20,
                totalRoles: 5,
                totalModules: 18,
                totalStates: 24,
                totalMunicipalities: 335,
                totalAuditLogs: 120,
                todayAuditLogs: 8,
            },
            recentUsers: [
                {
                    id: 1,
                    name: 'Carlos Ruiz',
                    email: 'carlos@clinic.test',
                    status: 'active',
                    statusLabel: 'Activo',
                    statusColorClass: 'bg-green-500/15 text-green-700',
                    roles: [{ slug: 'admin', name: 'Admin', color_class: 'bg-teal-100' }],
                    createdAt: 'hace 1 hora',
                },
            ],
            recentAuditLogs: [
                {
                    id: 10,
                    action: 'INSERT',
                    targetResource: 'users.store',
                    userName: 'Carlos Ruiz',
                    ipAddress: '127.0.0.1',
                    performedAt: 'hace 2 min',
                },
            ],
        },
        { activeRole: { slug: 'superusuario', name: 'Superusuario' } },
    );
    assert.equal((adminHtml.match(/dash-kpi-watermark/g) ?? []).length, 4);
    assert.match(adminHtml, /Usuarios registrados/);
    assert.match(adminHtml, /Carlos Ruiz/);
    assert.doesNotMatch(adminHtml, /bg-green-500\/15/);
    assert.doesNotMatch(adminHtml, TAILWIND_RESIDUAL_HTML_PATTERN);

    const clinicalHtml = await renderPage(
        GenericDashboard,
        'Dashboard',
        {
            dashboardMode: 'clinical',
            clinicalMetrics: {
                totalPatients: 14,
                activePatients: 12,
                totalProfiles: 14,
                profilesWithLocation: 10,
                activeStates: 4,
                activeMunicipalities: 12,
                ownProfileCompletion: 100,
            },
            recentPatients: [
                {
                    id: 2,
                    name: 'Lucía Morales',
                    email: 'lucia@clinic.test',
                    status: 'active',
                    statusLabel: 'Activo',
                    statusColorClass: 'bg-green-500/15 text-green-700',
                    location: 'Chacao, Miranda',
                    profileCompletion: 78,
                    createdAt: 'hace 3 horas',
                },
            ],
        },
        { activeRole: { slug: 'doctor', name: 'Doctor' } },
    );
    assert.equal((clinicalHtml.match(/dash-kpi-watermark/g) ?? []).length, 4);
    assert.match(clinicalHtml, /Pacientes recientes/);
    assert.match(clinicalHtml, /Lucía Morales/);
    assert.doesNotMatch(clinicalHtml, /bg-green-500\/15/);
    assert.doesNotMatch(clinicalHtml, TAILWIND_RESIDUAL_HTML_PATTERN);

    const patientHtml = await renderPage(
        GenericDashboard,
        'Dashboard',
        {
            dashboardMode: 'patient',
            patientSummary: {
                statusLabel: 'Activo',
                statusColorClass: 'bg-emerald-100 text-emerald-800',
                emailVerified: true,
                twoFactorEnabled: true,
                passkeysCount: 1,
                profileCompletion: 80,
                missingFields: ['Dirección'],
                memberSince: '12 dic 2026',
                profile: {
                    fullName: 'Sofía Díaz',
                    document: 'V-20111222',
                    birthDate: '15/05/1992',
                    gender: 'F',
                    phoneMobile: '0414-0001122',
                    location: 'Caracas, Distrito Capital',
                    address: 'Av. Principal',
                },
            },
        },
        {
            activeRole: { slug: 'paciente', name: 'Paciente' },
            accessibleModules: ['patient-dashboard'],
        },
    );
    assert.equal((patientHtml.match(/dash-kpi-watermark/g) ?? []).length, 4);
    assert.match(patientHtml, /Resumen de tu perfil personal/);
    assert.match(patientHtml, /Sofía Díaz/);
    assert.doesNotMatch(patientHtml, /bg-emerald-100/);
    assert.doesNotMatch(patientHtml, TAILWIND_RESIDUAL_HTML_PATTERN);
});

test('doctor/Dashboard renders layered KPIs, 3 tabs, and in-person/video cards with zero Tailwind residuals', async () => {
    const html = await renderPage(
        DoctorDashboard,
        'doctor/Dashboard',
        {
            clinicToday: '2027-01-01',
            selectedDate: '2027-01-01',
            selectedDateFormatted: '01/01/2027',
            selectedDateWeekdayFormatted: 'Vie. 01/01/2027',
            facilityContext: {
                healthCenterName: 'Centro Médico Metropolitano',
                branchName: 'Sede Central',
                doctorName: 'Dra. Elena Rivas',
                hasDoctorProfile: true,
            },
            kpis: {
                todayTotal: 3,
                inPersonToday: 2,
                videoToday: 1,
                inConsultationCount: 1,
                readyForConsultationCount: 1,
                consultationTabCount: 2,
                pendingManagementCount: 1,
                pendingConfirmationCount: 1,
                preconsultationCount: 0,
                completedToday: 0,
            },
            consultationBookings: [
                {
                    id: 1,
                    code: 'CIT-001',
                    appointmentDate: '2027-01-01',
                    appointmentDateFormatted: '01/01/2027',
                    isToday: true,
                    isFuture: false,
                    appointmentTime: '08:00',
                    formattedTime: '08:00 AM',
                    shiftLabel: 'Mañana',
                    status: 'in_consultation',
                    statusLabel: 'En consulta',
                    statusBadge: { label: 'En consulta', tone: 'success', category: 'in_consultation' },
                    modality: 'in_person',
                    modalityLabel: 'Presencial',
                    isVideo: false,
                    patientUserId: 10,
                    patientName: 'Carlos Díaz',
                    patientFullName: 'Carlos Díaz',
                    patientPhotoUrl: null,
                    patientGender: 'M',
                    patientGenderLabel: 'Masculino',
                    patientAgeLabel: '42 años',
                    documentId: 'V-14500123',
                    specialtyName: 'Medicina Interna',
                    doctorId: 5,
                    doctorName: 'Dra. Elena Rivas',
                    roomLabel: 'Consultorio 04',
                    healthCenterName: 'Centro Médico Metropolitano',
                    branchName: 'Sede Central',
                    consultationReason: 'Control general',
                    arrivalOrder: 1,
                    queueNumber: 1,
                    isCheckedIn: true,
                    telemedicineSessionId: null,
                    telemedicineStatus: null,
                    canOpenVideoRoom: false,
                    canOpenConsultation: true,
                    canAssignConfirmed: true,
                    canAssignPreconsultation: true,
                    canAssignInConsultation: false,
                    canComplete: true,
                },
                {
                    id: 2,
                    code: 'CIT-002',
                    appointmentDate: '2027-01-01',
                    appointmentDateFormatted: '01/01/2027',
                    isToday: true,
                    isFuture: false,
                    appointmentTime: '09:00',
                    formattedTime: '09:00 AM',
                    shiftLabel: 'Mañana',
                    status: 'confirmed',
                    statusLabel: 'Confirmada',
                    statusBadge: { label: 'Confirmada', tone: 'neutral', category: 'confirmed' },
                    modality: 'video',
                    modalityLabel: 'Videollamada',
                    isVideo: true,
                    patientUserId: 11,
                    patientName: 'Ana Torres',
                    patientFullName: 'Ana Torres',
                    patientPhotoUrl: null,
                    patientGender: 'F',
                    patientGenderLabel: 'Femenino',
                    patientAgeLabel: '30 años',
                    documentId: 'V-21300456',
                    specialtyName: 'Medicina Interna',
                    doctorId: 5,
                    doctorName: 'Dra. Elena Rivas',
                    roomLabel: 'Sala Telemedicina',
                    healthCenterName: 'Centro Médico Metropolitano',
                    branchName: 'Sede Central',
                    consultationReason: 'Revisión de resultados',
                    arrivalOrder: null,
                    queueNumber: 2,
                    isCheckedIn: false,
                    telemedicineSessionId: 9,
                    telemedicineStatus: 'scheduled',
                    canOpenVideoRoom: true,
                    canOpenConsultation: false,
                    canAssignConfirmed: false,
                    canAssignPreconsultation: true,
                    canAssignInConsultation: true,
                    canComplete: false,
                },
            ],
            managementBookings: [],
            historyBookings: [],
        },
        {
            activeRole: { slug: 'doctor', name: 'Doctor' },
            accessibleModules: ['doctor-dashboard', 'telemedicine', 'medical-consultation'],
        },
    );

    assert.match(html, /Consultorio Médico/);
    assert.match(html, /En Consulta y Listos/);
    assert.match(html, /Gestión de Citas/);
    assert.match(html, /Finalizadas e Historial/);
    assert.match(html, /Carlos Díaz/);
    assert.match(html, /Continuar Consulta/);
    assert.match(html, /Ana Torres/);
    assert.match(html, /Abrir Videollamada/);
    assert.doesNotMatch(html, TAILWIND_RESIDUAL_HTML_PATTERN);
});

test('all dashboard SFCs have zero Tailwind residuals, zero hex literals, zero transition:all, and cover 6 states + reduced motion/transparency', async () => {
    for (const filePath of ROLE_WRAPPER_PATHS) {
        const source = await readFile(filePath, 'utf8');
        const name = path.relative(process.cwd(), filePath);
        assert.doesNotMatch(
            source,
            TAILWIND_RESIDUAL_SOURCE_PATTERN,
            `Unexpected Tailwind residual in ${name}`,
        );
    }

    for (const filePath of LAYERED_COMPONENT_PATHS) {
        const source = await readFile(filePath, 'utf8');
        const name = path.relative(process.cwd(), filePath);

        assert.doesNotMatch(
            source,
            TAILWIND_RESIDUAL_SOURCE_PATTERN,
            `Unexpected Tailwind residual in ${name}`,
        );
        const styleMatch = source.match(/<style\b[^>]*>([\s\S]*?)<\/style>/);
        assert.ok(styleMatch, `Missing <style> block in ${name}`);
        const css = styleMatch[1];

        assert.doesNotMatch(css, /#[0-9a-fA-F]{3,8}\b/, `Hex color literal found in ${name}`);
        assert.doesNotMatch(css, /transition\s*:\s*all\b/, `transition: all found in ${name}`);
        assert.match(css, /:hover/, `Missing :hover state in ${name}`);
        assert.match(css, /:focus-visible/, `Missing :focus-visible state in ${name}`);
        assert.match(css, /:active/, `Missing :active state in ${name}`);
        assert.match(css, /:disabled/, `Missing :disabled state in ${name}`);
        assert.match(
            css,
            /@media\s*\(\s*prefers-reduced-motion\s*:\s*reduce\s*\)/,
            `Missing prefers-reduced-motion rule in ${name}`,
        );
        assert.match(
            css,
            /@media\s*\(\s*prefers-reduced-transparency\s*:\s*reduce\s*\)/,
            `Missing prefers-reduced-transparency rule in ${name}`,
        );
    }

    for (const filePath of DASHBOARD_PATHS) {
        const source = await readFile(filePath, 'utf8');
        const name = path.relative(process.cwd(), filePath);

        assert.doesNotMatch(
            source,
            TAILWIND_RESIDUAL_SOURCE_PATTERN,
            `Unexpected Tailwind residual in ${name}`,
        );
        assert.doesNotMatch(
            source,
            /statusColorClass\s*\?\?|:class="[^"]*statusColorClass/,
            `Should not bind PHP Tailwind statusColorClass in ${name}`,
        );

        const styleMatch = source.match(/<style\b[^>]*>([\s\S]*?)<\/style>/);
        assert.ok(styleMatch, `Missing <style> block in ${name}`);
        const css = styleMatch[1];

        assert.doesNotMatch(css, /#[0-9a-fA-F]{3,8}\b/, `Hex color literal found in ${name}`);
        assert.doesNotMatch(css, /transition\s*:\s*all\b/, `transition: all found in ${name}`);
        assert.match(css, /:hover/, `Missing :hover state in ${name}`);
        assert.match(css, /:focus-visible/, `Missing :focus-visible state in ${name}`);
        assert.match(css, /:active/, `Missing :active state in ${name}`);
        assert.match(css, /:disabled/, `Missing :disabled state in ${name}`);
        assert.match(source, /clinic-skeleton/, `Missing skeleton loading state in ${name}`);
        assert.match(
            css,
            /@media\s*\(\s*prefers-reduced-motion\s*:\s*reduce\s*\)/,
            `Missing prefers-reduced-motion rule in ${name}`,
        );
        assert.match(
            css,
            /@media\s*\(\s*prefers-reduced-transparency\s*:\s*reduce\s*\)/,
            `Missing prefers-reduced-transparency rule in ${name}`,
        );
    }
});
