import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { test } from 'node:test';

const BLOCK_C_PAGES = [
    'resources/js/pages/audit-logs/Index.vue',
    'resources/js/pages/roles/Index.vue',
    'resources/js/pages/permissions/Index.vue',
    'resources/js/pages/modules/Index.vue',
    'resources/js/pages/states/Index.vue',
    'resources/js/pages/municipalities/Index.vue',
    'resources/js/pages/parishes/Index.vue',
    'resources/js/pages/medical_specialties/Index.vue',
    'resources/js/pages/non_working_days/Index.vue',
    'resources/js/pages/patient_promotions/Index.vue',
];

const FILTER_SHEET_PAGES = [
    'resources/js/pages/parishes/Index.vue',
    'resources/js/pages/medical_specialties/Index.vue',
    'resources/js/pages/non_working_days/Index.vue',
    'resources/js/pages/patient_promotions/Index.vue',
];

const BS5_ONLY_PAGES = [
    'resources/js/pages/non_working_days/Index.vue',
    'resources/js/pages/patient_promotions/Index.vue',
];

const TAILWIND_ONLY_REGEX =
    /(?<![\w-])(?:flex-col|space-y-\d|bg-card|text-muted-foreground|items-center|justify-between|text-sm|text-xs|rounded-lg|rounded-xl|px-\d\s+py-\d)(?![\w-])/;

function readProjectFile(relPath) {
    return fs.readFileSync(path.resolve(relPath), 'utf8');
}

test('all 10 Bloque C modules render mobile record cards alongside desktop tables', () => {
    for (const relPath of BLOCK_C_PAGES) {
        const content = readProjectFile(relPath);
        assert.match(
            content,
            /clinic-mobile-card-list d-md-none/,
            `Missing mobile card list in ${relPath}`,
        );
        assert.match(
            content,
            /clinic-mobile-record-card/,
            `Missing mobile record card in ${relPath}`,
        );
        assert.match(
            content,
            /clinic-mobile-record-empty/,
            `Missing mobile empty state in ${relPath}`,
        );
        assert.match(
            content,
            /(?:crud-table-card|table-responsive)\s+d-none\s+d-md-block/,
            `Desktop table not hidden on mobile in ${relPath}`,
        );
    }
});

test('multi-filter Bloque C modules integrate MobileFiltersSheet and remove duplicate controls', () => {
    for (const relPath of FILTER_SHEET_PAGES) {
        const content = readProjectFile(relPath);
        assert.match(
            content,
            /import MobileFiltersSheet from '@\/components\/MobileFiltersSheet\.vue'/,
            `Missing MobileFiltersSheet import in ${relPath}`,
        );
        assert.match(
            content,
            /<MobileFiltersSheet/,
            `Missing MobileFiltersSheet component in ${relPath}`,
        );
    }

    const specialties = readProjectFile(
        'resources/js/pages/medical_specialties/Index.vue',
    );
    const desktopStatusMatches = specialties.match(
        /aria-label="Filtrar por estatus"/g,
    );
    assert.equal(
        desktopStatusMatches?.length,
        2,
        'Expected exactly 2 status selects (1 mobile sheet + 1 desktop)',
    );
});

test('states and municipalities fix nullable default-value bindings and BS5 catalogs have zero Tailwind leaks', () => {
    for (const relPath of [
        'resources/js/pages/states/Index.vue',
        'resources/js/pages/municipalities/Index.vue',
    ]) {
        const content = readProjectFile(relPath);
        assert.match(content, /:default-value="editingItem\?\.description \?\? ''"/);
        assert.match(content, /:default-value="editingItem\?\.value \?\? ''"/);
    }

    for (const relPath of BS5_ONLY_PAGES) {
        const content = readProjectFile(relPath);
        const templateStart = content.indexOf('clinic-mobile-card-list d-md-none');
        const desktopStart = content.indexOf('table-responsive d-none d-md-block', templateStart);
        const mobileBlock = content.slice(templateStart, desktopStart);

        assert.doesNotMatch(
            mobileBlock,
            TAILWIND_ONLY_REGEX,
            `Unexpected Tailwind class in mobile card block of ${relPath}`,
        );
    }
});
