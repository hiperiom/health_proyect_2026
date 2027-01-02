<script setup lang="ts">
import ActiveAppointmentsStrip from '@/components/clinical_timeline/ActiveAppointmentsStrip.vue';
import ClinicalTimelineFeed from '@/components/clinical_timeline/ClinicalTimelineFeed.vue';
import PatientSummaryStickyHeader from '@/components/clinical_timeline/PatientSummaryStickyHeader.vue';
import AdmissionProcedureSheet from '@/components/clinical_timeline/sheets/AdmissionProcedureSheet.vue';
import ClinicalAddendumSheet from '@/components/clinical_timeline/sheets/ClinicalAddendumSheet.vue';
import ClinicalNoteFormSheet from '@/components/clinical_timeline/sheets/ClinicalNoteFormSheet.vue';
import DiagnosticOrderReportSheet from '@/components/clinical_timeline/sheets/DiagnosticOrderReportSheet.vue';
import MedicalHistoryAlertSheet from '@/components/clinical_timeline/sheets/MedicalHistoryAlertSheet.vue';
import NursingNoteMarSheet from '@/components/clinical_timeline/sheets/NursingNoteMarSheet.vue';
import PatientUploadStudySheet from '@/components/clinical_timeline/sheets/PatientUploadStudySheet.vue';
import PrescriptionFormSheet from '@/components/clinical_timeline/sheets/PrescriptionFormSheet.vue';
import VitalSignsTriageSheet from '@/components/clinical_timeline/sheets/VitalSignsTriageSheet.vue';
import TimelineEventInspector from '@/components/clinical_timeline/TimelineEventInspector.vue';
import TimelineFilterToolbar from '@/components/clinical_timeline/TimelineFilterToolbar.vue';
import { useRoleRouting } from '@/composables/useRoleRouting';
import { dashboard } from '@/routes';
import type {
    TimelineActiveAppointment,
    TimelineCapabilities,
    TimelineCatalogs,
    TimelineCategory,
    TimelineEpisodeSummary,
    TimelineEventItem,
    TimelineFilters,
    TimelinePatientOption,
    TimelineRoleView,
    TimelineSelectedRecord,
    TimelineStats,
} from '@/types/clinical_timeline';
import { Head, router } from '@inertiajs/vue3';
import { FileHeart } from '@lucide/vue';
import { computed, ref, watch } from 'vue';

const props = withDefaults(
    defineProps<{
        roleView: TimelineRoleView;
        capabilities: TimelineCapabilities;
        patients: TimelinePatientOption[];
        selectedRecord: TimelineSelectedRecord | null;
        activeAppointments?: TimelineActiveAppointment[];
        episodes: TimelineEpisodeSummary[];
        events: TimelineEventItem[];
        stats: TimelineStats;
        filters: TimelineFilters;
        catalogs: TimelineCatalogs;
    }>(),
    {
        activeAppointments: () => [],
    },
);

const { moduleUrl } = useRoleRouting();

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Historia Clínica Longitudinal', href: '#' },
        ],
    }),
});

const categoryFilter = ref<'all' | TimelineCategory>('all');
const specialtyFilter = ref('');
const dateFrom = ref('');
const dateTo = ref('');
const searchQuery = ref('');
const sortOrder = ref<'desc' | 'asc'>('desc');
const selectedEventId = ref<string | null>(props.events[0]?.id ?? null);

watch(
    () => props.events,
    (list) => {
        if (!selectedEventId.value || !list.some((ev) => ev.id === selectedEventId.value)) {
            selectedEventId.value = list[0]?.id ?? null;
        }
    },
);

const sheets = ref({
    soap: false,
    nursing: false,
    vitals: false,
    prescription: false,
    diagnostic: false,
    admission_procedure: false,
    history_alert: false,
    patient_upload: false,
    addendum: false,
});

