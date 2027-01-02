import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { after, test } from 'node:test';
import { createInertiaApp } from '@inertiajs/vue3';
import vue from '@vitejs/plugin-vue';
import { renderToString } from '@vue/server-renderer';
import { createServer } from 'vite';
import { createSSRApp, h } from 'vue';

const server = await createServer({
    configFile: false,
    cacheDir: path.resolve('node_modules/.vite-test-new-appointment'),
    plugins: [vue()],
    resolve: { alias: { '@': path.resolve('resources/js') } },
    optimizeDeps: { noDiscovery: true },
    server: { middlewareMode: true, hmr: false },
    appType: 'custom',
});

after(() => server.close());

const { default: NewAppointmentPage } = await server.ssrLoadModule(
    '/resources/js/pages/new_appointment/Index.vue',
);
const {
    default: InPersonConsultationGuidelinesDialog,
    IN_PERSON_GUIDELINES,
} = await server.ssrLoadModule(
    '/resources/js/components/new_appointment/InPersonConsultationGuidelinesDialog.vue',
);
const {
    default: LaboratoryGuidelinesDialog,
    LABORATORY_GUIDELINES,
} = await server.ssrLoadModule(
    '/resources/js/components/new_appointment/LaboratoryGuidelinesDialog.vue',
);
const { buildNewAppointmentTourSteps } = await server.ssrLoadModule(
    '/resources/js/lib/newAppointmentTour.ts',
);
const { default: DoctorAvailabilityCalendar } = await server.ssrLoadModule(
    '/resources/js/components/new_appointment/DoctorAvailabilityCalendar.vue',
);
const { default: AppointmentSummaryDialog } = await server.ssrLoadModule(
    '/resources/js/components/new_appointment/AppointmentSummaryDialog.vue',
);

async function renderNewAppointment(appointmentModality, overrides = {}) {
    const result = await createInertiaApp({
        page: {
            component: 'new_appointment/Index',
            props: {
                healthCenters: [],
                branches: [],
                specialties: [],
                doctors: [],
                consultationReasons: [],
                featuredReasons: [],
                today: '2026-12-12',
                canCreate: true,
                initialSelection: {
                    health_center_id: null,
                    ambulatory_id: null,
                    medical_specialty_id: null,
                    doctor_id: null,
                    appointment_modality: appointmentModality,
                },
                ...overrides,
            },
            url: `/new-appointment?appointment_type=${appointmentModality}`,
            version: null,
        },
        resolve: () => NewAppointmentPage,
        render: renderToString,
        setup: ({ App, props, plugin }) =>
            createSSRApp({ render: () => h(App, props) }).use(plugin),
    });

    return result.body;
}

test('new appointment displays selected video modality card without selector buttons', async () => {
    const html = await renderNewAppointment('video');
    const cardMatch = html.match(/<section[^>]*id="tour-modality-card"[\s\S]*?<\/section>/);
    const cardHtml = cardMatch ? cardMatch[0] : '';

    assert.match(cardHtml, /Tipo de cita seleccionado/);
    assert.match(cardHtml, /Videollamada/);
    assert.doesNotMatch(cardHtml, /Orden de llegada/);
    assert.doesNotMatch(
        cardHtml,
        /Consulta médica virtual por videollamada según orden de turno\./,
    );
    assert.doesNotMatch(
        cardHtml,
        /Atención presencial en consultorio por orden de llegada\./,
    );
    assert.doesNotMatch(
        cardHtml,
        /Toma de muestras o entrega de resultados de laboratorio\./,
    );
    assert.match(html, /Antes de solicitar tu videoconsulta/);
    assert.doesNotMatch(html, /Antes de solicitar tu consulta presencial/);
    assert.doesNotMatch(html, /Antes de solicitar tu servicio de laboratorio/);
    assert.match(html, /Leer normas del servicio/);
    assert.doesNotMatch(html, /No aplica para emergencias médicas/);
    assert.match(html, /5\. Fecha de la Cita/);
    assert.doesNotMatch(html, /Fecha y Hora de la Cita/);
    assert.doesNotMatch(html, /aria-pressed/);
});

test('new appointment displays selected laboratory modality card without selector buttons', async () => {
    const html = await renderNewAppointment('laboratory');
    const cardMatch = html.match(/<section[^>]*id="tour-modality-card"[\s\S]*?<\/section>/);
    const cardHtml = cardMatch ? cardMatch[0] : '';

    assert.match(cardHtml, /Tipo de cita seleccionado/);
    assert.match(cardHtml, /Entrega de Laboratorio/);
    assert.doesNotMatch(cardHtml, /Orden de llegada/);
    assert.doesNotMatch(
        cardHtml,
        /Toma de muestras o entrega de resultados de laboratorio\./,
    );
    assert.doesNotMatch(
        cardHtml,
        /Atención presencial en consultorio por orden de llegada\./,
    );
    assert.doesNotMatch(
        cardHtml,
        /Consulta médica virtual por videollamada según orden de turno\./,
    );
    assert.doesNotMatch(html, /Antes de solicitar tu videoconsulta/);
    assert.doesNotMatch(html, /Antes de solicitar tu consulta presencial/);
    assert.match(html, /Antes de solicitar tu servicio de laboratorio/);
    assert.match(html, /Leer normas del servicio/);
    assert.doesNotMatch(
        html,
        /No aplica para urgencias ni pruebas de emergencia/,
    );
    assert.doesNotMatch(html, /aria-pressed/);
});

