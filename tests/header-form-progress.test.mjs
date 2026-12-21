import assert from 'node:assert/strict';
import path from 'node:path';
import { after, beforeEach, test } from 'node:test';
import { createInertiaApp } from '@inertiajs/vue3';
import vue from '@vitejs/plugin-vue';
import { renderToString } from '@vue/server-renderer';
import { createServer } from 'vite';
import { createSSRApp, defineComponent, h } from 'vue';

const server = await createServer({
    configFile: false,
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    server: { middlewareMode: true },
    appType: 'custom',
});

after(() => server.close());

const {
    calculateFormProgressPercentage,
    resetFormProgress,
    resolveFormProgressStage,
    useRegisterFormProgress,
} = await server.ssrLoadModule('/resources/js/composables/useFormProgress.ts');

const { default: Header } = await server.ssrLoadModule(
    '/resources/js/components/Header.vue',
);
const { default: SidebarProvider } = await server.ssrLoadModule(
    '/resources/js/components/ui/sidebar/SidebarProvider.vue',
);
const { default: NewAppointmentPage } = await server.ssrLoadModule(
    '/resources/js/pages/new_appointment/Index.vue',
);
const { default: AppSidebarLayout } = await server.ssrLoadModule(
    '/resources/js/layouts/app/AppSidebarLayout.vue',
);

beforeEach(() => {
    resetFormProgress();
});