const filteredEvents = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    const specId = specialtyFilter.value ? Number(specialtyFilter.value) : null;

    const list = props.events.filter((ev) => {
        if (categoryFilter.value !== 'all' && ev.category !== categoryFilter.value) {
            return false;
        }
        if (specId !== null && ev.specialty_id !== specId) {
            return false;
        }
        if (dateFrom.value && ev.date_key < dateFrom.value) {
            return false;
        }
        if (dateTo.value && ev.date_key > dateTo.value) {
            return false;
        }
        if (!q) {
            return true;
        }

        const haystack = [
            ev.title,
            ev.subtitle,
            ev.code,
            ev.category_label,
            ev.author_name ?? '',
            ev.specialty_name ?? '',
            ev.payload?.diagnosis_code ?? '',
            ev.payload?.diagnosis_name ?? '',
            ev.payload?.assessment ?? '',
            ev.payload?.plan ?? '',
            ev.payload?.result_summary ?? '',
            ev.payload?.description ?? '',
            ev.payload?.consultation_reason ?? '',
            ev.payload?.doctor_name ?? '',
            ev.payload?.location ?? '',
        ]
            .join(' ')
            .toLowerCase();

        return haystack.includes(q);
    });

    return [...list].sort((a, b) => {
        const cmp = (a.occurred_at ?? '').localeCompare(b.occurred_at ?? '');
        return sortOrder.value === 'desc' ? -cmp : cmp;
    });
});

const groupedEvents = computed(() => {
    const groups: Array<{ dateKey: string; dateLabel: string; items: TimelineEventItem[] }> = [];
    const indexByDate = new Map<string, number>();

    for (const ev of filteredEvents.value) {
        const idx = indexByDate.get(ev.date_key);
        if (idx !== undefined) {
            groups[idx].items.push(ev);
        } else {
            indexByDate.set(ev.date_key, groups.length);
            groups.push({
                dateKey: ev.date_key,
                dateLabel: formatDateHeading(ev.occurred_at ?? ev.date_key),
                items: [ev],
            });
        }
    }

    return groups;
});

const selectedEvent = computed<TimelineEventItem | null>(
    () => props.events.find((ev) => ev.id === selectedEventId.value) ?? null,
);

function formatDateHeading(iso: string): string {
    try {
        const raw = new Date(iso).toLocaleDateString('es-ES', {
            weekday: 'short',
            day: '2-digit',
            month: 'short',
            year: 'numeric',
        });
        return raw.charAt(0).toUpperCase() + raw.slice(1);
    } catch {
        return iso;
    }
}

function handleSelectActiveAppointment(eventId: string): void {
    selectedEventId.value = eventId;
    if (categoryFilter.value !== 'all' && categoryFilter.value !== 'appointment') {
        categoryFilter.value = 'all';
    }
}

function handleOpenSheet(
    key:
        | 'soap'
        | 'nursing'
        | 'vitals'
        | 'prescription'
        | 'diagnostic'
        | 'admission_procedure'
        | 'history_alert'
        | 'patient_upload',
): void {
    sheets.value[key] = true;
}

function handleSignEvent(ev: TimelineEventItem): void {
    if (!props.selectedRecord) {
        return;
    }
    const base = moduleUrl(`/clinical-timeline/${props.selectedRecord.id}`);
    if (ev.entity_type === 'clinical_note') {
        router.post(`${base}/notes/${ev.entity_id}/sign`, {}, { preserveScroll: true });
    } else if (ev.entity_type === 'prescription') {
        router.post(`${base}/prescriptions/${ev.entity_id}/sign`, {}, { preserveScroll: true });
    }
}

function handleAmendEvent(ev: TimelineEventItem): void {
    selectedEventId.value = ev.id;
    sheets.value.addendum = true;
}

function handleValidateStudy(ev: TimelineEventItem, decision: 'validated' | 'rejected'): void {
    if (!props.selectedRecord) {
        return;
    }
    router.post(
        moduleUrl(`/clinical-timeline/${props.selectedRecord.id}/diagnostics/${ev.entity_id}/validate`),
        { decision },
        { preserveScroll: true },
    );
}

function handleReleaseStudy(ev: TimelineEventItem): void {
    if (!props.selectedRecord) {
        return;
    }
    router.post(
        moduleUrl(`/clinical-timeline/${props.selectedRecord.id}/diagnostics/${ev.entity_id}/release`),
        {},
        { preserveScroll: true },
    );
}
</script>

