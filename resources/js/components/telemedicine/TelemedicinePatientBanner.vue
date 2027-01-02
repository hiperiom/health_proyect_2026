<script setup lang="ts">
import {
    AlertTriangle,
    ArrowUpRight,
    Baby,
    CheckCircle2,
    ChevronDown,
    ChevronUp,
    ClipboardList,
    User,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type {
    PatientAllergyItem,
    PatientConditionItem,
    PatientHistoryItem,
} from '@/types/patient_medical_history';
import type { TelemedicineSessionDto } from '@/types/telemedicine';

const props = defineProps<{
    session: TelemedicineSessionDto;
}>();

const emit = defineEmits<{
    'open-history': [];
}>();

const isPatientCardExpanded = ref(true);
const isAntecedentsOpen = ref(false);
const popoverWrapRef = ref<HTMLElement | null>(null);

watch(
    () => props.session.id,
    () => {
        isAntecedentsOpen.value = false;
    },
);

const displayName = computed<string>(() => {
    const short = props.session.patient.short_name?.trim();
    if (short) {
        return short;
    }

    const parts = (props.session.patient.name ?? '').trim().split(/\s+/);
    return parts.slice(0, 2).join(' ') || 'Paciente';
});

const patientInitials = computed<string>(() => {
    const explicit = props.session.patient.initials?.trim();
    if (explicit) {
        return explicit.slice(0, 2).toUpperCase();
    }

    const parts = displayName.value.split(/\s+/).filter(Boolean);
    if (parts.length === 0) {
        return 'P';
    }

    return (
        (parts[0]?.charAt(0) ?? '') + (parts[1]?.charAt(0) ?? '')
    ).toUpperCase();
});

const genderCode = computed<'M' | 'F' | null>(() => {
    const raw = (props.session.patient.gender ?? '').trim().toUpperCase();
    if (raw === 'M' || raw === 'F') {
        return raw;
    }

    return null;
});

const isPediatric = computed<boolean>(() => {
    if (typeof props.session.patient.is_pediatric === 'boolean') {
        return props.session.patient.is_pediatric;
    }

    return (
        typeof props.session.patient.age === 'number' &&
        props.session.patient.age < 18
    );
});

const ageChipText = computed<string>(() => {
    const ageLabel = props.session.patient.age_label?.trim();
    if (isPediatric.value) {
        const base = ageLabel ? `Pediátrico · ${ageLabel}` : 'Pediátrico';
        const rep = props.session.patient.representative_name?.trim();
        return rep ? `${base} · Rep: ${rep}` : base;
    }

    if (ageLabel) {
        return `Adulto · ${ageLabel}`;
    }

    return 'Adulto';
});

const nhcLabel = computed<string>(() => {
    const mrn =
        props.session.patient.medical_record_number?.trim() ||
        props.session.medical_history_snapshot.mrn?.trim();

    return mrn ? `NHC #${mrn}` : 'NHC Pendiente';
});

const hceHref = computed<string>(() => {
    if (props.session.patient.hce_url) {
        return props.session.patient.hce_url;
    }

    const recordId =
        props.session.patient.medical_record_id ??
        props.session.medical_history_snapshot.medical_record_id;

    return recordId ? `/clinical-timeline?record=${recordId}` : '/clinical-timeline';
});

const allergyNames = computed<string[]>(() => {
    const snap = props.session.medical_history_snapshot;
    if (snap.allergy_names && snap.allergy_names.length > 0) {
        return snap.allergy_names;
    }

    const fromItems = (snap.allergies ?? []).map((entry) =>
        typeof entry === 'string' ? entry : entry.substance,
    );
    if (fromItems.length > 0) {
        return fromItems;
    }

    if (props.session.patient.allergies_summary?.trim()) {
        return props.session.patient.allergies_summary
            .split('/')
            .map((v) => v.trim())
            .filter(Boolean);
    }

    return [];
});

const allergiesSummaryText = computed<string>(() =>
    allergyNames.value.join(' / '),
);

const structuredAllergies = computed<PatientAllergyItem[]>(() =>
    (props.session.medical_history_snapshot.allergies ?? []).filter(
        (item): item is PatientAllergyItem =>
            typeof item === 'object' && item !== null && 'id' in item,
    ),
);

const structuredConditions = computed<PatientConditionItem[]>(
    () => props.session.medical_history_snapshot.conditions ?? [],
);
const structuredSurgeries = computed<PatientHistoryItem[]>(
    () => props.session.medical_history_snapshot.surgeries ?? [],
);
const structuredHospitalizations = computed<PatientHistoryItem[]>(
    () => props.session.medical_history_snapshot.hospitalizations ?? [],
);
const structuredMedications = computed<PatientHistoryItem[]>(
    () => props.session.medical_history_snapshot.medications ?? [],
);

const hasAnyAntecedents = computed<boolean>(
    () =>
        allergyNames.value.length > 0 ||
        structuredConditions.value.length > 0 ||
        structuredSurgeries.value.length > 0 ||
        structuredHospitalizations.value.length > 0 ||
        structuredMedications.value.length > 0,
);

const totalAntecedentsCount = computed<number>(
    () =>
        allergyNames.value.length +
        structuredConditions.value.length +
        structuredSurgeries.value.length +
        structuredHospitalizations.value.length +
        structuredMedications.value.length,
);

const consultationReason = computed<string>(() =>
    (props.session.reason ?? '').trim(),
);

function toggleAntecedentsPopover(): void {
    isAntecedentsOpen.value = !isAntecedentsOpen.value;
}

function handleOpenHistoryFromPopover(): void {
    isAntecedentsOpen.value = false;
    emit('open-history');
}

function handleDocumentClick(event: MouseEvent): void {
    if (!isAntecedentsOpen.value || !popoverWrapRef.value) {
        return;
    }

    const target = event.target as Node | null;
    if (target && !popoverWrapRef.value.contains(target)) {
        isAntecedentsOpen.value = false;
    }
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && isAntecedentsOpen.value) {
        isAntecedentsOpen.value = false;
    }
}

