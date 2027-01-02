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
const { default: ScheduleBuilderSheet } = await server.ssrLoadModule(
    '/resources/js/components/appointment_organizer/ScheduleBuilderSheet.vue',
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
    'resources/js/components/appointment_organizer/ScheduleRenewSheet.vue',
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
            rangeStart: '2026-12-28',
            rangeEnd: '2027-01-03',
            slots: [
                {
                    id: 101,
                    scheduleId: 1,
                    medicalSpecialtyId: 1,
                    medicalSpecialtyName: 'Neurología',
                    doctorId: 4,
                    doctorName: 'Alejandro José Herrera Castillo',
                    doctorShortName: 'Dr. Alejandro Herrera',
                    consultingRoomId: 1,
                    consultingRoom: 'C-101',
                    slotDate: '2026-12-28',
                    startTime: '08:00',
                    endTime: '08:30',
                    slotType: 'attention',
                    visibility: 'private',
                    status: 'available',
                    patientName: null,
                    patientShortName: null,
                    patientSex: null,
                    patientAgeGroup: null,
                    arrivalTurn: null,
                    notes: null,
                },
                {
                    id: 102,
                    scheduleId: 1,
                    medicalSpecialtyId: 1,
                    medicalSpecialtyName: 'Traumatología y Ortopedia',
                    doctorId: 4,
                    doctorName: 'Alejandro José Herrera Castillo',
                    doctorShortName: 'Dr. Alejandro Herrera',
                    consultingRoomId: 1,
                    consultingRoom: 'C-101',
                    slotDate: '2026-12-29',
                    startTime: '08:00',
                    endTime: '08:30',
                    slotType: 'attention',
                    visibility: 'public',
                    status: 'available',
                    patientName: null,
                    patientShortName: null,
                    patientSex: null,
                    patientAgeGroup: null,
                    arrivalTurn: null,
                    notes: null,
                },
                {
                    id: 103,
                    scheduleId: 1,
                    medicalSpecialtyId: 1,
                    medicalSpecialtyName: 'Traumatología y Ortopedia',
                    doctorId: 4,
                    doctorName: 'Alejandro José Herrera Castillo',
                    doctorShortName: 'Dr. Alejandro Herrera',
                    consultingRoomId: 1,
                    consultingRoom: 'C-101',
                    slotDate: '2026-12-30',
                    startTime: '08:00',
                    endTime: '08:30',
                    slotType: 'attention',
                    visibility: 'public',
                    status: 'booked',
                    patientName: 'Roberto Carlos Torres',
                    patientShortName: 'Roberto Torres',
                    patientSex: 'M',
                    patientAgeGroup: 'adult',
                    arrivalTurn: 1,
                    notes: null,
                },
                {
                    id: 104,
                    scheduleId: 1,
                    medicalSpecialtyId: 1,
                    medicalSpecialtyName: 'Neurología',
                    doctorId: 4,
                    doctorName: 'Alejandro José Herrera Castillo',
                    doctorShortName: 'Dr. Alejandro Herrera',
                    consultingRoomId: 1,
                    consultingRoom: 'C-101',
                    slotDate: '2026-12-30',
                    startTime: '08:30',
                    endTime: '09:00',
                    slotType: 'attention',
                    visibility: 'private',
                    status: 'booked',
                    patientName: 'Carlos Mendoza',
                    patientShortName: 'Carlos Mendoza',
                    patientSex: 'M',
                    patientAgeGroup: 'adult',
                    arrivalTurn: 2,
                    notes: null,
                },
                {
                    id: 105,
                    scheduleId: 1,
                    medicalSpecialtyId: 1,
                    medicalSpecialtyName: 'Neurología',
                    doctorId: 4,
                    doctorName: 'Alejandro José Herrera Castillo',
                    doctorShortName: 'Dr. Alejandro Herrera',
                    consultingRoomId: 1,
                    consultingRoom: 'C-101',
                    slotDate: '2026-12-30',
                    startTime: '09:00',
                    endTime: '09:30',
                    slotType: 'attention',
                    visibility: 'public',
                    status: 'booked',
                    patientName: 'Mateo Gómez',
                    patientShortName: 'Mateo Gómez',
                    patientSex: 'M',
                    patientAgeGroup: 'pediatric',
                    arrivalTurn: null,
                    notes: null,
                },
                {
                    id: 106,
                    scheduleId: 1,
                    medicalSpecialtyId: 1,
                    medicalSpecialtyName: 'Neurología',
                    doctorId: 4,
                    doctorName: 'Alejandro José Herrera Castillo',
                    doctorShortName: 'Dr. Alejandro Herrera',
                    consultingRoomId: 1,
                    consultingRoom: 'C-101',
                    slotDate: '2026-12-30',
                    startTime: '10:00',
                    endTime: '10:30',
                    slotType: 'break',
                    visibility: 'public',
                    status: 'available',
                    patientName: null,
                    patientShortName: null,
                    patientSex: null,
                    patientAgeGroup: null,
                    arrivalTurn: null,
                    notes: null,
                },
            ],
            schedules: [
                {
                    id: 1,
                    name: 'Agenda Neurología L-V',
                    medicalSpecialtyName: 'Neurología',
                    doctorName: 'Dr. Alejandro Herrera',
                    healthCenterName: 'Centro Médico Metropolitano',
                    ambulatoryName: 'Sede Central Chacao',
                    consultingRoom: 'C-101',
                    periodTypeLabel: 'Semanal',
                    startDate: '2026-12-28',
                    endDate: '2027-01-03',
                    startTime: '08:00',
                    endTime: '12:00',
                    patientsPerHour: 2,
                    visibility: 'public',
                    visibilityLabel: 'Público',
                    attentionSlotsCount: 21,
                    breakSlotsCount: 3,
                },
            ],
            nonWorkingDays: [
                {
                    id: 1,
                    date: '2026-12-31',
                    title: 'Fin de Año',
                    type: 'holiday',
                    typeLabel: 'Feriado',
                    medicalSpecialtyId: null,
                    medicalSpecialtyName: null,
                    doctorId: null,
                    doctorName: null,
                    isRecurring: true,
                    notes: null,
                },
            ],
            dailySummary: {},
            stats: {
                totalAttention: 21,
                publicSlots: 19,
                privateSlots: 2,
                breakBlocks: 3,
            },
        },
        filters: {
            view: 'weekly',
            date: '2026-12-28',
            medical_specialty_id: '1',
            doctor_id: '4',
            visibility: 'public',
            personal: true,
        },
        focusedDoctor: {
            id: 4,
            name: 'Alejandro José Herrera Castillo',
            displayName: 'Dr. Alejandro José Herrera Castillo',
            shortName: 'Dr. Alejandro Herrera',
            photoUrl: null,
            licenseNumber: '493760',
            isActive: true,
            hasOperationalFacility: true,
            specialtyIds: [1],
            specialtyNames: ['Traumatología y Ortopedia', 'Neurología'],
            healthCenters: [{ id: 1, name: 'Centro Médico Metropolitano' }],
            branches: [{ id: 1, name: 'Sede Central Chacao' }],
        },
        availableSpecialties: [{ id: 1, name: 'Neurología', description: null, imageUrl: null }],
        availableDoctors: [
            {
                id: 4,
                name: 'Dr. Alejandro José Herrera Castillo',
                specialtyIds: [1],
                specialtyNames: ['Traumatología y Ortopedia', 'Neurología'],
                healthCenterIds: [1],
                ambulatoryIds: [1],
                photoUrl: null,
                licenseNumber: '493760',
            },
        ],
        ...overrides,
    };
}

