<script setup lang="ts">
import type {
    TimelineCapabilities,
    TimelineCatalogs,
    TimelineCategory,
    TimelineStats,
} from '@/types/clinical_timeline';
import {
    Activity,
    ArrowDownUp,
    Building2,
    FilePlus2,
    FlaskConical,
    HeartPulse,
    Pill,
    Search,
    ShieldAlert,
    Stethoscope,
    Upload,
} from '@lucide/vue';

defineProps<{
    categoryFilter: 'all' | TimelineCategory;
    specialtyFilter: string;
    dateFrom: string;
    dateTo: string;
    searchQuery: string;
    sortOrder: 'desc' | 'asc';
    stats: TimelineStats;
    catalogs: TimelineCatalogs;
    capabilities: TimelineCapabilities;
}>();

const emit = defineEmits<{
    'update:categoryFilter': [value: 'all' | TimelineCategory];
    'update:specialtyFilter': [value: string];
    'update:dateFrom': [value: string];
    'update:dateTo': [value: string];
    'update:searchQuery': [value: string];
    'update:sortOrder': [value: 'desc' | 'asc'];
    openSheet: [
        sheet:
            | 'soap'
            | 'nursing'
            | 'vitals'
            | 'prescription'
            | 'diagnostic'
            | 'admission_procedure'
            | 'history_alert'
            | 'patient_upload',
    ];
}>();

const chips: Array<{ key: 'all' | TimelineCategory; label: string; statKey: keyof TimelineStats }> = [
    { key: 'all', label: 'Todos', statKey: 'totalEvents' },
    { key: 'appointment', label: 'Citas Activas', statKey: 'activeAppointments' },
    { key: 'history', label: 'Antecedentes', statKey: 'history' },
    { key: 'vitals', label: 'Signos Vitales', statKey: 'vitals' },
    { key: 'consultation', label: 'Consultas', statKey: 'consultations' },
    { key: 'prescription', label: 'Récipes', statKey: 'prescriptions' },
    { key: 'diagnostic', label: 'Estudios/Lab', statKey: 'diagnostics' },
    { key: 'admission_procedure', label: 'Cirugías/Hospitalización', statKey: 'admissionsProcedures' },
];
</script>