test('new appointment renders consultation reasons specific to the selected specialty', async () => {
    const html = await renderNewAppointment('in_person', {
        healthCenters: [
            {
                id: 1,
                name: 'Centro Salud Test',
                subtitle: 'Clínica',
                description: null,
                image: null,
                branches_count: 1,
            },
        ],
        branches: [
            {
                id: 10,
                health_center_id: 1,
                health_center_name: 'Centro Salud Test',
                name: 'Sede Central',
                subtitle: 'Sucursal',
                image: null,
                specialty_ids: [100, 200],
                doctor_ids: [1],
            },
        ],
        specialties: [
            {
                id: 100,
                name: 'Cardiología',
                subtitle: 'Corazón',
                icon: 'heart',
                tone: 'rose',
                ambulatory_ids: [10],
                consultation_reasons: [
                    'Dolor en el pecho o palpitaciones',
                    'Revisión de electrocardiograma o ecocardiograma',
                ],
            },
            {
                id: 200,
                name: 'Pediatría',
                subtitle: 'Niños',
                icon: 'baby',
                tone: 'sky',
                ambulatory_ids: [10],
                consultation_reasons: [
                    'Control de niño sano y crecimiento',
                    'Vacunación y esquema pediátrico',
                ],
            },
        ],
        doctors: [
            {
                id: 1,
                name: 'Dr. Alejandro Vargas',
                subtitle: 'Cardiología',
                license_number: null,
                rating: 4.9,
                rating_count: 12,
                specialty_ids: [100],
                specialty_names: ['Cardiología'],
                ambulatory_ids: [10],
                health_center_ids: [1],
                avatar: null,
                initials: 'AV',
            },
            {
                id: 2,
                name: 'Dra. Sofía Morales',
                subtitle: 'Pediatría',
                license_number: null,
                rating: 4.8,
                rating_count: 8,
                specialty_ids: [200],
                specialty_names: ['Pediatría'],
                ambulatory_ids: [10],
                health_center_ids: [1],
                avatar: null,
                initials: 'SM',
            },
        ],
        initialSelection: {
            health_center_id: 1,
            ambulatory_id: 10,
            medical_specialty_id: 100,
            doctor_id: null,
            appointment_modality: 'in_person',
        },
    });

    const renderedStart = html.indexOf('<div data-server-rendered="true"');
    const renderedHtml = renderedStart >= 0 ? html.slice(renderedStart) : html;
    const stepMotivoStart = renderedHtml.indexOf('id="step-motivo"');
    const stepMotivoHtml =
        stepMotivoStart >= 0 ? renderedHtml.slice(stepMotivoStart) : renderedHtml;

    assert.match(renderedHtml, /new-appt-reset-btn/);
    assert.match(renderedHtml, /Limpiar formulario/);
    assert.match(stepMotivoHtml, /Sugerencias frecuentes para/);
    assert.match(stepMotivoHtml, /Cardiología/);
    assert.match(stepMotivoHtml, /Dolor en el pecho o palpitaciones/);
    assert.match(
        stepMotivoHtml,
        /Revisión de electrocardiograma o ecocardiograma/,
    );
    assert.doesNotMatch(stepMotivoHtml, /Control de niño sano y crecimiento/);
    assert.doesNotMatch(stepMotivoHtml, /Vacunación y esquema pediátrico/);
});

test('new appointment hides health center card when only one health center exists and keeps branch step', async () => {
    const html = await renderNewAppointment('in_person', {
        healthCenters: [
            {
                id: 1,
                name: 'Único Centro Salud',
                subtitle: 'Clínica',
                description: null,
                image: null,
                branches_count: 2,
            },
        ],
        branches: [
            {
                id: 10,
                health_center_id: 1,
                health_center_name: 'Único Centro Salud',
                name: 'Sucursal Norte',
                subtitle: 'Norte',
                image: null,
                specialty_ids: [100],
                doctor_ids: [],
            },
            {
                id: 11,
                health_center_id: 1,
                health_center_name: 'Único Centro Salud',
                name: 'Sucursal Sur',
                subtitle: 'Sur',
                image: null,
                specialty_ids: [100],
                doctor_ids: [],
            },
        ],
    });

    const renderedStart = html.indexOf('<div data-server-rendered="true"');
    const renderedHtml = renderedStart >= 0 ? html.slice(renderedStart) : html;

    assert.doesNotMatch(renderedHtml, /id="step-centro-salud"/);
    assert.match(renderedHtml, /id="step-sucursal"/);
    assert.doesNotMatch(renderedHtml, /\d+ de \d+ pasos/);
    assert.doesNotMatch(renderedHtml, /new-appt-reset-btn/);
    assert.match(renderedHtml, /1\. Sucursal/);
    assert.match(renderedHtml, /\(1 de 5\)/);
    assert.match(renderedHtml, /2\. Especialidad/);
    assert.match(renderedHtml, /Sucursal Norte/);
    assert.match(renderedHtml, /Sucursal Sur/);
});