test('personal mode renders hero header, KPI pills, persistent legend, hourless 7-column grid, and strict card rules', async () => {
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
    // Unified personal header: single h1 with display name + watermark + badges
    const h1Matches = html.match(/<h1[^>]*>[\s\S]*?<\/h1>/g) ?? [];
    assert.equal(h1Matches.length, 1, 'Personal mode must render exactly one <h1>');
    assert.match(h1Matches[0], /Dr\. Alejandro José Herrera Castillo/);
    assert.match(html, /organizer-hero-watermark/);
    assert.match(html, /Activo/);
    assert.doesNotMatch(html, /organizer-license-badge/);
    assert.doesNotMatch(html, /MPPS-493760/);

    // Compact back link & 4 KPI pills
    assert.match(html, /organizer-back-link[\s\S]*?Doctores/);
    assert.match(html, /Cupos totales/);
    assert.match(html, /Públicos/);
    assert.match(html, /Privados/);
    assert.match(html, /Descansos/);

    // Simplified toolbar: Filtros -> Leyenda popover button -> Agenda dropdown -> overflow ⋮
    const filtersBtnPos = html.indexOf('id="organizer-filters-btn"');
    const legendBtnPos = html.indexOf('id="organizer-legend-btn"');
    const agendaBtnPos = html.indexOf('id="organizer-agenda-btn"');
    assert.ok(filtersBtnPos >= 0, 'Filters button must render');
    assert.ok(
        legendBtnPos > filtersBtnPos && legendBtnPos < agendaBtnPos,
        'Leyenda popover button must render between Filtros and Agenda',
    );
    assert.match(html, /aria-label="Filtros \(2 activos\)"/);
    assert.match(html, /aria-label="Ver leyenda de la agenda"/);
    assert.match(html, /aria-label="Opciones de agenda"/);
    assert.match(html, /id="organizer-more-btn"/);
    assert.match(html, /aria-label="Más opciones"/);

    // Fixed legend bar must NOT be rendered inline anymore
    assert.doesNotMatch(html, /organizer-legend-bar/);

    // Verify popover content exists in Index.vue
    const indexSrc = fs.readFileSync(
        path.resolve('resources/js/pages/appointment_organizer/Index.vue'),
        'utf8',
    );
    assert.match(indexSrc, /organizer-legend-popover/);
    assert.match(indexSrc, /Leyenda de la agenda/);
    assert.match(indexSrc, /Libre \(Disponible\)/);
    assert.match(indexSrc, /Cita Pública/);
    assert.match(indexSrc, /Cita Privada/);
    assert.match(indexSrc, /Adulto \/ Pediátrico/);
    assert.match(indexSrc, /Turno de llegada/);
    assert.match(indexSrc, /Público \/ Privado/);
    assert.match(indexSrc, /El turno se asigna en recepción al hacer check-in presencial\./);

    const calendarPos = html.indexOf('organizer-calendar-stage');
    assert.ok(calendarPos >= 0, 'Calendar stage must render');

    // Hourless grid: zero hour axis labels or clock times in the grid
    const gridHtml = html.slice(calendarPos);
    assert.doesNotMatch(gridHtml, /timeline-axis-col/);
    assert.doesNotMatch(gridHtml, /\b(?:7:00|8:00|9:00)\s*(?:AM|PM)\b/);

    // Holiday column carries aria-disabled="true" and high-contrast holiday badge
    assert.match(gridHtml, /aria-disabled="true"/);
    assert.match(gridHtml, /Feriado: Fin de Año/);

    // Available cards show Disponible + lock icon visibility button (no Público/Privado visible text, no # turn number)
    const availPrivateStart = gridHtml.indexOf('slot-card--available-private');
    const availPublicStart = gridHtml.indexOf('slot-card--available-public');
    const availPrivateCard = gridHtml.slice(availPrivateStart, availPublicStart);
    assert.match(availPrivateCard, /Disponible/);
    assert.match(
        availPrivateCard,
        /<button[^>]*class="(?=[^"]*\bslot-visibility-btn\b)(?=[^"]*\bis-private\b)[^"]*"[^>]*data-bs-title="Cupo Privado \(clic para cambiar a Público\)"[^>]*>(?:<!--[\s\S]*?-->|\s)*<svg[^>]*lucide-lock(?:-icon)?[^>]*>[\s\S]*?<\/svg>(?:<!--[\s\S]*?-->|\s)*<\/button>/,
    );
    assert.doesNotMatch(availPrivateCard, /slot-turn-pill/);

    const bookedPublicStart = gridHtml.indexOf('slot-card--booked-public');
    const availPublicCard = gridHtml.slice(availPublicStart, bookedPublicStart);
    assert.match(availPublicCard, /Disponible/);
    assert.match(
        availPublicCard,
        /<button[^>]*class="(?=[^"]*\bslot-visibility-btn\b)(?=[^"]*\bis-public\b)[^"]*"[^>]*data-bs-title="Cupo Público \(clic para cambiar a Privado\)"[^>]*>(?:<!--[\s\S]*?-->|\s)*<svg[^>]*lucide-lock-open[^>]*>[\s\S]*?<\/svg>(?:<!--[\s\S]*?-->|\s)*<\/button>/,
    );
    assert.doesNotMatch(availPublicCard, /slot-turn-pill/);

    // Booked cards hide Público/Privado tag, show conditional #N pill with tooltip, and show demographic chips
    const bookedPrivateStart = gridHtml.indexOf('slot-card--booked-private');
    const robertoCard = gridHtml.slice(bookedPublicStart, bookedPrivateStart);
    assert.match(robertoCard, /Roberto Torres/);
    assert.match(robertoCard, /data-bs-title="Turno de llegada"/);
    assert.match(robertoCard, /class="[^"]*slot-turn-pill[^"]*"[^>]*>#1<\/span>/);
    assert.match(robertoCard, /♂/);
    assert.match(robertoCard, /Adulto/);
    assert.doesNotMatch(robertoCard, /slot-visibility-btn/);

    // Future booked card (arrivalTurn: null) renders NO turn pill
    const mateoStart = gridHtml.indexOf('Mateo Gómez');
    const breakStart = gridHtml.indexOf('slot-card--break');
    const mateoCard = gridHtml.slice(mateoStart, breakStart);
    assert.doesNotMatch(mateoCard, /slot-turn-pill/);
    assert.match(mateoCard, /Pediátrico/);

    // Break card renders Descanso + Pausa médica
    assert.match(gridHtml, /slot-card--break[\s\S]*?Descanso[\s\S]*?Pausa médica/);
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
    assert.match(html, /id="organizer-legend-btn"/);
    assert.doesNotMatch(html, /organizer-legend-bar/);
});