async function renderWithHeader(innerComponent, pageProps = {}, componentName = 'Dashboard') {
    const Wrapper = defineComponent({
        setup() {
            return () =>
                h(SidebarProvider, null, () => [
                    innerComponent ? h(innerComponent, pageProps) : null,
                    h(Header, {
                        breadcrumbs: [{ title: 'Panel Principal', href: '/dashboard' }],
                    }),
                ]);
        },
    });

    const result = await createInertiaApp({
        page: {
            component: componentName,
            props: {
                auth: {
                    user: { name: 'Ana Test', email: 'ana@example.test' },
                    activeRole: { name: 'Paciente', slug: 'patient' },
                    moduleDisplayNames: {},
                },
                ...pageProps,
            },
            url: '/dashboard',
            version: null,
        },
        resolve: () => Wrapper,
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    return result.body;
}

test('calculateFormProgressPercentage handles ratios, rounding, and clamping', () => {
    assert.equal(calculateFormProgressPercentage(0, 0), 0);
    assert.equal(calculateFormProgressPercentage(2, 0), 0);
    assert.equal(calculateFormProgressPercentage(-3, 5), 0);
    assert.equal(calculateFormProgressPercentage(1, 3), 33);
    assert.equal(calculateFormProgressPercentage(2, 3), 67);
    assert.equal(calculateFormProgressPercentage(3, 5), 60);
    assert.equal(calculateFormProgressPercentage(8, 5), 100);
});

test('resolveFormProgressStage maps thresholds cleanly', () => {
    assert.equal(resolveFormProgressStage(0, 0), 'empty');
    assert.equal(resolveFormProgressStage(0, 5), 'empty');
    assert.equal(resolveFormProgressStage(1, 5), 'initial');
    assert.equal(resolveFormProgressStage(39, 5), 'initial');
    assert.equal(resolveFormProgressStage(40, 5), 'progress');
    assert.equal(resolveFormProgressStage(99, 5), 'progress');
    assert.equal(resolveFormProgressStage(100, 5), 'complete');
});

test('Header hides form progress bar when no form is registered', async () => {
    const html = await renderWithHeader(null);

    assert.doesNotMatch(html, /role="progressbar"/);
    assert.doesNotMatch(html, /app-header-progress-track/);
    assert.doesNotMatch(html, /app-header-progress-pill/);
});

test('Header renders empty, initial, progress, and complete states underneath app-header-bar', async () => {
    const cases = [
        { completed: 0, total: 5, percentage: 0, stage: 'empty' },
        { completed: 1, total: 5, percentage: 20, stage: 'initial' },
        { completed: 3, total: 5, percentage: 60, stage: 'progress' },
        { completed: 5, total: 5, percentage: 100, stage: 'complete' },
    ];

    for (const scenario of cases) {
        resetFormProgress();

        const RegisteredForm = defineComponent({
            setup() {
                useRegisterFormProgress(() => ({
                    completed: scenario.completed,
                    total: scenario.total,
                    label: 'Formulario de prueba',
                }));

                return () => h('div', 'Contenido');
            },
        });

        const html = await renderWithHeader(RegisteredForm);

        assert.match(html, /class="app-header-progress-track"/);
        assert.match(html, /role="progressbar"/);
        assert.match(html, /aria-label="Formulario de prueba"/);
        assert.match(html, new RegExp(`aria-valuenow="${scenario.percentage}"`));
        assert.match(html, new RegExp(`data-stage="${scenario.stage}"`));
        assert.match(
            html,
            new RegExp(
                `class="(?=[^"]*\\bapp-header-progress-fill\\b)(?=[^"]*\\bis-${scenario.stage}\\b)[^"]*"`,
            ),
        );
        assert.match(
            html,
            new RegExp(
                `class="(?=[^"]*\\bapp-header-progress-pill\\b)(?=[^"]*\\bclinic-tabular\\b)(?=[^"]*\\bis-${scenario.stage}\\b)[^"]*"`,
            ),
        );
        assert.match(
            html,
            new RegExp(`${scenario.completed}/${scenario.total}`),
        );
        assert.match(html, new RegExp(`${scenario.percentage}%`));
    }
});

test('Header reflects required step progress from new_appointment wizard', async () => {
    const html = await renderWithHeader(
        NewAppointmentPage,
        {
            healthCenters: [
                {
                    id: 1,
                    name: 'Centro Salud Test',
                    subtitle: 'Clínica',
                    description: null,
                    image: null,
                    branches_count: 1,
                },
            ],
            branches: [
                {
                    id: 10,
                    health_center_id: 1,
                    health_center_name: 'Centro Salud Test',
                    name: 'Sede Central',
                    subtitle: 'Sucursal',
                    image: null,
                    specialty_ids: [100],
                    doctor_ids: [],
                },
            ],
            specialties: [
                {
                    id: 100,
                    name: 'Cardiología',
                    subtitle: 'Corazón',
                    icon: 'heart',
                    tone: 'rose',
                    ambulatory_ids: [10],
                    consultation_reasons: ['Control de presión arterial'],
                },
            ],
            doctors: [],
            consultationReasons: [],
            featuredReasons: [],
            today: '2026-12-12',
            canCreate: true,
            initialSelection: {
                health_center_id: 1,
                ambulatory_id: 10,
                medical_specialty_id: 100,
                doctor_id: null,
                appointment_modality: 'in_person',
            },
        },
        'new_appointment/Index',
    );

    assert.match(html, /aria-label="Avance de nueva cita"/);
    assert.match(html, /aria-valuenow="25"/);
    assert.match(html, /data-stage="initial"/);
    assert.match(html, /1\/4/);
    assert.match(html, /25%/);
});

test('AppSidebarLayout uses clinic-overflow-x-clip instead of overflow-x-hidden so sticky header and footer stay pinned', async () => {
    const LayoutDemo = defineComponent({
        setup() {
            return () =>
                h(
                    AppSidebarLayout,
                    {
                        breadcrumbs: [
                            { title: 'Panel Principal', href: '/dashboard' },
                        ],
                    },
                    () => h('div', 'Contenido'),
                );
        },
    });

    const result = await createInertiaApp({
        page: {
            component: 'Dashboard',
            props: {
                sidebarOpen: true,
                auth: {
                    user: {
                        id: 1,
                        name: 'Ana Test',
                        email: 'ana@example.test',
                        role: 'patient',
                        roleName: 'Paciente',
                        permissions: [],
                    },
                    roles: [],
                    activeRole: {
                        id: 1,
                        name: 'Paciente',
                        slug: 'patient',
                    },
                    hasMultipleRoles: false,
                    isSuperuser: false,
                    accessibleModules: [],
                    moduleDisplayNames: {},
                },
            },
            url: '/dashboard',
            version: null,
        },
        resolve: () => LayoutDemo,
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    assert.match(result.body, /data-slot="sidebar-inset"[^>]*clinic-overflow-x-clip/);
    assert.doesNotMatch(result.body, /data-slot="sidebar-inset"[^>]*overflow-x-hidden/);
});

test('Header does not render search input or mobile search button on patient dashboard', async () => {
    const html = await renderWithHeader(null, {}, 'patient_dashboard/Index');

    assert.doesNotMatch(html, /id="patient-quick-search"/);
    assert.doesNotMatch(html, /patient-topbar-search/);
    assert.doesNotMatch(html, /Buscar médicos o citas/);
});
