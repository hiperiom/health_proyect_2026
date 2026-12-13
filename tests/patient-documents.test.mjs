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
    cacheDir: path.resolve('node_modules/.vite-test-patient-documents'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const { default: PatientDocumentsPage } = await server.ssrLoadModule(
    '/resources/js/pages/patient_documents/Index.vue',
);

async function renderPatientDocuments(overrides = {}) {
    const result = await createInertiaApp({
        page: {
            component: 'patient_documents/Index',
            props: {
                documents: {
                    data: [],
                    meta: {
                        current_page: 1,
                        last_page: 1,
                        per_page: 12,
                        total: 0,
                        from: null,
                        to: null,
                    },
                    links: { prev: null, next: null },
                },
                stats: {
                    totalDocuments: 0,
                    totalSizeBytes: 0,
                    fromAppointmentsCount: 0,
                    standaloneCount: 0,
                },
                filters: {
                    search: '',
                    source: 'all',
                    sort: 'newest',
                },
                today: '2026-12-13',
                maxFileSizeMb: 5,
                ...overrides,
            },
            url: '/patient-dashboard/documents',
            version: null,
        },
        resolve: () => PatientDocumentsPage,
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    return result.body;
}

test('patient documents page renders empty state and upload action cleanly', async () => {
    const html = await renderPatientDocuments();

    assert.match(html, /Mis Documentos/);
    assert.match(html, /Volver al Dashboard Pacientes/);
    assert.match(html, /Subir informe PDF/);
    assert.match(html, /Aún no tienes informes PDF registrados/);
    assert.match(html, /Subir primer informe PDF/);
});

test('patient documents page renders document cards with appointment metadata and secure actions', async () => {
    const html = await renderPatientDocuments({
        documents: {
            data: [
                {
                    id: 11,
                    description: 'Ecocardiograma Doppler',
                    document_date: '2026-12-01',
                    document_date_formatted: '01 dic 2026',
                    original_name: 'ecocardiograma.pdf',
                    size_bytes: 1_250_000,
                    size_formatted: '1.19 MB',
                    mime_type: 'application/pdf',
                    source: 'appointment',
                    created_at: '2026-12-12T10:00:00Z',
                    created_at_formatted: '12 dic 2026, 10:00 AM',
                    preview_url: '/patient-dashboard/documents/11/preview',
                    download_url: '/patient-dashboard/documents/11/download',
                    appointment: {
                        id: 4,
                        code: 'CIT-2026-0004',
                        appointment_date: '2026-12-18',
                        appointment_date_formatted: '18 dic 2026',
                        specialty_name: 'Cardiología',
                        doctor_name: 'Dr. Lucas Mendoza',
                        appointment_modality: 'in_person',
                        appointment_modality_label: 'Presencial',
                    },
                },
            ],
            meta: {
                current_page: 1,
                last_page: 1,
                per_page: 12,
                total: 1,
                from: 1,
                to: 1,
            },
            links: { prev: null, next: null },
        },
        stats: {
            totalDocuments: 1,
            totalSizeBytes: 1_250_000,
            fromAppointmentsCount: 1,
            standaloneCount: 0,
        },
    });

    assert.match(html, /Ecocardiograma Doppler/);
    assert.match(html, /ecocardiograma\.pdf/);
    assert.match(html, /1\.19 MB/);
    assert.match(html, /Cita CIT-2026-0004/);
    assert.match(html, /Cardiología · Dr\. Lucas Mendoza/);
    assert.match(html, /\/patient-dashboard\/documents\/11\/download/);
});
