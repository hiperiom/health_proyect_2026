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
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    server: { middlewareMode: true },
    appType: 'custom',
});

after(() => server.close());

const { default: PatientDashboard } = await server.ssrLoadModule(
    '/resources/js/pages/patient_dashboard/Index.vue',
);

async function renderDashboard(auth) {
    const result = await createInertiaApp({
        page: {
            component: 'patient_dashboard/Index',
            props: { auth },
            url: '/patient-dashboard',
            version: null,
        },
        resolve: () => PatientDashboard,
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    return result.body;
}

test('patient dashboard shows real account data without example health records', async () => {
    const html = await renderDashboard({
        user: { name: 'Ana Test', email: 'ana@example.test' },
        accessibleModules: ['new-appointment'],
    });

    assert.match(html, /Hola, Ana/);
    assert.match(html, /ana@example\.test/);
    assert.match(html, /\/new-appointment/);
    assert.match(html, /\/patient-dashboard\/home-care/);
    assert.match(html, /todavía no está disponible/);
    assert.doesNotMatch(html, /Beas Wills|Eula Harris|98%|123 4567/);
});

test('patient dashboard hides appointment actions without module access', async () => {
    const html = await renderDashboard({
        user: null,
        accessibleModules: [],
    });

    assert.match(html, /Tu panel de salud/);
    assert.doesNotMatch(html, /\/new-appointment/);
    assert.doesNotMatch(html, /beas\.wills@email\.com/);
});
