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
const {
    buildPatientDocumentsTourSteps,
    buildPatientDocumentUploadTourSteps,
} = await server.ssrLoadModule('/resources/js/lib/patientDocumentsTour.ts');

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
    assert.doesNotMatch(html, /Volver al Dashboard Pacientes/);
    assert.match(html, /Subir informe PDF/);
    assert.match(html, /Aún no tienes informes PDF registrados/);
    assert.doesNotMatch(html, /Subir primer informe PDF/);
    assert.match(html, /id="patient-docs-filters-btn"/);
    assert.match(html, /Filtros/);
    assert.match(html, /id="tour-docs-help-btn"/);
    assert.ok(
        html.indexOf('id="tour-docs-help-btn"') >
            html.indexOf('id="patient-docs-upload-btn"'),
        'Expected tour button to the right of Subir informe PDF',
    );
    const docsTourBtn = html.match(
        /<button\b[^>]*id="tour-docs-help-btn"[^>]*>([\s\S]*?)<\/button>/,
    );
    assert.ok(docsTourBtn, 'Expected docs tour button markup');
    assert.doesNotMatch(docsTourBtn[1], /Guía/);
    assert.match(html, /id="tour-docs-stats"/);
    assert.match(html, /id="tour-docs-quota"/);
    assert.match(html, /id="tour-docs-toolbar"/);
    assert.match(html, /id="tour-docs-list"/);
    assert.doesNotMatch(html, /id="tour-docs-first-card-actions"/);
    // Inline selects must be moved inside the dropdown menu, not rendered directly in the toolbar
    assert.doesNotMatch(html, /id="patient-docs-source-filter"/);
    assert.doesNotMatch(html, /id="patient-docs-sort-filter"/);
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
    assert.match(html, /id="tour-docs-first-card-actions"/);
});

test('patient documents page displays filter count badge and removable chips when filters are active', async () => {
    const html = await renderPatientDocuments({
        filters: {
            search: '',
            source: 'appointment',
            sort: 'date_desc',
        },
    });

    assert.match(html, /aria-label="Filtros \(2 activos\)"/);
    assert.match(html, /docs-filter-count/);
    assert.match(html, /Origen: Adjuntos en citas/);
    assert.match(html, /Orden: Fecha de informe \(reciente\)/);
});

test('buildPatientDocumentsTourSteps returns ordered steps for empty and populated views', () => {
    const emptySteps = buildPatientDocumentsTourSteps({
        hasDocuments: false,
        totalDocuments: 0,
        maxFileSizeMb: 5,
        quotaMb: 250,
        hasActiveFilters: false,
    });

    assert.equal(emptySteps.length, 7);
    assert.equal(emptySteps[0].popover.title, '¿Cómo funciona Mis Documentos?');
    assert.equal(emptySteps[1].element, '#patient-docs-upload-btn');
    assert.equal(emptySteps[2].element, '#tour-docs-stats');
    assert.equal(emptySteps[3].element, '#tour-docs-quota');
    assert.match(emptySteps[3].popover.description, /250 MB/);
    assert.equal(emptySteps[4].element, '#patient-docs-search');
    assert.equal(emptySteps[5].element, '#patient-docs-filters-btn');
    assert.equal(emptySteps[6].element, '#tour-docs-list');

    const populatedSteps = buildPatientDocumentsTourSteps({
        hasDocuments: true,
        totalDocuments: 4,
        maxFileSizeMb: 10,
        quotaMb: null,
        hasActiveFilters: true,
    });

    assert.equal(populatedSteps.length, 8);
    assert.match(populatedSteps[1].popover.description, /10 MB/);
    assert.equal(populatedSteps[7].element, '#tour-docs-first-card-actions');
});

