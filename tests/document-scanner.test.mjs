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
    cacheDir: path.resolve('node_modules/.vite-test-document-scanner'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const { default: DocumentScannerPage } = await server.ssrLoadModule(
    '/resources/js/pages/document_scanner/Index.vue',
);
const { default: AppSidebar } = await server.ssrLoadModule(
    '/resources/js/components/AppSidebar.vue',
);
const { SidebarProvider } = await server.ssrLoadModule(
    '/resources/js/components/ui/sidebar/index.ts',
);

test('document scanner page renders predefined presets section, file input, mobile camera input, editable textarea and copy button', async () => {
    const result = await createInertiaApp({
        page: {
            component: 'document_scanner/Index',
            props: {
                auth: {
                    user: { name: 'Superusuario', email: 'super@test.com' },
                    accessibleModules: ['document-scanner'],
                },
            },
            url: '/document-scanner',
            version: null,
        },
        resolve: () => DocumentScannerPage,
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    const html = result.body;

    assert.match(html, /Escáner OCR de Documentos/);
    assert.match(html, /Experimental · Tesseract OCR \(spa\)/);

    // Predefined configurations section
    assert.match(html, /Configuraciones preestablecidas/);
    assert.match(html, /id="ocr-preset-general"/);
    assert.match(html, /id="ocr-preset-cedula_ve"/);
    assert.match(html, /id="ocr-preset-orden_medica"/);
    assert.match(html, /Documento general/);
    assert.match(html, /Cédula de Identidad \(V\/E\)/);
    assert.match(html, /Orden \/ Informe Médico/);
    assert.match(html, /Reglas activas:/);

    // File + rear camera + textarea + copy
    assert.match(html, /id="ocr-file-input"/);
    assert.match(html, /id="ocr-camera-input"/);
    assert.match(html, /accept="image\/\*"/);
    assert.match(html, /capture="environment"/);
    assert.match(html, /Usar cámara trasera/);
    assert.match(html, /id="ocr-scan-submit-btn"/);
    assert.match(html, /id="ocr-extracted-text"/);
    assert.match(html, /<textarea[^>]*id="ocr-extracted-text"/);
    assert.match(html, /id="ocr-copy-text-btn"/);
    assert.match(html, /Copiar texto/);
});

test('AppSidebar exposes Escáner OCR inside EXPERIMENTALES for superuser', async () => {
    const result = await createInertiaApp({
        page: {
            component: 'TestAppSidebar',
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
                    roles: [],
                    activeRole: {
                        id: 1,
                        name: 'Superusuario',
                        slug: 'superusuario',
                    },
                    activeFacility: null,
                    hasFacilities: false,
                    hasMultipleRoles: false,
                    isSuperuser: true,
                    accessibleModules: ['document-scanner'],
                    moduleDisplayNames: {
                        'document-scanner': 'Escáner OCR',
                    },
                },
                sidebarHiddenItems: [],
            },
            url: '/document-scanner',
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

    const html = result.body;

    assert.match(html, /EXPERIMENTALES/);
    assert.match(html, /Escáner OCR/);
    assert.match(html, /href="\/document-scanner"/);
});
