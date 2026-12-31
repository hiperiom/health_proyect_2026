import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { after, test } from 'node:test';
import vue from '@vitejs/plugin-vue';
import { renderToString } from '@vue/server-renderer';
import { createServer } from 'vite';
import { createSSRApp, h } from 'vue';

const server = await createServer({
    configFile: false,
    cacheDir: path.resolve('node_modules/.vite-test-mobile-phase3'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const { default: MobileFiltersSheet } = await server.ssrLoadModule(
    '/resources/js/components/MobileFiltersSheet.vue',
);
const { default: UserTable } = await server.ssrLoadModule(
    '/resources/js/components/UserTable.vue',
);
const { default: DoctorTable } = await server.ssrLoadModule(
    '/resources/js/components/doctors/DoctorTable.vue',
);
const { default: NurseTable } = await server.ssrLoadModule(
    '/resources/js/components/nurses/NurseTable.vue',
);
const { default: AssistanceStaffTable } = await server.ssrLoadModule(
    '/resources/js/components/assistance_staff/AssistanceStaffTable.vue',
);

test('clinic-bs5.css defines reusable mobile record card and filter badge primitives', () => {
    const css = fs.readFileSync(
        path.resolve('resources/css/clinic-bs5.css'),
        'utf8',
    );

    assert.match(css, /\.clinic-mobile-card-list\s*\{/);
    assert.match(css, /\.clinic-mobile-record-card\s*\{/);
    assert.match(css, /\.clinic-mobile-record-header\s*\{/);
    assert.match(css, /\.clinic-mobile-record-meta\s*\{/);
    assert.match(css, /\.clinic-mobile-record-footer\s*\{/);
    assert.match(css, /\.clinic-mobile-filter-badge\s*\{/);
    assert.match(css, /@media\s*\(prefers-reduced-motion:\s*reduce\)[\s\S]*?\.clinic-mobile-record-card/);
});

test('MobileFiltersSheet uses BS5 native classes and displays active filter badge', async () => {
    const source = fs.readFileSync(
        path.resolve('resources/js/components/MobileFiltersSheet.vue'),
        'utf8',
    );
    const templateMatch = source.match(/<template>[\s\S]*<\/template>/);
    const template = templateMatch ? templateMatch[0] : source;
    assert.doesNotMatch(
        template,
        /(?<![\w-])(?:flex-col|space-y-\d|bg-card|text-muted-foreground|items-center|justify-between|text-sm|text-xs)(?![\w-])/,
    );

    const html = await renderToString(
        createSSRApp({
            render: () =>
                h(MobileFiltersSheet, {
                    title: 'Filtrar',
                    activeCount: 3,
                }),
        }),
    );

    assert.match(html, /clinic-mobile-filter-trigger/);
    assert.match(html, /clinic-mobile-filter-badge/);
    assert.match(html, />\s*3\s*</);
    assert.match(html, /d-inline-flex d-md-none/);
});

test('Bloque A Table components render mobile cards alongside desktop tables and loading skeletons', async () => {
    const userHtml = await renderToString(
        createSSRApp({
            render: () =>
                h(UserTable, {
                    perPage: '10',
                    items: {
                        data: [
                            {
                                id: 1,
                                name: 'Ana Gómez',
                                email: 'ana@test.com',
                                status: 'active',
                                statusLabel: 'Activo',
                                roles: [{ slug: 'doctor', name: 'Doctor' }],
                                profileCompletion: 80,
                                missingFields: [],
                            },
                        ],
                        current_page: 1,
                        last_page: 1,
                        per_page: 10,
                        total: 1,
                        from: 1,
                        to: 1,
                    },
                }),
        }),
    );
    assert.match(userHtml, /clinic-mobile-card-list d-md-none/);
    assert.match(userHtml, /crud-table-card d-none d-md-block/);
    assert.match(userHtml, /clinic-mobile-record-card is-tappable/);
    assert.match(userHtml, /Ana Gómez/);

    const doctorHtml = await renderToString(
        createSSRApp({
            render: () =>
                h(DoctorTable, {
                    perPage: '10',
                    items: {
                        data: [
                            {
                                id: 2,
                                name: 'Dr. Luis Vera',
                                email: 'luis@test.com',
                                isActive: true,
                                specialties: [{ id: 1, name: 'Cardiología' }],
                                titlesCount: 1,
                            },
                        ],
                        current_page: 1,
                        last_page: 1,
                        per_page: 10,
                        total: 1,
                        from: 1,
                        to: 1,
                    },
                }),
        }),
    );
    assert.match(doctorHtml, /clinic-mobile-card-list d-md-none/);
    assert.match(doctorHtml, /crud-table-card d-none d-md-block/);
    assert.match(doctorHtml, /Dr\. Luis Vera/);

    const nurseLoadingHtml = await renderToString(
        createSSRApp({
            render: () =>
                h(NurseTable, {
                    perPage: '10',
                    loading: true,
                    items: {
                        data: [],
                        current_page: 1,
                        last_page: 1,
                        per_page: 10,
                        total: 0,
                        from: null,
                        to: null,
                    },
                }),
        }),
    );
    assert.match(nurseLoadingHtml, /clinic-skeleton/);
    assert.match(nurseLoadingHtml, /clinic-mobile-card-list d-md-none/);

    const staffHtml = await renderToString(
        createSSRApp({
            render: () =>
                h(AssistanceStaffTable, {
                    perPage: '10',
                    items: {
                        data: [
                            {
                                id: 3,
                                name: 'Carlos Paz',
                                email: 'carlos@test.com',
                                isActive: true,
                                employeeCode: 'PA-01',
                                positionLabel: 'Admisión',
                                serviceAreaLabel: 'Recepción',
                                shiftLabel: 'Matutino',
                                hasBiosecurityTraining: true,
                            },
                        ],
                        current_page: 1,
                        last_page: 1,
                        per_page: 10,
                        total: 1,
                        from: 1,
                        to: 1,
                    },
                }),
        }),
    );
    assert.match(staffHtml, /clinic-mobile-card-list d-md-none/);
    assert.match(staffHtml, /PA-01/);
});

test('Bloque B clinical modules and nurses/staff indexes implement mobile cards, filter sheets, and fluid skeletons', () => {
    const nursesPage = fs.readFileSync(
        path.resolve('resources/js/pages/nurses/Index.vue'),
        'utf8',
    );
    assert.match(nursesPage, /MobileFiltersSheet/);

    const staffPage = fs.readFileSync(
        path.resolve('resources/js/pages/assistance_staff/Index.vue'),
        'utf8',
    );
    assert.match(staffPage, /MobileFiltersSheet/);

    const emgPage = fs.readFileSync(
        path.resolve('resources/js/pages/emergency_care/Index.vue'),
        'utf8',
    );
    assert.match(emgPage, /MobileFiltersSheet/);
    assert.match(emgPage, /clinic-mobile-card-list d-md-none/);
    assert.match(emgPage, /table-responsive d-none d-md-block/);

    const mrPage = fs.readFileSync(
        path.resolve('resources/js/pages/medical_records/Index.vue'),
        'utf8',
    );
    assert.match(mrPage, /clinic-mobile-card-list d-md-none/);
    assert.match(mrPage, /:columns="skeletonColumns"/);

    const consultPage = fs.readFileSync(
        path.resolve('resources/js/pages/medical_consultation/Index.vue'),
        'utf8',
    );
    assert.match(consultPage, /clinic-mobile-card-list d-md-none/);

    const triagePage = fs.readFileSync(
        path.resolve('resources/js/pages/preconsultation_triage/Index.vue'),
        'utf8',
    );
    assert.match(triagePage, /v-show="!collapsed\.vitals" class="overflow-x-hidden"/);

    const trackingPage = fs.readFileSync(
        path.resolve('resources/js/pages/patient_tracking/Index.vue'),
        'utf8',
    );
    assert.doesNotMatch(trackingPage, /w-80 animate-pulse/);
});