onMounted(() => {
    document.addEventListener('click', handleDocumentClick);
    document.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleDocumentClick);
    document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <section
        class="tlm-patient-banner flex-shrink-0"
        aria-label="Identificación rápida del paciente"
    >
        <!-- Fila A: Identidad y acciones rápidas -->
        <div class="d-flex align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <img
                    v-if="session.patient.photo_url"
                    :src="session.patient.photo_url"
                    :alt="`Foto de ${displayName}`"
                    class="tlm-pb-avatar flex-shrink-0"
                />
                <span
                    v-else
                    class="tlm-pb-avatar tlm-pb-avatar--initials flex-shrink-0"
                    aria-hidden="true"
                >
                    {{ patientInitials }}
                </span>

                <h2 class="tlm-pb-name text-truncate mb-0">
                    {{ displayName }}
                </h2>
            </div>

            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <a
                    :href="hceHref"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="tlm-pb-hce-btn d-inline-flex align-items-center gap-1"
                    :aria-label="`Ver Historia Clínica Electrónica de ${displayName} en nueva pestaña`"
                >
                    <span>Ver HCE</span>
                    <ArrowUpRight :size="14" aria-hidden="true" />
                </a>

                <button
                    type="button"
                    class="tlm-pb-chevron-btn d-inline-flex align-items-center justify-content-center"
                    :aria-expanded="isPatientCardExpanded"
                    aria-controls="tlm-patient-reason-box"
                    :aria-label="
                        isPatientCardExpanded
                            ? 'Contraer motivo de consulta'
                            : 'Expandir motivo de consulta'
                    "
                    @click="isPatientCardExpanded = !isPatientCardExpanded"
                >
                    <ChevronUp v-if="isPatientCardExpanded" :size="16" aria-hidden="true" />
                    <ChevronDown v-else :size="16" aria-hidden="true" />
                </button>
            </div>
        </div>

        <!-- Fila B: Chips demográficos, NHC, alergias y popover de antecedentes -->
        <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
            <!-- Género -->
            <span
                v-if="genderCode === 'M'"
                class="tlm-pb-chip tlm-pb-chip--male"
                title="Género: Masculino"
            >
                <span aria-hidden="true">♂</span>
                <span>M</span>
            </span>
            <span
                v-else-if="genderCode === 'F'"
                class="tlm-pb-chip tlm-pb-chip--female"
                title="Género: Femenino"
            >
                <span aria-hidden="true">♀</span>
                <span>F</span>
            </span>

            <!-- Etapa de vida y edad -->
            <span
                class="tlm-pb-chip"
                :class="
                    isPediatric
                        ? 'tlm-pb-chip--pediatric'
                        : 'tlm-pb-chip--adult'
                "
            >
                <Baby v-if="isPediatric" :size="13" aria-hidden="true" />
                <User v-else :size="13" aria-hidden="true" />
                <span>{{ ageChipText }}</span>
            </span>

            <!-- NHC -->
            <span class="tlm-pb-chip tlm-pb-chip--nhc clinic-tabular">
                {{ nhcLabel }}
            </span>

            <!-- Alergias -->
            <span
                v-if="allergyNames.length > 0"
                class="tlm-pb-chip tlm-pb-chip--allergy"
                role="alert"
            >
                <AlertTriangle :size="13" aria-hidden="true" />
                <span>Alergia: {{ allergiesSummaryText }}</span>
            </span>
            <span v-else class="tlm-pb-chip tlm-pb-chip--no-allergy">
                <CheckCircle2 :size="13" aria-hidden="true" />
                <span>Sin alergias registradas</span>
            </span>

            <!-- Popover Ver antecedentes -->
            <div ref="popoverWrapRef" class="tlm-pb-popover-wrap ms-auto">
                <button
                    type="button"
                    class="tlm-pb-ant-btn d-inline-flex align-items-center gap-1"
                    :aria-expanded="isAntecedentsOpen"
                    aria-controls="tlm-patient-antecedents-popover"
                    @click.stop="toggleAntecedentsPopover"
                >
                    <ClipboardList :size="13" aria-hidden="true" />
                    <span>Ver antecedentes</span>
                    <span
                        v-if="totalAntecedentsCount > 0"
                        class="tlm-pb-ant-count clinic-tabular"
                    >
                        {{ totalAntecedentsCount }}
                    </span>
                    <ChevronDown
                        :size="13"
                        :class="{ 'is-rotated': isAntecedentsOpen }"
                        class="tlm-pb-ant-caret"
                        aria-hidden="true"
                    />
                </button>

                <Transition name="tlm-pb-pop">
                    <div
                        v-if="isAntecedentsOpen"
                        id="tlm-patient-antecedents-popover"
                        class="tlm-pb-popover"
                        role="dialog"
                        aria-label="Resumen de antecedentes del paciente"
                    >
                        <div
                            class="tlm-pb-popover-head d-flex align-items-center justify-content-between gap-2"
                        >
                            <span class="fw-bold clinic-text-xs">
                                Antecedentes registrados
                            </span>
                            <button
                                type="button"
                                class="tlm-pb-popover-close"
                                aria-label="Cerrar resumen de antecedentes"
                                @click="isAntecedentsOpen = false"
                            >
                                <X :size="14" aria-hidden="true" />
                            </button>
                        </div>

                        <div
                            v-if="!hasAnyAntecedents"
                            class="tlm-pb-popover-empty clinic-text-xs"
                        >
                            El paciente aún no tiene alergias, condiciones,
                            cirugías, hospitalizaciones ni medicamentos
                            permanentes registrados.
                        </div>

                        <div v-else class="tlm-pb-popover-body">
                            <div
                                v-if="allergyNames.length > 0"
                                class="tlm-pb-pop-group"
                            >
                                <div class="tlm-pb-pop-label tlm-pb-pop-label--danger">
                                    Alergias ({{ allergyNames.length }})
                                </div>
                                <ul class="tlm-pb-pop-list">
                                    <template v-if="structuredAllergies.length > 0">
                                        <li
                                            v-for="item in structuredAllergies"
                                            :key="`pb-alg-${item.id}`"
                                        >
                                            <span>{{ item.substance }}</span>
                                            <span
                                                class="tlm-pb-mini-badge"
                                                :class="
                                                    item.is_verified_by_doctor
                                                        ? 'is-verified'
                                                        : 'is-patient'
                                                "
                                            >
                                                {{
                                                    item.is_verified_by_doctor
                                                        ? 'Verificado'
                                                        : 'Paciente'
                                                }}
                                            </span>
                                        </li>
                                    </template>
                                    <li
                                        v-for="(name, idx) in allergyNames"
                                        v-else
                                        :key="`pb-algn-${idx}`"
                                    >
                                        <span>{{ name }}</span>
                                    </li>
                                </ul>
                            </div>

                            <div
                                v-if="structuredConditions.length > 0"
                                class="tlm-pb-pop-group"
                            >
                                <div class="tlm-pb-pop-label">
                                    Condiciones preexistentes ({{
                                        structuredConditions.length
                                    }})
                                </div>
                                <ul class="tlm-pb-pop-list">
                                    <li
                                        v-for="item in structuredConditions"
                                        :key="`pb-cond-${item.id}`"
                                    >
                                        <span>{{ item.display_name }}</span>
                                        <span
                                            class="tlm-pb-mini-badge"
                                            :class="
                                                item.is_verified_by_doctor
                                                    ? 'is-verified'
                                                    : 'is-patient'
                                            "
                                        >
                                            {{
                                                item.is_verified_by_doctor
                                                    ? 'Verificado'
                                                    : 'Paciente'
                                            }}
                                        </span>
                                    </li>
                                </ul>
                            </div>

                            <div
                                v-if="structuredSurgeries.length > 0"
                                class="tlm-pb-pop-group"
                            >
                                <div class="tlm-pb-pop-label">
                                    Cirugías previas ({{
                                        structuredSurgeries.length
                                    }})
                                </div>
                                <ul class="tlm-pb-pop-list">
                                    <li
                                        v-for="item in structuredSurgeries"
                                        :key="`pb-surg-${item.id}`"
                                    >
                                        <span>
                                            {{ item.title }}
                                            <span
                                                v-if="item.event_date_formatted"
                                                class="tlm-pb-pop-muted"
                                            >
                                                ({{ item.event_date_formatted }})
                                            </span>
                                        </span>
                                        <span
                                            class="tlm-pb-mini-badge"
                                            :class="
                                                item.is_verified_by_doctor
                                                    ? 'is-verified'
                                                    : 'is-patient'
                                            "
                                        >
                                            {{
                                                item.is_verified_by_doctor
                                                    ? 'Verificado'
                                                    : 'Paciente'
                                            }}
                                        </span>
                                    </li>
                                </ul>
                            </div>

                            <div
                                v-if="structuredHospitalizations.length > 0"
                                class="tlm-pb-pop-group"
                            >
                                <div class="tlm-pb-pop-label">
                                    Hospitalizaciones ({{
                                        structuredHospitalizations.length
                                    }})
                                </div>
                                <ul class="tlm-pb-pop-list">
                                    <li
                                        v-for="item in structuredHospitalizations"
                                        :key="`pb-hosp-${item.id}`"
                                    >
                                        <span>
                                            {{ item.title }}
                                            <span
                                                v-if="item.event_date_formatted"
                                                class="tlm-pb-pop-muted"
                                            >
                                                ({{ item.event_date_formatted }})
                                            </span>
                                        </span>
                                        <span
                                            class="tlm-pb-mini-badge"
                                            :class="
                                                item.is_verified_by_doctor
                                                    ? 'is-verified'
                                                    : 'is-patient'
                                            "
                                        >
                                            {{
                                                item.is_verified_by_doctor
                                                    ? 'Verificado'
                                                    : 'Paciente'
                                            }}
                                        </span>
                                    </li>
                                </ul>
                            </div>

                            <div
                                v-if="structuredMedications.length > 0"
                                class="tlm-pb-pop-group"
                            >
                                <div class="tlm-pb-pop-label">
                                    Medicamentos permanentes ({{
                                        structuredMedications.length
                                    }})
                                </div>
                                <ul class="tlm-pb-pop-list">
                                    <li
                                        v-for="item in structuredMedications"
                                        :key="`pb-med-${item.id}`"
                                    >
                                        <span>{{ item.title }}</span>
                                        <span
                                            class="tlm-pb-mini-badge"
                                            :class="
                                                item.is_verified_by_doctor
                                                    ? 'is-verified'
                                                    : 'is-patient'
                                            "
                                        >
                                            {{
                                                item.is_verified_by_doctor
                                                    ? 'Verificado'
                                                    : 'Paciente'
                                            }}
                                        </span>
                                    </li>
                                </ul>
                            </div>
                        </div>

                        <div class="tlm-pb-popover-foot">
                            <button
                                type="button"
                                class="tlm-pb-pop-link"
                                @click="handleOpenHistoryFromPopover"
                            >
                                Ver y validar en Historia →
                            </button>
                        </div>
                    </div>
                </Transition>
            </div>
        </div>

        <!-- Fila C: Bloque colapsable de Motivo de consulta -->
        <Transition name="tlm-pb-collapse">
            <div
                v-if="isPatientCardExpanded"
                id="tlm-patient-reason-box"
                class="tlm-reason-box"
            >
                <div class="tlm-reason-label">Motivo de consulta:</div>
                <p
                    v-if="consultationReason"
                    class="tlm-reason-text mb-0"
                >
                    {{ consultationReason }}
                </p>
                <p v-else class="tlm-reason-empty mb-0">
                    Sin motivo especificado al agendar
                </p>
            </div>
        </Transition>
    </section>
</template>

<style scoped>
.tlm-patient-banner {
    background-color: #ffffff;
    border: 1px solid #e2e8f0;
    border-left: 4px solid #1e9e89;
    border-radius: 14px;
    padding: 14px 16px;
    margin-bottom: 12px;
    position: relative;
    z-index: 20;
    box-shadow: 0 2px 10px -6px rgba(15, 23, 42, 0.12);
}

:global([data-bs-theme='dark']) .tlm-patient-banner {
    background-color: #13252f;
    border-color: rgba(148, 163, 184, 0.22);
    border-left-color: #22b39c;
    box-shadow: 0 4px 16px -8px rgba(0, 0, 0, 0.55);
}

.tlm-pb-avatar {
    width: 40px;
    height: 40px;
    border-radius: 9999px;
    object-fit: cover;
    border: 1.5px solid #d1e7e4;
}

.tlm-pb-avatar--initials {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: #e6f6f3;
    color: #0f5c52;
    font-size: 0.9rem;
    font-weight: 700;
    letter-spacing: 0.02em;
}

:global([data-bs-theme='dark']) .tlm-pb-avatar {
    border-color: rgba(46, 196, 172, 0.35);
}

:global([data-bs-theme='dark']) .tlm-pb-avatar--initials {
    background-color: rgba(34, 179, 156, 0.18);
    color: #6ee7d2;
}

.tlm-pb-name {
    font-size: 1.05rem;
    font-weight: 700;
    line-height: 1.25;
    color: #0f172a;
}

:global([data-bs-theme='dark']) .tlm-pb-name {
    color: #f8fafc;
}

.tlm-pb-hce-btn {
    height: 35px;
    padding-inline: 0.75rem;
    border-radius: 8px;
    border: 1.5px solid #1e9e89;
    background-color: #ffffff;
    color: #0f5c52;
    font-size: 0.8rem;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
    transition:
        background-color 140ms ease,
        color 140ms ease;
}

.tlm-pb-hce-btn:hover {
    background-color: #f0fdfa;
    color: #0f5c52;
}

.tlm-pb-hce-btn:focus-visible,
.tlm-pb-chevron-btn:focus-visible,
.tlm-pb-ant-btn:focus-visible,
.tlm-pb-popover-close:focus-visible,
.tlm-pb-pop-link:focus-visible {
    outline: 3px solid #1e9e89;
    outline-offset: 2px;
}

:global([data-bs-theme='dark']) .tlm-pb-hce-btn {
    background-color: transparent;
    border-color: #22b39c;
    color: #6ee7d2;
}

:global([data-bs-theme='dark']) .tlm-pb-hce-btn:hover {
    background-color: rgba(34, 179, 156, 0.16);
}

.tlm-pb-chevron-btn {
    width: 35px;
    height: 35px;
    border-radius: 8px;
    border: 1px solid #e2e8f0;
    background-color: #f8fafc;
    color: #334155;
    cursor: pointer;
    transition:
        background-color 140ms ease,
        border-color 140ms ease;
}

.tlm-pb-chevron-btn:hover {
    background-color: #f1f5f9;
    border-color: #cbd5e1;
}

:global([data-bs-theme='dark']) .tlm-pb-chevron-btn {
    background-color: #182f3c;
    border-color: rgba(148, 163, 184, 0.25);
    color: #e2e8f0;
}

.tlm-pb-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.24rem 0.6rem;
    border-radius: 9999px;
    font-size: 0.75rem;
    font-weight: 600;
    line-height: 1.25;
    max-width: 100%;
}