test('new appointment hides both health center and branch cards when only one of each exists', async () => {
    const html = await renderNewAppointment('in_person', {
        healthCenters: [
            {
                id: 1,
                name: 'Único Centro Salud',
                subtitle: 'Clínica',
                description: null,
                image: null,
                branches_count: 1,
            },
        ],
        branches: [
            {
                id: 10,
                health_center_id: 1,
                health_center_name: 'Único Centro Salud',
                name: 'Única Sucursal',
                subtitle: 'Principal',
                image: null,
                specialty_ids: [100],
                doctor_ids: [1],
            },
        ],
        specialties: [
            {
                id: 100,
                name: 'Cardiología',
                subtitle: 'Corazón',
                icon: 'heart',
                tone: 'rose',
                ambulatory_ids: [10],
                consultation_reasons: ['Control de presión arterial'],
            },
        ],
        doctors: [
            {
                id: 1,
                name: 'Dr. Alejandro Vargas',
                subtitle: 'Cardiología',
                license_number: null,
                rating: 4.9,
                rating_count: 10,
                specialty_ids: [100],
                specialty_names: ['Cardiología'],
                ambulatory_ids: [10],
                health_center_ids: [1],
                avatar: null,
                initials: 'AV',
            },
            {
                id: 2,
                name: 'Dra. Elena Silva',
                subtitle: 'Cardiología',
                license_number: null,
                rating: 4.7,
                rating_count: 6,
                specialty_ids: [100],
                specialty_names: ['Cardiología'],
                ambulatory_ids: [10],
                health_center_ids: [1],
                avatar: null,
                initials: 'ES',
            },
        ],
    });

    const renderedStart = html.indexOf('<div data-server-rendered="true"');
    const renderedHtml = renderedStart >= 0 ? html.slice(renderedStart) : html;

    assert.doesNotMatch(renderedHtml, /id="step-centro-salud"/);
    assert.doesNotMatch(renderedHtml, /id="step-sucursal"/);
    assert.match(renderedHtml, /id="tour-preassigned-summary"/);
    assert.match(renderedHtml, /Único Centro Salud/);
    assert.match(renderedHtml, /Única Sucursal/);
    assert.doesNotMatch(renderedHtml, /\d+ de \d+ pasos/);
    assert.doesNotMatch(renderedHtml, /new-appt-reset-btn/);
    assert.match(renderedHtml, /1\. Especialidad/);
    assert.match(renderedHtml, /\(1 de 4\)/);
    assert.match(renderedHtml, /Cardiología/);
    assert.match(renderedHtml, /3\. Fecha de la Cita/);
    assert.match(renderedHtml, /4\. Motivo de Consulta/);
});

test('new appointment renders form flow clearance before sticky bottom Confirmar Cita footer', async () => {
    const html = await renderNewAppointment('in_person');

    const renderedStart = html.indexOf('<div data-server-rendered="true"');
    const renderedHtml = renderedStart >= 0 ? html.slice(renderedStart) : html;

    assert.match(renderedHtml, /new-appt-form-flow/);
    assert.match(
        renderedHtml,
        /class="new-appt-sticky-footer"[^>]*role="region"[^>]*aria-label="Confirmación de cita"/,
    );
    assert.match(
        renderedHtml,
        /<button[^>]*new-appt-confirm-btn[^>]*disabled[^>]*aria-disabled="true"[^>]*>.*?Confirmar Cita/s,
    );

    const flowPos = renderedHtml.indexOf('new-appt-form-flow');
    const stepMotivoPos = renderedHtml.indexOf('id="step-motivo"');
    const footerPos = renderedHtml.indexOf('class="new-appt-sticky-footer"');
    const buttonPos = renderedHtml.indexOf('Confirmar Cita');

    assert.ok(flowPos >= 0 && stepMotivoPos > flowPos);
    assert.ok(footerPos > stepMotivoPos);
    assert.ok(buttonPos > footerPos);
});

test('doctor card hides MPPS license number and renders 5-star rating result', async () => {
    const html = await renderNewAppointment('in_person', {
        healthCenters: [
            {
                id: 1,
                name: 'Único Centro Salud',
                subtitle: 'Clínica',
                description: null,
                image: null,
                branches_count: 1,
            },
        ],
        branches: [
            {
                id: 10,
                health_center_id: 1,
                health_center_name: 'Único Centro Salud',
                name: 'Única Sucursal',
                subtitle: 'Principal',
                image: null,
                specialty_ids: [100],
                doctor_ids: [1, 2],
            },
        ],
        specialties: [
            {
                id: 100,
                name: 'Cardiología',
                subtitle: 'Corazón',
                icon: 'heart',
                tone: 'rose',
                ambulatory_ids: [10],
                consultation_reasons: ['Control de presión arterial'],
            },
        ],
        doctors: [
            {
                id: 1,
                name: 'Dr. Alejandro Vargas',
                subtitle: 'Cardiología',
                license_number: 'MPPS-777001',
                rating: 4.8,
                rating_count: 31,
                specialty_ids: [100],
                specialty_names: ['Cardiología'],
                ambulatory_ids: [10],
                health_center_ids: [1],
                avatar: null,
                initials: 'AV',
            },
            {
                id: 2,
                name: 'Dra. Elena Silva',
                subtitle: 'Cardiología',
                license_number: 'MPPS-912045',
                rating: 0,
                rating_count: 0,
                specialty_ids: [100],
                specialty_names: ['Cardiología'],
                ambulatory_ids: [10],
                health_center_ids: [1],
                avatar: null,
                initials: 'ES',
            },
        ],
        initialSelection: {
            health_center_id: 1,
            ambulatory_id: 10,
            medical_specialty_id: 100,
            doctor_id: null,
            appointment_modality: 'in_person',
        },
    });

    const renderedStart = html.indexOf('<div data-server-rendered="true"');
    const renderedHtml = renderedStart >= 0 ? html.slice(renderedStart) : html;
    const stepMedicoStart = renderedHtml.indexOf('id="step-medico"');
    const stepMedicoEnd = renderedHtml.indexOf('id="step-horario"');
    const stepMedicoHtml =
        stepMedicoStart >= 0 && stepMedicoEnd > stepMedicoStart
            ? renderedHtml.slice(stepMedicoStart, stepMedicoEnd)
            : renderedHtml;

    assert.doesNotMatch(stepMedicoHtml, /MPPS-777001/);
    assert.doesNotMatch(stepMedicoHtml, /MPPS-912045/);
    assert.doesNotMatch(stepMedicoHtml, /Filtrar médico o matrícula\.\.\./);
    assert.match(stepMedicoHtml, /Filtrar médico\.\.\./);
    assert.match(
        stepMedicoHtml,
        /aria-label="Calificación 4\.8 de 5 estrellas \(31 valoraciones\)"/,
    );
    assert.match(stepMedicoHtml, />\s*4\.8\s*</);
    assert.match(stepMedicoHtml, />\s*\(31\)\s*</);
    assert.match(stepMedicoHtml, /aria-label="Sin calificaciones aún"/);
    assert.match(stepMedicoHtml, /Sin calificar/);

    const starMatches = stepMedicoHtml.match(/class="new-appt-rating-star"/g) ?? [];
    assert.equal(starMatches.length, 10);
});