test('patient documents stats always render as a 3-column single row with compact mobile layout', async () => {
    const html = await renderPatientDocuments();

    const statsTag =
        html.match(/<div\b[^>]*id="tour-docs-stats"[^>]*>/)?.[0] ?? '';
    assert.match(statsTag, /\bdocs-stats-grid\b/);
    assert.doesNotMatch(html, /col-12 col-md-4/);
    assert.match(html, /<article\b[^>]*id="tour-docs-quota"[^>]*>/);

    assert.match(
        html,
        /<span\b[^>]*class="d-none d-md-inline"[^>]*>Total de informes PDF<\/span>/,
    );
    assert.match(
        html,
        /<span\b[^>]*class="d-md-none"[^>]*>Informes<\/span>/,
    );
    assert.match(
        html,
        /<span\b[^>]*class="d-none d-md-inline"[^>]*>Asociados a citas \/ Carga directa<\/span>/,
    );
    assert.match(
        html,
        /<span\b[^>]*class="d-md-none"[^>]*>Citas \/ Dir\.<\/span>/,
    );
    assert.match(
        html,
        /<span\b[^>]*class="d-none d-md-inline"[^>]*>Almacenamiento privado usado<\/span>/,
    );
    assert.match(
        html,
        /<span\b[^>]*class="d-md-none"[^>]*>Espacio<\/span>/,
    );

    const source = await readFile(
        path.resolve('resources/js/pages/patient_documents/Index.vue'),
        'utf8',
    );
    const gridCss = source.match(/\.docs-stats-grid\s*\{([\s\S]*?)\}/);
    const mobileBodyCss = source.match(/\.docs-stat-body\s*\{([\s\S]*?)\}/);
    const mdMediaMatch = source.match(
        /@media\s*\(min-width:\s*768px\)\s*\{\s*\.docs-stats-grid\s*\{[\s\S]*?\}\s*\.docs-stat-card\s*\{[\s\S]*?\}\s*\.docs-stat-body\s*\{([\s\S]*?)\}/,
    );

    assert.ok(gridCss && mobileBodyCss && mdMediaMatch);
    assert.match(
        gridCss[1],
        /grid-template-columns:\s*repeat\(3,\s*minmax\(0,\s*1fr\)\);/,
    );
    assert.match(mobileBodyCss[1], /flex-direction:\s*column;/);
    assert.match(mdMediaMatch[1], /flex-direction:\s*row;/);
});

test('patient documents header actions stay right-aligned in a single row', async () => {
    const html = await renderPatientDocuments();

    const headerActionsTag =
        html.match(/<div\b[^>]*class="[^"]*\bdocs-header-actions\b[^"]*"[^>]*>/)?.[0] ??
        '';
    assert.ok(headerActionsTag, 'Expected .docs-header-actions container');
    assert.match(headerActionsTag, /\balign-self-end\b/);
    assert.match(headerActionsTag, /\bjustify-content-end\b/);
    assert.match(headerActionsTag, /\bflex-nowrap\b/);
    assert.doesNotMatch(headerActionsTag, /\balign-self-start\b/);
});

test('buildPatientDocumentUploadTourSteps returns 5 ordered steps with dynamic limits and state', () => {
    const emptySteps = buildPatientDocumentUploadTourSteps({
        maxFileSizeMb: 5,
        quotaMb: 250,
        hasSelectedFile: false,
    });

    assert.equal(emptySteps.length, 5);
    assert.equal(emptySteps[0].popover.title, '¿Cómo subir un informe médico?');
    assert.equal(emptySteps[1].element, '#tour-upload-doc-file');
    assert.match(emptySteps[1].popover.description, /5 MB/);
    assert.match(emptySteps[1].popover.description, /250 MB/);
    assert.equal(emptySteps[2].element, '#tour-upload-doc-description');
    assert.equal(emptySteps[3].element, '#tour-upload-doc-date');
    assert.equal(emptySteps[4].element, '#tour-upload-doc-footer');

    const selectedSteps = buildPatientDocumentUploadTourSteps({
        maxFileSizeMb: 10,
        quotaMb: null,
        hasSelectedFile: true,
    });

    assert.equal(selectedSteps.length, 5);
    assert.match(selectedSteps[1].popover.description, /10 MB/);
    assert.match(selectedSteps[1].popover.description, /Ya tienes un archivo seleccionado/);
});

test('upload document sheet aligns icon-only tour button right beside description with modal guards and anchors', async () => {
    const source = await readFile(
        path.resolve('resources/js/pages/patient_documents/Index.vue'),
        'utf8',
    );

    const descriptionRow = source.match(
        /<div\s+class="docs-upload-description-row">([\s\S]*?)<\/div>\s*<\/SheetHeader>/,
    );
    assert.ok(descriptionRow, 'Expected .docs-upload-description-row inside SheetHeader');

    const descPos = descriptionRow[1].indexOf('<SheetDescription');
    const tourBtnPos = descriptionRow[1].indexOf('id="tour-upload-doc-help-btn"');
    assert.ok(
        descPos >= 0 && tourBtnPos > descPos,
        'Expected upload tour button immediately to the right of SheetDescription',
    );

    const tourBtn = descriptionRow[1].match(
        /<button\b[^>]*id="tour-upload-doc-help-btn"[^>]*>([\s\S]*?)<\/button>/,
    );
    assert.ok(tourBtn, 'Expected #tour-upload-doc-help-btn markup');
    assert.match(tourBtn[1], /<HelpCircle\b/);
    assert.equal(
        tourBtn[1].replace(/<[^>]+>/g, '').trim(),
        '',
        'Expected upload tour button to be icon-only with no visible text',
    );

    const descRowCss = source.match(/\.docs-upload-description-row\s*\{([\s\S]*?)\}/);
    assert.ok(descRowCss, 'Expected .docs-upload-description-row CSS rule');
    assert.match(descRowCss[1], /display:\s*flex;/);
    assert.match(descRowCss[1], /align-items:\s*center;/);
    assert.match(descRowCss[1], /justify-content:\s*space-between;/);

    const expectedAnchorIds = [
        'tour-upload-doc-file',
        'tour-upload-doc-description',
        'tour-upload-doc-date',
        'tour-upload-doc-footer',
    ];

    for (const id of expectedAnchorIds) {
        assert.match(source, new RegExp(`id="${id}"`), `Missing anchor #${id}`);
    }

    assert.match(source, /@pointer-down-outside="handleUploadSheetOutsideEvent"/);
    assert.match(source, /@focus-outside="handleUploadSheetOutsideEvent"/);
    assert.match(source, /@interact-outside="handleUploadSheetOutsideEvent"/);
    assert.match(source, /@escape-key-down="handleUploadSheetEscapeKeyDown"/);
});