.tlm-pb-chip--male {
    background-color: #dbeafe;
    color: #1e40af;
}

.tlm-pb-chip--female {
    background-color: #fce7f3;
    color: #9d174d;
}

.tlm-pb-chip--adult {
    background-color: #d1fae5;
    color: #065f46;
}

.tlm-pb-chip--pediatric {
    background-color: #e0f2fe;
    color: #075985;
}

.tlm-pb-chip--nhc {
    background-color: #f1f5f9;
    color: #334155;
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
}

.tlm-pb-chip--allergy {
    background-color: #fee2e2;
    color: #991b1b;
    border: 1px solid #fca5a5;
}

.tlm-pb-chip--no-allergy {
    background-color: #f1f5f9;
    color: #475569;
}

:global([data-bs-theme='dark']) .tlm-pb-chip--male {
    background-color: rgba(59, 130, 246, 0.22);
    color: #93c5fd;
}

:global([data-bs-theme='dark']) .tlm-pb-chip--female {
    background-color: rgba(236, 72, 153, 0.22);
    color: #f9a8d4;
}

:global([data-bs-theme='dark']) .tlm-pb-chip--adult {
    background-color: rgba(16, 185, 129, 0.22);
    color: #6ee7b7;
}

:global([data-bs-theme='dark']) .tlm-pb-chip--pediatric {
    background-color: rgba(14, 165, 233, 0.22);
    color: #7dd3fc;
}