test('in_person modality displays its own guidelines banner without rendering video or laboratory banners', async () => {
    const html = await renderNewAppointment('in_person');

    assert.match(html, /Antes de solicitar tu consulta\s+presencial/);
    assert.match(html, /Leer normas del servicio/);
    assert.doesNotMatch(html, /Antes de solicitar tu videoconsulta/);
    assert.doesNotMatch(html, /Antes de solicitar tu servicio de laboratorio/);
    assert.doesNotMatch(html, /No aplica para emergencias médicas/);
});

test('in_person guidelines dialog defines complete general rules and mounts cleanly in SSR', async () => {
    assert.equal(IN_PERSON_GUIDELINES.length, 5);
    assert.deepEqual(
        IN_PERSON_GUIDELINES.map((rule) => rule.id),
        ['arrival', 'documents', 'companions', 'conduct', 'changes'],
    );

    const dialogHtml = await renderToString(
        createSSRApp({
            render: () =>
                h(InPersonConsultationGuidelinesDialog, {
                    open: false,
                    acknowledged: false,
                }),
        }),
    );

    assert.equal(typeof dialogHtml, 'string');
});

test('laboratory guidelines dialog defines complete general rules and mounts cleanly in SSR', async () => {
    assert.equal(LABORATORY_GUIDELINES.length, 5);
    assert.deepEqual(
        LABORATORY_GUIDELINES.map((rule) => rule.id),
        ['fasting', 'order', 'medication', 'samples', 'punctuality'],
    );

    const dialogHtml = await renderToString(
        createSSRApp({
            render: () =>
                h(LaboratoryGuidelinesDialog, {
                    open: false,
                    acknowledged: false,
                }),
        }),
    );

    assert.equal(typeof dialogHtml, 'string');
});

test('new appointment hides specialties without associated available doctors', async () => {
    const html = await renderNewAppointment('in_person', {
        healthCenters: [
            {
                id: 1,
                name: 'Único Centro Salud',
                subtitle: 'Clínica',
                description: null,
                image: null,
                branches_count: 1,
            },
        ],
        branches: [
            {
                id: 10,
                health_center_id: 1,
                health_center_name: 'Único Centro Salud',
                name: 'Única Sucursal',
                subtitle: 'Principal',
                image: null,
                specialty_ids: [100, 200],
                doctor_ids: [1],
            },
        ],
        specialties: [
            {
                id: 100,
                name: 'Cardiología',
                subtitle: 'Corazón',
                icon: 'heart',
                tone: 'rose',
                ambulatory_ids: [10],
                consultation_reasons: ['Control de presión arterial'],
            },
            {
                id: 200,
                name: 'Neonatología',
                subtitle: 'Recién nacidos',
                icon: 'baby',
                tone: 'sky',
                ambulatory_ids: [10],
                consultation_reasons: ['Control del recién nacido sano'],
            },
        ],
        doctors: [
            {
                id: 1,
                name: 'Dr. Alejandro Vargas',
                subtitle: 'Cardiología',
                license_number: null,
                rating: 4.9,
                rating_count: 42,
                specialty_ids: [100],
                specialty_names: ['Cardiología'],
                ambulatory_ids: [10],
                health_center_ids: [1],
                avatar: null,
                initials: 'AV',
            },
            {
                id: 2,
                name: 'Dra. Elena Silva',
                subtitle: 'Cardiología',
                license_number: null,
                rating: 4.6,
                rating_count: 14,
                specialty_ids: [100],
                specialty_names: ['Cardiología'],
                ambulatory_ids: [10],
                health_center_ids: [1],
                avatar: null,
                initials: 'ES',
            },
        ],
    });

    const renderedStart = html.indexOf('<div data-server-rendered="true"');
    const renderedHtml = renderedStart >= 0 ? html.slice(renderedStart) : html;
    const stepSpecStart = renderedHtml.indexOf('id="step-especialidad"');
    const stepSpecEnd = renderedHtml.indexOf('id="step-medico"');
    const stepSpecHtml =
        stepSpecStart >= 0 && stepSpecEnd > stepSpecStart
            ? renderedHtml.slice(stepSpecStart, stepSpecEnd)
            : renderedHtml;

    assert.match(stepSpecHtml, /Cardiología/);
    assert.doesNotMatch(stepSpecHtml, /Neonatología/);
});

