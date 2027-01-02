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
    filterVisibleNavGroups,
} = await server.ssrLoadModule('/resources/js/lib/sidebarVisibility.ts');

const { resolveSidebarGroups } = await server.ssrLoadModule(
    '/resources/js/config/sidebarMenus.ts',
);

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
    assert.match(superEditHtml, /clinic-sidebar-vis-bar/);
    assert.match(superEditHtml, /Visibilidad del menú/);
    assert.match(superEditHtml, /id="sidebar-visibility-toggle-btn"/);
    assert.match(superEditHtml, /id="sidebar-visibility-banner"/);
    // Visibility toggle bar sits before the section label header so both never compete horizontally
    assert.ok(
        superEditHtml.indexOf('id="sidebar-visibility-toggle-btn"') <
            superEditHtml.indexOf('clinic-sidebar-group-header'),
        'Expected visibility toggle button in dedicated bar above group header',
    );
    assert.match(superEditHtml, /Mostrar sección Dashboard/);
    assert.match(superEditHtml, /Mostrar Usuarios/);
    assert.match(superEditHtml, /is-hidden-preview/);

    // Verify checkbox appears to the left of the option label inside the row
    const usersCheckPos = superEditHtml.indexOf('aria-label="Mostrar Usuarios"');
    const usersLabelPos = superEditHtml.indexOf('Usuarios', usersCheckPos + 25);
    assert.ok(usersCheckPos >= 0 && usersLabelPos > usersCheckPos);
});

