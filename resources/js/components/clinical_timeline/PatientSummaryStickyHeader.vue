<script setup lang="ts">
import { useRoleRouting } from '@/composables/useRoleRouting';
import type {
    TimelineCapabilities,
    TimelinePatientOption,
    TimelineSelectedRecord,
} from '@/types/clinical_timeline';
import { Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Check,
    Copy,
    FolderOpen,
    Printer,
    Search,
    ShieldCheck,
    Users,
} from '@lucide/vue';
import { computed, ref } from 'vue';

const props = defineProps<{
    record: TimelineSelectedRecord;
    patients: TimelinePatientOption[];
    capabilities: TimelineCapabilities;
}>();

const { moduleUrl } = useRoleRouting();

const copiedMrn = ref(false);
const searchText = ref('');
const searchResults = ref<TimelinePatientOption[]>([]);
const showResults = ref(false);
let debounceTimer: ReturnType<typeof setTimeout> | null = null;

const isPatientView = computed(() => props.capabilities.roleView === 'patient');

const alertConditions = computed(() =>
    props.record.conditions.filter((c) => c.is_pinned_alert || c.category === 'alert'),
);

const chronicConditions = computed(() =>
    props.record.conditions.filter((c) => !c.is_pinned_alert && c.category === 'chronic'),
);

const roleLabel = computed(() => {
    switch (props.capabilities.roleView) {
        case 'doctor':
            return 'Vista Médico · Acceso completo';
        case 'nursing':
            return 'Vista Enfermería · Atención y Triaje';
        case 'patient':
            return 'Mi Historia Clínica · Solo lectura';
        default:
            return 'Vista Supervisión / Auditoría';
    }
});

function copyMrn(): void {
    if (typeof navigator !== 'undefined' && navigator.clipboard) {
        navigator.clipboard.writeText(props.record.mrn).catch(() => {});
        copiedMrn.value = true;
        setTimeout(() => {
            copiedMrn.value = false;
        }, 1600);
    }
}

function selectPatientRecord(recordId: number): void {
    showResults.value = false;
    searchText.value = '';
    if (recordId === props.record.id) {
        return;
    }
    router.get(moduleUrl('/clinical-timeline'), { record: recordId }, { preserveScroll: false });
}

function onSearchInput(): void {
    if (!props.capabilities.canSearchAllPatients) {
        return;
    }
    if (debounceTimer) {
        clearTimeout(debounceTimer);
    }
    const q = searchText.value.trim();
    if (q.length < 2) {
        searchResults.value = [];
        showResults.value = false;
        return;
    }
    debounceTimer = setTimeout(async () => {
        try {
            const res = await fetch(
                moduleUrl(`/clinical-timeline/search-patients?q=${encodeURIComponent(q)}`),
                { headers: { Accept: 'application/json' } },
            );
            if (res.ok) {
                const json = await res.json();
                searchResults.value = json.data || [];
                showResults.value = true;
            }
        } catch {
            searchResults.value = [];
        }
    }, 260);
}
</script>

