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
    cacheDir: path.resolve('node_modules/.vite-test-patient-registration'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const { default: PatientRegistrationPage } = await server.ssrLoadModule(
    '/resources/js/pages/patient_registration/Index.vue',
);

const { default: EmergencyCarePage } = await server.ssrLoadModule(
    '/resources/js/pages/emergency_care/Index.vue',
);

const COMPONENT_PATHS = [
    path.resolve('resources/js/pages/patient_registration/Index.vue'),
    path.resolve('resources/js/pages/emergency_care/Index.vue'),
    path.resolve(
        'resources/js/components/emergency_care/EmergencyCareFormSheet.vue',
    ),
    path.resolve(
        'resources/js/components/emergency_care/LinkEmergencyPatientSheet.vue',
    ),
];

async function renderPage(component, name, url, props) {
    const result = await createInertiaApp({
        page: {
            component: name,
            props: {
                auth: {
                    routeRoleSlug: 'asistencial',
                    activeRole: { slug: 'asistencial' },
                    user: { name: 'Ana Asistencial' },
                },
                ...props,
            },
            url,
            version: null,
        },
        resolve: () => component,
        render: renderToString,
        setup: ({ App, props: appProps, plugin }) =>
            createSSRApp({ render: () => h(App, appProps) }).use(plugin),
    });

    return result.body;
}

test('patient_registration/Index renders form and heading for asistencial role', async () => {
    const html = await renderPage(
        PatientRegistrationPage,
        'patient_registration/Index',
        '/dashboard/asistencial/patient-registration',
        {
            availableNacionalities: [
                { value: 'V', label: 'Venezolano' },
                { value: 'E', label: 'Extranjero' },
            ],
            availableGenders: [
                { value: 'F', label: 'Femenino' },
                { value: 'M', label: 'Masculino' },
            ],
            availableStates: [{ id: 1, name: 'Miranda' }],
            availableMunicipalities: [
                { id: 10, state_id: 1, name: 'Sucre' },
            ],
            recentPatients: [
                {
                    id: 101,
                    fullName: 'Carlos Pérez',
                    email: 'carlos@example.com',
                    dniFormatted: 'V-12345678',
                    phoneMobile: '04141234567',
                    createdAt: '2026-12-28T05:00:00Z',
                },
            ],
            canCreate: true,
        },
    );

    assert.match(html, /<h1[^>]*>\s*Registro de Pacientes\s*<\/h1>/);
    assert.match(html, /name="email"/);
    assert.match(html, /name="first_name"/);
    assert.match(html, /name="last_name"/);
    assert.match(html, /name="dni"/);
    assert.match(html, /name="birth_date"/);
    assert.match(html, /name="phone_mobile"/);
    assert.match(html, /data-test="register-patient-submit"/);
    assert.match(html, /href="\/dashboard\/asistencial"/);
});

test('emergency_care/Index renders heading and empty state for asistencial role', async () => {
    const html = await renderPage(
        EmergencyCarePage,
        'emergency_care/Index',
        '/dashboard/asistencial/emergency-care',
        {
            items: {
                data: [],
                current_page: 1,
                last_page: 1,
                per_page: 15,
                total: 0,
                from: null,
                to: null,
                links: [],
            },
            filters: {
                search: '',
                status: '',
                triage_level: '',
                event_type: '',
                only_unidentified: false,
                per_page: 15,
            },
            kpis: {
                total: 0,
                active: 0,
                critical: 0,
                unidentified: 0,
            },
            catalogs: {
                eventTypes: [],
                triageLevels: [],
                statuses: [],
                doctors: [],
                nurses: [],
                nacionalities: [],
                genders: [],
            },
            permissions: {
                create: true,
                update: true,
                delete: true,
            },
        },
    );

    assert.match(html, /<h1[^>]*>\s*Atención de Emergencia\s*<\/h1>/);
});

test('patient_registration and emergency_care follow useRoleRouting, Heading, and Wayfinder contracts', async () => {
    for (const filePath of COMPONENT_PATHS) {
        const source = await readFile(filePath, 'utf8');
        const label = path.relative(process.cwd(), filePath);

        assert.doesNotMatch(
            source,
            /\bactiveRoleSlug\b/,
            `${label} must use roleSlug/homeUrl from useRoleRouting(), not activeRoleSlug`,
        );

        assert.doesNotMatch(
            source,
            /\.url\(\s*\{[^}]*\bquery\b/,
            `${label} must pass query in the 2nd argument to Wayfinder .url(args, { query })`,
        );

        for (const match of source.matchAll(/<Heading\b([^>]*)>/g)) {
            assert.match(
                match[1],
                /\btitle=/,
                `${label} must pass title prop to <Heading>`,
            );
        }
    }
});