test('new appointment renders tour help button even when no draft data exists', async () => {
    const html = await renderNewAppointment('in_person');

    const renderedStart = html.indexOf('<div data-server-rendered="true"');
    const renderedHtml = renderedStart >= 0 ? html.slice(renderedStart) : html;

    assert.doesNotMatch(renderedHtml, /new-appt-reset-btn/);
    assert.match(renderedHtml, /id="tour-help-btn"/);
    assert.match(renderedHtml, /new-appt-tour-btn/);
    assert.match(renderedHtml, /aria-label="¿Qué debo hacer\?"/);
    assert.match(renderedHtml, /id="tour-modality-card"/);
    assert.match(renderedHtml, /id="tour-confirm-btn"/);
});

test('new appointment renders tour help button immediately to the right of Limpiar formulario when draft data exists', async () => {
    const html = await renderNewAppointment('in_person', {
        healthCenters: [
            {
                id: 1,
                name: 'Centro Salud Test',
                subtitle: 'Clínica',
                description: null,
                image: null,
                branches_count: 1,
            },
        ],
        branches: [
            {
                id: 10,
                health_center_id: 1,
                health_center_name: 'Centro Salud Test',
                name: 'Sede Central',
                subtitle: 'Sucursal',
                image: null,
                specialty_ids: [100],
                doctor_ids: [1],
            },
        ],
        specialties: [
            {
                id: 100,
                name: 'Cardiología',
                subtitle: 'Corazón',
                icon: 'heart',
                tone: 'rose',
                ambulatory_ids: [10],
                consultation_reasons: ['Control'],
            },
        ],
        doctors: [
            {
                id: 1,
                name: 'Dr. Alejandro Vargas',
                subtitle: 'Cardiología',
                license_number: null,
                rating: 4.9,
                rating_count: 10,
                specialty_ids: [100],
                specialty_names: ['Cardiología'],
                ambulatory_ids: [10],
                health_center_ids: [1],
                avatar: null,
                initials: 'AV',
            },
            {
                id: 2,
                name: 'Dra. Elena Silva',
                subtitle: 'Cardiología',
                license_number: null,
                rating: 4.8,
                rating_count: 5,
                specialty_ids: [100],
                specialty_names: ['Cardiología'],
                ambulatory_ids: [10],
                health_center_ids: [1],
                avatar: null,
                initials: 'ES',
            },
        ],
        initialSelection: {
            health_center_id: 1,
            ambulatory_id: 10,
            medical_specialty_id: 100,
            doctor_id: null,
            appointment_modality: 'in_person',
        },
    });

    const renderedStart = html.indexOf('<div data-server-rendered="true"');
    const renderedHtml = renderedStart >= 0 ? html.slice(renderedStart) : html;

    const resetPos = renderedHtml.indexOf('id="tour-reset-btn"');
    const helpPos = renderedHtml.indexOf('id="tour-help-btn"');

    assert.ok(resetPos >= 0);
    assert.ok(helpPos > resetPos);
});

test('buildNewAppointmentTourSteps builds full, conditional, and modality-specific steps', () => {
    const fullSteps = buildNewAppointmentTourSteps({
        showHealthCenterStep: true,
        showBranchStep: true,
        showSpecialtyStep: true,
        showDoctorStep: true,
        hasPreassignedSummary: false,
        stepNumbers: {
            healthCenter: 1,
            branch: 2,
            specialty: 3,
            doctor: 4,
            date: 5,
            reason: 6,
        },
        modality: 'in_person',
        modalityLabel: 'Consulta Presencial',
        hasDraftData: false,
    });

    assert.deepEqual(
        fullSteps.map((step) => step.element ?? 'intro'),
        [
            'intro',
            '#tour-modality-card',
            '#step-centro-salud',
            '#step-sucursal',
            '#step-especialidad',
            '#step-medico',
            '#step-horario',
            '#step-motivo',
            '#step-documentos',
            '#tour-confirm-btn',
        ],
    );

    const minimalDraftSteps = buildNewAppointmentTourSteps({
        showHealthCenterStep: false,
        showBranchStep: false,
        showSpecialtyStep: true,
        showDoctorStep: true,
        hasPreassignedSummary: true,
        stepNumbers: {
            healthCenter: null,
            branch: null,
            specialty: 1,
            doctor: 2,
            date: 3,
            reason: 4,
        },
        modality: 'video',
        modalityLabel: 'Videollamada',
        hasDraftData: true,
    });

    assert.deepEqual(
        minimalDraftSteps.map((step) => step.element ?? 'intro'),
        [
            'intro',
            '#tour-modality-card',
            '#step-especialidad',
            '#step-medico',
            '#step-horario',
            '#step-motivo',
            '#step-documentos',
            '#tour-reset-btn',
            '#tour-confirm-btn',
        ],
    );
    assert.match(
        minimalDraftSteps[1].popover?.description ?? '',
        /Leer normas del servicio/,
    );
    assert.match(
        minimalDraftSteps[1].popover?.description ?? '',
        /datos asignados automáticamente/,
    );

    const labSteps = buildNewAppointmentTourSteps({
        showHealthCenterStep: false,
        showBranchStep: true,
        showSpecialtyStep: true,
        showDoctorStep: true,
        hasPreassignedSummary: true,
        stepNumbers: {
            healthCenter: null,
            branch: 1,
            specialty: 2,
            doctor: 3,
            date: 4,
            reason: 5,
        },
        modality: 'laboratory',
        modalityLabel: 'Entrega de Laboratorio',
        hasDraftData: false,
    });
    assert.match(
        labSteps[1].popover?.description ?? '',
        /Leer normas del servicio/,
    );
    assert.equal(
        labSteps.some((step) => step.element === '#tour-reset-btn'),
        false,
    );

    const singleOptionSteps = buildNewAppointmentTourSteps({
        showHealthCenterStep: false,
        showBranchStep: false,
        showSpecialtyStep: false,
        showDoctorStep: false,
        hasPreassignedSummary: true,
        stepNumbers: {
            healthCenter: null,
            branch: null,
            specialty: null,
            doctor: null,
            date: 1,
            reason: 2,
        },
        modality: 'in_person',
        modalityLabel: 'Consulta Presencial',
        hasDraftData: false,
    });
    assert.deepEqual(
        singleOptionSteps.map((step) => step.element ?? 'intro'),
        [
            'intro',
            '#tour-modality-card',
            '#step-horario',
            '#step-motivo',
            '#step-documentos',
            '#tour-confirm-btn',
        ],
    );
});

