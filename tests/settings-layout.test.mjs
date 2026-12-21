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
    cacheDir: path.resolve('node_modules/.vite-test-settings-layout'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const { default: SettingsLayout } = await server.ssrLoadModule(
    '/resources/js/layouts/settings/Layout.vue',
);

test('settings layout renders Perfil, Seguridad, and Apariencia inside a permanent horizontal nav bar', async () => {
    const result = await createInertiaApp({
        page: {
            component: 'settings/Profile',
            props: {},
            url: '/settings/profile',
            version: null,
        },
        resolve: () => SettingsLayout,
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    const html = result.body;
    const navMatch = html.match(
        /<nav[^>]*class="[^"]*settings-horizontal-nav[^"]*"[^>]*>[\s\S]*?<\/nav>/,
    );

    assert.ok(navMatch, 'Horizontal settings nav should be rendered');
    const navHtml = navMatch[0];

    assert.doesNotMatch(navHtml, /\bflex-col\b/);
    assert.match(navHtml, /Perfil/);
    assert.match(navHtml, /Seguridad/);
    assert.match(navHtml, /Apariencia/);
    assert.match(navHtml, /class="[^"]*settings-horizontal-link[^"]*is-active[^"]*"[^>]*>[\s\S]*?Perfil/);
    assert.match(navHtml, /aria-current="page"/);
});
