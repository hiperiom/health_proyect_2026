import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { after, test } from 'node:test';
import { createInertiaApp } from '@inertiajs/vue3';
import vue from '@vitejs/plugin-vue';
import { renderToString } from '@vue/server-renderer';
import { DropdownMenuContent as RekaDropdownMenuContent } from 'reka-ui';
import { createServer } from 'vite';
import { createSSRApp, h } from 'vue';

const server = await createServer({
    configFile: false,
    cacheDir: path.resolve('node_modules/.vite-test-clinical-themes'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const {
    CLINICAL_THEMES,
    buildCustomThemeCssVars,
    evaluateCustomThemeContrast,
    getContrastRatio,
    normalizeThemeSettings,
    suggestAccessibleColors,
} = await server.ssrLoadModule('/resources/js/lib/clinicalThemes.ts');

const { default: AppSidebar } = await server.ssrLoadModule(
    '/resources/js/components/AppSidebar.vue',
);
const { default: UserMenuContent } = await server.ssrLoadModule(
    '/resources/js/components/UserMenuContent.vue',
);
const { default: DropdownMenu } = await server.ssrLoadModule(
    '/resources/js/components/ui/dropdown-menu/DropdownMenu.vue',
);
const { default: RoleSwitcher } = await server.ssrLoadModule(
    '/resources/js/components/RoleSwitcher.vue',
);
const { default: AppearancePage } = await server.ssrLoadModule(
    '/resources/js/pages/settings/Appearance.vue',
);
const { SidebarProvider } = await server.ssrLoadModule(
    '/resources/js/components/ui/sidebar/index.ts',
);
const { clearSidebarRolePreviewStorage, useSidebarRolePreview } =
    await server.ssrLoadModule(
        '/resources/js/composables/useSidebarRolePreview.ts',
    );
const { bootstrapClinicalThemeFromInertia, useClinicalTheme } =
    await server.ssrLoadModule('/resources/js/composables/useClinicalTheme.ts');

test('CLINICAL_THEMES defines 5 palettes and preserves default system colors', () => {
    assert.equal(CLINICAL_THEMES.length, 5);

    const defaultTheme = CLINICAL_THEMES[0];
    assert.equal(defaultTheme.id, 'default');
    assert.equal(defaultTheme.colors.primary, '#299d8f');
    assert.equal(defaultTheme.colors.background, '#f1f6fa');
    assert.equal(defaultTheme.colors.surface, '#ffffff');
    assert.equal(defaultTheme.colors.text, '#0f172a');

    for (const theme of CLINICAL_THEMES) {
        const textSurface = getContrastRatio(
            theme.colors.text,
            theme.colors.surface,
        );
        const textBackground = getContrastRatio(
            theme.colors.text,
            theme.colors.background,
        );
        const primarySurface = getContrastRatio(
            theme.colors.primary,
            theme.colors.surface,
        );

        assert.ok(
            textSurface >= 4.5,
            `${theme.id} text/surface ratio ${textSurface} < 4.5`,
        );
        assert.ok(
            textBackground >= 4.5,
            `${theme.id} text/background ratio ${textBackground} < 4.5`,
        );
        assert.ok(
            primarySurface >= 3.0,
            `${theme.id} primary/surface ratio ${primarySurface} < 3.0`,
        );
    }
});

test('evaluateCustomThemeContrast flags low contrast and suggestAccessibleColors fixes it', () => {
    const poorColors = {
        primary: '#f1f5f9',
        background: '#ffffff',
        surface: '#ffffff',
        text: '#cbd5e1',
    };

    const poorEvaluation = evaluateCustomThemeContrast(poorColors);
    assert.equal(poorEvaluation.hasWarnings, true);
    assert.equal(
        poorEvaluation.checks.every((check) => check.status === 'warn'),
        true,
    );

    const fixedColors = suggestAccessibleColors(poorColors);
    const fixedEvaluation = evaluateCustomThemeContrast(fixedColors);
    assert.equal(fixedEvaluation.hasWarnings, false);
    assert.equal(
        fixedEvaluation.checks.every((check) => check.status === 'pass'),
        true,
    );
});

test('buildCustomThemeCssVars emits required global and Bootstrap CSS variables', () => {
    const normalized = normalizeThemeSettings({
        preset: 'custom',
        custom: {
            primary: '#0369A1',
            background: '#F3F7FC',
            surface: '#FFFFFF',
            text: '#0C1B2E',
        },
    });

    assert.equal(normalized.preset, 'custom');
    assert.deepEqual(normalized.custom, {
        primary: '#0369a1',
        background: '#f3f7fc',
        surface: '#ffffff',
        text: '#0c1b2e',
    });

    const vars = buildCustomThemeCssVars(normalized.custom);
    assert.equal(vars['--color-primary'], '#0369a1');
    assert.equal(vars['--color-background'], '#f3f7fc');
    assert.equal(vars['--color-surface'], '#ffffff');
    assert.equal(vars['--color-text'], '#0c1b2e');
    assert.equal(vars['--bs-primary'], '#0369a1');
    assert.equal(vars['--bs-body-bg'], '#f3f7fc');
    assert.equal(vars['--clinic-surface'], '#ffffff');
});

async function renderSidebarForRole(isSuperuser) {
    clearSidebarRolePreviewStorage();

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
                    accessibleModules: ['doctor-dashboard'],
                    moduleDisplayNames: {
                        'doctor-dashboard': 'Dashboard Doctores',
                    },
                },
                sidebarHiddenItems: [],
            },
            url: '/doctor-dashboard',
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

async function renderUserMenuForContext({
    isSuperuser,
    activeRoleSlug,
    activeRoleName,
    isPreviewingRoleRoute = false,
    routeRoleSlug = null,
    url = '/dashboard',
    sidebarRolePreviews = [],
}) {
    clearSidebarRolePreviewStorage();

    const result = await createInertiaApp({
        page: {
            component: 'TestUserMenuContent',
            props: {
                auth: {
                    user: {
                        id: 1,
                        name: activeRoleName,
                        email: `${activeRoleSlug}@test.com`,
                        role: activeRoleSlug,
                        roleName: activeRoleName,
                        permissions: [],
                    },
                    roles: [],
                    activeRole: {
                        id: 1,
                        name: activeRoleName,
                        slug: activeRoleSlug,
                    },
                    activeFacility: null,
                    hasFacilities: false,
                    hasMultipleRoles: false,
                    isSuperuser,
                    routeRoleSlug,
                    isPreviewingRoleRoute,
                },
                sidebarRolePreviews,
            },
            url,
            version: null,
        },
        resolve: () => ({
            render: () =>
                h(
                    DropdownMenu,
                    { open: true },
                    {
                        default: () =>
                            h(
                                RekaDropdownMenuContent,
                                { forceMount: true },
                                {
                                    default: () =>
                                        h(UserMenuContent, {
                                            user: {
                                                id: 1,
                                                name: activeRoleName,
                                                email: `${activeRoleSlug}@test.com`,
                                                email_verified_at: null,
                                                created_at: '',
                                                updated_at: '',
                                            },
                                        }),
                                },
                            ),
                    },
                ),
        }),
        render: async (app) => {
            const ssrContext = {};
            const body = await renderToString(app, ssrContext);
            const teleports = Object.values(ssrContext.teleports ?? {}).join(
                '',
            );

            return `${body}${teleports}`;
        },
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    return result.body;
}

test('UserMenuContent SSR renders clinical theme trigger only for active superuser outside role preview', async () => {
    const superHtml = await renderUserMenuForContext({
        isSuperuser: true,
        activeRoleSlug: 'superusuario',
        activeRoleName: 'Superusuario',
        url: '/dashboard/superusuario',
    });
    assert.match(superHtml, /id="sidebar-theme-customizer-btn"/);
    assert.match(superHtml, /Tema clínico/);

    const previewHtml = await renderUserMenuForContext({
        isSuperuser: true,
        activeRoleSlug: 'superusuario',
        activeRoleName: 'Superusuario',
        isPreviewingRoleRoute: true,
        routeRoleSlug: 'doctor',
        url: '/dashboard/doctor',
        sidebarRolePreviews: [
            {
                id: 2,
                name: 'Doctor',
                slug: 'doctor',
                homeUrl: '/dashboard/doctor',
                accessibleModules: ['doctor-dashboard'],
            },
        ],
    });
    assert.doesNotMatch(previewHtml, /id="sidebar-theme-customizer-btn"/);
    assert.doesNotMatch(previewHtml, /Tema clínico/);

    const inconsistentHtml = await renderUserMenuForContext({
        isSuperuser: true,
        activeRoleSlug: 'doctor',
        activeRoleName: 'Doctor',
        url: '/dashboard/doctor',
    });
    assert.doesNotMatch(inconsistentHtml, /id="sidebar-theme-customizer-btn"/);
    assert.doesNotMatch(inconsistentHtml, /Tema clínico/);

    const nonSuperRoles = [
        ['administrador', 'Administrador'],
        ['doctor', 'Doctor'],
        ['enfermeria', 'Enfermería'],
        ['asistencial', 'Asistencial'],
        ['paciente', 'Paciente'],
    ];

    for (const [slug, name] of nonSuperRoles) {
        const html = await renderUserMenuForContext({
            isSuperuser: false,
            activeRoleSlug: slug,
            activeRoleName: name,
            url: `/dashboard/${slug}`,
        });
        assert.doesNotMatch(
            html,
            /id="sidebar-theme-customizer-btn"/,
            `Role ${slug} must not see clinical theme button`,
        );
        assert.doesNotMatch(
            html,
            /Tema clínico/,
            `Role ${slug} must not see Tema clínico label`,
        );
    }
});

async function renderAppearanceForRole({
    isSuperuser,
    activeRoleSlug = isSuperuser ? 'superusuario' : 'doctor',
    activeRoleName = isSuperuser ? 'Superusuario' : 'Doctor',
    isPreviewingRoleRoute = false,
    routeRoleSlug = null,
    url = '/settings/appearance',
    sidebarRolePreviews = [],
}) {
    clearSidebarRolePreviewStorage();

    const result = await createInertiaApp({
        page: {
            component: 'settings/Appearance',
            props: {
                auth: {
                    user: {
                        id: 1,
                        name: activeRoleName,
                        email: `${activeRoleSlug}@test.com`,
                        role: activeRoleSlug,
                        roleName: activeRoleName,
                        permissions: [],
                    },
                    roles: [],
                    activeRole: {
                        id: 1,
                        name: activeRoleName,
                        slug: activeRoleSlug,
                    },
                    isSuperuser,
                    routeRoleSlug,
                    isPreviewingRoleRoute,
                },
                sidebarRolePreviews,
            },
            url,
            version: null,
        },
        resolve: () => ({
            render: () => h(AppearancePage),
        }),
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    return result.body;
}

test('Appearance page SSR renders clinical theme customizer card only for active superuser outside preview', async () => {
    const superHtml = await renderAppearanceForRole({ isSuperuser: true });
    assert.match(superHtml, /Tema clínico activo/);
    assert.match(superHtml, /Personalizar tema clínico/);

    const doctorHtml = await renderAppearanceForRole({ isSuperuser: false });
    assert.doesNotMatch(doctorHtml, /Tema clínico activo/);
    assert.doesNotMatch(doctorHtml, /Personalizar tema clínico/);

    const inconsistentHtml = await renderAppearanceForRole({
        isSuperuser: true,
        activeRoleSlug: 'doctor',
        activeRoleName: 'Doctor',
    });
    assert.doesNotMatch(inconsistentHtml, /Tema clínico activo/);
    assert.doesNotMatch(inconsistentHtml, /Personalizar tema clínico/);

    const previewHtml = await renderAppearanceForRole({
        isSuperuser: true,
        activeRoleSlug: 'superusuario',
        activeRoleName: 'Superusuario',
        isPreviewingRoleRoute: true,
        routeRoleSlug: 'doctor',
        url: '/dashboard/doctor',
        sidebarRolePreviews: [
            {
                id: 2,
                name: 'Doctor',
                slug: 'doctor',
                homeUrl: '/dashboard/doctor',
                accessibleModules: ['doctor-dashboard'],
            },
        ],
    });
    assert.doesNotMatch(previewHtml, /Tema clínico activo/);
    assert.doesNotMatch(previewHtml, /Personalizar tema clínico/);
});

test('useClinicalTheme closes customizer and blocks openCustomizer when entering role preview', async () => {
    clearSidebarRolePreviewStorage();

    let assertionsRan = false;

    await createInertiaApp({
        page: {
            component: 'TestThemePreviewGuard',
            props: {
                auth: {
                    user: {
                        id: 99,
                        name: 'Superusuario',
                        email: 'superusuario@test.com',
                        role: 'superusuario',
                        roleName: 'Superusuario',
                        permissions: [],
                    },
                    activeRole: {
                        id: 1,
                        name: 'Superusuario',
                        slug: 'superusuario',
                    },
                    isSuperuser: true,
                    routeRoleSlug: 'superusuario',
                    isPreviewingRoleRoute: false,
                },
                sidebarRolePreviews: [
                    {
                        id: 2,
                        name: 'Doctor',
                        slug: 'doctor',
                        homeUrl: '/dashboard/doctor',
                        accessibleModules: ['doctor-dashboard'],
                    },
                ],
                themeSettings: {
                    preset: 'default',
                    custom: null,
                },
            },
            url: '/dashboard/superusuario',
            version: null,
        },
        resolve: () => ({
            setup() {
                bootstrapClinicalThemeFromInertia();
                const previewApi = useSidebarRolePreview();
                const themeApi = useClinicalTheme();

                assert.equal(themeApi.canCustomizeTheme.value, true);
                themeApi.openCustomizer();
                assert.equal(themeApi.isCustomizerOpen.value, true);

                previewApi.selectPreviewRole('doctor');

                assert.equal(themeApi.canCustomizeTheme.value, false);
                assert.equal(themeApi.isCustomizerOpen.value, false);

                themeApi.openCustomizer();
                assert.equal(themeApi.isCustomizerOpen.value, false);

                assertionsRan = true;

                return () => h('div');
            },
        }),
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    assert.equal(assertionsRan, true);

    clearSidebarRolePreviewStorage();
});

test('Sidebar footer menus reset Bootstrap list indentation and align RoleSwitcher left', async () => {
    const html = await renderSidebarForRole(true);
    assert.match(
        html,
        /<ul[^>]*data-slot="sidebar-menu"[^>]*class="[^"]*\blist-unstyled\b[^"]*\bps-0\b[^"]*\bmb-0\b[^"]*"/,
    );

    const clinicCss = readFileSync(
        path.resolve('resources/css/clinic-bs5.css'),
        'utf8',
    );
    assert.match(
        clinicCss,
        /ul\[data-slot='sidebar-menu'\]\s*\{[^}]*margin:\s*0;[^}]*padding:\s*0;/s,
    );

    const roleSwitcherResult = await createInertiaApp({
        page: {
            component: 'TestRoleSwitcher',
            props: {
                auth: {
                    user: {
                        id: 1,
                        name: 'Superusuario',
                        email: 'superusuario@test.com',
                        role: 'superusuario',
                        roleName: 'Superusuario',
                        permissions: [],
                    },
                    roles: [
                        { id: 1, name: 'Superusuario', slug: 'superusuario' },
                        { id: 2, name: 'Doctor', slug: 'doctor' },
                    ],
                    activeRole: {
                        id: 1,
                        name: 'Superusuario',
                        slug: 'superusuario',
                    },
                    activeFacility: {
                        healthCenter: {
                            id: 1,
                            name: 'Centro Médico Metropolitano',
                            centerTypeLabel: 'Centro Médico',
                        },
                        branch: {
                            id: 1,
                            name: 'Ambulatorio Sede Central Chacao',
                        },
                    },
                    hasFacilities: true,
                    hasMultipleRoles: true,
                },
            },
            url: '/dashboard',
            version: null,
        },
        resolve: () => ({
            render: () => h(RoleSwitcher),
        }),
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    assert.match(
        roleSwitcherResult.body,
        /<div data-server-rendered="true" id="app"><div class="d-flex flex-column gap-1">/,
    );
    assert.doesNotMatch(
        roleSwitcherResult.body,
        /<div data-server-rendered="true" id="app"><div class="[^"]*\bpx-1\b[^"]*">/,
    );
    assert.match(roleSwitcherResult.body, /\bborder-0\b[^"]*\btext-start\b/);
});

test('System offcanvas and sheet panels increase width by 50% while preserving mobile sidebar width', () => {
    const clinicCss = readFileSync(
        path.resolve('resources/css/clinic-bs5.css'),
        'utf8',
    );

    assert.match(
        clinicCss,
        /\.offcanvas\s*\{[^}]*--bs-offcanvas-width:\s*min\(100vw,\s*37\.5rem\);/s,
    );
    assert.match(
        clinicCss,
        /\.clinic-sheet-panel\[data-side='right'\]\s*\{[^}]*width:\s*min\(100vw,\s*42rem\);[^}]*max-width:\s*100vw;/s,
    );
    assert.match(
        clinicCss,
        /\.clinic-sheet-panel\[data-side='left'\]\s*\{[^}]*width:\s*min\(100vw,\s*27rem\);[^}]*max-width:\s*100vw;/s,
    );
    assert.match(
        clinicCss,
        /\.clinic-sheet-panel\[data-side='left'\]\[data-mobile='true'\]\s*\{[^}]*width:\s*min\(100vw,\s*18rem\);/s,
    );
    assert.match(
        clinicCss,
        /\.clinic-theme-sheet\s*\{[^}]*width:\s*min\(100vw,\s*48rem\)\s*!important;[^}]*max-width:\s*100vw\s*!important;/s,
    );
});