test('new appointment renders optional pdf documents upload section after consultation reason', async () => {
    const html = await renderNewAppointment('in_person');
    const renderedStart = html.indexOf('<div data-server-rendered="true"');
    const renderedHtml = renderedStart >= 0 ? html.slice(renderedStart) : html;

    assert.match(renderedHtml, /id="step-documentos"/);
    assert.match(renderedHtml, /Informes o Documentos PDF/);
    assert.match(renderedHtml, /Opcional/);
    assert.match(renderedHtml, /0 \/ 3 informes/);
    assert.match(renderedHtml, /Máx\. 5 MB por archivo/);

    const reasonPos = renderedHtml.indexOf('id="step-motivo"');
    const docsPos = renderedHtml.indexOf('id="step-documentos"');
    const footerPos = renderedHtml.indexOf('class="new-appt-sticky-footer"');
    assert.ok(reasonPos >= 0 && docsPos > reasonPos && footerPos > docsPos);
});

test('new appointment shows only date and consultation reason with preassigned summary card when single center, branch, specialty, and doctor exist', async () => {
    const html = await renderNewAppointment('in_person', {
        healthCenters: [
            {
                id: 1,
                name: 'Clínica Única Central',
                subtitle: 'Centro Médico',
                description: null,
                image: null,
                branches_count: 1,
            },
        ],
        branches: [
            {
                id: 10,
                health_center_id: 1,
                health_center_name: 'Clínica Única Central',
                name: 'Sede Principal',
                subtitle: 'Av. Bolívar 100',
                image: null,
                specialty_ids: [100],
                doctor_ids: [1],
            },
        ],
        specialties: [
            {
                id: 100,
                name: 'Cardiología',
                subtitle: 'Corazón',
                icon: 'heart',
                tone: 'rose',
                ambulatory_ids: [10],
                consultation_reasons: [
                    'Control de presión arterial',
                    'Chequeo cardiovascular',
                ],
            },
        ],
        doctors: [
            {
                id: 1,
                name: 'Dr. Alejandro Vargas',
                subtitle: 'Cardiología',
                license_number: null,
                rating: 4.9,
                rating_count: 18,
                specialty_ids: [100],
                specialty_names: ['Cardiología'],
                ambulatory_ids: [10],
                health_center_ids: [1],
                avatar: null,
                initials: 'AV',
            },
        ],
    });

    const renderedStart = html.indexOf('<div data-server-rendered="true"');
    const renderedHtml = renderedStart >= 0 ? html.slice(renderedStart) : html;

    assert.doesNotMatch(renderedHtml, /id="step-centro-salud"/);
    assert.doesNotMatch(renderedHtml, /id="step-sucursal"/);
    assert.doesNotMatch(renderedHtml, /id="step-especialidad"/);
    assert.doesNotMatch(renderedHtml, /id="step-medico"/);
    assert.doesNotMatch(renderedHtml, /new-appt-reset-btn/);

    assert.match(renderedHtml, /id="tour-preassigned-summary"/);
    assert.match(renderedHtml, /Datos preestablecidos de tu atención/);
    assert.doesNotMatch(renderedHtml, /Asignación automática/);
    assert.doesNotMatch(renderedHtml, /Estos datos se establecieron automáticamente/);
    assert.match(renderedHtml, /Clínica Única Central/);
    assert.match(renderedHtml, /Sede Principal/);
    assert.match(renderedHtml, /Cardiología/);
    assert.match(renderedHtml, /Dr\. Alejandro Vargas/);
    assert.match(renderedHtml, /4\.9/);

    assert.match(renderedHtml, /1\. Fecha de la Cita/);
    assert.match(renderedHtml, /\(1 de 2\)/);
    assert.match(renderedHtml, /2\. Motivo de Consulta/);
    assert.match(renderedHtml, /\(2 de 2\)/);
    assert.match(renderedHtml, /Control de presión arterial/);
    assert.match(renderedHtml, /Chequeo cardiovascular/);
});

