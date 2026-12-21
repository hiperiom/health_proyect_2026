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
    cacheDir: path.resolve('node_modules/.vite-test-patient-dashboard'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const { default: PatientDashboard } = await server.ssrLoadModule(
    '/resources/js/pages/patient_dashboard/Index.vue',
);
const { default: AppSidebarLayout } = await server.ssrLoadModule(
    '/resources/js/layouts/app/AppSidebarLayout.vue',
);
const { buildPatientDashboardTourSteps } = await server.ssrLoadModule(
    '/resources/js/lib/patientDashboardTour.ts',
);

const REAL_APPOINTMENTS_FIXTURE = [
    {
        id: '101',
        bookingId: 101,
        code: 'CIT-2026-0101',
        modality: 'video',
        status: 'scheduled',
        rawStatus: 'confirmed',
        badgeLabel: 'Videollamada',
        title: 'Videoconsulta - Medicina General',
        provider: 'Dra. Valeria Quintero',
        providerRole: 'Medicina General',
        providerPhoto: '/avatars/doctors/doctor-01.svg',
        dateTime: 'Hoy, 10:30 AM · Turno #1',
        location: null,
        address: null,
        googleMapsUrl: null,
        consultationReason: 'Control preventivo anual',
        labExamsCount: 0,
        documentsCount: 0,
        preparationNotice: null,
        instructions: [
            'Código de cita: CIT-2026-0101 · Turno #1 por orden de llegada.',
        ],
        rating: null,
        ratingComment: '',
    },
    {
        id: '102',
        bookingId: 102,
        code: 'CIT-2026-0102',
        modality: 'presencial',
        status: 'scheduled',
        rawStatus: 'confirmed',
        badgeLabel: 'Presencial',
        title: 'Consulta Médica - Cardiología',
        provider: 'Dr. Carlos Navarro',
        providerRole: 'Cardiología',
        providerPhoto: '/avatars/doctors/doctor-02.svg',
        dateTime: 'Mañana, 09:15 AM · Turno #2',
        location: 'Sede Central · Consultorio 304',
        address: 'Av. Principal 120',
        googleMapsUrl: 'https://www.google.com/maps?q=10.5,-66.9',
        consultationReason: 'Control de presión arterial',
        labExamsCount: 0,
        documentsCount: 2,
        preparationNotice: null,
        instructions: ['Código de cita: CIT-2026-0102'],
        rating: null,
        ratingComment: '',
    },
    {
        id: '103',
        bookingId: 103,
        code: 'CIT-2026-0103',
        modality: 'laboratorio',
        status: 'scheduled',
        rawStatus: 'confirmed',
        badgeLabel: 'Laboratorio',
        title: 'Laboratorio - Análisis Clínicos',
        provider: 'Laboratorio Central - Sede Norte',
        providerRole: 'Laboratorio Clínico',
        providerPhoto: null,
        dateTime: 'Jue 17 Dic, 07:30 AM · Turno #3',
        location: 'Laboratorio Central - Sede Norte',
        address: 'Torre Diagnóstica · Piso 1, Módulo B',
        googleMapsUrl: null,
        consultationReason: 'Perfil lipídico y glucemia',
        labExamsCount: 2,
        documentsCount: 0,
        preparationNotice:
            'Presenta tu código CIT-2026-0103 y verifica requisitos de ayuno para tus 2 estudio(s).',
        instructions: ['Mantener ayuno estricto de 8 a 12 horas.'],
        rating: null,
        ratingComment: '',
    },
    {
        id: '104',
        bookingId: 104,
        code: 'CIT-2026-0094',
        modality: 'video',
        status: 'completed',
        rawStatus: 'completed',
        badgeLabel: 'Videollamada',
        title: 'Videoconsulta - Dermatología',
        provider: 'Dra. Camila Rojas',
        providerRole: 'Dermatología',
        providerPhoto: '/avatars/doctors/doctor-03.svg',
        dateTime: '08 Dic, 03:00 PM',
        location: null,
        address: null,
        googleMapsUrl: null,
        consultationReason: 'Seguimiento dermatológico',
        labExamsCount: 0,
        documentsCount: 1,
        preparationNotice: null,
        instructions: [],
        rating: null,
        ratingComment: '',
    },
    {
        id: '105',
        bookingId: 105,
        code: 'CIT-2026-0088',
        modality: 'laboratorio',
        status: 'completed',
        rawStatus: 'completed',
        badgeLabel: 'Laboratorio',
        title: 'Laboratorio - Perfil Tiroideo',
        provider: 'Laboratorio Central - Sede Norte',
        providerRole: 'Laboratorio Clínico',
        providerPhoto: null,
        dateTime: '28 Nov, 07:45 AM',
        location: 'Laboratorio Central - Sede Norte',
        address: 'Torre Diagnóstica · Piso 1, Módulo B',
        googleMapsUrl: null,
        consultationReason: 'Control TSH y T4 libre',
        labExamsCount: 2,
        documentsCount: 0,
        preparationNotice: null,
        instructions: [],
        rating: null,
        ratingComment: '',
    },
];

const REAL_PROMOTIONS_FIXTURE = [
    {
        id: 1,
        title: 'Chequeo Cardiológico Integral',
        description: 'Consulta + Electrocardiograma',
        badgeLabel: '20% DCTO',
        icon: 'heart-pulse',
        ctaLabel: 'Aprovechar oferta',
        ctaVariant: 'primary',
        appointmentModality: 'in_person',
        terms: 'Aplica previa reserva presencial.',
        startsAt: null,
        endsAt: null,
        isFeatured: true,
    },
    {
        id: 2,
        title: 'Perfil de Laboratorio Completo',
        description: 'Hematología, glicemia y perfil lipídico',
        badgeLabel: '30% DCTO',
        icon: 'flask-conical',
        ctaLabel: 'Solicitar examen',
        ctaVariant: 'outline',
        appointmentModality: 'laboratory',
        terms: 'Requiere ayuno de 8 horas.',
        startsAt: null,
        endsAt: null,
        isFeatured: false,
    },
];

async function renderDashboard(auth, extraProps = {}) {
    const result = await createInertiaApp({
        page: {
            component: 'patient_dashboard/Index',
            props: { auth, ...extraProps },
            url: '/patient-dashboard',
            version: null,
        },
        resolve: () => PatientDashboard,
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    return result.body;
}

test('patient dashboard renders real appointments across all active card designs without exposing rating on active items', async () => {
    const html = await renderDashboard(
        {
            user: { name: 'Ana Test', email: 'ana@example.test' },
            accessibleModules: ['new-appointment'],
        },
        {
            documentsCount: 4,
            appointments: REAL_APPOINTMENTS_FIXTURE,
            promotions: REAL_PROMOTIONS_FIXTURE,
        },
    );

    assert.match(html, /¿Qué cita necesitas hoy\?/);
    assert.match(html, /Reserva en pocos pasos/);
    assert.match(html, /Agendar Nueva Cita/);
    assert.match(html, /Presencial/);
    assert.match(html, /Videoconsulta/);
    assert.match(html, /Laboratorio/);
    assert.match(html, /\/new-appointment\?appointment_type=in_person/);
    assert.match(html, /\/new-appointment\?appointment_type=video/);
    assert.match(html, /\/new-appointment\?appointment_type=laboratory/);
    assert.match(html, /Tus Citas Activas/);
    assert.match(html, /Promociones y Destacados/);
    assert.match(html, /Chequeo Cardiológico Integral/);
    assert.match(html, /20% DCTO/);
    assert.match(html, /Aprovechar oferta/);
    assert.match(html, /Perfil de Laboratorio Completo/);
    assert.match(html, /30% DCTO/);
    assert.match(html, /Solicitar examen/);

    // Real active cards for all 3 modalities
    assert.match(html, /CIT-2026-0101/);
    assert.match(html, /Videoconsulta - Medicina General/);
    assert.match(html, /Unirse a videollamada/);
    assert.match(html, /CIT-2026-0102/);
    assert.match(html, /Consulta Médica - Cardiología/);
    assert.match(html, /Sede Central · Consultorio 304/);
    assert.match(html, /Ver dirección/);
    assert.match(html, /2 documentos PDF adjuntos/);
    assert.match(html, /CIT-2026-0103/);
    assert.match(html, /Laboratorio - Análisis Clínicos/);
    assert.match(html, /Ver indicaciones/);
    assert.match(
        html,
        /Presenta tu código CIT-2026-0103 y verifica requisitos de ayuno/,
    );
    assert.match(html, /\/avatars\/doctors\/doctor-01\.svg/);
    assert.match(html, /\/avatars\/doctors\/doctor-02\.svg/);

    // Rating must NOT appear on active appointments
    assert.doesNotMatch(html, /Calificar atención médica/);
    assert.doesNotMatch(html, /Calificar servicio de laboratorio/);

    // Toolbar controls inside PatientDashboard (patient navigation lives in AppSidebar)
    assert.doesNotMatch(html, /id="patient-filter-dropdown-btn"/);
    assert.doesNotMatch(html, /Filtrar por/);
    assert.match(html, /id="patient-completed-consultations-btn"/);
    assert.match(html, /id="tour-patient-dashboard-help-btn"/);
    const dashTourBtn = html.match(
        /<button\b[^>]*id="tour-patient-dashboard-help-btn"[^>]*>([\s\S]*?)<\/button>/,
    );
    assert.ok(dashTourBtn, 'Expected dashboard tour button markup');
    assert.doesNotMatch(dashTourBtn[1], /Guía/);
    assert.match(html, /id="tour-patient-booking-banner"/);
    assert.match(html, /id="tour-patient-appointments"/);
    assert.match(html, /id="tour-patient-promotions"/);
    assert.match(html, /Finalizadas/);
    assert.doesNotMatch(html, /Consultas finalizadas/);
    assert.doesNotMatch(html, /patient-pills-carousel/);

    const bookingPos = html.indexOf('id="booking-section-title"');
    const completedPos = html.indexOf(
        'id="patient-completed-consultations-btn"',
    );
    assert.ok(bookingPos >= 0 && completedPos > bookingPos);
});

test('patient dashboard displays service rating only in completed consultations view', async () => {
    const html = await renderDashboard(
        {
            user: { name: 'Ana Test', email: 'ana@example.test' },
            accessibleModules: ['new-appointment'],
        },
        {
            initialView: 'completed',
            appointments: REAL_APPOINTMENTS_FIXTURE,
        },
    );

    assert.match(html, /Consultas Finalizadas/);
    assert.match(html, /Volver a citas activas/);
    assert.match(html, /Videoconsulta - Dermatología/);
    assert.match(html, /Laboratorio - Perfil Tiroideo/);
    assert.match(html, /Finalizada/);
    assert.match(html, /Calificar atención médica/);
    assert.match(html, /Calificar servicio de laboratorio/);
    assert.doesNotMatch(html, /Unirse a videollamada/);
    assert.doesNotMatch(html, />Reprogramar</);
    assert.doesNotMatch(html, />Cancelar</);
});

test('patient dashboard renders empty state cleanly with zero hardcoded fake appointments', async () => {
    const html = await renderDashboard(
        {
            user: { name: 'Ana Test', email: 'ana@example.test' },
            accessibleModules: ['new-appointment'],
        },
        {
            documentsCount: 0,
            appointments: [],
        },
    );

    assert.match(html, /No se encontraron citas activas/);
    assert.doesNotMatch(html, /Agendar nueva cita/);
    assert.doesNotMatch(html, /Reservar videollamada/);
    assert.doesNotMatch(html, /id="patient-completed-consultations-btn"/);
    assert.doesNotMatch(html, /Dra\. Elena Rostova/);
    assert.doesNotMatch(html, /Dr\. Lucas Mendoza/);
    assert.doesNotMatch(html, /Dra\. Sofía Morales/);
    assert.doesNotMatch(html, /Dr\. Mateo Herrera/);
    assert.doesNotMatch(html, /Exámenes de Sangre Completos/);
});

test('patient dashboard falls back to modal trigger when new-appointment route is unavailable and renders mobile navigation', async () => {
    const html = await renderDashboard({
        user: null,
        accessibleModules: [],
    });

    assert.match(html, /¿Qué cita necesitas hoy\?/);
    assert.doesNotMatch(html, /href="\/new-appointment"/);
    assert.match(html, /Presencial/);
    assert.match(html, /Videoconsulta/);
    assert.match(html, /Laboratorio/);

    // Removed options must not be rendered
    assert.doesNotMatch(html, /Opiniones/);
    assert.doesNotMatch(html, /Precios/);

    // Bottom clearance must not be overridden by Bootstrap py-* !important
    assert.match(
        html,
        /class="container-xxl px-3 px-sm-4 pt-3 pt-xl-4 patient-dashboard-page"/,
    );
    assert.doesNotMatch(
        html,
        /class="container-xxl[^"]*\bpy-(?:3|xl-4)\b[^"]*patient-dashboard-page"/,
    );

    // Responsive visibility: top pills and bottom nav now live in AppSidebarLayout
    assert.doesNotMatch(html, /patient-pills-carousel/);
    assert.doesNotMatch(html, /patient-mobile-bottom-nav/);

    // Search bar must not be rendered
    assert.doesNotMatch(html, /id="patient-mobile-search"/);

    // Core page content stays intact
    assert.doesNotMatch(html, /Mis Citas/);
    assert.match(html, /Promociones/);
});

test('AppSidebarLayout renders structured patient sidebar, patient header menu, and mobile bottom nav without desktop top pills', async () => {
    const patientScreens = [
        { component: 'patient_dashboard/Index', url: '/patient-dashboard' },
        { component: 'settings/Profile', url: '/settings/profile' },
        {
            component: 'patient_relatives/Index',
            url: '/patient-dashboard/relatives',
        },
        {
            component: 'patient_relatives/FamilyTree',
            url: '/patient-dashboard/family-tree',
        },
        {
            component: 'patient_documents/Index',
            url: '/patient-dashboard/documents',
        },
        {
            component: 'patient_home_care/Index',
            url: '/patient-dashboard/home-care',
        },
        { component: 'new_appointment/Index', url: '/new-appointment' },
    ];

    for (const screen of patientScreens) {
        const result = await createInertiaApp({
            page: {
                component: screen.component,
                props: {
                    auth: {
                        user: {
                            id: 1,
                            name: 'Ana Test',
                            email: 'ana@example.test',
                        },
                        activeRole: {
                            id: 4,
                            name: 'Paciente',
                            slug: 'paciente',
                        },
                        roles: [{ id: 4, name: 'Paciente', slug: 'paciente' }],
                        homeUrl: '/patient-dashboard',
                        accessibleModules: [
                            'patient-dashboard',
                            'new-appointment',
                            'doctor-directory',
                        ],
                        moduleDisplayNames: {
                            'doctor-directory': 'Directorio Médico',
                        },
                    },
                    patientNavCounts: {
                        relativesCount: 3,
                        documentsCount: 4,
                    },
                },
                url: screen.url,
                version: null,
            },
            resolve: () => AppSidebarLayout,
            render: renderToString,
            setup: ({ App, props, plugin }) =>
                createSSRApp({ render: () => h(App, props) }).use(plugin),
        });

        const html = result.body;
        assert.match(
            html,
            /clinic-patient-bottom-nav-clearance/,
            `Expected clearance class on ${screen.url}`,
        );
        assert.match(
            html,
            /patient-user-trigger/,
            `Expected patient account menu trigger in header on ${screen.url}`,
        );
        assert.doesNotMatch(
            html,
            /patient-pills-carousel/,
            `Desktop top pill nav must be removed on ${screen.url}`,
        );

        assert.match(html, /id="patient-home-link-btn"/);
        assert.match(html, /id="patient-new-appointment-link"/);
        assert.match(html, /id="patient-doctor-directory-link"/);
        assert.match(html, /id="patient-home-care-link"/);
        assert.match(html, /id="patient-documents-link-btn"/);
        assert.match(html, /id="patient-relatives-link-btn"/);
        assert.doesNotMatch(html, /id="patient-family-tree-link"/);
        assert.match(html, /clinic-sidebar-item-badge[^>]*>\s*3\s*</);
        assert.match(html, /clinic-sidebar-item-badge[^>]*>\s*4\s*</);

        const homeLinkMatch = html.match(
            /<a\b[^>]*id="patient-home-link-btn"[^>]*>/,
        );
        const sidebarRelativesLinkMatch = html.match(
            /<a\b[^>]*id="patient-relatives-link-btn"[^>]*>/,
        );
        const sidebarDocumentsLinkMatch = html.match(
            /<a\b[^>]*id="patient-documents-link-btn"[^>]*>/,
        );
        const sidebarHomeCareLinkMatch = html.match(
            /<a\b[^>]*id="patient-home-care-link"[^>]*>/,
        );
        const sidebarNewAppointmentLinkMatch = html.match(
            /<a\b[^>]*id="patient-new-appointment-link"[^>]*>/,
        );
        assert.ok(
            homeLinkMatch &&
                sidebarRelativesLinkMatch &&
                sidebarDocumentsLinkMatch &&
                sidebarHomeCareLinkMatch &&
                sidebarNewAppointmentLinkMatch,
        );

        if (screen.url === '/patient-dashboard') {
            assert.match(homeLinkMatch[0], /data-active="true"/);
            assert.match(homeLinkMatch[0], /aria-current="page"/);
            assert.doesNotMatch(sidebarRelativesLinkMatch[0], /aria-current="page"/);
            assert.doesNotMatch(sidebarDocumentsLinkMatch[0], /aria-current="page"/);
        } else if (
            screen.url === '/patient-dashboard/relatives' ||
            screen.url === '/patient-dashboard/family-tree'
        ) {
            assert.match(sidebarRelativesLinkMatch[0], /data-active="true"/);
            assert.match(sidebarRelativesLinkMatch[0], /aria-current="page"/);
            assert.doesNotMatch(homeLinkMatch[0], /aria-current="page"/);
            assert.doesNotMatch(sidebarDocumentsLinkMatch[0], /aria-current="page"/);
        } else if (screen.url === '/patient-dashboard/documents') {
            assert.match(sidebarDocumentsLinkMatch[0], /data-active="true"/);
            assert.match(sidebarDocumentsLinkMatch[0], /aria-current="page"/);
            assert.doesNotMatch(homeLinkMatch[0], /aria-current="page"/);
            assert.doesNotMatch(sidebarRelativesLinkMatch[0], /aria-current="page"/);
        } else if (screen.url === '/patient-dashboard/home-care') {
            assert.match(sidebarHomeCareLinkMatch[0], /data-active="true"/);
            assert.match(sidebarHomeCareLinkMatch[0], /aria-current="page"/);
            assert.doesNotMatch(homeLinkMatch[0], /aria-current="page"/);
        } else if (screen.url === '/new-appointment') {
            assert.match(sidebarNewAppointmentLinkMatch[0], /data-active="true"/);
            assert.match(sidebarNewAppointmentLinkMatch[0], /aria-current="page"/);
            assert.doesNotMatch(homeLinkMatch[0], /aria-current="page"/);
        } else {
            assert.doesNotMatch(homeLinkMatch[0], /aria-current="page"/);
            assert.doesNotMatch(sidebarRelativesLinkMatch[0], /aria-current="page"/);
            assert.doesNotMatch(sidebarDocumentsLinkMatch[0], /aria-current="page"/);
        }

        const navMatch = html.match(
            /<nav[^>]*class="patient-mobile-bottom-nav clinic-glass-shell d-md-none"[^>]*>([\s\S]*?)<\/nav>/,
        );
        assert.ok(navMatch, `Expected bottom nav on ${screen.url}`);
        const navHtml = navMatch[1];

        assert.match(navHtml, /Inicio/);
        assert.match(navHtml, /Familiares/);
        assert.match(navHtml, /href="\/patient-dashboard\/relatives"/);
        assert.match(navHtml, /Documentos/);
        assert.match(navHtml, /Promociones/);
        assert.match(navHtml, /Menú/);
        assert.doesNotMatch(navHtml, /Mis Citas/);

        const inicioPos = navHtml.indexOf('Inicio');
        const familiaresPos = navHtml.indexOf('Familiares');
        const documentosPos = navHtml.indexOf('Documentos');
        const promocionesPos = navHtml.indexOf('Promociones');
        const menuPos = navHtml.indexOf('Menú');
        assert.ok(
            inicioPos >= 0 &&
                familiaresPos > inicioPos &&
                documentosPos > familiaresPos &&
                promocionesPos > documentosPos &&
                menuPos > promocionesPos,
            `Expected order Inicio -> Familiares -> Documentos -> Promociones -> Menú on ${screen.url}`,
        );

        const relativesLinkMatch = navHtml.match(
            /<a\b[^>]*href="\/patient-dashboard\/relatives"[^>]*>/,
        );
        const documentsLinkMatch = navHtml.match(
            /<a\b[^>]*href="\/patient-dashboard\/documents"[^>]*>/,
        );
        assert.ok(
            relativesLinkMatch,
            `Expected relatives link on ${screen.url}`,
        );
        assert.ok(
            documentsLinkMatch,
            `Expected documents link on ${screen.url}`,
        );

        if (
            screen.url === '/patient-dashboard/relatives' ||
            screen.url === '/patient-dashboard/family-tree'
        ) {
            assert.match(relativesLinkMatch[0], /\bis-active\b/);
            assert.match(relativesLinkMatch[0], /aria-current="page"/);
            assert.doesNotMatch(documentsLinkMatch[0], /\bis-active\b/);
            assert.doesNotMatch(documentsLinkMatch[0], /aria-current="page"/);
        } else if (screen.url === '/patient-dashboard/documents') {
            assert.match(documentsLinkMatch[0], /\bis-active\b/);
            assert.match(documentsLinkMatch[0], /aria-current="page"/);
            assert.doesNotMatch(relativesLinkMatch[0], /\bis-active\b/);
            assert.doesNotMatch(relativesLinkMatch[0], /aria-current="page"/);
        }
    }

    const doctorResult = await createInertiaApp({
        page: {
            component: 'settings/Profile',
            props: {
                auth: {
                    user: {
                        id: 2,
                        name: 'Dr. Test',
                        email: 'doc@example.test',
                    },
                    activeRole: { id: 2, name: 'Médico', slug: 'doctor' },
                    roles: [{ id: 2, name: 'Médico', slug: 'doctor' }],
                    accessibleModules: ['doctor-dashboard'],
                    moduleDisplayNames: {},
                },
            },
            url: '/settings/profile',
            version: null,
        },
        resolve: () => AppSidebarLayout,
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    assert.doesNotMatch(doctorResult.body, /patient-mobile-bottom-nav/);
    assert.doesNotMatch(doctorResult.body, /patient-pills-carousel/);
    assert.doesNotMatch(doctorResult.body, /patient-user-trigger/);
    assert.doesNotMatch(
        doctorResult.body,
        /clinic-patient-bottom-nav-clearance/,
    );
});

test('PatientMobileBottomNav enforces equal track and item widths for button and link items', async () => {
    const source = await readFile(
        path.resolve(
            'resources/js/components/patient_dashboard/PatientMobileBottomNav.vue',
        ),
        'utf8',
    );

    const navBlock = source.match(
        /\.patient-mobile-bottom-nav\s*\{([\s\S]*?)\}/,
    );
    const itemBlock = source.match(
        /\.patient-bottom-nav-item\s*\{([\s\S]*?)\}/,
    );

    assert.ok(navBlock, 'Expected .patient-mobile-bottom-nav CSS block');
    assert.ok(itemBlock, 'Expected .patient-bottom-nav-item CSS block');

    assert.match(
        navBlock[1],
        /grid-template-columns:\s*repeat\(5,\s*minmax\(0,\s*1fr\)\);/,
    );
    assert.match(navBlock[1], /justify-items:\s*stretch;/);
    assert.match(itemBlock[1], /width:\s*100%;/);
    assert.match(itemBlock[1], /min-width:\s*0;/);
});

test('buildPatientDashboardTourSteps returns ordered steps for desktop and mobile contexts', () => {
    const desktopSteps = buildPatientDashboardTourSteps({
        isDesktop: true,
        hasActiveAppointments: true,
        completedCount: 2,
        hasPromotions: true,
        hasManagedRelatives: true,
        documentsCount: 3,
        relativesCount: 1,
    });

    assert.equal(desktopSteps.length, 7);
    assert.equal(
        desktopSteps[0].popover.title,
        '¿Cómo funciona tu Dashboard de Paciente?',
    );
    assert.equal(desktopSteps[1].element, '#tour-patient-booking-banner');
    assert.match(desktopSteps[1].popover.description, /familiar bajo tu gestión/);
    assert.equal(desktopSteps[2].element, '#tour-patient-appointments');
    assert.equal(desktopSteps[3].element, '#patient-completed-consultations-btn');
    assert.equal(desktopSteps[4].element, '#patient-relatives-link-btn');
    assert.equal(desktopSteps[4].popover.side, 'right');
    assert.equal(desktopSteps[5].element, '#patient-documents-link-btn');
    assert.equal(desktopSteps[5].popover.side, 'right');
    assert.equal(desktopSteps[6].element, '#tour-patient-promotions');

    const mobileSteps = buildPatientDashboardTourSteps({
        isDesktop: false,
        hasActiveAppointments: false,
        completedCount: 0,
        hasPromotions: false,
        hasManagedRelatives: false,
        documentsCount: 0,
        relativesCount: 0,
    });

    assert.equal(mobileSteps.length, 4);
    assert.equal(mobileSteps[1].element, '#tour-patient-booking-banner');
    assert.doesNotMatch(
        mobileSteps[1].popover.description,
        /familiar bajo tu gestión/,
    );
    assert.equal(mobileSteps[2].element, '#tour-patient-appointments');
    assert.equal(mobileSteps[3].element, '.patient-mobile-bottom-nav');
});
