<script setup lang="ts">
import {
    Activity,
    AlertTriangle,
    Building2,
    CalendarClock,
    FileHeart,
    Link2,
    MapPin,
    Pencil,
    Siren,
    Stethoscope,
    User,
} from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type { EmergencyCareItem } from '@/types/emergency_care';

defineProps<{
    open: boolean;
    item: EmergencyCareItem | null;
    canUpdate: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
    (e: 'edit', item: EmergencyCareItem): void;
    (e: 'linkPatient', item: EmergencyCareItem): void;
}>();

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    try {
        return new Date(iso).toLocaleString('es-VE', {
            dateStyle: 'medium',
            timeStyle: 'short',
        });
    } catch {
        return iso;
    }
}

function triageBadgeClass(color: string): string {
    return `text-bg-${color}`;
}
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent
            side="right"
            class="emg-detail-sheet p-0 d-flex flex-column"
        >
            <template v-if="item">
                <SheetHeader class="emg-detail-header">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <span class="badge rounded-pill text-bg-secondary">
                            Solo lectura
                        </span>
                        <span
                            class="badge rounded-pill clinic-tabular"
                            :class="triageBadgeClass(item.triageColor)"
                        >
                            {{ item.triageShortLabel }}
                        </span>
                        <span class="badge rounded-pill text-bg-light border">
                            {{ item.statusLabel }}
                        </span>
                    </div>
                    <SheetTitle class="clinic-text-section fw-semibold mb-0">
                        {{ item.eventCode }} — {{ item.eventTypeLabel }}
                    </SheetTitle>
                    <SheetDescription
                        class="clinic-text-sm text-body-secondary mb-0"
                    >
                        Registrado por {{ item.registeredByName || 'Sistema' }}
                        · {{ formatDateTime(item.arrivedAt) }}
                    </SheetDescription>
                </SheetHeader>

                <div class="emg-detail-body">
                    <!-- Paciente -->
                    <section class="emg-detail-card">
                        <div
                            class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2"
                        >
                            <h3 class="emg-detail-title mb-0">
                                <User :size="15" aria-hidden="true" />
                                <span>Paciente</span>
                            </h3>
                            <span
                                v-if="item.isUnidentified"
                                class="badge rounded-pill text-bg-warning"
                            >
                                <AlertTriangle :size="12" aria-hidden="true" />
                                NN sin identificar
                            </span>
                        </div>

                        <p class="fw-semibold clinic-text-base mb-1">
                            {{ item.patientDisplayName }}
                        </p>

                        <template v-if="item.isUnidentified">
                            <p class="clinic-text-sm text-body-secondary mb-2">
                                {{
                                    item.unidentifiedNotes ||
                                    'Sin notas físicas adicionales.'
                                }}
                            </p>
                            <Button
                                v-if="canUpdate"
                                type="button"
                                size="sm"
                                class="emg-link-btn"
                                @click="emit('linkPatient', item)"
                            >
                                <Link2 :size="15" aria-hidden="true" />
                                <span>Vincular paciente identificado</span>
                            </Button>
                        </template>

                        <template v-else-if="item.patient">
                            <div
                                class="clinic-text-sm text-body-secondary clinic-tabular"
                            >
                                {{ item.patient.dniFormatted || 'Sin DNI' }} ·
                                {{ item.patient.phoneMobile || 'Sin móvil' }}
                            </div>
                            <div
                                class="clinic-text-sm text-body-secondary text-break"
                            >
                                {{ item.patient.email }}
                            </div>
                        </template>

                        <div
                            v-if="item.medicalRecord || item.clinicalEpisode"
                            class="emg-hce-pill mt-2"
                        >
                            <FileHeart :size="15" aria-hidden="true" />
                            <span class="clinic-tabular">
                                MRN: {{ item.medicalRecord?.mrn || '—' }}
                                <template v-if="item.clinicalEpisode">
                                    · Episodio:
                                    {{ item.clinicalEpisode.episodeCode }}
                                    ({{ item.clinicalEpisode.statusLabel }})
                                </template>
                            </span>
                        </div>
                    </section>

                    <!-- Detalles del evento -->
                    <section class="emg-detail-card">
                        <h3 class="emg-detail-title mb-2">
                            <Siren :size="15" aria-hidden="true" />
                            <span>Información del evento</span>
                        </h3>
                        <dl class="row g-2 mb-2 clinic-text-sm">
                            <div class="col-12 col-sm-6">
                                <dt class="clinic-text-xs text-body-secondary">
                                    <CalendarClock
                                        :size="12"
                                        aria-hidden="true"
                                    />
                                    Ingreso
                                </dt>
                                <dd class="mb-0 fw-medium clinic-tabular">
                                    {{ formatDateTime(item.arrivedAt) }}
                                </dd>
                            </div>
                            <div class="col-12 col-sm-6">
                                <dt class="clinic-text-xs text-body-secondary">
                                    <Building2 :size="12" aria-hidden="true" />
                                    Sucursal
                                </dt>
                                <dd class="mb-0 fw-medium">
                                    {{ item.ambulatoryName || 'No indicada' }}
                                </dd>
                            </div>
                            <div class="col-12">
                                <dt class="clinic-text-xs text-body-secondary">
                                    <MapPin :size="12" aria-hidden="true" />
                                    Ubicación del incidente
                                </dt>
                                <dd class="mb-0 fw-medium">
                                    {{ item.incidentLocation || 'No indicada' }}
                                </dd>
                            </div>
                        </dl>
                        <div class="emg-note-box">
                            <div
                                class="clinic-text-xs text-body-secondary mb-1"
                            >
                                Motivo / Descripción inicial
                            </div>
                            <p class="mb-0 clinic-text-sm">
                                {{ item.chiefComplaint }}
                            </p>
                        </div>
                    </section>

                    <!-- Equipo -->
                    <section class="emg-detail-card">
                        <h3 class="emg-detail-title mb-2">
                            <Stethoscope :size="15" aria-hidden="true" />
                            <span>Equipo interviniente</span>
                        </h3>

                        <div class="mb-2">
                            <div
                                class="clinic-text-xs fw-semibold text-body-secondary mb-1"
                            >
                                Médicos especialistas ({{ item.doctors.length }})
                            </div>
                            <div
                                v-if="item.doctors.length > 0"
                                class="d-flex flex-wrap gap-1"
                            >
                                <span
                                    v-for="doc in item.doctors"
                                    :key="doc.id"
                                    class="emg-team-pill"
                                >
                                    {{ doc.name }}
                                    <span
                                        v-if="doc.specialties.length > 0"
                                        class="text-body-secondary"
                                    >
                                        ({{ doc.specialties.join(', ') }})
                                    </span>
                                </span>
                            </div>
                            <p
                                v-else
                                class="clinic-text-xs text-body-secondary mb-0"
                            >
                                Ningún médico asignado.
                            </p>
                        </div>

                        <div>
                            <div
                                class="clinic-text-xs fw-semibold text-body-secondary mb-1"
                            >
                                Personal de enfermería ({{ item.nurses.length }})
                            </div>
                            <div
                                v-if="item.nurses.length > 0"
                                class="d-flex flex-wrap gap-1"
                            >
                                <span
                                    v-for="nurse in item.nurses"
                                    :key="nurse.id"
                                    class="emg-team-pill emg-team-pill--info"
                                >
                                    {{ nurse.name }}
                                    <span
                                        v-if="nurse.serviceArea"
                                        class="text-body-secondary"
                                    >
                                        ({{ nurse.serviceArea }})
                                    </span>
                                </span>
                            </div>
                            <p
                                v-else
                                class="clinic-text-xs text-body-secondary mb-0"
                            >
                                Ningún enfermero asignado.
                            </p>
                        </div>
                    </section>

                    <!-- Signos vitales -->
                    <section class="emg-detail-card">
                        <h3 class="emg-detail-title mb-2">
                            <Activity :size="15" aria-hidden="true" />
                            <span>Signos vitales iniciales</span>
                        </h3>
                        <div class="emg-vitals-grid clinic-tabular">
                            <div class="emg-vital-cell">
                                <span class="clinic-text-xs text-body-secondary"
                                    >PA</span
                                >
                                <span class="fw-semibold">{{
                                    item.initialVitals?.blood_pressure || '—'
                                }}</span>
                            </div>
                            <div class="emg-vital-cell">
                                <span class="clinic-text-xs text-body-secondary"
                                    >FC</span
                                >
                                <span class="fw-semibold">{{
                                    item.initialVitals?.heart_rate
                                        ? `${item.initialVitals.heart_rate} lpm`
                                        : '—'
                                }}</span>
                            </div>
                            <div class="emg-vital-cell">
                                <span class="clinic-text-xs text-body-secondary"
                                    >FR</span
                                >
                                <span class="fw-semibold">{{
                                    item.initialVitals?.respiratory_rate
                                        ? `${item.initialVitals.respiratory_rate} rpm`
                                        : '—'
                                }}</span>
                            </div>
                            <div class="emg-vital-cell">
                                <span class="clinic-text-xs text-body-secondary"
                                    >Temp.</span
                                >
                                <span class="fw-semibold">{{
                                    item.initialVitals?.temperature
                                        ? `${item.initialVitals.temperature} °C`
                                        : '—'
                                }}</span>
                            </div>
                            <div class="emg-vital-cell">
                                <span class="clinic-text-xs text-body-secondary"
                                    >SpO2</span
                                >
                                <span class="fw-semibold">{{
                                    item.initialVitals?.spo2
                                        ? `${item.initialVitals.spo2}%`
                                        : '—'
                                }}</span>
                            </div>
                            <div class="emg-vital-cell">
                                <span class="clinic-text-xs text-body-secondary"
                                    >Glucosa</span
                                >
                                <span class="fw-semibold">{{
                                    item.initialVitals?.glucose
                                        ? `${item.initialVitals.glucose} mg/dL`
                                        : '—'
                                }}</span>
                            </div>
                        </div>
                    </section>

                    <!-- Procedimientos y notas -->
                    <section class="emg-detail-card">
                        <div class="mb-2">
                            <div
                                class="clinic-text-xs fw-semibold text-body-secondary mb-1"
                            >
                                Primeros auxilios / Procedimientos
                            </div>
                            <p class="mb-0 clinic-text-sm">
                                {{
                                    item.proceduresApplied ||
                                    'Sin procedimientos registrados.'
                                }}
                            </p>
                        </div>
                        <div class="mb-2">
                            <div
                                class="clinic-text-xs fw-semibold text-body-secondary mb-1"
                            >
                                Notas clínicas
                            </div>
                            <p class="mb-0 clinic-text-sm">
                                {{
                                    item.clinicalNotes ||
                                    'Sin notas clínicas adicionales.'
                                }}
                            </p>
                        </div>
                        <div>
                            <div
                                class="clinic-text-xs fw-semibold text-body-secondary mb-1"
                            >
                                Desenlace / Indicaciones
                            </div>
                            <p class="mb-0 clinic-text-sm">
                                {{
                                    item.outcomeNotes ||
                                    'Pendiente de desenlace.'
                                }}
                            </p>
                        </div>
                    </section>
                </div>

                <SheetFooter class="emg-detail-footer">
                    <Button
                        type="button"
                        variant="outline"
                        class="emg-footer-btn"
                        @click="emit('update:open', false)"
                    >
                        Cerrar
                    </Button>

                    <Button
                        v-if="canUpdate"
                        type="button"
                        class="emg-footer-btn"
                        @click="emit('edit', item)"
                    >
                        <Pencil :size="15" aria-hidden="true" />
                        <span>Editar evento</span>
                    </Button>
                </SheetFooter>
            </template>
        </SheetContent>
    </Sheet>
