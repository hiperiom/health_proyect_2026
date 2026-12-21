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
    cacheDir: path.resolve('node_modules/.vite-test-doctor-directory'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const { default: DoctorDirectoryPage } = await server.ssrLoadModule(
    '/resources/js/pages/doctor_directory/Index.vue',
);

async function renderDoctorDirectory(overrides = {}) {
    const result = await createInertiaApp({
        page: {
            component: 'doctor_directory/Index',
            props: {
                directoryLevel: 'doctors',
                healthCenters: [],
                branches: [],
                specialties: [],
                selectedHealthCenter: {
                    id: 1,
                    name: 'Centro Médico Norte',
                    center_type: 'clinica',
                    center_type_label: 'Clínica',
                    phone: null,
                    description: null,
                    google_maps_url: null,
                    image: null,
                    branches_count: 1,
                    specialties_count: 1,
                    has_available_agenda: true,
                },
                selectedBranch: {
                    id: 2,
                    health_center_id: 1,
                    health_center_name: 'Centro Médico Norte',
                    name: 'Sede Principal',
                    code: 'P01',
                    description: null,
                    google_maps_url: null,
                    image: null,
                    specialties_count: 1,
                    doctors_count: 1,
                    has_available_agenda: true,
                },
                selectedSpecialty: {
                    id: 3,
                    name: 'Cardiología',
                    description: null,
                    image: null,
                    parent_id: null,
                    parent_name: null,
                    doctors_count: 1,
                    has_available_agenda: true,
                    modalities: ['Presencial', 'Videollamada'],
                },
                autoSkippedLevels: {
                    centers: false,
                    branches: false,
                    specialties: false,
                },
                items: {
                    data: [],
                    current_page: 1,
                    last_page: 1,
                    per_page: 9,
                    total: 0,
                    from: null,
                    to: null,
                },
                canCreateAppointment: true,
                filters: {
                    health_center_id: 1,
                    ambulatory_id: 2,
                    medical_specialty_id: 3,
                    doctor_id: null,
                    search: '',
                    availability: 'all',
                    shift: 'all',
                    modality: 'all',
                    min_rating: 0,
                    per_page: 9,
                },
                filterOptions: {
                    shifts: [
                        { value: 'morning', label: 'Mañana (8:00 AM - 12:00 PM)' },
                        { value: 'afternoon', label: 'Tarde (1:00 PM - 5:00 PM)' },
                    ],
                    modalities: [
                        { value: 'in_person', label: 'Presencial', shortLabel: 'Presencial' },
                        { value: 'video', label: 'Videollamada', shortLabel: 'Videollamada' },
                    ],
                },
                ...overrides,
            },
            url: '/doctor-directory?health_center_id=1&ambulatory_id=2&medical_specialty_id=3',
            version: null,
        },
        resolve: () => DoctorDirectoryPage,
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    return result.body;
}

test('doctor directory renders Filters dropdown button instead of inline selects on doctors level', async () => {
    const html = await renderDoctorDirectory();

    assert.match(html, /id="doctor-directory-filters-btn"/);
    assert.match(html, /Filtros/);
    assert.doesNotMatch(html, /id="doctor-directory-availability-filter"/);
    assert.doesNotMatch(html, /id="doctor-directory-shift-filter"/);
    assert.doesNotMatch(html, /id="doctor-directory-modality-filter"/);
    assert.doesNotMatch(html, /id="doctor-directory-rating-filter"/);
});

test('doctor directory displays active filter badge and removable chips when filters are active', async () => {
    const html = await renderDoctorDirectory({
        filters: {
            health_center_id: 1,
            ambulatory_id: 2,
            medical_specialty_id: 3,
            doctor_id: null,
            search: '',
            availability: 'available',
            shift: 'morning',
            modality: 'video',
            min_rating: 4,
            per_page: 9,
        },
    });

    assert.match(html, /aria-label="Filtros \(4 activos\)"/);
    assert.match(html, /dir-filter-count/);
    assert.match(html, /Disponibilidad: Solo disponibles/);
    assert.match(html, /Turno: Mañana \(8:00 AM - 12:00 PM\)/);
    assert.match(html, /Modalidad: Videollamada/);
    assert.match(html, /Valoración: 4\.0\+ estrellas/);
});

test('doctor directory hides Filters dropdown button on non-doctors levels', async () => {
    const html = await renderDoctorDirectory({
        directoryLevel: 'centers',
        selectedHealthCenter: null,
        selectedBranch: null,
        selectedSpecialty: null,
        items: null,
    });

    assert.doesNotMatch(html, /id="doctor-directory-filters-btn"/);
});

test('doctor directory defines unscoped dropdown menu styles and responsive 3/4 column grid', async () => {
    const source = await readFile(
        path.resolve('resources/js/pages/doctor_directory/Index.vue'),
        'utf8',
    );

    const unscopedStyle = source.match(/<style>([\s\S]*?)<\/style>/);
    assert.ok(unscopedStyle, 'Expected unscoped <style> block for portaled dropdown');
    assert.match(unscopedStyle[1], /\.dir-filter-menu\s*\{/);

    assert.match(
        source,
        /@media\s*\(min-width:\s*992px\)\s*\{\s*\.dir-grid\s*\{\s*grid-template-columns:\s*repeat\(3,\s*minmax\(0,\s*1fr\)\);/,
    );
    assert.match(
        source,
        /@media\s*\(min-width:\s*1200px\)\s*\{\s*\.dir-grid\s*\{\s*grid-template-columns:\s*repeat\(4,\s*minmax\(0,\s*1fr\)\);/,
    );
});