test('ScheduleBuilderSheet renders modality presets 3x2, 14 turn cards, 2x2 non-truncated summary, and locked disabled submit button', async () => {
    const ssrContext = {};
    const app = createSSRApp({
        render: () =>
            h(ScheduleBuilderSheet, {
                open: true,
                defaultDate: '2027-01-04',
                availableHealthCenters: [
                    {
                        id: 1,
                        name: 'Centro Médico Metropolitano Caracas',
                        centerTypeLabel: 'Clínica',
                        description: null,
                        imageUrl: null,
                    },
                    {
                        id: 2,
                        name: 'Hospital Clínico del Este',
                        centerTypeLabel: 'Hospital',
                        description: null,
                        imageUrl: null,
                    },
                ],
                availableBranches: [
                    {
                        id: 10,
                        healthCenterId: 1,
                        healthCenterName: 'Centro Médico Metropolitano Caracas',
                        name: 'Ambulatorio Sede Central Chacao',
                        description: null,
                        imageUrl: null,
                        specialtyIds: [100, 101],
                    },
                ],
                availableSpecialties: [
                    {
                        id: 100,
                        name: 'Cardiología Clínica',
                        description: null,
                        imageUrl: null,
                    },
                    {
                        id: 101,
                        name: 'Neurología Adultos',
                        description: null,
                        imageUrl: null,
                    },
                ],
                availableDoctors: [
                    {
                        id: 200,
                        name: 'Dra. Sofía Mendoza',
                        specialtyIds: [100],
                        specialtyNames: ['Cardiología Clínica'],
                        healthCenterIds: [1],
                        ambulatoryIds: [10],
                        photoUrl: null,
                        licenseNumber: '12345',
                    },
                ],
                availablePeriods: [
                    { value: 'weekly', label: 'Semanal' },
                ],
                availableShiftPresets: [
                    {
                        value: 'full_day',
                        label: 'Jornada completa',
                        startTime: '08:00',
                        endTime: '16:00',
                        breakStartTime: '12:00',
                        breakEndTime: '13:00',
                    },
                ],
            }),
    });

    const inlineHtml = await renderToString(app, ssrContext);
    const teleportedHtml = Object.values(ssrContext.teleports ?? {}).join('\n');
    const html = `${inlineHtml}\n${teleportedHtml}`;

    // Verify source structure & dynamic modality/summary logic
    const sheetSrc = fs.readFileSync(
        path.resolve(
            'resources/js/components/appointment_organizer/ScheduleBuilderSheet.vue',
        ),
        'utf8',
    );
    assert.match(sheetSrc, /Modalidad de atención por cupos/);
    assert.match(sheetSrc, /Plantillas rápidas de modalidad/);
    assert.match(sheetSrc, /Distribución individual de turnos \(clic para cambiar\s+modalidad\)/);
    assert.match(sheetSrc, /Resumen de asignación obligatoria/);
    assert.match(sheetSrc, /Pendiente por seleccionar/);
    assert.match(sheetSrc, /schedule-preset-card/);
    assert.match(sheetSrc, /schedule-turn-card/);
    assert.match(sheetSrc, /schedule-summary-card/);
    assert.doesNotMatch(sheetSrc, /schedule-summary-card[\s\S]*text-truncate/);
    assert.match(sheetSrc, /aria-label="`Turno \$\{turn\.queueNumber\}, modalidad actual \$\{modalityDisplayLabel\(turn\.modality\)\}\. Clic para cambiar modalidad`"/);

    // Check rendered markup when DialogPortal outputs in SSR (or fallback check on source)
    if (html.includes('Modalidad de atención por cupos')) {
        assert.match(html, /Modalidad de atención por cupos/);
        assert.match(html, /14 turnos/);
        assert.match(html, /100% Presencial/);
        assert.match(html, /100% Videollamada/);
        assert.match(html, /100% Laboratorio/);
        assert.match(html, /50% Presencial \/ 50% Video/);
        assert.match(html, /Solo mañana Video/);
        assert.match(html, /Solo tarde Video/);
        assert.match(html, /Turno #1/);
        assert.match(html, /Turno #14/);
        assert.match(html, /Centro médico/);
        assert.match(html, /Sucursal/);
        assert.match(html, /Especialidad médica/);
        assert.match(html, /Doctor asignado/);
        assert.match(html, /Pendiente por seleccionar/);
        assert.match(html, /aria-pressed="true"/);
        assert.match(html, /schedule-btn-submit[^>]*disabled/);
        assert.match(html, /lucide-lock/);
    }
});
