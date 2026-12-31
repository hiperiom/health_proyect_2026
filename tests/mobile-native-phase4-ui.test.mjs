import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { test } from 'node:test';

function readProjectFile(relPath) {
    return fs.readFileSync(path.resolve(relPath), 'utf8');
}

test('clinic-bs5.css defines Phase 4 mobile primitives for telemedicine, anatomy, and dashboards', () => {
    const css = readProjectFile('resources/css/clinic-bs5.css');

    assert.match(css, /\.clinic-tlm-stage\s*\{/);
    assert.match(css, /\.clinic-tlm-controls-bar\s*\{/);
    assert.match(css, /\.clinic-tlm-controls-bar--guest\s*\{[\s\S]*?env\(safe-area-inset-bottom\)/);
    assert.match(css, /\.clinic-tlm-panel-sheet\s*\{/);
    assert.match(css, /\.clinic-anatomy-mobile-bar\s*\{/);
    assert.match(css, /\.clinic-anatomy-stage\s*\{/);
    assert.match(css, /\.clinic-dashboard-scroll-strip\s*\{/);
    assert.match(css, /\.clinic-tlm-toast,\s*\.clinic-anatomy-toast\s*\{/);
    assert.match(css, /\.clinic-anatomy-touch-btn\s*\{[\s\S]*?min-height:\s*2\.75rem/);
});

test('telemedicine views adapt to mobile with bottom sheet panel, zero-zoom inputs, and safe-area controls', () => {
    const indexVue = readProjectFile('resources/js/pages/telemedicine/Index.vue');
    assert.match(indexVue, /SheetContent/);
    assert.match(indexVue, /:in-sheet="true"/);
    assert.match(indexVue, /matchMedia\('\(max-width:\s*1023\.98px\)'\)/);
    assert.match(indexVue, /d-flex d-lg-none/);
    assert.match(indexVue, /clinic-tlm-toast/);
    assert.doesNotMatch(indexVue, /transition-\[width\]/);

    const videoStage = readProjectFile(
        'resources/js/components/telemedicine/TelemedicineVideoStage.vue',
    );
    assert.match(videoStage, /clinic-tlm-stage/);
    assert.match(videoStage, /clinic-tlm-controls-bar/);
    assert.doesNotMatch(videoStage, /transition-\[width,height\]/);
    assert.match(videoStage, /id="tlm-doctor-chat-input"[\s\S]*?min-h-11[\s\S]*?text-base/);

    const clinicalPanel = readProjectFile(
        'resources/js/components/telemedicine/TelemedicineClinicalPanel.vue',
    );
    assert.match(clinicalPanel, /inSheet\?:\s*boolean/);
    assert.match(clinicalPanel, /inSheet\s*\?\s*'flex h-full min-h-0 flex-col overflow-hidden'/);
    assert.match(clinicalPanel, /min-h-11 sm:min-h-8 bg-background text-base sm:text-xs/);

    const guestJoin = readProjectFile('resources/js/pages/telemedicine/GuestJoin.vue');
    assert.match(guestJoin, /clinic-tlm-stage/);
    assert.match(guestJoin, /clinic-tlm-controls-bar clinic-tlm-controls-bar--guest/);
    assert.doesNotMatch(guestJoin, /transition-\[width,height\]/);
    assert.match(guestJoin, /id="tlm-guest-chat-input"[\s\S]*?min-h-11[\s\S]*?text-base/);
});

test('interactive anatomy places SVG first on mobile with Regions and Observations bottom sheets', () => {
    const anatomy = readProjectFile('resources/js/pages/interactive_anatomy/Index.vue');

    assert.match(anatomy, /clinic-anatomy-mobile-bar d-flex d-xl-none/);
    assert.match(anatomy, /regionsSheetOpen = ref\(false\)/);
    assert.match(anatomy, /observationsSheetOpen = ref\(false\)/);
    assert.match(anatomy, /class="app-surface-card hidden p-5 xl:sticky xl:top-20 xl:block"/);
    assert.match(anatomy, /class="hidden space-y-5 xl:sticky xl:top-20 xl:block"/);
    assert.match(anatomy, /clinic-anatomy-stage/);
    assert.match(anatomy, /clinic-anatomy-touch-btn/);
    assert.match(anatomy, /clinic-anatomy-toast/);
});

test('all 8 dashboards and odontogram apply mobile-first KPI grids, touch ergonomics, and scroll strips', () => {
    const adminRole = readProjectFile(
        'resources/js/components/dashboards/AdminRoleDashboardView.vue',
    );
    assert.match(adminRole, /\.role-admin-kpi-grid\s*\{[\s\S]*?grid-template-columns:\s*repeat\(2,\s*minmax\(0,\s*1fr\)\)/);
    assert.match(adminRole, /\.role-admin-error-retry\s*\{[\s\S]*?min-height:\s*2\.75rem/);

    const clinRole = readProjectFile(
        'resources/js/components/dashboards/ClinicalRoleDashboardView.vue',
    );
    assert.match(clinRole, /\.role-clin-kpi-grid\s*\{[\s\S]*?grid-template-columns:\s*repeat\(2,\s*minmax\(0,\s*1fr\)\)/);
    assert.match(clinRole, /\.role-clin-error-retry\s*\{[\s\S]*?min-height:\s*2\.75rem/);

    const customRole = readProjectFile('resources/js/pages/dashboards/RoleDashboard.vue');
    assert.doesNotMatch(customRole, /preserveScroll:\s*true/);
    assert.match(customRole, /\.custom-role-kpi-grid\s*\{[\s\S]*?grid-template-columns:\s*repeat\(2,\s*minmax\(0,\s*1fr\)\)/);
    assert.match(customRole, /\.custom-role-kpi-card:nth-child\(3\)\s*\{[\s\S]*?grid-column:\s*1\s*\/\s*-1/);

    const adminDash = readProjectFile('resources/js/pages/admin_dashboard/Index.vue');
    assert.match(adminDash, /app-surface-card grid grid-cols-2 xl:grid-cols-4/);
    assert.match(adminDash, /min-h-11 sm:min-h-8 pl-8 text-base sm:text-xs/);

    const doctorDash = readProjectFile('resources/js/pages/doctor_dashboard/Index.vue');
    assert.match(doctorDash, /min-h-11 sm:min-h-8 bg-background pl-8 text-base sm:text-xs/);
    assert.match(doctorDash, /min-h-11 sm:min-h-8 w-full sm:w-\[156px\] bg-background text-base sm:text-xs/);

    const nurseDash = readProjectFile('resources/js/pages/nurse_dashboard/Index.vue');
    assert.match(nurseDash, /min-h-11 sm:min-h-8 w-full sm:w-\[164px\] bg-background text-base sm:text-xs/);

    const dentalDash = readProjectFile('resources/js/pages/dental_dashboard/Index.vue');
    assert.match(dentalDash, /app-surface-card grid grid-cols-2 divide-y divide-border xl:grid-cols-4/);
    assert.match(dentalDash, /clinic-dashboard-scroll-strip/);

    const odontogram = readProjectFile(
        'resources/js/components/dental_dashboard/DentalOdontogramPanel.vue',
    );
    assert.match(odontogram, /clinic-dashboard-scroll-strip overflow-x-auto/);
    assert.match(odontogram, /Desliza horizontalmente para ver las 32 piezas FDI/);

    const vetDash = readProjectFile('resources/js/pages/veterinary_dashboard/Index.vue');
    assert.match(vetDash, /app-surface-card grid grid-cols-2 divide-y divide-border xl:grid-cols-4/);
    assert.match(vetDash, /clinic-dashboard-scroll-strip/);
});
