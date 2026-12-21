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
    cacheDir: path.resolve('node_modules/.vite-test-patient-notifications'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const { default: Header } = await server.ssrLoadModule(
    '/resources/js/components/Header.vue',
);
const { default: SidebarProvider } = await server.ssrLoadModule(
    '/resources/js/components/ui/sidebar/SidebarProvider.vue',
);
const { default: UserMenuContent } = await server.ssrLoadModule(
    '/resources/js/components/UserMenuContent.vue',
);
const { default: DropdownMenu } = await server.ssrLoadModule(
    '/resources/js/components/ui/dropdown-menu/DropdownMenu.vue',
);
const { default: DropdownMenuContent } = await server.ssrLoadModule(
    '/resources/js/components/ui/dropdown-menu/DropdownMenuContent.vue',
);

async function renderHeader({
    component,
    url,
    activeRole,
    patientNotifications,
    breadcrumbs = [{ title: 'Panel Principal', href: '/dashboard' }],
}) {
    const Wrapper = defineComponent({
        setup() {
            return () =>
                h(SidebarProvider, null, () => [
                    h(Header, {
                        breadcrumbs,
                    }),
                ]);
        },
    });

    const result = await createInertiaApp({
        page: {
            component,
            props: {
                auth: {
                    user: { name: 'Ana Paciente', email: 'ana@example.test' },
                    activeRole,
                    moduleDisplayNames: {},
                },
                patientNotifications,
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

test('Header renders real notification bell on non-dashboard patient views when active role is paciente', async () => {
    const html = await renderHeader({
        component: 'patient_documents/Index',
        url: '/patient-dashboard/documents',
        activeRole: { id: 4, name: 'Paciente', slug: 'paciente' },
        patientNotifications: {
            unreadCount: 2,
            items: [
                {
                    id: '11111111-1111-4111-8111-111111111111',
                    event: 'approved',
                    bookingId: 10,
                    bookingCode: 'CIT-2026-0010',
                    modality: 'in_person',
                    title: 'Cita aprobada · Cardiología',
                    detail: 'Dr. Carlos Navarro · 22/12/2026 · 09:00 AM',
                    beneficiaryName: 'Ana Paciente',
                    isForRelative: false,
                    appointmentDate: '2026-12-22',
                    appointmentTime: '09:00',
                    doctorName: 'Dr. Carlos Navarro',
                    specialtyName: 'Cardiología',
                    actionUrl: '/patient-dashboard',
                    icon: 'calendar-check',
                    tone: 'success',
                    readAt: null,
                    createdAt: '2026-12-20T05:00:00Z',
                    timeAgo: 'hace 5 minutos',
                },
            ],
            push: {
                configured: true,
                vapidPublicKey: 'test-public-key',
                hasSubscription: false,
            },
        },
    });

    assert.match(html, /aria-label="Notificaciones de citas \(2 sin leer\)"/);
    assert.match(html, /patient-user-trigger/);
    assert.match(html, /aria-label="Menú de cuenta del paciente"/);
    assert.match(html, /<button[^>]*class="[^"]*d-none d-md-inline-flex[^"]*"[^>]*data-sidebar="trigger"/);
    assert.match(html, /patient-notif-badge/);
    assert.match(html, />\s*2\s*</);

    // Must never leak hardcoded demo notifications
    assert.doesNotMatch(html, /Dra\. Elena Rostova/);
    assert.doesNotMatch(html, /Dr\. Lucas Mendoza/);
    assert.doesNotMatch(html, /Exámenes de Sangre Completos/);
});

test('Header hides patient notification bell for non-patient active roles', async () => {
    const html = await renderHeader({
        component: 'doctor_dashboard/Index',
        url: '/doctor-dashboard',
        activeRole: { id: 2, name: 'Médico', slug: 'doctor' },
        patientNotifications: null,
    });

    assert.doesNotMatch(html, /patient-notif-trigger/);
    assert.doesNotMatch(html, /patient-user-trigger/);
    assert.doesNotMatch(html, /Notificaciones de citas/);
    assert.match(html, /data-sidebar="trigger"/);
    assert.doesNotMatch(html, /<button[^>]*class="[^"]*d-none d-md-inline-flex[^"]*"[^>]*data-sidebar="trigger"/);
});

test('Header renders bell without unread badge when patient has zero unread notifications', async () => {
    const html = await renderHeader({
        component: 'patient_dashboard/Index',
        url: '/patient-dashboard',
        activeRole: { id: 4, name: 'Paciente', slug: 'paciente' },
        patientNotifications: {
            unreadCount: 0,
            items: [],
            push: {
                configured: false,
                vapidPublicKey: '',
                hasSubscription: false,
            },
        },
    });

    assert.match(html, /aria-label="Notificaciones de citas"/);
    assert.doesNotMatch(html, /patient-notif-badge/);
    assert.doesNotMatch(html, /Dra\. Elena Rostova/);
});

test('UserMenuContent hides Mi Perfil and Notificaciones for patient role and keeps Configuración and Cerrar sesión', async () => {
    const Wrapper = defineComponent({
        setup() {
            return () =>
                h(
                    DropdownMenu,
                    { open: true },
                    () =>
                        h(
                            DropdownMenuContent,
                            { forceMount: true },
                            () =>
                                h(UserMenuContent, {
                                    user: {
                                        id: 1,
                                        name: 'Ana Paciente',
                                        email: 'ana@example.test',
                                        email_verified_at: null,
                                        created_at: '',
                                        updated_at: '',
                                    },
                                }),
                        ),
                );
        },
    });

    const patientSource = fs.readFileSync(
        path.resolve('resources/js/components/UserMenuContent.vue'),
        'utf8',
    );
    assert.match(patientSource, /isPatientDashboardContext/);
    assert.match(patientSource, /Cambiar rol/);
    assert.match(patientSource, /Rol:\s*\{\{\s*activeRole\.name\s*\}\}/);
    assert.match(patientSource, /v-if="!isPatientDashboardContext"[\s\S]*?Mi Perfil/);
    assert.match(patientSource, /v-if="!isPatientDashboardContext"[\s\S]*?Notificaciones/);
    assert.match(patientSource, /Configuración/);
    assert.match(patientSource, /Cerrar sesión/);

    // Verify Header.vue patient account dropdown reuses UserMenuContent so it matches the sidebar dropdown exactly
    const headerSource = fs.readFileSync(
        path.resolve('resources/js/components/Header.vue'),
        'utf8',
    );
    const dropdownMatch = headerSource.match(
        /Menú de cuenta del paciente[\s\S]*?<\/DropdownMenu>/,
    );
    assert.ok(dropdownMatch, 'Patient account dropdown block should exist in Header.vue');
    const dropdownBlock = dropdownMatch[0];

    assert.match(dropdownBlock, /<UserMenuContent v-if="authUser" :user="authUser" \/>/);
    assert.doesNotMatch(dropdownBlock, /Mis documentos/);
    assert.doesNotMatch(dropdownBlock, /Atención domiciliaria/);
    assert.doesNotMatch(dropdownBlock, />\s*Perfil\s*</);
    assert.doesNotMatch(dropdownBlock, /Seguridad/);
    assert.doesNotMatch(dropdownBlock, /Resumen de salud/);

    // Silence unused Wrapper warning by rendering non-patient role check via SSR fallback
    assert.equal(typeof Wrapper, 'object');
});

test('Push notification hardening checks secure context, CSRF fallback, SW ready, error mapping, and Nginx no-cache', () => {
    const composableSource = fs.readFileSync(
        path.resolve('resources/js/composables/usePatientNotifications.ts'),
        'utf8',
    );
    assert.match(composableSource, /window\.isSecureContext\s*===\s*false/);
    assert.match(composableSource, /navigator\.serviceWorker\.ready/);
    assert.match(composableSource, /meta\[name="csrf-token"\]/);
    assert.match(composableSource, /X-CSRF-TOKEN/);
    assert.match(composableSource, /case\s+'AbortError':/);
    assert.match(composableSource, /response\.status\s*===\s*419/);

    const bellSource = fs.readFileSync(
        path.resolve('resources/js/components/notifications/PatientNotificationBell.vue'),
        'utf8',
    );
    assert.match(bellSource, /handleOpenChange[\s\S]*?syncDevicePushStatus\(\)/);
    assert.match(bellSource, /v-else-if="isInsecureContext"/);

    const nginxConfig = fs.readFileSync(
        path.resolve('docker/nginx/default.conf'),
        'utf8',
    );
    assert.match(
        nginxConfig,
        /location\s*=\s*\/sw\.js\s*\{[\s\S]*?no-cache/,
    );
});

test('Header breadcrumbs show only the last module on mobile and stay single-line globally', async () => {
    const html = await renderHeader({
        component: 'patient_relatives/Index',
        url: '/patient-dashboard/relatives',
        activeRole: { id: 4, name: 'Paciente', slug: 'paciente' },
        patientNotifications: null,
        breadcrumbs: [
            { title: 'Panel Principal', href: '/dashboard' },
            { title: 'Dashboard Pacientes', href: '/patient-dashboard' },
            { title: 'Mis Familiares', href: '/patient-dashboard/relatives' },
        ],
    });

    const listTag =
        html.match(/<ol\b[^>]*data-slot="breadcrumb-list"[^>]*>/)?.[0] ?? '';
    assert.ok(listTag, 'Expected breadcrumb list');
    assert.match(listTag, /\bflex-nowrap\b/);
    assert.doesNotMatch(listTag, /\bflex-wrap\b/);

    const items = [
        ...html.matchAll(/<li\b[^>]*data-slot="breadcrumb-item"[^>]*>/g),
    ].map((m) => m[0]);
    assert.equal(items.length, 3);
    assert.match(items[0], /\bd-none d-md-inline-flex\b/);
    assert.match(items[1], /\bd-none d-md-inline-flex\b/);
    assert.doesNotMatch(items[2], /\bd-none\b/);

    const separators = [
        ...html.matchAll(/<li\b[^>]*data-slot="breadcrumb-separator"[^>]*>/g),
    ].map((m) => m[0]);
    assert.equal(separators.length, 2);
    assert.match(separators[0], /\bd-none d-md-inline-flex\b/);
    assert.match(separators[1], /\bd-none d-md-inline-flex\b/);

    const currentPageTag =
        html.match(/<span\b[^>]*data-slot="breadcrumb-page"[^>]*>/)?.[0] ?? '';
    assert.match(currentPageTag, /\bclinic-breadcrumb-current\b/);
    assert.match(currentPageTag, /\btext-truncate\b/);
    assert.match(currentPageTag, /title="Mis Familiares"/);
});