test('AppointmentDocumentsSection declares step card paddings matching parent step cards', async () => {
    const componentSource = readFileSync(
        path.resolve(
            'resources/js/components/new_appointment/AppointmentDocumentsSection.vue',
        ),
        'utf8',
    );

    assert.match(
        componentSource,
        /\.new-appt-step-header\s*\{[^}]*padding:\s*0\.625rem 1rem;/s,
    );
    assert.match(
        componentSource,
        /\.new-appt-step-body\s*\{[^}]*padding:\s*0\.85rem 1rem;/s,
    );

    const html = await renderNewAppointment('in_person');
    assert.match(html, /id="step-documentos"/);
    assert.match(
        html,
        /<section[^>]*id="step-documentos"[\s\S]*?<header[^>]*class="[^"]*\bnew-appt-step-header\b/,
    );
    assert.match(
        html,
        /<section[^>]*id="step-documentos"[\s\S]*?<div[^>]*class="[^"]*\bnew-appt-step-body\b/,
    );
});

test('new appointment renders dynamic max file size limit from system parameters in documents section and tour', async () => {
    const html = await renderNewAppointment('in_person', {
        maxDocumentFileSizeMb: 12,
    });
    const renderedStart = html.indexOf('<div data-server-rendered="true"');
    const renderedHtml = renderedStart >= 0 ? html.slice(renderedStart) : html;

    assert.match(renderedHtml, /12 MB/);
    assert.match(renderedHtml, /Máx\. 12 MB por archivo/);

    const steps = buildNewAppointmentTourSteps({
        showHealthCenterStep: false,
        showBranchStep: false,
        showSpecialtyStep: false,
        showDoctorStep: false,
        stepNumbers: {
            healthCenter: null,
            branch: null,
            specialty: null,
            doctor: null,
            date: 1,
            reason: 2,
        },
        modality: 'in_person',
        modalityLabel: 'Consulta Presencial',
        hasDraftData: false,
        maxFileSizeMb: 12,
    });

    const docsStep = steps.find((step) => step.element === '#step-documentos');
    assert.ok(docsStep);
    assert.match(docsStep.popover?.description ?? '', /máximo 12 MB cada uno/);
});

test('DoctorAvailabilityCalendar renders top-right availability badge with teal/amber semaphore only when spots > 0', async () => {
    const makeSlot = (date, queueNumber) => ({
        slot_id: queueNumber,
        date,
        start_time: '08:00',
        end_time: '08:30',
        queue_number: queueNumber,
        shift_label: 'Turno mañana',
        consulting_room: 'Consultorio 1',
    });

    const app = createSSRApp({
        render: () =>
            h(DoctorAvailabilityCalendar, {
                activeMonth: '2027-01',
                selectedDate: '',
                selectedSlot: null,
                today: '2027-01-01',
                loading: false,
                availability: {
                    days: {
                        '2027-01-05': [makeSlot('2027-01-05', 1)],
                        '2027-01-06': [makeSlot('2027-01-06', 2)],
                    },
                    day_summaries: {
                        '2027-01-05': {
                            date: '2027-01-05',
                            max_patients: 6,
                            booked_count: 2,
                            available_spots: 4,
                            next_queue_number: 1,
                            shift_label: 'Turno mañana',
                            consulting_room: 'Consultorio 1',
                        },
                        '2027-01-06': {
                            date: '2027-01-06',
                            max_patients: 6,
                            booked_count: 4,
                            available_spots: 2,
                            next_queue_number: 2,
                            shift_label: 'Turno mañana',
                            consulting_room: 'Consultorio 1',
                        },
                        '2027-01-07': {
                            date: '2027-01-07',
                            max_patients: 6,
                            booked_count: 6,
                            available_spots: 0,
                            next_queue_number: null,
                            shift_label: 'Turno mañana',
                            consulting_room: 'Consultorio 1',
                        },
                    },
                },
            }),
    });

    const html = await renderToString(app);

    // Day 5: 4 spots (plenty — teal, no is-low)
    const day5Match = html.match(/<button[^>]*title="4 de 6 cupos disponibles"[^>]*>[\s\S]*?<\/button>/);
    assert.ok(day5Match, 'Day 5 button should have descriptive title');
    assert.match(day5Match[0], /calendar-spots-badge/);
    assert.doesNotMatch(day5Match[0], /\bis-low\b/);
    assert.match(day5Match[0], />4<\/span>/);

    // Day 6: 2 spots (low — amber, has is-low)
    const day6Match = html.match(/<button[^>]*title="2 de 6 cupos disponibles \(últimos cupos\)"[^>]*>[\s\S]*?<\/button>/);
    assert.ok(day6Match, 'Day 6 button should indicate low spots in title');
    assert.match(day6Match[0], /class="[^"]*\bcalendar-spots-badge\b[^"]*\bis-low\b[^"]*"|class="[^"]*\bis-low\b[^"]*\bcalendar-spots-badge\b[^"]*"/);
    assert.match(day6Match[0], />2<\/span>/);

    // Day 7: 0 spots (no badge rendered)
    const day7Match = html.match(/<button[^>]*title="2027-01-07 · Sin cupos disponibles"[^>]*>[\s\S]*?<\/button>/);
    assert.ok(day7Match, 'Day 7 button should indicate unavailable');
    assert.doesNotMatch(day7Match[0], /calendar-spots-badge/);

    // Explicit legend labels
    assert.match(html, /Cupos disponibles/);
    assert.match(html, /Últimos cupos \(≤ 2\)/);
});

