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
    cacheDir: path.resolve('node_modules/.vite-test-patient-relatives'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const { default: PatientRelativesPage } = await server.ssrLoadModule(
    '/resources/js/pages/patient_relatives/Index.vue',
);
const { default: PatientFamilyTreePage } = await server.ssrLoadModule(
    '/resources/js/pages/patient_relatives/FamilyTree.vue',
);
const { buildPatientRelativesTourSteps } = await server.ssrLoadModule(
    '/resources/js/lib/patientRelativesTour.ts',
);
const { buildPatientFamilyTreeTourSteps } = await server.ssrLoadModule(
    '/resources/js/lib/patientFamilyTreeTour.ts',
);
const { buildRelativeFormTourSteps } = await server.ssrLoadModule(
    '/resources/js/lib/relativeFormTour.ts',
);

async function renderPatientRelatives(overrides = {}) {
    const result = await createInertiaApp({
        page: {
            component: 'patient_relatives/Index',
            props: {
                relatives: [],
                summary: {
                    total: 0,
                    hasFather: false,
                    hasMother: false,
                    childrenCount: 0,
                },
                availableRelationships: [],
                availableNacionalities: [],
                availableGenders: [],
                availableDelegationReasons: [],
                availableStates: [],
                availableMunicipalities: [],
                today: '2026-12-20',
                titularPhone: null,
                ...overrides,
            },
            url: '/patient-dashboard/relatives',
            version: null,
        },
        resolve: () => PatientRelativesPage,
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    return result.body;
}

test('patient relatives page renders tour button after Registrar familiar and tour anchors in empty state', async () => {
    const html = await renderPatientRelatives();

    assert.match(html, /Mis Familiares/);
    assert.doesNotMatch(html, /Volver al Dashboard/);
    assert.match(html, /id="go-to-family-tree-btn"/);
    assert.match(html, /id="open-register-relative-btn"/);
    assert.match(html, /id="tour-relatives-help-btn"/);
    assert.match(html, /id="tour-relatives-kpis"/);
    assert.match(html, /id="tour-relatives-filters"/);
    assert.match(html, /id="tour-relatives-list"/);
    assert.doesNotMatch(html, /id="tour-relatives-first-card-actions"/);

    const registerPos = html.indexOf('id="open-register-relative-btn"');
    const tourPos = html.indexOf('id="tour-relatives-help-btn"');
    assert.ok(
        registerPos >= 0 && tourPos > registerPos,
        'Expected tour button immediately to the right of Registrar familiar',
    );
    const relTourBtn = html.match(
        /<button\b[^>]*id="tour-relatives-help-btn"[^>]*>([\s\S]*?)<\/button>/,
    );
    assert.ok(relTourBtn, 'Expected relatives tour button markup');
    assert.doesNotMatch(relTourBtn[1], /Guía/);

    const listStart = html.indexOf('id="tour-relatives-list"');
    assert.ok(listStart >= 0, 'Expected #tour-relatives-list container');
    const listHtml = html.slice(listStart);
    assert.doesNotMatch(listHtml, /Registrar familiar/);
});

test('patient relatives page renders card actions tour anchor when populated', async () => {
    const html = await renderPatientRelatives({
        relatives: [
            {
                id: 7,
                userId: 22,
                relationshipType: 'madre',
                relationshipLabel: 'Madre',
                fullName: 'María Pérez',
                initials: 'MP',
                formattedDni: 'V-12345678',
                birthDate: '1965-05-10',
                age: 61,
                genderLabel: 'Femenino',
                email: 'maria@example.test',
                phoneMobile: '04141234567',
                stateName: 'Miranda',
                municipalityName: 'Chacao',
                isMinor: false,
                canManageAppointments: false,
                delegationReason: null,
                delegationReasonLabel: null,
                delegationNotes: null,
                hasSupportDocument: false,
                supportDocumentUrl: null,
            },
        ],
        summary: {
            total: 1,
            hasFather: false,
            hasMother: true,
            childrenCount: 0,
        },
    });

    assert.match(html, /María Pérez/);
    assert.match(html, /id="tour-relatives-first-card-actions"/);
});

test('buildPatientRelativesTourSteps returns ordered steps for empty and populated views', () => {
    const emptySteps = buildPatientRelativesTourSteps({
        hasRelatives: false,
        totalRelatives: 0,
        parentsCount: 0,
        childrenCount: 0,
        hasActiveFilter: false,
    });

    assert.equal(emptySteps.length, 6);
    assert.equal(emptySteps[0].popover.title, '¿Cómo funciona Mis Familiares?');
    assert.equal(emptySteps[1].element, '#open-register-relative-btn');
    assert.equal(emptySteps[2].element, '#go-to-family-tree-btn');
    assert.equal(emptySteps[3].element, '#tour-relatives-kpis');
    assert.equal(emptySteps[4].element, '#tour-relatives-filters');
    assert.equal(emptySteps[5].element, '#tour-relatives-list');

    const populatedSteps = buildPatientRelativesTourSteps({
        hasRelatives: true,
        totalRelatives: 3,
        parentsCount: 2,
        childrenCount: 1,
        hasActiveFilter: true,
    });

    assert.equal(populatedSteps.length, 7);
    assert.match(populatedSteps[3].popover.description, /2 de 2/);
    assert.equal(populatedSteps[6].element, '#tour-relatives-first-card-actions');
});

test('patient relatives header actions always stay in a single aligned row with adaptive mobile labels', async () => {
    const html = await renderPatientRelatives();

    const actionsContainer = html.match(
        /<div[^>]*class="relatives-header-actions"[^>]*>([\s\S]*?)<\/div>\s*<\/div>/,
    );
    assert.ok(actionsContainer, 'Expected .relatives-header-actions container');
    assert.doesNotMatch(
        html.match(/<div[^>]*class="relatives-header-actions"[^>]*>/)?.[0] ?? '',
        /\bflex-wrap\b/,
    );

    const treeBtn = html.match(
        /<a\b[^>]*id="go-to-family-tree-btn"[^>]*>([\s\S]*?)<\/a>/,
    );
    const registerBtn = html.match(
        /<button\b[^>]*id="open-register-relative-btn"[^>]*>([\s\S]*?)<\/button>/,
    );
    assert.ok(treeBtn && registerBtn, 'Expected tree and register buttons');
    assert.match(
        treeBtn[1],
        /<span\b[^>]*class="d-none d-sm-inline"[^>]*>Ver árbol genealógico<\/span>/,
    );
    assert.match(
        treeBtn[1],
        /<span\b[^>]*class="d-sm-none"[^>]*>Árbol<\/span>/,
    );
    assert.match(
        registerBtn[1],
        /<span\b[^>]*class="d-none d-sm-inline"[^>]*>Registrar familiar<\/span>/,
    );
    assert.match(
        registerBtn[1],
        /<span\b[^>]*class="d-sm-none"[^>]*>Registrar<\/span>/,
    );

    const source = await readFile(
        path.resolve('resources/js/pages/patient_relatives/Index.vue'),
        'utf8',
    );
    const actionsCss = source.match(/\.relatives-header-actions\s*\{([\s\S]*?)\}/);
    const actionBtnCss = source.match(/\.relatives-action-btn\s*\{([\s\S]*?)\}/);
    const tourBtnCss = source.match(/\.relative-tour-btn\s*\{([\s\S]*?)\}/);

    assert.ok(actionsCss && actionBtnCss && tourBtnCss);
    assert.match(actionsCss[1], /flex-wrap:\s*nowrap;/);
    assert.match(actionsCss[1], /justify-content:\s*flex-end;/);
    assert.match(actionsCss[1], /align-self:\s*flex-end;/);
    assert.match(actionBtnCss[1], /white-space:\s*nowrap;/);
    assert.match(actionBtnCss[1], /height:\s*2\.75rem;/);
    assert.match(tourBtnCss[1], /height:\s*2\.75rem;/);
});

test('patient relatives KPIs always render as a 3-column single row with compact mobile layout', async () => {
    const html = await renderPatientRelatives();

    const kpisMatch = html.match(
        /<div\b[^>]*id="tour-relatives-kpis"[^>]*>([\s\S]*?)<\/div>\s*<!-- Filtros/,
    );
    const kpisTag =
        html.match(/<div\b[^>]*id="tour-relatives-kpis"[^>]*>/)?.[0] ?? '';
    assert.match(kpisTag, /\brelatives-kpi-grid\b/);
    assert.doesNotMatch(html, /col-12 col-sm-4/);

    const kpisHtml = kpisMatch ? kpisMatch[1] : html;
    assert.match(
        kpisHtml,
        /<span\b[^>]*class="d-none d-sm-inline"[^>]*>Familiares vinculados<\/span>/,
    );
    assert.match(
        kpisHtml,
        /<span\b[^>]*class="d-sm-none"[^>]*>Familiares<\/span>/,
    );
    assert.match(
        kpisHtml,
        /<span\b[^>]*class="d-none d-sm-inline"[^>]*>Padres registrados<\/span>/,
    );
    assert.match(
        kpisHtml,
        /<span\b[^>]*class="d-sm-none"[^>]*>Padres<\/span>/,
    );
    assert.match(
        kpisHtml,
        /<span\b[^>]*class="d-none d-sm-inline"[^>]*>Hijos registrados<\/span>/,
    );
    assert.match(
        kpisHtml,
        /<span\b[^>]*class="d-sm-none"[^>]*>Hijos<\/span>/,
    );

    const source = await readFile(
        path.resolve('resources/js/pages/patient_relatives/Index.vue'),
        'utf8',
    );
    const gridCss = source.match(/\.relatives-kpi-grid\s*\{([\s\S]*?)\}/);
    const mobileBodyCss = source.match(/\.relative-kpi-body\s*\{([\s\S]*?)\}/);
    const smMediaMatch = source.match(
        /@media\s*\(min-width:\s*576px\)\s*\{\s*\.relatives-kpi-grid\s*\{[\s\S]*?\}\s*\.relative-kpi-body\s*\{([\s\S]*?)\}/,
    );

    assert.ok(gridCss && mobileBodyCss && smMediaMatch);
    assert.match(
        gridCss[1],
        /grid-template-columns:\s*repeat\(3,\s*minmax\(0,\s*1fr\)\);/,
    );
    assert.match(mobileBodyCss[1], /flex-direction:\s*column-reverse;/);
    assert.match(smMediaMatch[1], /flex-direction:\s*row;/);
});

test('buildRelativeFormTourSteps adapts ordered steps for adult, delegated adult, and minor child modes', () => {
    const adultSteps = buildRelativeFormTourSteps({
        relationshipType: 'padre',
        isMinorChild: false,
        calculatedAge: 58,
        hasFather: false,
        hasMother: true,
        enableDelegation: false,
        hasTitularPhone: true,
        canSubmit: false,
    });

    assert.equal(adultSteps.length, 7);
    assert.equal(adultSteps[0].popover.title, '¿Cómo llenar el registro de familiar?');
    assert.equal(adultSteps[1].element, '#tour-relative-relationship');
    assert.match(adultSteps[1].popover.description, /Madre/);
    assert.equal(adultSteps[2].element, '#tour-relative-identity');
    assert.equal(adultSteps[3].element, '#tour-relative-contact');
    assert.equal(adultSteps[4].element, '#tour-relative-address');
    assert.equal(adultSteps[5].element, '#tour-relative-delegation');
    assert.equal(adultSteps[6].element, '#tour-relative-form-footer');
    assert.equal(
        adultSteps.some((step) => step.element === '#tour-relative-minor-notice'),
        false,
    );
    assert.equal(
        adultSteps.some((step) => step.element === '#tour-relative-delegation-fields'),
        false,
    );

    const delegatedSteps = buildRelativeFormTourSteps({
        relationshipType: 'madre',
        isMinorChild: false,
        calculatedAge: 74,
        hasFather: false,
        hasMother: false,
        enableDelegation: true,
        hasTitularPhone: true,
        canSubmit: true,
    });

    assert.equal(delegatedSteps.length, 8);
    assert.equal(delegatedSteps[6].element, '#tour-relative-delegation-fields');
    assert.equal(delegatedSteps[7].element, '#tour-relative-form-footer');
    assert.match(delegatedSteps[7].popover.description, /listo para enviar/);

    const minorSteps = buildRelativeFormTourSteps({
        relationshipType: 'hijo',
        isMinorChild: true,
        calculatedAge: 9,
        hasFather: false,
        hasMother: false,
        enableDelegation: false,
        hasTitularPhone: true,
        canSubmit: false,
    });

    assert.equal(minorSteps.length, 7);
    assert.equal(minorSteps[3].element, '#tour-relative-minor-notice');
    assert.match(minorSteps[3].popover.description, /9 años/);
    assert.match(minorSteps[3].popover.description, /opcionales/);
    assert.match(minorSteps[4].popover.description, /correo electrónico es opcional/);
    assert.equal(
        minorSteps.some((step) => step.element === '#tour-relative-delegation'),
        false,
    );
    assert.equal(
        minorSteps.some((step) => step.element === '#tour-relative-delegation-fields'),
        false,
    );
});

test('RelativeFormSheet places icon-only tour button right-aligned beside description with modal guards and anchors', async () => {
    const source = await readFile(
        path.resolve('resources/js/components/patient_dashboard/RelativeFormSheet.vue'),
        'utf8',
    );

    assert.match(source, /import\s+'driver\.js\/dist\/driver\.css';/);

    const descriptionRow = source.match(
        /<div\s+class="relative-sheet-description-row">([\s\S]*?)<\/div>\s*<\/SheetHeader>/,
    );
    assert.ok(descriptionRow, 'Expected .relative-sheet-description-row inside SheetHeader');

    const descPos = descriptionRow[1].indexOf('<SheetDescription');
    const tourBtnPos = descriptionRow[1].indexOf('id="tour-relative-form-help-btn"');
    assert.ok(
        descPos >= 0 && tourBtnPos > descPos,
        'Expected tour button immediately to the right of SheetDescription',
    );

    const tourBtn = descriptionRow[1].match(
        /<button\b[^>]*id="tour-relative-form-help-btn"[^>]*>([\s\S]*?)<\/button>/,
    );
    assert.ok(tourBtn, 'Expected #tour-relative-form-help-btn markup');
    assert.match(tourBtn[1], /<HelpCircle\b/);
    assert.equal(
        tourBtn[1].replace(/<[^>]+>/g, '').trim(),
        '',
        'Expected tour button to be icon-only with no visible text',
    );

    const descRowCss = source.match(/\.relative-sheet-description-row\s*\{([\s\S]*?)\}/);
    const tourBtnCss = source.match(/\.relative-form-tour-btn\s*\{([\s\S]*?)\}/);
    assert.ok(descRowCss && tourBtnCss, 'Expected alignment CSS rules');
    assert.match(descRowCss[1], /display:\s*flex;/);
    assert.match(descRowCss[1], /align-items:\s*center;/);
    assert.match(descRowCss[1], /justify-content:\s*space-between;/);
    assert.match(tourBtnCss[1], /display:\s*inline-flex;/);
    assert.match(tourBtnCss[1], /align-items:\s*center;/);
    assert.match(tourBtnCss[1], /justify-content:\s*center;/);
    assert.match(tourBtnCss[1], /width:\s*2\.75rem;/);
    assert.match(tourBtnCss[1], /height:\s*2\.75rem;/);

    const expectedAnchorIds = [
        'tour-relative-relationship',
        'tour-relative-identity',
        'tour-relative-minor-notice',
        'tour-relative-contact',
        'tour-relative-address',
        'tour-relative-delegation',
        'tour-relative-delegation-fields',
        'tour-relative-form-footer',
    ];

    for (const id of expectedAnchorIds) {
        assert.match(source, new RegExp(`id="${id}"`), `Missing anchor #${id}`);
    }

    assert.match(source, /@pointer-down-outside="handleSheetOutsideEvent"/);
    assert.match(source, /@focus-outside="handleSheetOutsideEvent"/);
    assert.match(source, /@interact-outside="handleSheetOutsideEvent"/);
    assert.match(source, /@escape-key-down="handleSheetEscapeKeyDown"/);
});

async function renderPatientFamilyTree(overrides = {}) {
    const result = await createInertiaApp({
        page: {
            component: 'patient_relatives/FamilyTree',
            props: {
                tree: {
                    self: {
                        relativeId: null,
                        userId: 1,
                        role: 'self',
                        roleLabel: 'Tú (Titular)',
                        fullName: 'Juan Pérez',
                        initials: 'JP',
                        formattedDni: 'V-12345678',
                        birthDate: '1990-01-10',
                        age: 36,
                        genderLabel: 'Masculino',
                        phoneMobile: '04141234567',
                        email: 'juan@example.test',
                        photoUrl: null,
                    },
                    parents: {
                        father: null,
                        mother: null,
                    },
                    children: [],
                    summary: {
                        total: 0,
                        hasFather: false,
                        hasMother: false,
                        childrenCount: 0,
                    },
                },
                availableRelationships: [],
                availableNacionalities: [],
                availableGenders: [],
                availableDelegationReasons: [],
                availableStates: [],
                availableMunicipalities: [],
                today: '2026-12-20',
                ...overrides,
            },
            url: '/patient-dashboard/family-tree',
            version: null,
        },
        resolve: () => PatientFamilyTreePage,
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    return result.body;
}

test('family tree page renders icon-only tour button right after Registrar familiar and all generation anchors', async () => {
    const html = await renderPatientFamilyTree();

    assert.match(html, /Árbol Genealógico Familiar/);
    assert.doesNotMatch(html, /Volver a Mis familiares/);
    assert.doesNotMatch(html, /Dashboard Pacientes/);
    assert.match(html, /id="tree-manage-list-btn"/);
    assert.match(html, /id="tree-register-relative-btn"/);
    assert.match(html, /id="tour-family-tree-help-btn"/);
    assert.match(html, /id="tour-family-tree-parents"/);
    assert.match(html, /id="tour-family-tree-self"/);
    assert.match(html, /id="tour-family-tree-children"/);

    const registerPos = html.indexOf('id="tree-register-relative-btn"');
    const tourPos = html.indexOf('id="tour-family-tree-help-btn"');
    assert.ok(
        registerPos >= 0 && tourPos > registerPos,
        'Expected tour button immediately to the right of Registrar familiar',
    );

    const tourBtn = html.match(
        /<button\b[^>]*id="tour-family-tree-help-btn"[^>]*>([\s\S]*?)<\/button>/,
    );
    assert.ok(tourBtn, 'Expected family tree tour button markup');
    assert.equal(
        tourBtn[1].replace(/<[^>]+>/g, '').trim(),
        '',
        'Expected tour button to be icon-only with no visible text',
    );

    const source = await readFile(
        path.resolve('resources/js/pages/patient_relatives/FamilyTree.vue'),
        'utf8',
    );
    const actionsCss = source.match(
        /\.family-tree-header-actions\s*\{([\s\S]*?)\}/,
    );
    const actionBtnCss = source.match(
        /\.family-tree-action-btn\s*\{([\s\S]*?)\}/,
    );
    const tourBtnCss = source.match(
        /\.family-tree-tour-btn\s*\{([\s\S]*?)\}/,
    );

    assert.ok(actionsCss && actionBtnCss && tourBtnCss);
    assert.match(actionsCss[1], /flex-wrap:\s*nowrap;/);
    assert.match(actionBtnCss[1], /height:\s*2\.75rem;/);
    assert.match(tourBtnCss[1], /height:\s*2\.75rem;/);
});

test('buildPatientFamilyTreeTourSteps adapts descriptions for empty, partial, and populated trees', () => {
    const emptySteps = buildPatientFamilyTreeTourSteps({
        totalRelatives: 0,
        hasFather: false,
        hasMother: false,
        childrenCount: 0,
    });

    assert.equal(emptySteps.length, 6);
    assert.equal(
        emptySteps[0].popover.title,
        '¿Cómo funciona el Árbol Genealógico?',
    );
    assert.equal(emptySteps[1].element, '#tree-register-relative-btn');
    assert.equal(emptySteps[2].element, '#tree-manage-list-btn');
    assert.match(emptySteps[2].popover.description, /0 familiares registrados/);
    assert.equal(emptySteps[3].element, '#tour-family-tree-parents');
    assert.match(emptySteps[3].popover.description, /Registrar Padre/);
    assert.equal(emptySteps[4].element, '#tour-family-tree-self');
    assert.equal(emptySteps[5].element, '#tour-family-tree-children');
    assert.match(emptySteps[5].popover.description, /cuenta tutelada/);

    const partialSteps = buildPatientFamilyTreeTourSteps({
        totalRelatives: 2,
        hasFather: true,
        hasMother: false,
        childrenCount: 1,
    });

    assert.equal(partialSteps.length, 6);
    assert.match(partialSteps[2].popover.description, /2 familiares registrados/);
    assert.match(partialSteps[3].popover.description, /espacio pendiente/);
    assert.match(partialSteps[5].popover.description, /1 hijo registrado/);

    const fullSteps = buildPatientFamilyTreeTourSteps({
        totalRelatives: 4,
        hasFather: true,
        hasMother: true,
        childrenCount: 2,
    });

    assert.equal(fullSteps.length, 6);
    assert.match(fullSteps[3].popover.description, /tu padre y tu madre/);
    assert.match(fullSteps[5].popover.description, /2 hijos registrados/);
});
