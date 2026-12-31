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
    cacheDir: path.resolve('node_modules/.vite-test-mobile-phase1'),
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

async function renderHeader({
    component,
    url,
    activeRole,
    breadcrumbs,
}) {
    const Wrapper = defineComponent({
        setup() {
            return () =>
                h(SidebarProvider, null, () => [
                    h(Header, { breadcrumbs }),
                ]);
        },
    });

    const result = await createInertiaApp({
        page: {
            component,
            props: {
                auth: {
                    user: { name: 'Carlos Doctor', email: 'carlos@example.test' },
                    activeRole,
                    moduleDisplayNames: {},
                },
                patientNotifications: null,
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

test('clinic-bs5.css defines native mobile touch, safe-area, zero-zoom, and bottom sheet rules', () => {
    const css = fs.readFileSync(
        path.resolve('resources/css/clinic-bs5.css'),
        'utf8',
    );

    assert.match(css, /overscroll-behavior-y:\s*none/);
    assert.match(css, /-webkit-tap-highlight-color:\s*transparent/);
    assert.match(css, /touch-action:\s*manipulation/);
    assert.match(css, /env\(safe-area-inset-top,\s*0px\)/);
    assert.match(css, /env\(safe-area-inset-bottom,\s*0px\)/);

    const mobileMediaMatch = css.match(
        /@media\s*\(max-width:\s*767\.98px\)\s*\{[\s\S]*?\n\}/,
    );
    assert.ok(mobileMediaMatch, 'Expected @media (max-width: 767.98px) block');
    const mobileBlock = mobileMediaMatch[0];

    assert.match(mobileBlock, /font-size:\s*max\(1rem,\s*var\(--clinic-text-base\)\)/);
    assert.match(mobileBlock, /min-height:\s*2\.75rem/);
    assert.match(mobileBlock, /\.clinic-sheet-panel\[data-side='right'\]/);
    assert.match(mobileBlock, /max-height:\s*92dvh/);
    assert.match(mobileBlock, /border-top-left-radius:\s*1\.25rem/);
    assert.doesNotMatch(mobileBlock, /\[data-side='left'\]\[data-mobile='true'\]/);

    const dialogMediaMatch = css.match(
        /@media\s*\(max-width:\s*639\.98px\)\s*\{[\s\S]*?\n\}/,
    );
    assert.ok(dialogMediaMatch, 'Expected @media (max-width: 639.98px) block');
    const dialogBlock = dialogMediaMatch[0];

    assert.match(dialogBlock, /\.clinic-dialog-panel\.clinic-dialog-panel--wide/);
    assert.match(dialogBlock, /\.clinic-dialog-panel\.clinic-dialog-panel--sticky-layout/);
    assert.match(dialogBlock, /clinic-bottom-sheet-in/);
    assert.match(dialogBlock, /\.clinic-dialog-grab-handle/);
});

test('SheetContent and DialogContent render grab handles without removing accessibility close controls', () => {
    const sheetSource = fs.readFileSync(
        path.resolve('resources/js/components/ui/sheet/SheetContent.vue'),
        'utf8',
    );
    assert.match(sheetSource, /data-slot="sheet-content"/);
    assert.match(sheetSource, /clinic-sheet-grab-handle d-md-none/);
    assert.match(sheetSource, /v-if="side === 'right' \|\| side === 'bottom'"/);
    assert.match(sheetSource, /<DialogClose/);

    const dialogSource = fs.readFileSync(
        path.resolve('resources/js/components/ui/dialog/DialogContent.vue'),
        'utf8',
    );
    assert.match(dialogSource, /data-slot="dialog-content"/);
    assert.match(dialogSource, /clinic-dialog-grab-handle/);
    assert.match(dialogSource, /<DialogClose/);
});

test('Header renders mobile back button on subviews and compact account trigger for non-patient roles', async () => {
    const html = await renderHeader({
        component: 'medical_records/Show',
        url: '/dashboard/doctor/medical-records/15',
        activeRole: { id: 2, name: 'Médico', slug: 'doctor' },
        breadcrumbs: [
            { title: 'Panel Principal', href: '/dashboard/doctor' },
            { title: 'Historias Médicas', href: '/dashboard/doctor/medical-records' },
            { title: 'Expediente #15', href: '/dashboard/doctor/medical-records/15' },
        ],
    });

    assert.match(html, /clinic-mobile-back-btn/);
    assert.match(html, /href="\/dashboard\/doctor\/medical-records"/);
    assert.match(html, /aria-label="Volver a Historias Médicas"/);
    assert.match(html, /mobile-account-trigger/);
    assert.match(html, /aria-label="Menú de cuenta y sede"/);
    assert.doesNotMatch(html, /patient-user-trigger/);
});

test('Header omits mobile back button on root view with a single breadcrumb', async () => {
    const html = await renderHeader({
        component: 'doctor_dashboard/Index',
        url: '/dashboard/doctor',
        activeRole: { id: 2, name: 'Médico', slug: 'doctor' },
        breadcrumbs: [
            { title: 'Panel Principal', href: '/dashboard/doctor' },
        ],
    });

    assert.doesNotMatch(html, /clinic-mobile-back-btn/);
    assert.match(html, /mobile-account-trigger/);
});
