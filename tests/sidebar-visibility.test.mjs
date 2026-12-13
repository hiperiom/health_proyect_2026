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
    cacheDir: path.resolve('node_modules/.vite-test-sidebar-visibility'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const {
    toSidebarSectionKey,
    getGroupVisibilityState,
    toggleItemVisibility,
    toggleChildVisibility,
    filterVisibleNavItems,
} = await server.ssrLoadModule('/resources/js/lib/sidebarVisibility.ts');

const { default: AppSidebar } = await server.ssrLoadModule(
    '/resources/js/components/AppSidebar.vue',
);
const { default: NavMain } = await server.ssrLoadModule(
    '/resources/js/components/NavMain.vue',
);
const { SidebarProvider } = await server.ssrLoadModule(
    '/resources/js/components/ui/sidebar/index.ts',
);
const { SIDEBAR_WIDTH, SIDEBAR_WIDTH_MOBILE } = await server.ssrLoadModule(
    '/resources/js/components/ui/sidebar/utils.ts',
);

const SAMPLE_ITEMS = [
    {
        title: 'Dashboard',
        visibilityKey: 'section:dashboard',
        items: [
            {
                title: 'Resumen Ejecutivo',
                href: '/dashboard',
                visibilityKey: 'item:dashboard-home',
            },
            {
                title: 'Indicadores Clínicos y Ocupación Hospitalaria Extendida',
                href: '/clinical-indicators',
                visibilityKey: 'stub:clinical-indicators',
            },
        ],
    },
    {
        title: 'Usuarios',
        href: '/users',
        visibilityKey: 'module:users',
    },
];

async function renderNavMain(navProps) {
    const result = await createInertiaApp({
        page: {
            component: 'TestNavMain',
            props: {},
            url: '/dashboard',
            version: null,
        },
        resolve: () => ({
            render: () =>
                h(SidebarProvider, null, {
                    default: () => h(NavMain, navProps),
                }),
        }),
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    return result.body;
}

test('toSidebarSectionKey normalizes accents and whitespace', () => {
    assert.equal(
        toSidebarSectionKey('Admisión y Recepción'),
        'section:admision-y-recepcion',
    );
    assert.equal(
        toSidebarSectionKey('Configuración y Seguridad'),
        'section:configuracion-y-seguridad',
    );
});

test('group and child visibility helpers maintain consistent state', () => {
    const group = SAMPLE_ITEMS[0];

    assert.equal(getGroupVisibilityState(group, []), 'checked');
    assert.equal(
        getGroupVisibilityState(group, ['item:dashboard-home']),
        'indeterminate',
    );
    assert.equal(
        getGroupVisibilityState(group, [
            'item:dashboard-home',
            'stub:clinical-indicators',
        ]),
        'unchecked',
    );
    assert.equal(
        getGroupVisibilityState(group, ['section:dashboard']),
        'unchecked',
    );

    const hiddenAll = toggleItemVisibility(group, []);
    assert.deepEqual(hiddenAll, [
        'item:dashboard-home',
        'section:dashboard',
        'stub:clinical-indicators',
    ]);

    const restoredAll = toggleItemVisibility(group, hiddenAll);
    assert.deepEqual(restoredAll, []);

    const oneChildHidden = toggleChildVisibility(
        group,
        group.items[0],
        [],
    );
    assert.deepEqual(oneChildHidden, ['item:dashboard-home']);

    const bothChildrenHidden = toggleChildVisibility(
        group,
        group.items[1],
        oneChildHidden,
    );
    assert.deepEqual(bothChildrenHidden, [
        'item:dashboard-home',
        'section:dashboard',
        'stub:clinical-indicators',
    ]);

    const restoredOneChild = toggleChildVisibility(
        group,
        group.items[0],
        bothChildrenHidden,
    );
    assert.deepEqual(restoredOneChild, ['stub:clinical-indicators']);
});

test('filterVisibleNavItems hides unchecked options in normal mode and keeps all in edit mode', () => {
    const filteredNormal = filterVisibleNavItems(
        SAMPLE_ITEMS,
        ['item:dashboard-home', 'module:users'],
        false,
    );
    assert.equal(filteredNormal.length, 1);
    assert.equal(filteredNormal[0].items?.length, 1);
    assert.equal(
        filteredNormal[0].items?.[0].visibilityKey,
        'stub:clinical-indicators',
    );

    const filteredEditing = filterVisibleNavItems(
        SAMPLE_ITEMS,
        ['item:dashboard-home', 'module:users'],
        true,
    );
    assert.equal(filteredEditing.length, 2);
    assert.equal(filteredEditing[0].items?.length, 2);
});

test('NavMain shows visibility toggle button only for superuser and renders left-side checkboxes in edit mode', async () => {
    const nonSuperHtml = await renderNavMain({
        items: SAMPLE_ITEMS,
        canEditVisibility: false,
        isEditingVisibility: false,
        hiddenKeys: [],
    });
    assert.doesNotMatch(nonSuperHtml, /id="sidebar-visibility-toggle-btn"/);
    assert.doesNotMatch(nonSuperHtml, /clinic-sidebar-marquee/);
    assert.equal(SIDEBAR_WIDTH, '20rem');
    assert.equal(SIDEBAR_WIDTH_MOBILE, '20rem');

    const superEditHtml = await renderNavMain({
        items: SAMPLE_ITEMS,
        canEditVisibility: true,
        isEditingVisibility: true,
        hiddenKeys: ['module:users'],
    });
    assert.match(superEditHtml, /id="sidebar-visibility-toggle-btn"/);
    assert.match(superEditHtml, /id="sidebar-visibility-banner"/);
    assert.match(superEditHtml, /Mostrar sección Dashboard/);
    assert.match(superEditHtml, /Mostrar Usuarios/);
    assert.match(superEditHtml, /is-hidden-preview/);

    // Verify checkbox appears to the left of the option label inside the row
    const usersCheckPos = superEditHtml.indexOf('aria-label="Mostrar Usuarios"');
    const usersLabelPos = superEditHtml.indexOf('Usuarios', usersCheckPos + 25);
    assert.ok(usersCheckPos >= 0 && usersLabelPos > usersCheckPos);
});

async function renderAppSidebar({ isSuperuser, accessibleModules, url }) {
    const result = await createInertiaApp({
        page: {
            component: 'TestAppSidebar',
            props: {
                auth: {
                    user: {
                        id: 1,
                        name: isSuperuser ? 'Superusuario' : 'Doctor',
                        email: isSuperuser
                            ? 'superusuario@test.com'
                            : 'doctor@test.com',
                        role: isSuperuser ? 'superusuario' : 'doctor',
                        roleName: isSuperuser ? 'Superusuario' : 'Doctor',
                        permissions: [],
                    },
                    roles: [],
                    activeRole: {
                        id: 1,
                        name: isSuperuser ? 'Superusuario' : 'Doctor',
                        slug: isSuperuser ? 'superusuario' : 'doctor',
                    },
                    activeFacility: null,
                    hasFacilities: false,
                    hasMultipleRoles: false,
                    isSuperuser,
                    accessibleModules,
                    moduleDisplayNames: {
                        'appointment-organizer': 'Organizador de Citas',
                        'non-working-days': 'Calendario de Días No Laborables',
                        'preconsultation-triage': 'Triaje Preconsulta',
                        'interactive-anatomy': 'Anatomía Interactiva',
                        'patient-evolution': 'Evolución del Paciente',
                        'patient-tracking': 'Seguimiento de Pacientes',
                        'general-search': 'Buscador General',
                        'medical-consultation': 'Consulta Médica',
                    },
                },
                sidebarHiddenItems: [],
            },
            url,
            version: null,
        },
        resolve: () => ({
            render: () =>
                h(SidebarProvider, null, {
                    default: () => h(AppSidebar),
                }),
        }),
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    return result.body;
}

test('AppSidebar places patient-tracking, general-search, and medical-consultation under EXPERIMENTALES only for superuser', async () => {
    const superModules = [
        'appointment-organizer',
        'preconsultation-triage',
        'interactive-anatomy',
        'patient-evolution',
        'patient-tracking',
        'general-search',
        'medical-consultation',
    ];

    const experimentalOpenHtml = await renderAppSidebar({
        isSuperuser: true,
        accessibleModules: superModules,
        url: '/patient-tracking',
    });

    const expPos = experimentalOpenHtml.indexOf('EXPERIMENTALES');
    assert.ok(expPos >= 0);

    const experimentalSegment = experimentalOpenHtml.slice(expPos);
    assert.match(experimentalSegment, /href="\/patient-tracking"/);
    assert.match(experimentalSegment, /Seguimiento de Pacientes/);
    assert.match(experimentalSegment, /href="\/general-search"/);
    assert.match(experimentalSegment, /Buscador General/);
    assert.match(experimentalSegment, /href="\/medical-consultation"/);
    assert.match(experimentalSegment, /Consulta Médica/);

    const admissionOpenHtml = await renderAppSidebar({
        isSuperuser: true,
        accessibleModules: superModules,
        url: '/appointment-organizer',
    });
    assert.match(admissionOpenHtml, /href="\/appointment-organizer"/);
    assert.doesNotMatch(admissionOpenHtml, /href="\/patient-tracking"/);
    assert.doesNotMatch(admissionOpenHtml, /href="\/general-search"/);

    const clinicalOpenHtml = await renderAppSidebar({
        isSuperuser: true,
        accessibleModules: superModules,
        url: '/preconsultation-triage',
    });
    assert.match(clinicalOpenHtml, /href="\/preconsultation-triage"/);
    assert.doesNotMatch(clinicalOpenHtml, /href="\/medical-consultation"/);

    const nonSuperHtml = await renderAppSidebar({
        isSuperuser: false,
        accessibleModules: [
            'appointment-organizer',
            'patient-tracking',
            'general-search',
            'medical-consultation',
        ],
        url: '/patient-tracking',
    });
    assert.doesNotMatch(nonSuperHtml, /EXPERIMENTALES/);
    assert.doesNotMatch(nonSuperHtml, /href="\/patient-tracking"/);
    assert.doesNotMatch(nonSuperHtml, /href="\/general-search"/);
    assert.doesNotMatch(nonSuperHtml, /href="\/medical-consultation"/);
});

test('AppSidebar places non-working-days under Configuración y Seguridad only when accessible', async () => {
    const withAccessHtml = await renderAppSidebar({
        isSuperuser: false,
        accessibleModules: ['non-working-days', 'system-parameters'],
        url: '/non-working-days',
    });

    const configPos = withAccessHtml.indexOf('Configuración y Seguridad');
    assert.ok(configPos >= 0);

    const configSegment = withAccessHtml.slice(configPos);
    assert.match(configSegment, /href="\/non-working-days"/);
    assert.match(configSegment, /Calendario de Días No Laborables/);

    const withoutAccessHtml = await renderAppSidebar({
        isSuperuser: false,
        accessibleModules: ['appointment-organizer'],
        url: '/appointment-organizer',
    });
    assert.doesNotMatch(withoutAccessHtml, /href="\/non-working-days"/);
    assert.doesNotMatch(withoutAccessHtml, /Configuración y Seguridad/);
});
