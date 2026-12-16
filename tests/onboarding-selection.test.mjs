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
    cacheDir: path.resolve('node_modules/.vite-test-onboarding-selection'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const { default: RoleSelectPage } = await server.ssrLoadModule(
    '/resources/js/pages/auth/RoleSelect.vue',
);
const { default: FacilitySelectPage } = await server.ssrLoadModule(
    '/resources/js/pages/auth/FacilitySelect.vue',
);
const { default: BranchSelectPage } = await server.ssrLoadModule(
    '/resources/js/pages/auth/BranchSelect.vue',
);

async function renderAuthPage(componentName, Component, props) {
    const result = await createInertiaApp({
        page: {
            component: componentName,
            props: {
                name: 'MedicalApp',
                ...props,
            },
            url: '/role-selection',
            version: null,
        },
        resolve: () => Component,
        render: renderToString,
        setup: ({ App, props: pageProps, plugin }) =>
            createSSRApp({ render: () => h(App, pageProps) }).use(plugin),
    });

    return result.body;
}

test('RoleSelect selects the first role by default, removes Continue CTA, and places Back in header', async () => {
    const html = await renderAuthPage('auth/RoleSelect', RoleSelectPage, {
        roles: [
            { id: 10, name: 'Paciente', slug: 'paciente', color_class: null, text_class: null, icon_svg: null },
            { id: 20, name: 'Doctor', slug: 'doctor', color_class: null, text_class: null, icon_svg: null },
        ],
        active_role_id: null,
    });

    const firstRadioIndex = html.indexOf('role="radio"');
    const secondRadioIndex = html.indexOf('role="radio"', firstRadioIndex + 10);
    const backIndex = html.indexOf('Volver al inicio de sesión');
    const headingIndex = html.indexOf('<h1');

    assert.ok(firstRadioIndex >= 0 && secondRadioIndex > firstRadioIndex);
    assert.ok(backIndex >= 0 && headingIndex > backIndex);
    assert.match(html.slice(firstRadioIndex, secondRadioIndex), /aria-checked="true"/);
    assert.match(html.slice(secondRadioIndex), /aria-checked="false"/);
    assert.doesNotMatch(html, />Continuar</);
});

test('FacilitySelect removes Continue CTA, places Back in header, and does not embed branch selection', async () => {
    const html = await renderAuthPage('auth/FacilitySelect', FacilitySelectPage, {
        healthCenters: [
            {
                id: 1,
                name: 'Centro Clínico Primero',
                center_type: 'clinica',
                center_type_label: 'Clínica',
                description: 'Sede principal',
                branches_count: 2,
            },
            {
                id: 2,
                name: 'Hospital Segundo',
                center_type: 'hospital',
                center_type_label: 'Hospital',
                description: 'Segundo centro',
                branches_count: 1,
            },
        ],
        active_health_center_id: null,
        active_role_name: 'Superusuario',
        can_change_role: true,
    });

    assert.match(html, /Selecciona tu\s+<span[^>]*>centro de salud<\/span>/);
    assert.doesNotMatch(html, /aria-label="Sucursales disponibles"/);
    assert.doesNotMatch(html, /Selecciona la sucursal de/);
    assert.doesNotMatch(html, />Continuar</);

    const backIndex = html.indexOf('Cambiar de rol');
    const headingIndex = html.indexOf('<h1');
    const firstRadioIndex = html.indexOf('role="radio"');
    const secondRadioIndex = html.indexOf('role="radio"', firstRadioIndex + 10);

    assert.ok(backIndex >= 0 && headingIndex > backIndex);
    assert.ok(firstRadioIndex >= 0 && secondRadioIndex > firstRadioIndex);
    assert.match(html.slice(firstRadioIndex, secondRadioIndex), /aria-checked="true"/);
    assert.match(html.slice(secondRadioIndex), /aria-checked="false"/);
});

test('BranchSelect removes Continue CTA, places Back in header, and links back to center selection', async () => {
    const html = await renderAuthPage('auth/BranchSelect', BranchSelectPage, {
        healthCenter: {
            id: 1,
            name: 'Centro Clínico Primero',
            center_type: 'clinica',
            center_type_label: 'Clínica',
            description: 'Sede principal',
        },
        branches: [
            { id: 101, name: 'Sucursal Norte', description: 'Av. Principal' },
            { id: 102, name: 'Sucursal Sur', description: 'Av. Sur' },
        ],
        active_ambulatory_id: null,
        active_role_name: 'Superusuario',
    });

    assert.match(html, /Selecciona tu\s+<span[^>]*>sucursal<\/span>/);
    assert.match(html, /Centro Clínico Primero/);
    assert.doesNotMatch(html, />Continuar</);

    const backIndex = html.indexOf('Cambiar centro de salud');
    const headingIndex = html.indexOf('<h1');
    const firstRadioIndex = html.indexOf('role="radio"');
    const secondRadioIndex = html.indexOf('role="radio"', firstRadioIndex + 10);

    assert.ok(backIndex >= 0 && headingIndex > backIndex);
    assert.ok(firstRadioIndex >= 0 && secondRadioIndex > firstRadioIndex);
    assert.match(html.slice(firstRadioIndex, secondRadioIndex), /aria-checked="true"/);
    assert.match(html.slice(secondRadioIndex), /aria-checked="false"/);
});