<template>
    <div class="card clinic-glass-surface border">
        <div class="card-body p-3 d-flex flex-column gap-3">
            <!-- Contextual actions by active role -->
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <span class="clinic-text-xs fw-semibold text-body-secondary text-uppercase">
                    Acciones clínicas disponibles
                </span>

                <div class="d-flex flex-wrap gap-2">
                    <button
                        v-if="capabilities.canCreateSoapNote"
                        type="button"
                        class="btn btn-primary btn-sm ct-touch-btn"
                        @click="emit('openSheet', 'soap')"
                    >
                        <Stethoscope :size="15" aria-hidden="true" />
                        <span>+ Evolución SOAP</span>
                    </button>

                    <button
                        v-if="capabilities.canCreatePrescription"
                        type="button"
                        class="btn btn-outline-success btn-sm ct-touch-btn"
                        @click="emit('openSheet', 'prescription')"
                    >
                        <Pill :size="15" aria-hidden="true" />
                        <span>+ Récipe</span>
                    </button>

                    <button
                        v-if="capabilities.canOrderDiagnostic"
                        type="button"
                        class="btn btn-outline-warning btn-sm ct-touch-btn"
                        @click="emit('openSheet', 'diagnostic')"
                    >
                        <FlaskConical :size="15" aria-hidden="true" />
                        <span>+ Estudio / Lab</span>
                    </button>

                    <button
                        v-if="capabilities.canRecordVitals"
                        type="button"
                        class="btn btn-outline-info btn-sm ct-touch-btn"
                        @click="emit('openSheet', 'vitals')"
                    >
                        <HeartPulse :size="15" aria-hidden="true" />
                        <span>+ Triaje / Vitales</span>
                    </button>

                    <button
                        v-if="capabilities.canCreateNursingNote"
                        type="button"
                        class="btn btn-primary btn-sm ct-touch-btn"
                        @click="emit('openSheet', 'nursing')"
                    >
                        <Activity :size="15" aria-hidden="true" />
                        <span>+ Nota / MAR Enfermería</span>
                    </button>

                    <button
                        v-if="capabilities.canManageAlerts || capabilities.canManageHistory"
                        type="button"
                        class="btn btn-outline-danger btn-sm ct-touch-btn"
                        @click="emit('openSheet', 'history_alert')"
                    >
                        <ShieldAlert :size="15" aria-hidden="true" />
                        <span>+ Antecedente / Alerta</span>
                    </button>

                    <button
                        v-if="capabilities.canCreateAdmissionProcedure"
                        type="button"
                        class="btn btn-outline-secondary btn-sm ct-touch-btn"
                        @click="emit('openSheet', 'admission_procedure')"
                    >
                        <Building2 :size="15" aria-hidden="true" />
                        <span>+ Ingreso / Cirugía</span>
                    </button>

                    <button
                        v-if="capabilities.canUploadPatientStudy"
                        type="button"
                        class="btn btn-primary btn-sm ct-touch-btn"
                        @click="emit('openSheet', 'patient_upload')"
                    >
                        <Upload :size="15" aria-hidden="true" />
                        <span>+ Aportar estudio externo</span>
                    </button>
                </div>
            </div>

            <!-- Category Quick Filters -->
            <div class="ct-chip-group" role="group" aria-label="Filtrar eventos por categoría">
                <button
                    v-for="chip in chips"
                    :key="chip.key"
                    type="button"
                    class="ct-filter-chip"
                    :class="{ 'is-active': categoryFilter === chip.key }"
                    @click="emit('update:categoryFilter', chip.key)"
                >
                    <span>{{ chip.label }}</span>
                    <span class="ct-chip-count">{{ stats[chip.statKey] }}</span>
                </button>
            </div>

            <!-- Secondary filters: search, specialty, date range, sort -->
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label clinic-text-xs mb-1" for="ct-search">Buscar</label>
                    <div class="position-relative">
                        <Search
                            :size="15"
                            class="position-absolute top-50 translate-middle-y ms-3 text-body-secondary"
                            aria-hidden="true"
                        />
                        <input
                            id="ct-search"
                            type="search"
                            class="form-control form-control-sm ps-5"
                            style="min-height: 2.75rem"
                            placeholder="Diagnóstico, código, médico…"
                            :value="searchQuery"
                            @input="emit('update:searchQuery', ($event.target as HTMLInputElement).value)"
                        />
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label clinic-text-xs mb-1" for="ct-specialty">Especialidad</label>
                    <select
                        id="ct-specialty"
                        class="form-select form-select-sm"
                        style="min-height: 2.75rem"
                        :value="specialtyFilter"
                        @change="emit('update:specialtyFilter', ($event.target as HTMLSelectElement).value)"
                    >
                        <option value="">Todas</option>
                        <option v-for="spec in catalogs.specialties" :key="spec.id" :value="String(spec.id)">
                            {{ spec.name }}
                        </option>
                    </select>
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label clinic-text-xs mb-1" for="ct-date-from">Desde</label>
                    <input
                        id="ct-date-from"
                        type="date"
                        class="form-control form-control-sm"
                        style="min-height: 2.75rem"
                        :value="dateFrom"
                        @input="emit('update:dateFrom', ($event.target as HTMLInputElement).value)"
                    />
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label clinic-text-xs mb-1" for="ct-date-to">Hasta</label>
                    <input
                        id="ct-date-to"
                        type="date"
                        class="form-control form-control-sm"
                        style="min-height: 2.75rem"
                        :value="dateTo"
                        @input="emit('update:dateTo', ($event.target as HTMLInputElement).value)"
                    />
                </div>

                <div class="col-12 col-md-1 d-grid">
                    <button
                        type="button"
                        class="btn btn-outline-secondary btn-sm ct-touch-btn"
                        :title="sortOrder === 'desc' ? 'Más reciente primero' : 'Más antiguo primero'"
                        :aria-label="sortOrder === 'desc' ? 'Cambiar a más antiguo primero' : 'Cambiar a más reciente primero'"
                        @click="emit('update:sortOrder', sortOrder === 'desc' ? 'asc' : 'desc')"
                    >
                        <ArrowDownUp :size="15" aria-hidden="true" />
                    </button>
                </div>
            </div>

            <div
                v-if="stats.pendingValidations > 0 && capabilities.canValidatePatientStudy"
                class="alert alert-warning py-2 px-3 mb-0 d-flex align-items-center gap-2 clinic-text-xs"
                role="status"
            >
                <FilePlus2 :size="15" aria-hidden="true" />
                <span>
                    Hay <strong>{{ stats.pendingValidations }}</strong> estudio(s) aportado(s) por el paciente pendiente(s) de validación médica.
                </span>
            </div>
        </div>
    </div>
</template>