:global([data-bs-theme='dark']) .tlm-pb-chip--nhc {
    background-color: rgba(148, 163, 184, 0.16);
    color: #e2e8f0;
}

:global([data-bs-theme='dark']) .tlm-pb-chip--allergy {
    background-color: rgba(239, 68, 68, 0.22);
    color: #fca5a5;
    border-color: rgba(248, 113, 113, 0.45);
}

:global([data-bs-theme='dark']) .tlm-pb-chip--no-allergy {
    background-color: rgba(148, 163, 184, 0.14);
    color: #cbd5e1;
}

.tlm-pb-popover-wrap {
    position: relative;
}

.tlm-pb-ant-btn {
    padding: 0.26rem 0.65rem;
    border-radius: 9999px;
    border: 1px solid #99f6e4;
    background-color: #f0fdfa;
    color: #0f5c52;
    font-size: 0.75rem;
    font-weight: 600;
    cursor: pointer;
    transition: background-color 140ms ease;
}

.tlm-pb-ant-btn:hover {
    background-color: #ccfbf1;
}

:global([data-bs-theme='dark']) .tlm-pb-ant-btn {
    background-color: rgba(34, 179, 156, 0.15);
    border-color: rgba(46, 196, 172, 0.4);
    color: #6ee7d2;
}