</template>

<style scoped>
.emg-detail-sheet {
    width: 100%;
    max-width: min(38rem, 100vw);
    height: 100dvh;
    background: var(--clinic-glass-overlay-bg);
    border-inline-start: 1px solid var(--bs-border-color);
}

.emg-detail-header {
    padding: 1.1rem 1.35rem;
    border-bottom: 1px solid var(--bs-border-color);
    flex-shrink: 0;
}

.emg-detail-body {
    flex: 1 1 auto;
    overflow-y: auto;
    padding: 1.15rem 1.35rem;
    display: flex;
    flex-direction: column;
    gap: 0.9rem;
}

.emg-detail-footer {
    padding: 0.85rem 1.35rem;
    border-top: 1px solid var(--bs-border-color);
    display: flex;
    justify-content: flex-end;
    gap: 0.65rem;
    background-color: var(--clinic-surface);
}

.emg-detail-card {
    padding: 0.95rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
}

.emg-detail-title {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    font-size: var(--clinic-text-sm);
    font-weight: 600;
    color: var(--bs-body-color);
}

.emg-hce-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.35rem 0.65rem;
    border-radius: var(--bs-border-radius);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
    font-size: var(--clinic-text-xs);
    font-weight: 600;
}

.emg-note-box {
    padding: 0.65rem 0.8rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
}

.emg-team-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.25rem 0.6rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-primary-border-subtle);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-size: var(--clinic-text-xs);
    font-weight: 500;
}

.emg-team-pill--info {
    border-color: var(--bs-info-border-subtle);
    background-color: var(--bs-info-bg-subtle);
    color: var(--bs-info-text-emphasis);
}

.emg-vitals-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.5rem;
}

.emg-vital-cell {
    padding: 0.5rem 0.65rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-surface);
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    font-size: var(--clinic-text-sm);
}

.emg-link-btn,
.emg-footer-btn {
    min-height: 2.5rem;
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-weight: 600;
}
</style>