<template>
    <section
        class="ct-sticky-summary clinic-glass-surface"
        aria-label="Resumen fijo del paciente y alertas médicas"
    >
        <div class="d-flex flex-column gap-3">
            <!-- Row 1: Identity, MRN, role badge & actions -->
            <div class="d-flex flex-column flex-lg-row align-items-lg-start justify-content-between gap-3">
                <div class="min-w-0 flex-grow-1">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <button
                            type="button"
                            class="ct-mrn-btn"
                            title="Copiar Número de Historia Clínica"
                            @click="copyMrn"
                        >
                            <ShieldCheck :size="14" aria-hidden="true" />
                            <span>{{ record.mrn }}</span>
                            <Check v-if="copiedMrn" :size="13" aria-hidden="true" />
                            <Copy v-else :size="13" aria-hidden="true" />
                        </button>

                        <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">
                            Grupo: <strong class="text-body">{{ record.blood_type || 'N/D' }}</strong>
                        </span>

                        <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle">
                            {{ roleLabel }}
                        </span>
                    </div>

                    <h1 class="mb-1 clinic-text-page fw-bold text-body">
                        {{ record.patient.name }}
                    </h1>

                    <div class="d-flex flex-wrap align-items-center gap-2 clinic-text-xs text-body-secondary">
                        <span>{{ record.patient.dni || 'Sin documento' }}</span>
                        <span v-if="record.patient.age !== null">· {{ record.patient.age }} años</span>
                        <span v-if="record.patient.gender">· {{ record.patient.gender }}</span>
                        <span v-if="record.latest_vitals?.blood_pressure" class="badge bg-info-subtle text-info-emphasis">
                            Últ. PA: {{ record.latest_vitals.blood_pressure }}
                        </span>
                        <span v-if="record.latest_vitals?.spo2" class="badge bg-info-subtle text-info-emphasis">
                            SpO₂: {{ record.latest_vitals.spo2 }}%
                        </span>
                    </div>
                </div>

                <!-- Right actions & selector -->
                <div class="d-flex flex-column flex-sm-row flex-wrap align-items-stretch align-items-sm-center gap-2">
                    <!-- Dependent selector for Patient view -->
                    <div v-if="isPatientView && patients.length > 1" class="d-flex align-items-center gap-2">
                        <Users :size="16" class="text-primary flex-shrink-0" aria-hidden="true" />
                        <select
                            class="form-select form-select-sm"
                            style="min-width: 210px; min-height: 2.75rem"
                            aria-label="Seleccionar expediente (titular o dependiente)"
                            :value="record.id"
                            @change="selectPatientRecord(Number(($event.target as HTMLSelectElement).value))"
                        >
                            <option v-for="p in patients" :key="p.id" :value="p.id">
                                {{ p.is_self ? 'Yo · ' : 'Dependiente · ' }}{{ p.patient_name }} ({{ p.mrn }})
                            </option>
                        </select>
                    </div>

                    <!-- Patient search combobox for Doctor / Nursing / Admin -->
                    <div v-if="capabilities.canSearchAllPatients" class="position-relative" style="min-width: 240px">
                        <Search
                            :size="15"
                            class="position-absolute top-50 translate-middle-y ms-3 text-body-secondary"
                            aria-hidden="true"
                        />
                        <input
                            v-model="searchText"
                            type="search"
                            class="form-control form-control-sm ps-5"
                            style="min-height: 2.75rem"
                            placeholder="Buscar paciente, DNI o MRN…"
                            aria-label="Buscar paciente por nombre, DNI o MRN"
                            @input="onSearchInput"
                            @blur="setTimeout(() => (showResults = false), 180)"
                        />
                        <div
                            v-if="showResults && searchResults.length > 0"
                            class="list-group position-absolute w-100 mt-1 shadow clinic-glass-overlay"
                            style="z-index: 40; max-height: 260px; overflow-y: auto"
                        >
                            <button
                                v-for="item in searchResults"
                                :key="item.id"
                                type="button"
                                class="list-group-item list-group-item-action d-flex flex-column py-2"
                                @mousedown.prevent="selectPatientRecord(item.id)"
                            >
                                <span class="fw-semibold clinic-text-sm">{{ item.patient_name }}</span>
                                <span class="clinic-text-xs text-body-secondary font-monospace">
                                    {{ item.mrn }} · {{ item.dni || 'S/D' }}
                                </span>
                            </button>
                        </div>
                    </div>

                    <a
                        :href="moduleUrl(`/clinical-timeline/${record.id}/summary/print`)"
                        target="_blank"
                        rel="noopener"
                        class="btn btn-outline-secondary btn-sm ct-touch-btn"
                    >
                        <Printer :size="15" aria-hidden="true" />
                        <span>Resumen PDF</span>
                    </a>

                    <Link
                        v-if="!isPatientView"
                        :href="moduleUrl(`/medical-records/${record.id}`)"
                        class="btn btn-outline-primary btn-sm ct-touch-btn"
                    >
                        <FolderOpen :size="15" aria-hidden="true" />
                        <span>Ficha HCE</span>
                    </Link>
                </div>
            </div>

            <!-- Row 2: Critical Allergies & Pinned Alerts Banner -->
            <div
                v-if="record.structured_allergies.length > 0 || record.allergies.length > 0 || alertConditions.length > 0 || chronicConditions.length > 0"
                class="d-flex flex-column gap-2"
            >
                <div
                    v-if="record.structured_allergies.length > 0 || record.allergies.length > 0 || alertConditions.length > 0"
                    class="ct-alert-strip"
                    role="region"
                    aria-label="Alertas médicas y alergias críticas"
                >
                    <span class="d-inline-flex align-items-center gap-1 fw-bold">
                        <AlertTriangle :size="15" aria-hidden="true" />
                        Alertas / Alergias:
                    </span>

                    <span
                        v-for="allergy in record.structured_allergies"
                        :key="`alg-${allergy.id}`"
                        class="badge bg-danger text-white"
                    >
                        {{ allergy.substance }}
                        <template v-if="allergy.reaction"> ({{ allergy.reaction }})</template>
                    </span>

                    <template v-if="record.structured_allergies.length === 0">
                        <span
                            v-for="(allergy, idx) in record.allergies"
                            :key="`legacy-alg-${idx}`"
                            class="badge bg-danger text-white"
                        >
                            {{ allergy }}
                        </span>
                    </template>

                    <span
                        v-for="alert in alertConditions"
                        :key="`alrt-${alert.id}`"
                        class="badge bg-warning text-dark"
                    >
                        {{ alert.display_name }}
                    </span>
                </div>

                <div v-if="chronicConditions.length > 0" class="d-flex flex-wrap align-items-center gap-2 clinic-text-xs">
                    <span class="fw-semibold text-body-secondary">Condiciones crónicas activas:</span>
                    <span
                        v-for="cond in chronicConditions"
                        :key="`cond-${cond.id}`"
                        class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle"
                    >
                        {{ cond.display_name }}
                        <template v-if="cond.code"> ({{ cond.code }})</template>
                    </span>
                </div>
            </div>
        </div>
    </section>
</template>