<template>
    <div class="ct-page container-fluid px-2 px-md-3">
        <Head :title="roleView === 'patient' ? 'Mi Historia Clínica' : 'Línea de Tiempo Clínica'" />

        <!-- Empty state when no EHR exists yet -->
        <div
            v-if="!selectedRecord"
            class="card clinic-glass-surface border p-5 text-center d-flex flex-column align-items-center gap-3 my-4"
        >
            <FileHeart :size="40" class="text-primary" aria-hidden="true" />
            <h1 class="mb-0 clinic-text-section fw-bold text-body">
                {{
                    roleView === 'patient'
                        ? 'Tu historia clínica aún no ha sido activada'
                        : 'No hay historias médicas registradas'
                }}
            </h1>
            <p class="mb-0 clinic-text-sm text-body-secondary" style="max-width: 520px">
                {{
                    roleView === 'patient'
                        ? 'Tu Número de Historia Clínica (MRN) único se creará automáticamente cuando agendes o confirmes tu primera cita médica, videollamada o laboratorio.'
                        : 'Agenda una cita o abre una historia médica para visualizar su línea de tiempo longitudinal.'
                }}
            </p>
        </div>

        <template v-else>
            <PatientSummaryStickyHeader
                :record="selectedRecord"
                :patients="patients"
                :capabilities="capabilities"
            />

            <ActiveAppointmentsStrip
                v-if="activeAppointments.length > 0"
                :appointments="activeAppointments"
                :selected-event-id="selectedEventId"
                :is-patient-view="roleView === 'patient'"
                @select="handleSelectActiveAppointment"
            />

            <TimelineFilterToolbar
                v-model:category-filter="categoryFilter"
                v-model:specialty-filter="specialtyFilter"
                v-model:date-from="dateFrom"
                v-model:date-to="dateTo"
                v-model:search-query="searchQuery"
                v-model:sort-order="sortOrder"
                :stats="stats"
                :catalogs="catalogs"
                :capabilities="capabilities"
                @open-sheet="handleOpenSheet"
            />

            <!-- Master-Detail Layout -->
            <div class="row g-3 align-items-start">
                <div class="col-12 col-lg-7 col-xl-8 min-w-0">
                    <ClinicalTimelineFeed
                        :groups="groupedEvents"
                        :selected-event-id="selectedEventId"
                        @select="selectedEventId = $event.id"
                    />
                </div>

                <div class="col-12 col-lg-5 col-xl-4 min-w-0">
                    <TimelineEventInspector
                        :event="selectedEvent"
                        @sign="handleSignEvent"
                        @amend="handleAmendEvent"
                        @validate="handleValidateStudy"
                        @release="handleReleaseStudy"
                    />
                </div>
            </div>

            <!-- Contextual Form Sheets -->
            <ClinicalNoteFormSheet
                v-if="capabilities.canCreateSoapNote"
                v-model:open="sheets.soap"
                :record-id="selectedRecord.id"
                :episodes="episodes"
                :catalogs="catalogs"
            />

            <VitalSignsTriageSheet
                v-if="capabilities.canRecordVitals"
                v-model:open="sheets.vitals"
                :record-id="selectedRecord.id"
                :episodes="episodes"
            />

            <NursingNoteMarSheet
                v-if="capabilities.canCreateNursingNote"
                v-model:open="sheets.nursing"
                :record-id="selectedRecord.id"
                :episodes="episodes"
            />

            <PrescriptionFormSheet
                v-if="capabilities.canCreatePrescription"
                v-model:open="sheets.prescription"
                :record-id="selectedRecord.id"
                :episodes="episodes"
                :catalogs="catalogs"
            />

            <DiagnosticOrderReportSheet
                v-if="capabilities.canOrderDiagnostic"
                v-model:open="sheets.diagnostic"
                :record-id="selectedRecord.id"
                :episodes="episodes"
            />

            <AdmissionProcedureSheet
                v-if="capabilities.canCreateAdmissionProcedure"
                v-model:open="sheets.admission_procedure"
                :record-id="selectedRecord.id"
                :episodes="episodes"
            />

            <MedicalHistoryAlertSheet
                v-if="capabilities.canManageAlerts || capabilities.canManageHistory"
                v-model:open="sheets.history_alert"
                :record-id="selectedRecord.id"
                :capabilities="capabilities"
            />

            <PatientUploadStudySheet
                v-if="capabilities.canUploadPatientStudy"
                v-model:open="sheets.patient_upload"
                :record-id="selectedRecord.id"
            />

            <ClinicalAddendumSheet
                v-if="capabilities.canCreateAddendum"
                v-model:open="sheets.addendum"
                :record-id="selectedRecord.id"
                :event="selectedEvent"
            />
        </template>
    </div>
</template>