async function renderAppSidebar({
    isSuperuser,
    roleSlug = null,
    homeUrl = null,
    accessibleModules,
    url,
    patientNavCounts = null,
    assistanceNavCounts = null,
    stageCounts = null,
    selectedDate = null,
    extraModuleDisplayNames = {},
    sidebarHiddenItems = [],
    sidebarRolePreviews = [],
}) {
    const resolvedRoleSlug =
        roleSlug ?? (isSuperuser ? 'superusuario' : 'doctor');
    const resolvedRoleName =
        resolvedRoleSlug === 'paciente'
            ? 'Paciente'
            : isSuperuser
              ? 'Superusuario'
              : 'Doctor';
    const resolvedHomeUrl =
        homeUrl ??
        (resolvedRoleSlug === 'paciente' && !isSuperuser
            ? '/patient-dashboard'
            : '/dashboard');

    const result = await createInertiaApp({
        page: {
            component: 'TestAppSidebar',
            props: {
                auth: {
                    user: {
                        id: 1,
                        name: resolvedRoleName,
                        email: `${resolvedRoleSlug}@test.com`,
                        role: resolvedRoleSlug,
                        roleName: resolvedRoleName,
                        permissions: [],
                    },
                    roles: [],
                    activeRole: {
                        id: 1,
                        name: resolvedRoleName,
                        slug: resolvedRoleSlug,
                    },
                    activeFacility: null,
                    hasFacilities: false,
                    hasMultipleRoles: false,
                    isSuperuser,
                    homeUrl: resolvedHomeUrl,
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
                        'doctor-directory': 'Directorio Médico',
                        'new-appointment': 'Nueva Cita',
                        'patient-dashboard': 'Dashboard Pacientes',
                        ...extraModuleDisplayNames,
                    },
                },
                sidebarHiddenItems,
                sidebarRolePreviews,
                patientNavCounts,
                assistanceNavCounts,
                stageCounts,
                selectedDate,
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
        url: '/dashboard/superusuario/patient-tracking',
    });

    const expPos = experimentalOpenHtml.indexOf('EXPERIMENTALES');
    assert.ok(expPos >= 0);

    const experimentalSegment = experimentalOpenHtml.slice(expPos);
    assert.match(experimentalSegment, /href="\/dashboard\/superusuario\/patient-tracking"/);
    assert.match(experimentalSegment, /Seguimiento de Pacientes/);
    assert.match(experimentalSegment, /href="\/dashboard\/superusuario\/general-search"/);
    assert.match(experimentalSegment, /Buscador General/);
    assert.match(experimentalSegment, /href="\/dashboard\/superusuario\/medical-consultation"/);
    assert.match(experimentalSegment, /Consulta Médica/);

    const admissionOpenHtml = await renderAppSidebar({
        isSuperuser: true,
        accessibleModules: superModules,
        url: '/dashboard/superusuario/appointment-organizer',
    });
    assert.match(admissionOpenHtml, /href="\/dashboard\/superusuario\/appointment-organizer"/);
    assert.doesNotMatch(admissionOpenHtml, /href="\/dashboard\/superusuario\/patient-tracking"/);
    assert.doesNotMatch(admissionOpenHtml, /href="\/dashboard\/superusuario\/general-search"/);

    const clinicalOpenHtml = await renderAppSidebar({
        isSuperuser: true,
        accessibleModules: superModules,
        url: '/dashboard/superusuario/preconsultation-triage',
    });
    assert.match(clinicalOpenHtml, /href="\/dashboard\/superusuario\/preconsultation-triage"/);
    assert.doesNotMatch(clinicalOpenHtml, /href="\/dashboard\/superusuario\/medical-consultation"/);

    const nonSuperHtml = await renderAppSidebar({
        isSuperuser: false,
        accessibleModules: [
            'appointment-organizer',
            'patient-tracking',
            'general-search',
            'medical-consultation',
        ],
        url: '/dashboard/doctor/patient-tracking',
    });
    const nonSuperMarkup = nonSuperHtml.replace(
        /<script[^>]*data-page="app"[^>]*>[\s\S]*?<\/script>/g,
        '',
    );
    assert.doesNotMatch(nonSuperMarkup, /EXPERIMENTALES/);
    assert.doesNotMatch(nonSuperMarkup, /patient-tracking"/);
    assert.doesNotMatch(nonSuperMarkup, /general-search"/);
    assert.doesNotMatch(nonSuperMarkup, /medical-consultation"/);
});

test('AppSidebar places non-working-days under Configuración y Seguridad only when accessible', async () => {
    const withAccessHtml = await renderAppSidebar({
        isSuperuser: false,
        accessibleModules: ['non-working-days', 'system-parameters'],
        url: '/dashboard/doctor/non-working-days',
    });

    const configPos = withAccessHtml.indexOf('Configuración y Seguridad');
    assert.ok(configPos >= 0);

    const configSegment = withAccessHtml.slice(configPos);
    assert.match(configSegment, /href="\/dashboard\/doctor\/non-working-days"/);
    assert.match(configSegment, /Calendario de Días No Laborables/);

    const withoutAccessHtml = await renderAppSidebar({
        isSuperuser: false,
        accessibleModules: ['appointment-organizer'],
        url: '/dashboard/doctor/appointment-organizer',
    });
    const withoutAccessMarkup = withoutAccessHtml.replace(
        /<script[^>]*data-page="app"[^>]*>[\s\S]*?<\/script>/g,
        '',
    );
    assert.doesNotMatch(withoutAccessMarkup, /non-working-days"/);
    assert.doesNotMatch(withoutAccessMarkup, /Configuración y Seguridad/);
});

test('AppSidebar places patient-promotions under Configuración y Seguridad and not EXPERIMENTALES', async () => {
    const superHtml = await renderAppSidebar({
        isSuperuser: true,
        accessibleModules: [
            'system-parameters',
            'patient-promotions',
            'interactive-anatomy',
        ],
        url: '/dashboard/superusuario/patient-promotions',
    });

    const configPos = superHtml.indexOf('Configuración y Seguridad');
    const expPos = superHtml.indexOf('EXPERIMENTALES');
    assert.ok(configPos >= 0);
    assert.ok(expPos > configPos);

    const configSegment = superHtml.slice(configPos, expPos);
    const expSegment = superHtml.slice(expPos);
    assert.match(
        configSegment,
        /href="\/dashboard\/superusuario\/patient-promotions"/,
    );
    assert.doesNotMatch(expSegment, /patient-promotions"/);

    const adminHtml = await renderAppSidebar({
        isSuperuser: false,
        roleSlug: 'administrador',
        accessibleModules: ['system-parameters', 'patient-promotions'],
        url: '/dashboard/administrador/patient-promotions',
        extraModuleDisplayNames: {
            'system-parameters': 'Parámetros del Sistema',
            'patient-promotions': 'Promociones y Ofertas',
        },
    });
    const adminConfigPos = adminHtml.indexOf('Configuración y Seguridad');
    assert.ok(adminConfigPos >= 0);
    const adminConfigSegment = adminHtml.slice(adminConfigPos);
    assert.match(
        adminConfigSegment,
        /href="\/dashboard\/administrador\/patient-promotions"/,
    );
    assert.match(adminConfigSegment, /Promociones y Ofertas/);
    const adminMarkup = adminHtml.replace(
        /<script[^>]*data-page="app"[^>]*>[\s\S]*?<\/script>/g,
        '',
    );
    assert.doesNotMatch(adminMarkup, /EXPERIMENTALES/);
});

test('Inicio is always first for every role and Resumen Ejecutivo is not duplicated', async () => {
    const superHtml = await renderAppSidebar({
        isSuperuser: true,
        accessibleModules: ['admin-dashboard', 'users'],
        url: '/dashboard',
    });
    const superHomePos = superHtml.indexOf('id="sidebar-home-link"');
    const superPlatformPos = superHtml.indexOf('Plataforma');
    assert.ok(superHomePos >= 0 && superPlatformPos > superHomePos);
    assert.match(superHtml, /href="\/dashboard"/);
    assert.doesNotMatch(superHtml, /Resumen Ejecutivo/);

    const doctorHtml = await renderAppSidebar({
        isSuperuser: false,
        roleSlug: 'doctor',
        accessibleModules: ['doctor-dashboard', 'appointment-organizer'],
        url: '/dashboard',
    });
    const doctorHomePos = doctorHtml.indexOf('id="sidebar-home-link"');
    const doctorPlatformPos = doctorHtml.indexOf('Plataforma');
    assert.ok(doctorHomePos >= 0 && doctorPlatformPos > doctorHomePos);
    assert.doesNotMatch(doctorHtml, /Resumen Ejecutivo/);

    const patientHtml = await renderAppSidebar({
        isSuperuser: false,
        roleSlug: 'paciente',
        accessibleModules: [
            'patient-dashboard',
            'new-appointment',
            'doctor-directory',
            'clinical-timeline',
        ],
        url: '/dashboard/paciente/patient-dashboard',
        patientNavCounts: { relativesCount: 2, documentsCount: 5 },
    });
    const patientHomePos = patientHtml.indexOf('id="patient-home-link-btn"');
    const medicalCarePos = patientHtml.indexOf('Atención Médica');
    const healthFamilyPos = patientHtml.indexOf('Mi Salud y Familia');
    assert.ok(
        patientHomePos >= 0 &&
            medicalCarePos > patientHomePos &&
            healthFamilyPos > medicalCarePos,
    );

    const newApptPos = patientHtml.indexOf('id="patient-new-appointment-link"');
    const directoryPos = patientHtml.indexOf('id="patient-doctor-directory-link"');
    const clinicalTimelinePos = patientHtml.indexOf(
        'id="patient-clinical-timeline-link-btn"',
    );
    const medicalHistoryPos = patientHtml.indexOf(
        'id="patient-medical-history-link-btn"',
    );
    const docsPos = patientHtml.indexOf('id="patient-documents-link-btn"');
    const relativesPos = patientHtml.indexOf('id="patient-relatives-link-btn"');
    assert.ok(
        newApptPos > medicalCarePos &&
            directoryPos > newApptPos &&
            clinicalTimelinePos > healthFamilyPos &&
            medicalHistoryPos > clinicalTimelinePos &&
            docsPos > medicalHistoryPos &&
            relativesPos > docsPos,
    );
    assert.match(patientHtml, /Agendar Cita/);
    assert.match(patientHtml, /Directorio Médico/);
    assert.doesNotMatch(patientHtml, /id="patient-home-care-link"/);
    assert.doesNotMatch(patientHtml, /Atención Domiciliaria/);
    assert.match(patientHtml, /Mi Historia Clínica/);
    assert.match(patientHtml, /Mis Antecedentes/);
    assert.match(patientHtml, /Mis Documentos/);
    assert.match(patientHtml, /Familiares/);
    assert.doesNotMatch(patientHtml, /Otros Módulos/);
    assert.doesNotMatch(patientHtml, /id="patient-family-tree-link"/);
    assert.doesNotMatch(patientHtml, /Árbol Familiar/);
    assert.match(patientHtml, /clinic-sidebar-item-badge[^>]*>\s*5\s*</);
    assert.match(patientHtml, /clinic-sidebar-item-badge[^>]*>\s*2\s*</);
    assert.doesNotMatch(patientHtml, /Resumen Ejecutivo/);
    assert.doesNotMatch(patientHtml, /Plataforma/);

    const patientWithoutTimelineHtml = await renderAppSidebar({
        isSuperuser: false,
        roleSlug: 'paciente',
        accessibleModules: ['patient-dashboard'],
        url: '/dashboard/paciente/patient-dashboard',
    });
    assert.doesNotMatch(
        patientWithoutTimelineHtml,
        /id="patient-clinical-timeline-link-btn"/,
    );
    assert.match(
        patientWithoutTimelineHtml,
        /id="patient-medical-history-link-btn"/,
    );

    const patientWithHiddenModuleKeyHtml = await renderAppSidebar({
        isSuperuser: false,
        roleSlug: 'paciente',
        accessibleModules: ['patient-dashboard', 'clinical-timeline'],
        sidebarHiddenItems: ['module:clinical-timeline'],
        url: '/dashboard/paciente/patient-dashboard',
    });
    assert.match(
        patientWithHiddenModuleKeyHtml,
        /id="patient-clinical-timeline-link-btn"/,
    );
});

test('patient sidebar activates only the matching nested route and never Inicio', async () => {
    const routes = [
        { url: '/dashboard/paciente/clinical-timeline', activeId: 'patient-clinical-timeline-link-btn' },
        { url: '/dashboard/paciente/patient-dashboard/medical-history', activeId: 'patient-medical-history-link-btn' },
        { url: '/dashboard/paciente/patient-dashboard/documents', activeId: 'patient-documents-link-btn' },
        { url: '/dashboard/paciente/patient-dashboard/home-care/42', activeId: 'patient-home-care-link' },
        { url: '/dashboard/paciente/patient-dashboard/family-tree', activeId: 'patient-relatives-link-btn' },
    ];

    for (const route of routes) {
        const html = await renderAppSidebar({
            isSuperuser: false,
            roleSlug: 'paciente',
            accessibleModules: [
                'patient-dashboard',
                'new-appointment',
                'doctor-directory',
                'clinical-timeline',
            ],
            url: route.url,
            patientNavCounts: {
                relativesCount: 1,
                documentsCount: 2,
                activeHomeCareCount: 1,
            },
        });

        const homeLink = html.match(/<a\b[^>]*id="patient-home-link-btn"[^>]*>/);
        const activeLink = html.match(
            new RegExp(`<a\\b[^>]*id="${route.activeId}"[^>]*>`),
        );
        assert.ok(homeLink && activeLink, `Expected links on ${route.url}`);
        assert.doesNotMatch(
            homeLink[0],
            /aria-current="page"/,
            `Inicio must not be active on ${route.url}`,
        );
        assert.match(activeLink[0], /aria-current="page"/);
        assert.match(activeLink[0], /data-active="true"/);
    }
});

test('patient sidebar respects module permissions and alwaysVisible protects Inicio', async () => {
    const limitedHtml = await renderAppSidebar({
        isSuperuser: false,
        roleSlug: 'paciente',
        accessibleModules: ['patient-dashboard'],
        url: '/dashboard/paciente/patient-dashboard',
    });
    assert.match(limitedHtml, /id="patient-home-link-btn"/);
    assert.doesNotMatch(limitedHtml, /id="patient-new-appointment-link"/);
    assert.doesNotMatch(limitedHtml, /id="patient-doctor-directory-link"/);
    assert.doesNotMatch(limitedHtml, /id="patient-home-care-link"/);

    const activeHomeCareHtml = await renderAppSidebar({
        isSuperuser: false,
        roleSlug: 'paciente',
        accessibleModules: ['patient-dashboard'],
        url: '/dashboard/paciente/patient-dashboard',
        patientNavCounts: {
            relativesCount: 0,
            documentsCount: 0,
            activeHomeCareCount: 1,
        },
    });
    assert.match(activeHomeCareHtml, /id="patient-home-care-link"/);
    assert.match(activeHomeCareHtml, /Atención Domiciliaria/);

    const groups = resolveSidebarGroups({
        roleSlug: 'paciente',
        isSuperuser: false,
        homeUrl: '/patient-dashboard',
        dashboardUrl: '/dashboard',
        visibleModules: ['patient-dashboard', 'new-appointment'],
        moduleDisplayNames: {},
        patientNavCounts: { relativesCount: 0, documentsCount: 0 },
    });

    const filtered = filterVisibleNavGroups(
        groups,
        ['item:home', 'item:patient-new-appointment'],
        false,
    );
    assert.equal(filtered[0].items[0].id, 'patient-home-link-btn');
    assert.equal(filtered[0].items[0].title, 'Inicio');
    const allIds = filtered.flatMap((g) => g.items.map((i) => i.id));
    assert.ok(!allIds.includes('patient-new-appointment-link'));
});

test('patient sidebar keeps Directorio Médico and Agendar Cita visible despite hidden HIS keys and legacy display names', async () => {
    const html = await renderAppSidebar({
        isSuperuser: false,
        roleSlug: 'paciente',
        accessibleModules: [
            'patient-dashboard',
            'new-appointment',
            'doctor-directory',
        ],
        url: '/dashboard/paciente/patient-dashboard',
        extraModuleDisplayNames: {
            'doctor-directory': 'Dashboard Directorio Red de Salud',
        },
        sidebarHiddenItems: [
            'module:doctor-directory',
            'module:new-appointment',
            'section:dashboard',
            'section:admision-y-recepcion',
        ],
    });

    const renderedMarkup = html.replace(
        /<script\b[^>]*data-page="app"[^>]*>[\s\S]*?<\/script>/,
        '',
    );

    assert.match(renderedMarkup, /id="patient-new-appointment-link"/);
    assert.match(renderedMarkup, /Agendar Cita/);
    assert.match(renderedMarkup, /id="patient-doctor-directory-link"/);
    assert.match(renderedMarkup, /Directorio Médico/);
    assert.doesNotMatch(renderedMarkup, /Dashboard Directorio Red de Salud/);
});

test('doctor sidebar renders Directorio Médico directly below Inicio without duplicating it in Dashboard', async () => {
    const doctorHtml = await renderAppSidebar({
        isSuperuser: false,
        roleSlug: 'doctor',
        accessibleModules: [
            'doctor-dashboard',
            'doctor-directory',
            'appointment-organizer',
        ],
        url: '/dashboard/doctor/doctor-directory',
    });

    const renderedMarkup = doctorHtml.replace(
        /<script\b[^>]*data-page="app"[^>]*>[\s\S]*?<\/script>/,
        '',
    );

    const homePos = renderedMarkup.indexOf('id="sidebar-home-link"');
    const directoryPos = renderedMarkup.indexOf('id="doctor-directory-link"');
    const platformPos = renderedMarkup.indexOf('Plataforma');

    assert.ok(
        homePos >= 0 && directoryPos > homePos && platformPos > directoryPos,
        'Expected #doctor-directory-link right after Inicio and before Plataforma',
    );
    assert.match(renderedMarkup, /href="\/dashboard\/doctor\/doctor-directory"/);
    assert.match(renderedMarkup, /Directorio Médico/);
    assert.equal(
        (renderedMarkup.match(/href="\/dashboard\/doctor\/doctor-directory"/g) ?? []).length,
        1,
    );

    const homeLink = renderedMarkup.match(
        /<a\b[^>]*id="sidebar-home-link"[^>]*>/,
    );
    const directoryLink = renderedMarkup.match(
        /<a\b[^>]*id="doctor-directory-link"[^>]*>/,
    );
    assert.ok(homeLink && directoryLink);
    assert.doesNotMatch(homeLink[0], /aria-current="page"/);
    assert.match(directoryLink[0], /aria-current="page"/);
    assert.match(directoryLink[0], /data-active="true"/);

    const doctorWithoutPermHtml = await renderAppSidebar({
        isSuperuser: false,
        roleSlug: 'doctor',
        accessibleModules: ['doctor-dashboard', 'appointment-organizer'],
        url: '/dashboard',
    });
    const withoutPermMarkup = doctorWithoutPermHtml.replace(
        /<script\b[^>]*data-page="app"[^>]*>[\s\S]*?<\/script>/,
        '',
    );
    assert.doesNotMatch(withoutPermMarkup, /id="doctor-directory-link"/);
    assert.doesNotMatch(withoutPermMarkup, /href="\/doctor-directory"/);
});

test('non-patient non-doctor HIS roles hide doctor-directory in sidebar while superuser keeps it under Dashboard', async () => {
    for (const roleSlug of ['administrador', 'enfermeria', 'asistencial']) {
        const html = await renderAppSidebar({
            isSuperuser: false,
            roleSlug,
            accessibleModules: ['admin-dashboard', 'doctor-directory'],
            url: '/dashboard',
        });
        const renderedMarkup = html.replace(
            /<script\b[^>]*data-page="app"[^>]*>[\s\S]*?<\/script>/,
            '',
        );

        assert.doesNotMatch(
            renderedMarkup,
            /id="doctor-directory-link"/,
            `${roleSlug} should not see top-level doctor-directory`,
        );
        assert.doesNotMatch(
            renderedMarkup,
            /href="\/doctor-directory"/,
            `${roleSlug} should not see doctor-directory link`,
        );
        assert.doesNotMatch(
            renderedMarkup,
            /Directorio Médico/,
            `${roleSlug} should not see Directorio Médico label`,
        );
    }

    const superHtml = await renderAppSidebar({
        isSuperuser: true,
        accessibleModules: ['admin-dashboard', 'doctor-directory'],
        url: '/dashboard/superusuario/doctor-directory',
    });
    const superMarkup = superHtml.replace(
        /<script\b[^>]*data-page="app"[^>]*>[\s\S]*?<\/script>/,
        '',
    );

    assert.doesNotMatch(superMarkup, /id="doctor-directory-link"/);
    const dashboardPos = superMarkup.indexOf('Dashboard');
    const directoryPos = superMarkup.indexOf('href="/dashboard/superusuario/doctor-directory"');
    assert.ok(dashboardPos >= 0 && directoryPos > dashboardPos);
    assert.match(superMarkup, /Directorio Médico/);
});

test('asistencial sidebar replaces Plataforma with ATENCIÓN Y FLUJO MÉDICO (Activos) and the 7 filterable stages', async () => {
    const html = await renderAppSidebar({
        isSuperuser: false,
        roleSlug: 'asistencial',
        homeUrl: '/dashboard/asistencial',
        accessibleModules: ['assistance-dashboard', 'users', 'roles'],
        url: '/dashboard/asistencial/assistance-dashboard?stage=to_check',
    });

    const renderedMarkup = html.replace(
        /<script\b[^>]*data-page="app"[^>]*>[\s\S]*?<\/script>/,
        '',
    );

    assert.match(renderedMarkup, /id="assistance-home-link"/);
    assert.match(renderedMarkup, /ATENCIÓN Y FLUJO MÉDICO/);
    assert.match(renderedMarkup, /Activos/);
    assert.doesNotMatch(renderedMarkup, /clinic-sidebar-item-badge/);
    assert.doesNotMatch(renderedMarkup, /Plataforma/);
    assert.doesNotMatch(renderedMarkup, /Talento Humano/);
    assert.doesNotMatch(renderedMarkup, /Configuración y Seguridad/);
    assert.doesNotMatch(renderedMarkup, /EXPERIMENTALES/);

    const expectedLabels = [
        'Por Confirmar',
        'Confirmadas',
        'En Preconsulta',
        'En Consulta',
        'Finalizadas',
        'Reprogramadas',
        'Canceladas',
    ];
    let lastPos = -1;
    for (const label of expectedLabels) {
        const pos = renderedMarkup.indexOf(label);
        assert.ok(pos > lastPos, `Expected "${label}" in order in asistencial sidebar`);
        lastPos = pos;
    }

    const homeLink = renderedMarkup.match(
        /<a\b[^>]*id="assistance-home-link"[^>]*>/,
    );
    const activeStageLink = renderedMarkup.match(
        /<a\b[^>]*id="assistance-stage-to-check"[^>]*>/,
    );
    const otherStageLink = renderedMarkup.match(
        /<a\b[^>]*id="assistance-stage-pending-confirmation"[^>]*>/,
    );

    assert.ok(homeLink && activeStageLink && otherStageLink);
    assert.doesNotMatch(homeLink[0], /aria-current="page"/);
    assert.match(activeStageLink[0], /aria-current="page"/);
    assert.doesNotMatch(otherStageLink[0], /aria-current="page"/);
});

test('asistencial sidebar hides numeric item counters and preserves active ?date= query param', async () => {
    const html = await renderAppSidebar({
        isSuperuser: false,
        roleSlug: 'asistencial',
        homeUrl: '/dashboard/asistencial',
        accessibleModules: ['assistance-dashboard'],
        url: '/dashboard/asistencial/assistance-dashboard?date=2026-12-22',
        stageCounts: {
            pending_confirmation: 7,
            to_check: 3,
            preconsultation: 2,
            cancelled: 1,
            rescheduled: 4,
            in_consultation: 5,
            completed: 9,
        },
        selectedDate: '2026-12-22',
    });

    const renderedMarkup = html.replace(
        /<script\b[^>]*data-page="app"[^>]*>[\s\S]*?<\/script>/,
        '',
    );

    const pendingLink = renderedMarkup.match(
        /<a\b[^>]*id="assistance-stage-pending-confirmation"[^>]*>[\s\S]*?<\/a>/,
    );
    assert.ok(pendingLink, 'Expected Por Confirmar link');
    assert.match(
        pendingLink[0],
        /href="\/dashboard\/asistencial\/assistance-dashboard\?stage=pending_confirmation&amp;date=2026-12-22"/,
    );
    assert.doesNotMatch(
        renderedMarkup,
        /clinic-sidebar-item-badge/,
        'Asistencial sidebar must not render numeric item counters',
    );

    const homeLink = renderedMarkup.match(
        /<a\b[^>]*id="assistance-home-link"[^>]*>/,
    );
    assert.ok(homeLink);
    assert.match(homeLink[0], /href="\/dashboard\/asistencial"/);
});

test('SidebarRolePreviewSwitcher avoids Tooltip/DropdownMenu PopperRoot collision and syncs with /dashboard/{role}', async () => {
    const switcherSource = await readFile(
        path.resolve('resources/js/components/SidebarRolePreviewSwitcher.vue'),
        'utf8',
    );
    assert.doesNotMatch(switcherSource, /<Tooltip\b|<TooltipTrigger\b|<TooltipProvider\b/);
    assert.match(switcherSource, /<DropdownMenu>[\s\S]*?<DropdownMenuTrigger as-child>/);

    const headerSource = await readFile(
        path.resolve('resources/js/components/Header.vue'),
        'utf8',
    );
    assert.match(headerSource, /handleExitRolePreview/);
    assert.match(headerSource, /router\.visit\(roleHomePath\('superusuario'\)\)/);

    const previews = [
        {
            id: 6,
            name: 'Asistencial',
            slug: 'asistencial',
            homeUrl: '/dashboard/asistencial',
            accessibleModules: ['assistance-dashboard'],
        },
        {
            id: 2,
            name: 'Doctor',
            slug: 'doctor',
            homeUrl: '/dashboard/doctor',
            accessibleModules: ['doctor-dashboard'],
        },
    ];

    const masterHtml = await renderAppSidebar({
        isSuperuser: true,
        accessibleModules: ['users', 'roles', 'assistance-dashboard'],
        url: '/dashboard/superusuario',
        sidebarRolePreviews: previews,
    });
    const masterMarkup = masterHtml.replace(
        /<script\b[^>]*data-page="app"[^>]*>[\s\S]*?<\/script>/,
        '',
    );
    assert.match(masterMarkup, /id="sidebar-role-preview-trigger"/);
    assert.doesNotMatch(masterMarkup, /Sigues como Superusuario/);

    const previewHtml = await renderAppSidebar({
        isSuperuser: true,
        accessibleModules: ['users', 'roles', 'assistance-dashboard'],
        url: '/dashboard/asistencial',
        sidebarRolePreviews: previews,
    });
    const previewMarkup = previewHtml.replace(
        /<script\b[^>]*data-page="app"[^>]*>[\s\S]*?<\/script>/,
        '',
    );
    assert.match(previewMarkup, /id="sidebar-role-preview-trigger"/);
    assert.match(previewMarkup, /Sigues como Superusuario/);
    assert.match(previewMarkup, /ATENCIÓN Y FLUJO MÉDICO/);
});

test('sidebar hides duplicate doctor-dashboard link for all roles while preserving doctor shortcuts', async () => {
    const doctorHtml = await renderAppSidebar({
        isSuperuser: false,
        roleSlug: 'doctor',
        accessibleModules: ['doctor-dashboard', 'appointment-organizer'],
        url: '/dashboard/doctor',
    });
    const doctorMarkup = doctorHtml.replace(
        /<script\b[^>]*data-page="app"[^>]*>[\s\S]*?<\/script>/,
        '',
    );

    assert.doesNotMatch(doctorMarkup, /Dashboard Doctores/);
    assert.doesNotMatch(doctorMarkup, /href="\/dashboard\/doctor\/doctor-dashboard"/);
    assert.match(doctorMarkup, /href="\/dashboard\/doctor"/);
    assert.match(doctorMarkup, /id="doctor-prescriptions-link"/);
    assert.match(doctorMarkup, /Récipes Emitidos/);
    assert.match(doctorMarkup, /id="doctor-lab-orders-link"/);
    assert.match(doctorMarkup, /Órdenes de Laboratorio/);

    for (const [roleSlug, isSuperuser] of [
        ['administrador', false],
        ['superusuario', true],
    ]) {
        const html = await renderAppSidebar({
            isSuperuser,
            roleSlug,
            accessibleModules: ['doctor-dashboard', 'admin-dashboard'],
            url: `/dashboard/${roleSlug}`,
        });
        const markup = html.replace(
            /<script\b[^>]*data-page="app"[^>]*>[\s\S]*?<\/script>/,
            '',
        );

        assert.doesNotMatch(markup, /Dashboard Doctores/);
        assert.doesNotMatch(
            markup,
            new RegExp(`href="/dashboard/${roleSlug}/doctor-dashboard"`),
        );
    }
});