test('new appointment hides health center type subtitle and doctor MPPS license number in summary dialog', async () => {
    const centerMetropolitano = {
        id: 1,
        name: 'Centro Médico Metropolitano Caracas',
        subtitle: 'Red Ambulatoria',
        description: null,
        image: null,
        branches_count: 1,
    };
    const centerNorte = {
        id: 2,
        name: 'Clínica Norte',
        subtitle: 'Clínica',
        description: null,
        image: null,
        branches_count: 1,
    };

    // 1. Selector cards (multiple health centers)
    const multiHtml = await renderNewAppointment('in_person', {
        healthCenters: [centerMetropolitano, centerNorte],
    });
    const multiRenderedStart = multiHtml.indexOf('<div data-server-rendered="true"');
    const multiRenderedHtml =
        multiRenderedStart >= 0 ? multiHtml.slice(multiRenderedStart) : multiHtml;

    assert.match(multiRenderedHtml, /id="step-centro-salud"/);
    assert.match(multiRenderedHtml, /Centro Médico Metropolitano Caracas/);
    assert.doesNotMatch(multiRenderedHtml, /Red Ambulatoria/);

    // 2. Preassigned summary card (single health center)
    const singleHtml = await renderNewAppointment('in_person', {
        healthCenters: [centerMetropolitano],
        branches: [
            {
                id: 10,
                health_center_id: 1,
                health_center_name: 'Centro Médico Metropolitano Caracas',
                name: 'Sede Principal',
                subtitle: 'Av. Principal',
                image: null,
                specialty_ids: [100],
                doctor_ids: [200],
            },
        ],
    });
    const singleRenderedStart = singleHtml.indexOf('<div data-server-rendered="true"');
    const singleRenderedHtml =
        singleRenderedStart >= 0 ? singleHtml.slice(singleRenderedStart) : singleHtml;

    assert.match(singleRenderedHtml, /id="tour-preassigned-summary"/);
    assert.match(singleRenderedHtml, /Centro Médico Metropolitano Caracas/);
    assert.doesNotMatch(singleRenderedHtml, /Red Ambulatoria/);

    // 3. AppointmentSummaryDialog SSR mount + source assertion
    const ssrContext = {};
    const dialogHtml = await renderToString(
        createSSRApp({
            render: () =>
                h(AppointmentSummaryDialog, {
                    open: true,
                    submitting: false,
                    canCreate: true,
                    summary: {
                        appointmentModality: 'in_person',
                        appointmentModalityLabel: 'Consulta Presencial',
                        healthCenter: centerMetropolitano,
                        branch: {
                            id: 10,
                            health_center_id: 1,
                            health_center_name: 'Centro Médico Metropolitano Caracas',
                            name: 'Sede Principal',
                            subtitle: 'Av. Principal',
                            image: null,
                            specialty_ids: [100],
                            doctor_ids: [200],
                        },
                        specialty: {
                            id: 100,
                            name: 'Cardiología',
                            subtitle: 'Corazón',
                            icon: 'heart',
                            tone: 'primary',
                            ambulatory_ids: [10],
                        },
                        doctor: {
                            id: 200,
                            name: 'Dr. Alejandro Vargas',
                            subtitle: 'Cardiología',
                            license_number: 'MPPS-493760',
                            specialty_ids: [100],
                            specialty_names: ['Cardiología'],
                            ambulatory_ids: [10],
                            health_center_ids: [1],
                            avatar: null,
                            initials: 'AV',
                        },
                        appointmentDate: '2027-01-15',
                        slot: null,
                        consultationReason: 'Control general',
                    },
                }),
        }),
        ssrContext,
    );

    const teleportBody = ssrContext.teleports?.body ?? '';
    const combinedDialogHtml = `${dialogHtml}${teleportBody}`;
    assert.doesNotMatch(combinedDialogHtml, /Red Ambulatoria/);
    assert.doesNotMatch(combinedDialogHtml, /MPPS-493760/);

    if (teleportBody.includes('Resumen de la Cita')) {
        assert.match(teleportBody, /Centro Médico Metropolitano Caracas/);
    }

    const dialogSource = readFileSync(
        path.resolve(
            'resources/js/components/new_appointment/AppointmentSummaryDialog.vue',
        ),
        'utf8',
    );
    assert.match(dialogSource, /summary\.healthCenter\?\.name/);
    assert.doesNotMatch(dialogSource, /summary\.healthCenter\??\.subtitle/);
    assert.match(dialogSource, /summary\.doctor\?\.name/);
    assert.doesNotMatch(dialogSource, /summary\.doctor\??\.license_number/);

    // 4. Search filter excludes hidden health center subtitle
    const indexSource = readFileSync(
        path.resolve('resources/js/pages/new_appointment/Index.vue'),
        'utf8',
    );
    const filterMatch = indexSource.match(
        /const filteredHealthCenters = computed\(\(\) => \{[\s\S]*?\n\}\);/,
    );
    assert.ok(filterMatch, 'filteredHealthCenters computed block should exist');
    assert.match(filterMatch[0], /normalizeSearch\(center\.name\)/);
    assert.doesNotMatch(filterMatch[0], /center\.subtitle/);
});