.tlm-pb-ant-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 17px;
    height: 17px;
    padding-inline: 0.25rem;
    border-radius: 9999px;
    background-color: #1e9e89;
    color: #ffffff;
    font-size: 0.68rem;
    font-weight: 700;
}

.tlm-pb-ant-caret {
    transition: transform 150ms ease;
}

.tlm-pb-ant-caret.is-rotated {
    transform: rotate(180deg);
}

.tlm-pb-popover {
    position: absolute;
    top: calc(100% + 8px);
    right: 0;
    width: min(340px, 85vw);
    background-color: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 12px;
    box-shadow: 0 14px 32px -10px rgba(15, 23, 42, 0.25);
    z-index: 60;
    overflow: hidden;
}

:global([data-bs-theme='dark']) .tlm-pb-popover {
    background-color: #0f1e26;
    border-color: rgba(148, 163, 184, 0.28);
    box-shadow: 0 18px 36px -12px rgba(0, 0, 0, 0.7);
}

.tlm-pb-popover-head {
    padding: 0.6rem 0.8rem;
    background-color: #f0fdfa;
    border-bottom: 1px solid #d1e7e4;
    color: #0f5c52;
}

:global([data-bs-theme='dark']) .tlm-pb-popover-head {
    background-color: rgba(34, 179, 156, 0.14);
    border-bottom-color: rgba(148, 163, 184, 0.2);
    color: #6ee7d2;
}

