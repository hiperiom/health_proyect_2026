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

test('patient dashboard renders booking hero, filter dropdown, completed button, and hides rating on active appointments', async () => {
    const html = await renderDashboard(
        {
            user: { name: 'Ana Test', email: 'ana@example.test' },
            accessibleModules: ['new-appointment'],
        },
        { documentsCount: 4 },
    );

    assert.match(html, /¡Hola, Ana! ¿Qué tipo de cita necesitas hoy\?/);
    assert.match(html, /Agendar Nueva Cita/);
    assert.match(html, /Consulta Presencial/);
    assert.match(html, /Videoconsulta/);
    assert.match(html, /Solicitud de Laboratorio/);
    assert.match(html, /\/new-appointment\?appointment_type=in_person/);
    assert.match(html, /\/new-appointment\?appointment_type=video/);
    assert.match(html, /\/new-appointment\?appointment_type=laboratory/);
    assert.match(html, /Tus Citas Activas/);
    assert.match(html, /Videoconsulta - Medicina General/);
    assert.match(html, /Consulta Médica - Cardiología/);
    assert.match(html, /Exámenes de Sangre Completos/);
    assert.match(html, /Unirse a videollamada/);
    assert.match(html, /Requiere 8 horas de ayuno/);
    assert.match(html, /\/avatars\/doctors\/doctor-01\.svg/);
    assert.match(html, /\/avatars\/doctors\/doctor-02\.svg/);

    // Rating must NOT appear on active appointments
    assert.doesNotMatch(html, /Calificar atención médica/);
    assert.doesNotMatch(html, /Calificar servicio de laboratorio/);

    // Filters grouped into "Filtrar por" dropdown + completed consultations button + Mis documentos link
    assert.match(html, /id="patient-filter-dropdown-btn"/);
    assert.match(html, /Filtrar por/);
    assert.match(html, /id="patient-completed-consultations-btn"/);
    assert.match(html, /Consultas finalizadas/);
    assert.match(html, /id="patient-documents-link-btn"/);
    assert.match(html, /Mis documentos/);
    assert.match(html, /href="\/patient-dashboard\/documents"/);
    assert.match(html, />\s*4\s*</);

    const filterPos = html.indexOf('id="patient-filter-dropdown-btn"');
    const completedPos = html.indexOf(
        'id="patient-completed-consultations-btn"',
    );
    const docsPos = html.indexOf('id="patient-documents-link-btn"');
    assert.ok(filterPos >= 0 && completedPos > filterPos && docsPos > completedPos);
});

test('patient dashboard displays service rating only in completed consultations view', async () => {
    const html = await renderDashboard(
        {
            user: { name: 'Ana Test', email: 'ana@example.test' },
            accessibleModules: ['new-appointment'],
        },
        { initialView: 'completed' },
    );

    assert.match(html, /Consultas Finalizadas/);
    assert.match(html, /Volver a citas activas/);
    assert.match(html, /Videoconsulta - Dermatología/);
    assert.match(html, /Consulta Médica - Medicina Interna/);
    assert.match(html, /Perfil Lipídico y Glucemia/);
    assert.match(html, /Finalizada/);
    assert.match(html, /Calificar atención médica/);
    assert.match(html, /Calificar servicio de laboratorio/);
    assert.doesNotMatch(html, /Unirse a videollamada/);
    assert.doesNotMatch(html, />Reprogramar</);
    assert.doesNotMatch(html, />Cancelar</);
});

test('patient dashboard falls back to modal trigger when new-appointment route is unavailable', async () => {
    const html = await renderDashboard({
        user: null,
        accessibleModules: [],
    });

    assert.match(html, /¡Hola, Paciente! ¿Qué tipo de cita necesitas hoy\?/);
    assert.doesNotMatch(html, /href="\/new-appointment"/);
    assert.match(html, /Agendar ahora/);
});
