import assert from 'node:assert/strict';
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

    // Toolbar & top menu controls
    assert.doesNotMatch(html, /id="patient-filter-dropdown-btn"/);
    assert.doesNotMatch(html, /Filtrar por/);
    assert.match(html, /id="patient-completed-consultations-btn"/);
    assert.match(html, /Finalizadas/);
    assert.doesNotMatch(html, /Consultas finalizadas/);
    assert.match(html, /id="patient-documents-link-btn"/);
    assert.match(html, /Mis documentos/);
    assert.match(html, /href="\/patient-dashboard\/documents"/);
    assert.match(html, />\s*4\s*</);

    const relativesPos = html.indexOf('id="patient-relatives-link-btn"');
    const docsPos = html.indexOf('id="patient-documents-link-btn"');
    const bookingPos = html.indexOf('id="booking-section-title"');
    const completedPos = html.indexOf(
        'id="patient-completed-consultations-btn"',
    );
    assert.ok(
        relativesPos >= 0 &&
            docsPos > relativesPos &&
            bookingPos > docsPos &&
            completedPos > bookingPos,
    );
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
    assert.match(html, /Agendar nueva cita/);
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

    // Mobile top pill strip & bottom navigation bar
    assert.match(html, /Inicio/);
    assert.match(html, /Familiares/);
    assert.match(html, /Opiniones/);
    assert.match(html, /Precios/);
    assert.match(html, /Mis Citas/);
    assert.match(html, /Documentos/);
    assert.match(html, /Promociones/);
    assert.match(html, /Menú/);
});