.tlm-pb-popover-close {
    border: 0;
    background: transparent;
    color: inherit;
    padding: 0.15rem;
    border-radius: 6px;
    cursor: pointer;
}

.tlm-pb-popover-empty {
    padding: 0.85rem;
    color: #64748b;
}

:global([data-bs-theme='dark']) .tlm-pb-popover-empty {
    color: #cbd5e1;
}

.tlm-pb-popover-body {
    max-height: 240px;
    overflow-y: auto;
    padding: 0.7rem 0.85rem;
    display: flex;
    flex-direction: column;
    gap: 0.6rem;
}

.tlm-pb-pop-group {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.tlm-pb-pop-label {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    color: #475569;
}

.tlm-pb-pop-label--danger {
    color: #b91c1c;
}

:global([data-bs-theme='dark']) .tlm-pb-pop-label {
    color: #94a3b8;
}

:global([data-bs-theme='dark']) .tlm-pb-pop-label--danger {
    color: #fca5a5;
}

.tlm-pb-pop-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.tlm-pb-pop-list li {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.4rem;
    font-size: 0.8rem;
    color: #0f172a;
}

:global([data-bs-theme='dark']) .tlm-pb-pop-list li {
    color: #f1f5f9;
}

.tlm-pb-pop-muted {
    font-size: 0.72rem;
    color: #64748b;
}

.tlm-pb-mini-badge {
    flex-shrink: 0;
    padding: 0.08rem 0.4rem;
    border-radius: 9999px;
    font-size: 0.65rem;
    font-weight: 700;
}

.tlm-pb-mini-badge.is-patient {
    background-color: #fef3c7;
    color: #92400e;
}

.tlm-pb-mini-badge.is-verified {
    background-color: #d1fae5;
    color: #065f46;
}

:global([data-bs-theme='dark']) .tlm-pb-mini-badge.is-patient {
    background-color: rgba(245, 158, 11, 0.22);
    color: #fcd34d;
}

:global([data-bs-theme='dark']) .tlm-pb-mini-badge.is-verified {
    background-color: rgba(16, 185, 129, 0.22);
    color: #6ee7b7;
}

.tlm-pb-popover-foot {
    padding: 0.5rem 0.85rem;
    border-top: 1px solid #e2e8f0;
    background-color: #f8fafc;
    text-align: right;
}

:global([data-bs-theme='dark']) .tlm-pb-popover-foot {
    border-top-color: rgba(148, 163, 184, 0.2);
    background-color: #13252f;
}

.tlm-pb-pop-link {
    border: 0;
    background: transparent;
    color: #0f5c52;
    font-size: 0.76rem;
    font-weight: 700;
    cursor: pointer;
}

:global([data-bs-theme='dark']) .tlm-pb-pop-link {
    color: #6ee7d2;
}

.tlm-reason-box {
    background-color: #f8fafc;
    border: 1px solid #eef2f6;
    border-radius: 10px;
    padding: 10px 12px;
    margin-top: 10px;
}

:global([data-bs-theme='dark']) .tlm-reason-box {
    background-color: #182f3c;
    border-color: rgba(148, 163, 184, 0.16);
}

.tlm-reason-label {
    font-size: 0.82rem;
    font-weight: 700;
    color: #0f172a;
    margin-bottom: 2px;
}

:global([data-bs-theme='dark']) .tlm-reason-label {
    color: #f8fafc;
}

.tlm-reason-text {
    font-size: 0.88rem;
    color: #334155;
    line-height: 1.4;
}

:global([data-bs-theme='dark']) .tlm-reason-text {
    color: #e2e8f0;
}

.tlm-reason-empty {
    font-size: 0.84rem;
    color: #64748b;
    font-style: italic;
}

:global([data-bs-theme='dark']) .tlm-reason-empty {
    color: #94a3b8;
}

.tlm-pb-pop-enter-active,
.tlm-pb-pop-leave-active {
    transition:
        opacity 140ms ease,
        transform 140ms ease;
}

.tlm-pb-pop-enter-from,
.tlm-pb-pop-leave-to {
    opacity: 0;
    transform: translateY(-4px);
}

.tlm-pb-collapse-enter-active,
.tlm-pb-collapse-leave-active {
    transition:
        opacity 160ms ease,
        transform 160ms ease;
}

.tlm-pb-collapse-enter-from,
.tlm-pb-collapse-leave-to {
    opacity: 0;
    transform: translateY(-4px);
}

@media (prefers-reduced-motion: reduce) {
    .tlm-pb-pop-enter-active,
    .tlm-pb-pop-leave-active,
    .tlm-pb-collapse-enter-active,
    .tlm-pb-collapse-leave-active,
    .tlm-pb-ant-caret {
        transition: none;
    }
}
</style>
