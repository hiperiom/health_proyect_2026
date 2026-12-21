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
    cacheDir: path.resolve('node_modules/.vite-test-digital-queue'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const { default: DigitalQueuePage } = await server.ssrLoadModule(
    '/resources/js/pages/digital_queue/Index.vue',
);

const DIGITAL_QUEUE_PATH = path.resolve(
    'resources/js/pages/digital_queue/Index.vue',
);

const TAILWIND_RESIDUAL_PATTERN =
    /(?<![\w-])(?:flex|flex-col|grid-cols-|col-span-|sm:|md:|lg:|xl:|dark:|hover:|bg-card|bg-muted|bg-background|bg-amber-|bg-emerald-|bg-primary\/|text-foreground|text-muted-foreground|text-white\/|text-\[|size-\d|divide-|rounded-(?:xl|lg|md|sm|full)|px-\d|py-\d|h-8|h-9|tabular-nums|pb-6|animate-spin|inset-0|shadow-lg|shadow-xs|max-w-|max-h-|min-w-\[)(?![\w-])/;

async function renderDigitalQueue(pageProps) {
    let html = '';

    await createInertiaApp({
        page: {
            component: 'digital_queue/Index',
            props: {
                name: 'MedicAraguaney',
                auth: { user: null },
                ...pageProps,
            },
            url: '/digital-queue',
            version: 'test',
        },
        resolve: () => DigitalQueuePage,
        setup({ App, props, plugin }) {
            const app = createSSRApp({
                render: () => h(App, props),
            });
            app.use(plugin);
            return renderToString(app).then((rendered) => {
                html = rendered;
            });
        },
    });

    return html;
}

const SAMPLE_ACTIVE_TICKET = {
    id: 101,
    code: 'Turno #1',
    turnoNumber: 1,
    initials: 'A. R. Ch.',
    specialtyName: 'Cardiología',
    doctorName: 'Dr. Alejandro Vargas',
    roomLabel: 'Consultorio 04',
    floorLabel: 'Piso 2',
    status: 'waiting_attention',
    statusLabel: 'En llamado',
    isDeferred: false,
    waitMinutes: 12,
    issuedAtFormatted: '09:00 AM',
    calledAtFormatted: '09:12 AM',
    recallCount: 1,
    callVersion: '2026-12-21T09:12:00Z#2',
};

const SAMPLE_WAITING_QUEUE = [
    {
        id: 102,
        code: 'Turno #2',
        turnoNumber: 2,
        initials: 'M. L. P.',
        specialtyName: 'Medicina Interna',
        doctorName: 'Dra. Laura Ortiz',
        roomLabel: 'Consultorio 02',
        floorLabel: 'Piso 1',
        status: 'confirmed',
        statusLabel: 'Confirmada',
        isDeferred: false,
        waitMinutes: 8,
        issuedAtFormatted: '09:05 AM',
        calledAtFormatted: null,
        recallCount: 0,
        callVersion: null,
    },
    {
        id: 103,
        code: 'Turno #3',
        turnoNumber: 3,
        initials: 'C. E. P.',
        specialtyName: 'Cardiología',
        doctorName: 'Dr. Alejandro Vargas',
        roomLabel: 'Consultorio 04',
        floorLabel: 'Piso 2',
        status: 'confirmed',
        statusLabel: 'Confirmada',
        isDeferred: true,
        waitMinutes: 25,
        issuedAtFormatted: '08:50 AM',
        calledAtFormatted: '09:02 AM',
        recallCount: 0,
        callVersion: '2026-12-21T09:02:00Z#1',
    },
];

const SAMPLE_HISTORY = [
    {
        id: 100,
        code: 'Turno #0',
        turnoNumber: 0,
        initials: 'V. M.',
        specialtyName: 'Pediatría',
        doctorName: 'Dra. Elena Silva',
        roomLabel: 'Consultorio 08',
        floorLabel: 'Piso 3',
        status: 'preconsultation',
        statusLabel: 'En preconsulta',
        isDeferred: false,
        waitMinutes: 6,
        issuedAtFormatted: '08:40 AM',
        calledAtFormatted: '08:46 AM',
        recallCount: 0,
        callVersion: '2026-12-21T08:46:00Z#1',
    },
];

test('digital queue SSR renders full board cleanly with privacy masking and zero Tailwind residuals', async () => {
    const html = await renderDigitalQueue({
        activeTicket: SAMPLE_ACTIVE_TICKET,
        waitingQueue: SAMPLE_WAITING_QUEUE,
        recentHistory: SAMPLE_HISTORY,
        stats: {
            waitingCount: 2,
            deferredCount: 1,
            averageWaitMinutes: 16,
            attendedTodayCount: 5,
        },
        availableSpecialties: ['Cardiología', 'Medicina Interna', 'Pediatría'],
        facilityContext: {
            healthCenterName: 'Clínica Araguaney Central',
            branchName: 'Sede Principal',
        },
        selectedDate: '2026-12-21',
        serverTimestamp: '2026-12-21T09:15:00Z',
    });

    const h1Matches = html.match(/<h1\b[^>]*>[\s\S]*?<\/h1>/g) ?? [];
    assert.equal(h1Matches.length, 1, 'Debe existir un único <h1>');
    assert.match(h1Matches[0], /Turnero Digital/);

    assert.match(html, /aria-live="assertive"[\s\S]*?Turno #1/);
    assert.match(html, /Paciente A\. R\. Ch\./);
    assert.match(html, /Consultorio 04/);
    assert.match(html, /Re-llamado ×1/);

    assert.doesNotMatch(html, /digital-queue-search/);
    assert.doesNotMatch(html, /digital-queue-service-filter/);
    assert.doesNotMatch(html, /dq-filter-bar/);

    assert.match(html, /Turno #2/);
    assert.match(html, /Turno #3/);
    assert.match(html, /Turno #0/);
    assert.match(html, /1 reciente/);
    assert.match(html, /Rezagado/);
    assert.match(html, /Paciente C\. E\. P\./);

    assert.doesNotMatch(html, /Ana Rita Chacón/);
    assert.doesNotMatch(html, /Carlos Eduardo Pérez/);
    assert.doesNotMatch(html, /Llamar siguiente/);
    assert.doesNotMatch(html, /dq-queue-call-btn/);
    assert.doesNotMatch(html, />\s*Llamar\s*</);
    assert.doesNotMatch(html, /Re-llamar/);
    assert.doesNotMatch(html, /dq-stage-btn/);
    assert.doesNotMatch(html, />\s*Actualizar\s*</);

    const classAttrs = [...html.matchAll(/class="([^"]*)"/g)].map(
        (match) => match[1],
    );
    for (const classValue of classAttrs) {
        assert.doesNotMatch(
            classValue,
            TAILWIND_RESIDUAL_PATTERN,
            `Clase Tailwind residual detectada en HTML SSR: "${classValue}"`,
        );
    }
});

test('digital queue SSR renders accessible empty states with zero Tailwind residuals', async () => {
    const html = await renderDigitalQueue({
        activeTicket: null,
        waitingQueue: [],
        recentHistory: [],
        stats: {
            waitingCount: 0,
            deferredCount: 0,
            averageWaitMinutes: 0,
            attendedTodayCount: 0,
        },
        availableSpecialties: [],
        facilityContext: {
            healthCenterName: 'Clínica Araguaney Central',
            branchName: null,
        },
        selectedDate: '2026-12-21',
        serverTimestamp: '2026-12-21T09:15:00Z',
    });

    assert.match(html, /Ningún turno en llamado en este momento/);
    assert.match(
        html,
        /Aún no se han registrado llamados previos en\s+esta jornada\./,
    );
    assert.match(html, /No hay turnos en espera/);
    assert.doesNotMatch(html, /dq-queue-call-btn/);
    assert.doesNotMatch(html, />\s*Llamar\s*</);
    assert.doesNotMatch(html, /Re-llamar/);
    assert.doesNotMatch(html, /dq-stage-btn/);
    assert.doesNotMatch(html, />\s*Actualizar\s*</);

    const classAttrs = [...html.matchAll(/class="([^"]*)"/g)].map(
        (match) => match[1],
    );
    for (const classValue of classAttrs) {
        assert.doesNotMatch(
            classValue,
            TAILWIND_RESIDUAL_PATTERN,
            `Clase Tailwind residual detectada en estado vacío: "${classValue}"`,
        );
    }
});

test('digital queue source complies with clinic-ui, impeccable, and zero-timer rules', async () => {
    const source = await readFile(DIGITAL_QUEUE_PATH, 'utf8');

    const templateMatch = source.match(/<template>([\s\S]*?)<\/template>/);
    assert.ok(templateMatch, 'Debe existir bloque <template>');
    const templateClassAttrs = [
        ...templateMatch[1].matchAll(/(?:^|\s):?class="([^"]*)"/g),
    ].map((match) => match[1]);

    for (const classValue of templateClassAttrs) {
        assert.doesNotMatch(
            classValue,
            TAILWIND_RESIDUAL_PATTERN,
            `Clase Tailwind residual detectada en template: "${classValue}"`,
        );
    }

    assert.doesNotMatch(source, /@\/components\/ui\/input/);
    assert.doesNotMatch(source, /@\/components\/ui\/select/);
    assert.doesNotMatch(source, /@\/components\/ui\/button/);

    const styleMatch = source.match(/<style scoped>([\s\S]*?)<\/style>/);
    assert.ok(styleMatch, 'Debe existir bloque <style scoped>');
    const css = styleMatch[1];

    assert.doesNotMatch(
        css,
        /#[0-9a-fA-F]{3,8}\b/,
        'No deben existir colores hexadecimales literales en <style scoped>',
    );
    assert.doesNotMatch(
        css,
        /transition\s*:\s*all\b/,
        'No debe usarse transition: all',
    );
    assert.doesNotMatch(
        css,
        /font-size\s*:\s*\d+px\b/,
        'No deben existir tamaños font-size rígidos en px',
    );

    assert.match(source, /clinic-skeleton/);
    assert.match(source, /clinic-tabular/);
    assert.match(source, /clinic-overflow-x-clip/);
    assert.match(css, /--clinic-booking-banner-bg/);
    assert.match(css, /:focus-visible/);
    assert.match(css, /:disabled/);
    assert.match(css, /@media\s*\(prefers-reduced-motion:\s*reduce\)/);
    assert.match(css, /@media\s*\(prefers-reduced-transparency:\s*reduce\)/);
    assert.match(
        css,
        /@supports\s+not\s*\(backdrop-filter:\s*blur\(1px\)\)/,
    );
    assert.match(css, /:global\(\[data-bs-theme='dark'\]\)/);

    assert.doesNotMatch(source, /\bsetInterval\b/);
    assert.doesNotMatch(source, /\bsetTimeout\b/);
    assert.match(source, /new EventSource\b/);
    assert.match(source, /BroadcastChannel/);
    assert.match(source, /visibilitychange/);
    assert.match(source, /@animationend=/);
});
