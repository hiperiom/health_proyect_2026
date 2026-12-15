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
    cacheDir: path.resolve('node_modules/.vite-test-family-tree'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

test('family tree identifies example data and disables unavailable actions', async () => {
    const { default: FamilyTree } = await server.ssrLoadModule(
        '/resources/js/pages/family_tree/Index.vue',
    );
    const result = await createInertiaApp({
        page: {
            component: 'family_tree/Index',
            props: {},
            url: '/arbol-familiar',
            version: null,
        },
        resolve: () => FamilyTree,
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    assert.match(result.body, /Vista previa/);
    assert.match(result.body, /son ejemplos/);
    assert.match(result.body, /Carlos Mendoza/);
    assert.match(result.body, /Mateo Mendoza Martínez/);
    assert.equal((result.body.match(/<button[^>]*disabled/g) ?? []).length, 4);
});
