import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { after, test } from 'node:test';
import { createInertiaApp } from '@inertiajs/vue3';
import vue from '@vitejs/plugin-vue';
import { renderToString } from '@vue/server-renderer';
import { createServer } from 'vite';
import { createSSRApp, h } from 'vue';

const server = await createServer({
    configFile: false,
    cacheDir: path.resolve('node_modules/.vite-test-organizer-ui'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const { default: OrganizerIndex } = await server.ssrLoadModule(
    '/resources/js/pages/appointment_organizer/Index.vue',
);

const ORGANIZER_VUE_FILES = [
    'resources/js/pages/appointment_organizer/Index.vue',
    'resources/js/components/appointment_organizer/CalendarTimelineView.vue',
    'resources/js/components/appointment_organizer/CalendarMonthView.vue',
    'resources/js/components/appointment_organizer/CalendarMultiMonthView.vue',
    'resources/js/components/appointment_organizer/NonWorkingDaysSheet.vue',
    'resources/js/components/appointment_organizer/SlotDetailSheet.vue',
    'resources/js/components/appointment_organizer/SelectableCardCarousel.vue',
    'resources/js/components/appointment_organizer/ScheduleBuilderSheet.vue',
];

const RESIDUAL_TAILWIND_REGEX =
    /(?<![\w-])(?:(?:flex|inline-flex|grid|items-center|justify-between|justify-center|space-y-\d|space-x-\d|size-\d+(?:\.\d+)?|text-muted-foreground|text-foreground|bg-card|bg-background|bg-muted|bg-primary\/\d+|bg-amber-\d+\/\d+|bg-emerald-\d+\/\d+|bg-rose-\d+\/\d+|bg-sky-\d+\/\d+|bg-purple-\d+\/\d+|bg-indigo-\d+\/\d+|text-emerald-\d+|text-amber-\d+|text-rose-\d+|text-sky-\d+|text-purple-\d+|text-indigo-\d+|text-destructive|border-border|border-amber-\d+|border-emerald-\d+|border-dashed|text-xs|text-sm|font-medium|font-semibold|font-bold|rounded-md|rounded-lg|rounded-xl|rounded-full|shrink-0|truncate|tabular-nums|grid-cols-\d|max-h-\d+|w-full|ml-auto|animate-spin|shadow-xs|shadow-sm|shadow-md|pl-\d+|pr-\d+|mr-\d+|ml-\d+|w-44|w-40|w-36|w-32|w-20|h-28|h-36|min-w-0|min-h-0)(?![\w-])|dark:|sm:|md:|lg:|xl:|text-\[|min-w-\[|min-h-\[)/;

test('all 8 appointment-organizer Vue files have zero residual Tailwind, zero scoped dark leaks, zero transition:all, and respect prefers-reduced-motion', () => {
    for (const relPath of ORGANIZER_VUE_FILES) {
        const content = fs.readFileSync(path.resolve(relPath), 'utf8');
        const templateMatch = content.match(/<template>[\s\S]*<\/template>/);
        const template = templateMatch ? templateMatch[0] : content;
        const scriptMatch = content.match(/<script[\s\S]*?<\/script>/);
        const script = scriptMatch ? scriptMatch[0] : '';

        const templateMatches = template.match(
            new RegExp(RESIDUAL_TAILWIND_REGEX, 'g'),
        );
        assert.equal(
            templateMatches,
            null,
            `Unexpected Tailwind classes in template of ${relPath}: ${templateMatches?.join(', ')}`,
        );

        const tintLeakMatches = script.match(
            /bg-(?:rose|amber|sky|purple|emerald|indigo)-\d+\/\d+|dark:(?:bg|text)-/g,
        );
        assert.equal(
            tintLeakMatches,
            null,
            `Unexpected Tailwind classes in script of ${relPath}: ${tintLeakMatches?.join(', ')}`,
        );

        assert.doesNotMatch(
            content,
            /:global\(\s*\[data-bs-theme=['"]dark['"]\]\s*\)/,
            `Forbidden scoped :global dark rule in ${relPath}`,
        );

        assert.doesNotMatch(
            content,
            /transition\s*:\s*all\b/,
            `Forbidden transition: all in ${relPath}`,
        );

        if (/\b(?:transition|animation)\s*:/.test(content)) {
            assert.match(
                content,
                /@media\s*\(\s*prefers-reduced-motion\s*:\s*reduce\s*\)/,
                `Missing prefers-reduced-motion rule in ${relPath}`,
            );
        }
    }
});

function buildFixture(overrides = {}) {
    return {
        calendar: {
            rangeStart: '2026-12-21',
            rangeEnd: '2026-12-27',
            slots: [
                {
                    id: 101,
                    scheduleId: 1,
                    medicalSpecialtyId: 1,
                    medicalSpecialtyName: 'Pediatría',
                    doctorId: 4,
                    doctorName: 'Dra. Sofía Salazar',
                    consultingRoomId: 1,
                    consultingRoom: 'C-101',
                    slotDate: '2026-12-21',
                    startTime: '08:00',
                    endTime: '08:30',
                    slotType: 'attention',
                    visibility: 'public',
                    status: 'available',
                    patientName: null,
                    notes: null,
                },
            ],
            schedules: [
                {
                    id: 1,
                    name: 'Agenda Pediatría L-V',
                    medicalSpecialtyName: 'Pediatría',
                    doctorName: 'Dra. Sofía Salazar',
                    healthCenterName: 'Centro Principal',
                    ambulatoryName: 'Sucursal Norte',
                    consultingRoom: 'C-101',
                    periodTypeLabel: 'Semanal',
                    startDate: '2026-12-21',
                    endDate: '2026-12-27',
                    startTime: '08:00',
                    endTime: '12:00',
                    patientsPerHour: 2,
                    visibility: 'public',
                    visibilityLabel: 'Público',
                    attentionSlotsCount: 8,
                    breakSlotsCount: 1,
                },
            ],
            nonWorkingDays: [],
            dailySummary: {},
            stats: {
                totalAttention: 8,
                publicSlots: 6,
                privateSlots: 2,
                breakBlocks: 1,
            },
        },
        filters: {
            view: 'weekly',
            date: '2026-12-21',
            medical_specialty_id: '1',
            doctor_id: '4',
            visibility: 'public',
            personal: true,
        },
        focusedDoctor: {
            id: 4,
            name: 'Dra. Sofía Salazar',
            photoUrl: null,
            licenseNumber: 'MPPS-44221',
            isActive: true,
            hasOperationalFacility: true,
            specialtyIds: [1],
            specialtyNames: ['Pediatría'],
            healthCenters: [{ id: 1, name: 'Centro Principal' }],
            branches: [{ id: 1, name: 'Sucursal Norte' }],
        },
        availableSpecialties: [{ id: 1, name: 'Pediatría', description: null, imageUrl: null }],
        availableDoctors: [
            {
                id: 4,
                name: 'Dra. Sofía Salazar',
                specialtyIds: [1],
                specialtyNames: ['Pediatría'],
                healthCenterIds: [1],
                ambulatoryIds: [1],
                photoUrl: null,
                licenseNumber: 'MPPS-44221',
            },
        ],
        ...overrides,
    };
}

test('personal mode (?doctor_id=4&personal=1) renders unified header, simplified toolbar, grouped filters, overflow menu, and footer legend', async () => {
    const result = await createInertiaApp({
        page: {
            component: 'appointment_organizer/Index',
            props: {
                auth: {
                    user: { id: 1, name: 'Admin', email: 'admin@test.com', permissions: [] },
                    isSuperuser: true,
                    accessibleModules: ['appointment-organizer', 'doctors'],
                },
                ...buildFixture(),
            },
            url: '/appointment-organizer?doctor_id=4&personal=1',
            version: null,
        },
        resolve: () => OrganizerIndex,
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    const html = result.body;
    // Unified personal header: single h1 with doctor name, no duplicated "Organizador Personal ·"
    const h1Matches = html.match(/<h1[^>]*>[\s\S]*?<\/h1>/g) ?? [];
    assert.equal(h1Matches.length, 1, 'Personal mode must render exactly one <h1>');
    assert.match(h1Matches[0], /Dra\. Sofía Salazar/);
    assert.doesNotMatch(html, /Organizador Personal ·/);

    // Compact back link & inline stats
    assert.match(html, /organizer-back-link[\s\S]*?Doctores/);
    assert.match(html, /organizer-stats-inline/);

    // Simplified toolbar: only Día, Semana, Mes + Filtros + Nueva Agenda + overflow ⋮
    assert.match(html, /id="organizer-filters-btn"/);
    assert.match(html, /aria-label="Filtros \(2 activos\)"/);
    assert.match(html, /id="organizer-more-btn"/);
    assert.match(html, /aria-label="Más opciones"/);
    assert.match(html, /Nueva Agenda/);

    // Secondary buttons must NOT appear inline in the toolbar
    assert.doesNotMatch(html, /Agendas \(\d+\)/);
    assert.doesNotMatch(html, /No laborables \(\d+\)/);

    // Legend sits in <footer> after the calendar stage
    const calendarPos = html.indexOf('organizer-calendar-stage');
    const legendPos = html.indexOf('organizer-footer-legend');
    assert.ok(
        calendarPos >= 0 && legendPos > calendarPos,
        'Footer legend must render after the calendar stage',
    );
});

test('global mode renders Organizador de Citas heading and counts doctor + extended-period filters', async () => {
    const result = await createInertiaApp({
        page: {
            component: 'appointment_organizer/Index',
            props: {
                auth: {
                    user: { id: 1, name: 'Admin', email: 'admin@test.com', permissions: [] },
                    isSuperuser: true,
                    accessibleModules: ['appointment-organizer'],
                },
                ...buildFixture({
                    focusedDoctor: null,
                    filters: {
                        view: 'quarterly',
                        date: '2026-12-21',
                        medical_specialty_id: '1',
                        doctor_id: '4',
                        visibility: 'private',
                        personal: false,
                    },
                }),
            },
            url: '/appointment-organizer?view=quarterly&doctor_id=4',
            version: null,
        },
        resolve: () => OrganizerIndex,
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    const html = result.body;
    assert.match(html, /Organizador de Citas/);
    assert.match(html, /aria-label="Filtros \(4 activos\)"/);
    assert.match(html, /organizer-extended-pill[^>]*>Trimestral</);
});
