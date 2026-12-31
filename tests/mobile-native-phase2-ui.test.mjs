import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { after, test } from 'node:test';
import { createInertiaApp } from '@inertiajs/vue3';
import vue from '@vitejs/plugin-vue';
import { renderToString } from '@vue/server-renderer';
import { createServer } from 'vite';
import { createSSRApp, defineComponent, h } from 'vue';

const server = await createServer({
    configFile: false,
    cacheDir: path.resolve('node_modules/.vite-test-mobile-phase2'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const { isMobileBottomNavItemActive, resolveMobileBottomNavItems } =
    await server.ssrLoadModule('/resources/js/config/mobileBottomNav.ts');
const { default: AppSidebarLayout } = await server.ssrLoadModule(
    '/resources/js/layouts/app/AppSidebarLayout.vue',
);

async function renderLayout({
    component = 'Dashboard',
    url = '/dashboard/doctor',
    activeRole = { id: 2, name: 'Doctor', slug: 'doctor' },
    accessibleModules = [],
    isSuperuser = false,
    sidebarRolePreviews = [],
    sidebarHiddenItems = [],
    moduleDisplayNames = {},
}) {
    const Wrapper = defineComponent({
        setup() {
            return () =>
                h(
                    AppSidebarLayout,
                    {
                        breadcrumbs: [
                            { title: 'Panel Principal', href: url },
                        ],
                    },
                    () => h('div', 'Contenido'),
                );
        },
    });

    const result = await createInertiaApp({
        page: {
            component,
            props: {
                sidebarOpen: true,
                sidebarHiddenItems,
                sidebarRolePreviews,
                auth: {
                    user: {
                        id: 1,
                        name: 'Usuario Demo',
                        email: 'demo@example.test',
                        role: activeRole.slug,
                        roleName: activeRole.name,
                        permissions: [],
                    },
                    roles: [],
                    activeRole,
                    hasMultipleRoles: false,
                    isSuperuser,
                    accessibleModules,
                    moduleDisplayNames,
                },
            },
            url,
            version: null,
        },
        resolve: () => Wrapper,
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    return result.body;
}

test('resolveMobileBottomNavItems returns clinical shortcuts per role and respects permissions/hidden items', () => {
    const doctorItems = resolveMobileBottomNavItems({
        roleSlug: 'doctor',
        accessibleModules: [
            'doctor-dashboard',
            'medical-consultation',
            'medical-records',
            'appointment-organizer',
        ],
    });
    assert.deepEqual(
        doctorItems.map((i) => i.label),
        ['Inicio', 'Consulta', 'Historias', 'Agenda'],
    );

    const nurseItems = resolveMobileBottomNavItems({
        roleSlug: 'enfermeria',
        accessibleModules: [
            'nurse-dashboard',
            'preconsultation-triage',
            'nursing-care',
            'emergency-care',
            'medical-records',
        ],
        hiddenItems: ['item:nursing-care'],
    });
    assert.deepEqual(
        nurseItems.map((i) => i.label),
        ['Inicio', 'Triaje', 'Emergencias', 'Historias'],
    );

    const staffItems = resolveMobileBottomNavItems({
        roleSlug: 'asistencial',
        accessibleModules: [
            'assistance-dashboard',
            'patient-registration',
            'digital-queue',
            'appointment-organizer',
        ],
    });
    assert.deepEqual(
        staffItems.map((i) => i.label),
        ['Inicio', 'Registro', 'Turnero', 'Citas'],
    );

    const adminItems = resolveMobileBottomNavItems({
        roleSlug: 'administrador',
        accessibleModules: [
            'admin-dashboard',
            'health-centers',
            'doctors',
            'system-parameters',
        ],
    });
    assert.deepEqual(
        adminItems.map((i) => i.label),
        ['Inicio', 'Centros', 'Doctores', 'Parámetros'],
    );

    const superItems = resolveMobileBottomNavItems({
        roleSlug: 'superusuario',
        accessibleModules: ['users', 'roles', 'modules', 'permissions'],
    });
    assert.deepEqual(
        superItems.map((i) => i.label),
        ['Inicio', 'Usuarios', 'Roles', 'Módulos'],
    );

    const customItems = resolveMobileBottomNavItems({
        roleSlug: 'auditor-externo',
        accessibleModules: ['admin-dashboard', 'audit-logs', 'general-search'],
        moduleDisplayNames: {
            'audit-logs': 'Auditoría',
            'general-search': 'Buscador General',
        },
    });
    assert.deepEqual(
        customItems.map((i) => i.label),
        ['Inicio', 'Auditoría', 'Buscar'],
    );
});

test('isMobileBottomNavItemActive matches role roots, dashboard routes, and nested module paths', () => {
    const [home, consultation, records] = resolveMobileBottomNavItems({
        roleSlug: 'doctor',
        accessibleModules: [
            'medical-consultation',
            'medical-records',
            'appointment-organizer',
        ],
    });

    assert.equal(isMobileBottomNavItemActive(home, '/dashboard/doctor', 'doctor'), true);
    assert.equal(
        isMobileBottomNavItemActive(home, '/dashboard/doctor/doctor-dashboard', 'doctor'),
        true,
    );
    assert.equal(
        isMobileBottomNavItemActive(home, '/dashboard/doctor/medical-records', 'doctor'),
        false,
    );
    assert.equal(
        isMobileBottomNavItemActive(records, '/dashboard/doctor/medical-records/42', 'doctor'),
        true,
    );
    assert.equal(
        isMobileBottomNavItemActive(consultation, '/dashboard/doctor/medical-records/42', 'doctor'),
        false,
    );
});

test('AppSidebarLayout renders role bottom nav for doctor and syncs with superuser role preview', async () => {
    const doctorHtml = await renderLayout({
        component: 'doctor_dashboard/Index',
        url: '/dashboard/doctor',
        activeRole: { id: 2, name: 'Doctor', slug: 'doctor' },
        accessibleModules: [
            'doctor-dashboard',
            'medical-consultation',
            'medical-records',
            'appointment-organizer',
        ],
    });

    assert.match(doctorHtml, /clinic-mobile-bottom-nav/);
    assert.match(doctorHtml, /clinic-mobile-bottom-nav-clearance/);
    assert.match(doctorHtml, /Consulta/);
    assert.match(doctorHtml, /Historias/);
    assert.match(doctorHtml, /Agenda/);
    assert.match(doctorHtml, /Menú/);
    assert.doesNotMatch(doctorHtml, /patient-mobile-bottom-nav/);
    assert.doesNotMatch(doctorHtml, /clinic-patient-bottom-nav-clearance/);
    assert.match(
        doctorHtml,
        /<button[^>]*class="[^"]*d-none d-md-inline-flex[^"]*"[^>]*data-sidebar="trigger"/,
    );

    const previewHtml = await renderLayout({
        component: 'nurse_dashboard/Index',
        url: '/dashboard/enfermeria',
        activeRole: { id: 1, name: 'Superusuario', slug: 'superusuario' },
        isSuperuser: true,
        accessibleModules: ['users', 'roles', 'modules'],
        sidebarRolePreviews: [
            {
                id: 3,
                name: 'Enfermería',
                slug: 'enfermeria',
                homeUrl: '/dashboard/enfermeria',
                accessibleModules: [
                    'nurse-dashboard',
                    'preconsultation-triage',
                    'nursing-care',
                    'emergency-care',
                ],
            },
        ],
    });

    assert.match(previewHtml, /Triaje/);
    assert.match(previewHtml, /Cuidados/);
    assert.match(previewHtml, /Emergencias/);
    assert.doesNotMatch(previewHtml, /href="\/dashboard\/superusuario\/users"/);
});

test('AppSidebarLayout preserves PatientMobileBottomNav for paciente and defines shared CSS clearance', async () => {
    const patientHtml = await renderLayout({
        component: 'patient_dashboard/Index',
        url: '/dashboard/paciente/patient-dashboard',
        activeRole: { id: 4, name: 'Paciente', slug: 'paciente' },
        accessibleModules: ['patient-dashboard'],
    });

    assert.match(patientHtml, /patient-mobile-bottom-nav/);
    assert.match(patientHtml, /clinic-patient-bottom-nav-clearance/);
    assert.doesNotMatch(patientHtml, /clinic-mobile-bottom-nav-clearance/);

    const css = fs.readFileSync(
        path.resolve('resources/css/clinic-bs5.css'),
        'utf8',
    );
    assert.match(css, /--clinic-mobile-bottom-nav-height:/);
    assert.match(css, /\.clinic-mobile-bottom-nav\s*\{/);
    assert.match(css, /\.clinic-mobile-bottom-nav-clearance\s*\{/);
    assert.match(css, /\.clinic-mobile-bottom-nav-clearance\s+\.crud-pagination/);
});
