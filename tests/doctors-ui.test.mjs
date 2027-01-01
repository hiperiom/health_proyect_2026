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
    cacheDir: path.resolve('node_modules/.vite-test-doctors-ui'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const { default: DoctorsIndex } = await server.ssrLoadModule(
    '/resources/js/pages/doctors/Index.vue',
);

const DOCTOR_VUE_FILES = [
    'resources/js/pages/doctors/Index.vue',
    'resources/js/components/doctors/DoctorTable.vue',
    'resources/js/components/doctors/DoctorDetailSheet.vue',
    'resources/js/components/doctors/DoctorFormSheet.vue',
    'resources/js/components/doctors/DoctorPhotoCropper.vue',
    'resources/js/components/doctors/DoctorSignatureField.vue',
    'resources/js/components/doctors/DoctorStampField.vue',
    'resources/js/components/doctors/DoctorTitlesList.vue',
];

const RESIDUAL_TAILWIND_REGEX =
    /(?<![\w-])(?:(?:space-y-\d|space-x-\d|size-\d+(?:\.\d+)?|text-muted-foreground|text-foreground|bg-card|bg-primary\/\d+|text-emerald-\d+|bg-emerald-\d+|text-amber-\d+|bg-amber-\d+|border-emerald-\d+|border-amber-\d+|shrink-0|truncate|tabular-nums|grid-cols-\d|max-h-\d+|z-\[\d+\]|pl-\d+|pr-\d+|mr-\d+|ml-\d+|w-44|w-36|w-20|h-28|h-36)(?![\w-])|dark:|sm:max-w-|sm:grid-cols-)/;

test('all 8 doctors Vue files contain zero residual Tailwind utilities and zero scoped :global dark leaks', () => {
    for (const relPath of DOCTOR_VUE_FILES) {
        const content = fs.readFileSync(path.resolve(relPath), 'utf8');
        const templateMatch = content.match(/<template>[\s\S]*<\/template>/);
        const template = templateMatch ? templateMatch[0] : content;
        const tailwindMatches = template.match(new RegExp(RESIDUAL_TAILWIND_REGEX, 'g'));

        assert.equal(
            tailwindMatches,
            null,
            `Unexpected Tailwind classes in ${relPath}: ${tailwindMatches?.join(', ')}`,
        );

        assert.doesNotMatch(
            content,
            /:global\(\s*\[data-bs-theme=['"]dark['"]\]\s*\)/,
            `Forbidden scoped :global dark rule in ${relPath}`,
        );
    }
});

test('doctors index renders search + grouped filters dropdown and attention/profile columns matching the model', async () => {
    const fixture = {
        data: [
            {
                id: 1,
                userId: 10,
                name: 'Dra. Sofía Salazar',
                email: 'sofia@clinica.test',
                status: 'active',
                statusLabel: 'Activo',
                statusColorClass: null,
                licenseNumber: 'MPPS-12345',
                hireDate: '2022-01-10',
                bio: null,
                signatureUrl: '/storage/sig.png',
                stampUrl: '/storage/stamp.png',
                isActive: true,
                usersProfileId: 10,
                photoUrl: null,
                firstName: 'Sofía',
                lastName: 'Salazar',
                nacionality: 'V',
                dni: '12345678',
                birthDate: '1988-05-12',
                gender: 'F',
                phoneMobile: '04141234567',
                phoneLandline: null,
                stateId: 1,
                stateName: 'Miranda',
                municipalityId: 1,
                municipalityName: 'Chacao',
                parishId: 1,
                parishName: 'Chacao',
                address: 'Av. Principal',
                specialtyIds: [1, 2, 3],
                specialties: [
                    { id: 1, name: 'Cardiología', parent_id: null },
                    { id: 2, name: 'Medicina Interna', parent_id: null },
                    { id: 3, name: 'Pediatría', parent_id: null },
                ],
                practiceLocations: [],
                attentionDays: [1, 3, 5],
                attentionSummary: {
                    hasActiveSchedule: true,
                    totalUpcomingBookings: 22,
                    days: [
                        { day: 1, short: 'L', label: 'Lunes', attends: true, bookingsCount: 12 },
                        { day: 2, short: 'M', label: 'Martes', attends: false, bookingsCount: 0 },
                        { day: 3, short: 'X', label: 'Miércoles', attends: true, bookingsCount: 10 },
                        { day: 4, short: 'J', label: 'Jueves', attends: false, bookingsCount: 0 },
                        { day: 5, short: 'V', label: 'Viernes', attends: true, bookingsCount: 0 },
                        { day: 6, short: 'S', label: 'Sábado', attends: false, bookingsCount: 0 },
                        { day: 7, short: 'D', label: 'Domingo', attends: false, bookingsCount: 0 },
                    ],
                },
                profileCompletion: {
                    percentage: 82,
                    completed: 9,
                    total: 11,
                    hasSignature: true,
                    hasStamp: true,
                    missingLabels: ['Fotografía', 'Títulos'],
                },
                hasAgenda: true,
                bookableSpecialtyId: 1,
                titles: [],
                titlesCount: 0,
                verifiedTitlesCount: 0,
                createdAt: null,
                updatedAt: null,
            },
        ],
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 1,
        from: 1,
        to: 1,
    };

    const result = await createInertiaApp({
        page: {
            component: 'doctors/Index',
            props: {
                auth: {
                    user: { id: 1, name: 'Admin', email: 'admin@test.com', permissions: ['appointment-organizer.read'] },
                    isSuperuser: true,
                    accessibleModules: ['doctors', 'appointment-organizer'],
                },
                items: fixture,
                filters: { specialty_id: '1', status: 'active' },
                availableSpecialties: [
                    { id: 1, name: 'Cardiología', parent_id: null },
                ],
            },
            url: '/doctors?specialty_id=1&status=active',
            version: null,
        },
        resolve: () => DoctorsIndex,
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    const html = result.body;
    const searchPos = html.indexOf('id="tour-search"');
    const filtersPos = html.indexOf('id="tour-filters"');

    assert.ok(searchPos >= 0 && filtersPos > searchPos, 'Filters dropdown button must appear right after search input');
    assert.match(html, /class="(?=[^"]*\bdoctors-filter-trigger\b)(?=[^"]*\bhas-active\b)[^"]*"/);
    assert.match(html, /aria-label="Filtros \(2 activos\)"/);
    assert.match(html, /Atención \/ Pacientes/);
    assert.match(html, /Perfil/);
    assert.match(html, /class="(?=[^"]*\bdoctors-day-pill\b)(?=[^"]*\bis-booked\b)[^"]*"/);
    assert.match(html, /class="(?=[^"]*\bdoctors-day-pill\b)(?=[^"]*\bis-open\b)[^"]*"/);
    assert.match(html, /class="(?=[^"]*\bdoctors-day-pill\b)(?=[^"]*\bis-off\b)[^"]*"/);
    assert.match(html, /82%/);
    assert.match(html, /\+1/);

    // Gestionar agenda renders outside the dropdown as icon-only button
    assert.match(
        html,
        /<button[^>]*doctors-agenda-btn[^>]*aria-label="Gestionar agenda de Dra\. Sofía Salazar"[^>]*>(?:<!--[\s\S]*?-->|\s)*<svg[\s\S]*?<\/svg>(?:<!--[\s\S]*?-->|\s)*<\/button>/,
    );
    assert.doesNotMatch(html, /doctors-renew-btn/);

    const tableSrc = fs.readFileSync(
        path.resolve('resources/js/components/doctors/DoctorTable.vue'),
        'utf8',
    );
    const dropdownBlocks =
        tableSrc.match(/<DropdownMenuContent[\s\S]*?<\/DropdownMenuContent>/g) ?? [];

    assert.equal(dropdownBlocks.length, 2, 'Expected mobile and desktop DropdownMenuContent blocks');

    for (const block of dropdownBlocks) {
        assert.doesNotMatch(block, /Gestionar agenda/);
        assert.doesNotMatch(block, /Renovar agenda/);
    }

    assert.match(tableSrc, /Renovar agenda/);
    assert.match(tableSrc, /Agenda vencida/);
});

test('doctors index renders Agenda vencida pill when doctor has only expired schedules', async () => {
    const expiredFixture = {
        data: [
            {
                id: 2,
                userId: 11,
                name: 'Dr. Marcos Rivas',
                email: 'marcos@clinica.test',
                status: 'active',
                statusLabel: 'Activo',
                statusColorClass: null,
                licenseNumber: 'MPPS-99999',
                hireDate: '2022-01-10',
                bio: null,
                signatureUrl: null,
                stampUrl: null,
                isActive: true,
                usersProfileId: 11,
                photoUrl: null,
                firstName: 'Marcos',
                lastName: 'Rivas',
                nacionality: 'V',
                dni: '87654321',
                birthDate: '1985-03-10',
                gender: 'M',
                phoneMobile: '04141112233',
                phoneLandline: null,
                stateId: 1,
                stateName: 'Miranda',
                municipalityId: 1,
                municipalityName: 'Chacao',
                parishId: 1,
                parishName: 'Chacao',
                address: 'Av. Este',
                specialtyIds: [],
                specialties: [],
                practiceLocations: [],
                attentionDays: [],
                attentionSummary: {
                    hasActiveSchedule: false,
                    totalUpcomingBookings: 0,
                    days: [],
                },
                profileCompletion: {
                    percentage: 50,
                    completed: 5,
                    total: 10,
                    hasSignature: false,
                    hasStamp: false,
                    missingLabels: [],
                },
                hasAgenda: false,
                hasRenewableSchedule: true,
                renewableSchedulesCount: 1,
                latestScheduleEndDate: '2026-11-08',
                hasExpiredSchedule: true,
                bookableSpecialtyId: null,
                titles: [],
                titlesCount: 0,
                verifiedTitlesCount: 0,
                createdAt: null,
                updatedAt: null,
            },
        ],
        current_page: 1,
        last_page: 1,
        per_page: 10,
        total: 1,
        from: 1,
        to: 1,
    };

    const result = await createInertiaApp({
        page: {
            component: 'doctors/Index',
            props: {
                auth: {
                    user: { id: 1, name: 'Admin', email: 'admin@test.com', permissions: ['appointment-organizer.read', 'appointment-organizer.update'] },
                    isSuperuser: true,
                    accessibleModules: ['doctors', 'appointment-organizer'],
                },
                items: expiredFixture,
                filters: {},
                availableSpecialties: [],
            },
            url: '/doctors',
            version: null,
        },
        resolve: () => DoctorsIndex,
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    assert.match(result.body, /Agenda vencida/);
    assert.match(
        result.body,
        /<button[^>]*doctors-renew-btn[^>]*is-expired[^>]*aria-label="Renovar agenda de Dr\. Marcos Rivas"[^>]*>(?:<!--[\s\S]*?-->|\s)*<svg[\s\S]*?<\/svg>(?:<!--[\s\S]*?-->|\s)*<\/button>/,
    );
});
