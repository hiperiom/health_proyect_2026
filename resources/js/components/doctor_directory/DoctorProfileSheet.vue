<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Award,
    BadgeCheck,
    BriefcaseMedical,
    Building2,
    CalendarDays,
    Clock,
    FlaskConical,
    Hospital,
    MapPin,
    ShieldCheck,
    Star,
    Stethoscope,
    Video,
} from '@lucide/vue';
import { computed } from 'vue';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { richTextToPlainText } from '@/lib/richText';
import type {
    DoctorDirectoryBranchOption,
    DoctorDirectoryCenterOption,
    DoctorDirectorySpecialtyOption,
    DoctorModel,
} from '@/types/doctors';
import {
    doctorInitials,
    formatCompactWorkDays,
    formatDoctorDisplayName,
    formatYearsSince,
} from './formatters';

const props = defineProps<{
    open: boolean;
    doctor: DoctorModel | null;
    selectedHealthCenter: DoctorDirectoryCenterOption | null;
    selectedBranch: DoctorDirectoryBranchOption | null;
    selectedSpecialty: DoctorDirectorySpecialtyOption | null;
    appointmentHref?: string;
    canCreateAppointment: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();

const displayName = computed<string>(() =>
    props.doctor ? formatDoctorDisplayName(props.doctor) : '',
);

const ratingAverage = computed<number>(() => props.doctor?.ratingAverage ?? 0);
const ratingCount = computed<number>(() => props.doctor?.ratingCount ?? 0);
const filledStars = computed<number>(() =>
    Math.min(5, Math.max(0, Math.round(ratingAverage.value))),
);

const tenureLabel = computed<string | null>(() =>
    formatYearsSince(props.doctor?.hireDate),
);

const bioText = computed<string>(() =>
    props.doctor?.bio ? richTextToPlainText(props.doctor.bio) : '',
);

const canBook = computed<boolean>(
    () =>
        Boolean(props.doctor?.hasAgenda) &&
        props.canCreateAppointment &&
        Boolean(props.appointmentHref),
);

function modalityIcon(value: string) {
    if (value === 'video') {
        return Video;
    }
    if (value === 'laboratory') {
        return FlaskConical;
    }

    return MapPin;
}
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent side="right" class="doc-profile-sheet d-flex flex-column p-0">
            <template v-if="doctor">
                <div class="doc-sheet-header">
                    <SheetHeader class="pe-5 text-start">
                        <div class="d-flex align-items-center gap-3">
                            <div class="doc-sheet-avatar flex-shrink-0">
                                <img
                                    v-if="doctor.photoUrl"
                                    :src="doctor.photoUrl"
                                    :alt="displayName"
                                    class="doc-sheet-avatar-img"
                                />
                                <span
                                    v-else
                                    class="doc-sheet-initials"
                                    aria-hidden="true"
                                >
                                    {{ doctorInitials(doctor.name) }}
                                </span>
                            </div>

                            <div class="min-w-0 flex-grow-1">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <span
                                        class="doc-sheet-status clinic-text-xs"
                                        :class="
                                            doctor.hasAgenda
                                                ? 'is-available'
                                                : 'is-unavailable'
                                        "
                                    >
                                        <span class="doc-sheet-status-dot" aria-hidden="true" />
                                        {{ doctor.hasAgenda ? 'Disponible' : 'Sin cupos' }}
                                    </span>
                                </div>

                                <SheetTitle class="clinic-text-section fw-bold mb-1">
                                    {{ displayName }}
                                </SheetTitle>

                                <SheetDescription class="clinic-text-sm text-body-secondary mb-0">
                                    {{
                                        selectedSpecialty?.name ??
                                        doctor.specialties[0]?.name ??
                                        'Medicina General'
                                    }}
                                </SheetDescription>
                            </div>
                        </div>
                    </SheetHeader>

                    <div class="d-flex flex-wrap align-items-center gap-3 mt-3 pt-3 doc-sheet-divider">
                        <div
                            v-if="ratingCount > 0"
                            class="d-inline-flex align-items-center gap-1"
                        >
                            <Star
                                v-for="star in 5"
                                :key="star"
                                :size="15"
                                class="doc-sheet-star"
                                :class="{ 'is-filled': star <= filledStars }"
                                aria-hidden="true"
                            />
                            <span class="fw-bold text-body ms-1 clinic-tabular clinic-text-sm">
                                {{ ratingAverage.toFixed(1) }}
                            </span>
                            <span class="text-body-secondary clinic-text-xs clinic-tabular">
                                ({{ ratingCount }}
                                {{ ratingCount === 1 ? 'opinión' : 'opiniones' }})
                            </span>
                        </div>
                        <span v-else class="clinic-text-xs text-body-secondary">
                            Sin valoraciones aún
                        </span>

                        <span
                            v-if="doctor.licenseNumber"
                            class="d-inline-flex align-items-center gap-1 clinic-text-xs text-body-secondary"
                        >
                            <ShieldCheck :size="14" class="text-primary" aria-hidden="true" />
                            <span>MPPS: <strong class="text-body">{{ doctor.licenseNumber }}</strong></span>
                        </span>

                        <span
                            v-if="tenureLabel"
                            class="d-inline-flex align-items-center gap-1 clinic-text-xs text-body-secondary"
                        >
                            <BriefcaseMedical :size="14" class="text-primary" aria-hidden="true" />
                            <span>{{ tenureLabel }}</span>
                        </span>
                    </div>
                </div>

                <div class="doc-sheet-scroll flex-grow-1 overflow-y-auto">
                    <!-- Contexto de ubicación -->
                    <section
                        v-if="selectedHealthCenter || selectedBranch"
                        class="doc-sheet-section clinic-glass-subtle"
                        aria-label="Ubicación de atención seleccionada"
                    >
                        <div class="d-flex flex-column gap-2 clinic-text-sm">
                            <div
                                v-if="selectedHealthCenter"
                                class="d-flex align-items-center gap-2 text-body"
                            >
                                <Hospital :size="15" class="text-primary flex-shrink-0" aria-hidden="true" />
                                <span class="fw-semibold">{{ selectedHealthCenter.name }}</span>
                            </div>
                            <div
                                v-if="selectedBranch"
                                class="d-flex align-items-center gap-2 text-body-secondary"
                            >
                                <Building2 :size="15" class="text-primary flex-shrink-0" aria-hidden="true" />
                                <span>{{ selectedBranch.name }}</span>
                            </div>
                            <div
                                v-if="selectedSpecialty"
                                class="d-flex align-items-center gap-2 text-body-secondary"
                            >
                                <Stethoscope :size="15" class="text-primary flex-shrink-0" aria-hidden="true" />
                                <span>{{ selectedSpecialty.name }}</span>
                            </div>
                        </div>
                    </section>

                    <!-- Modalidades -->
                    <section
                        v-if="(doctor.modalities?.length ?? 0) > 0"
                        class="doc-sheet-block"
                    >
                        <h4 class="doc-sheet-heading clinic-text-xs">
                            Modalidades de atención
                        </h4>
                        <div class="d-flex flex-wrap gap-2">
                            <span
                                v-for="mod in doctor.modalities"
                                :key="mod.value"
                                class="doc-chip clinic-text-xs"
                            >
                                <component
                                    :is="modalityIcon(mod.value)"
                                    :size="13"
                                    aria-hidden="true"
                                />
                                <span>{{ mod.label }}</span>
                            </span>
                        </div>
                    </section>

                    <!-- Horarios y turnos en esta sede -->
                    <section class="doc-sheet-block">
                        <h4 class="doc-sheet-heading clinic-text-xs">
                            Horarios en esta sucursal
                        </h4>
                        <div
                            v-if="(doctor.scheduleSummaries?.length ?? 0) > 0"
                            class="d-flex flex-column gap-2"
                        >
                            <div
                                v-for="sched in doctor.scheduleSummaries"
                                :key="sched.id"
                                class="doc-schedule-item"
                            >
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                                    <span class="fw-semibold text-body clinic-text-sm d-inline-flex align-items-center gap-1">
                                        <Clock :size="14" class="text-primary" aria-hidden="true" />
                                        {{ sched.shiftLabel }}
                                        <template v-if="sched.timeRangeFormatted">
                                            ({{ sched.timeRangeFormatted }})
                                        </template>
                                    </span>
                                    <span class="doc-chip-subtle clinic-text-xs">
                                        {{ sched.modalityLabel }}
                                    </span>
                                </div>
                                <div class="d-flex flex-wrap align-items-center gap-3 clinic-text-xs text-body-secondary">
                                    <span class="d-inline-flex align-items-center gap-1">
                                        <CalendarDays :size="13" aria-hidden="true" />
                                        {{ formatCompactWorkDays(sched.workDays) }}
                                    </span>
                                    <span
                                        v-if="sched.consultingRoom"
                                        class="d-inline-flex align-items-center gap-1"
                                    >
                                        <MapPin :size="13" aria-hidden="true" />
                                        {{ sched.consultingRoom }}
                                    </span>
                                </div>
                            </div>
                        </div>
                        <p v-else class="clinic-text-sm text-body-secondary mb-0">
                            Actualmente no hay horarios activos publicados para esta especialidad en esta sede.
                        </p>
                    </section>

                    <!-- Especialidades -->
                    <section
                        v-if="doctor.specialties.length > 0"
                        class="doc-sheet-block"
                    >
                        <h4 class="doc-sheet-heading clinic-text-xs">
                            Especialidades
                        </h4>
                        <div class="d-flex flex-wrap gap-2">
                            <span
                                v-for="spec in doctor.specialties"
                                :key="spec.id"
                                class="doc-spec-tag clinic-text-xs"
                            >
                                {{ spec.name }}
                            </span>
                        </div>
                    </section>

                    <!-- Biografía -->
                    <section v-if="bioText" class="doc-sheet-block">
                        <h4 class="doc-sheet-heading clinic-text-xs">
                            Acerca del especialista
                        </h4>
                        <p class="clinic-text-sm text-body-secondary mb-0 doc-bio-text">
                            {{ bioText }}
                        </p>
                    </section>

                    <!-- Títulos académicos -->
                    <section
                        v-if="doctor.titles.length > 0"
                        class="doc-sheet-block"
                    >
                        <h4 class="doc-sheet-heading clinic-text-xs">
                            Formación y títulos académicos
                        </h4>
                        <ul class="list-unstyled d-flex flex-column gap-2 mb-0">
                            <li
                                v-for="(titleItem, idx) in doctor.titles"
                                :key="titleItem.id ?? idx"
                                class="doc-title-item"
                            >
                                <div class="d-flex align-items-start gap-2">
                                    <Award :size="16" class="text-primary flex-shrink-0 mt-1" aria-hidden="true" />
                                    <div class="min-w-0 flex-grow-1">
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <span class="fw-semibold text-body clinic-text-sm">
                                                {{ titleItem.title }}
                                            </span>
                                            <span
                                                v-if="titleItem.is_verified"
                                                class="doc-verified-badge clinic-text-xs"
                                            >
                                                <BadgeCheck :size="12" aria-hidden="true" />
                                                Verificado
                                            </span>
                                        </div>
                                        <p
                                            v-if="titleItem.institution || titleItem.year"
                                            class="clinic-text-xs text-body-secondary mb-0 mt-1"
                                        >
                                            <template v-if="titleItem.institution">
                                                {{ titleItem.institution }}
                                            </template>
                                            <template v-if="titleItem.institution && titleItem.year">
                                                ·
                                            </template>
                                            <template v-if="titleItem.year">
                                                {{ titleItem.year }}
                                            </template>
                                        </p>
                                    </div>
                                </div>
                            </li>
                        </ul>
                    </section>
                </div>

                <div class="doc-sheet-footer">
                    <button
                        type="button"
                        class="btn btn-outline-secondary doc-sheet-btn clinic-text-sm"
                        @click="emit('update:open', false)"
                    >
                        Cerrar
                    </button>

                    <Link
                        v-if="canBook"
                        :href="appointmentHref!"
                        class="btn btn-primary doc-sheet-btn doc-sheet-btn-primary clinic-text-sm"
                    >
                        Agendar Cita
                    </Link>
                    <button
                        v-else
                        type="button"
                        class="btn doc-sheet-btn doc-sheet-btn-disabled clinic-text-sm"
                        disabled
                        :title="
                            !canCreateAppointment
                                ? 'No tienes permiso para agendar citas'
                                : 'No hay cupos públicos disponibles actualmente'
                        "
                    >
                        Agendar Cita
                    </button>
                </div>
            </template>
        </SheetContent>
    </Sheet>
</template>

<style scoped>
.doc-profile-sheet {
    width: min(100vw, 31rem);
    max-width: 100vw;
}

.doc-sheet-header {
    padding: 1.35rem 1.35rem 1rem;
    border-bottom: 1px solid var(--bs-border-color-translucent);
    background-color: color-mix(
        in srgb,
        var(--bs-secondary-bg) 42%,
        transparent
    );
}

.doc-sheet-divider {
    border-top: 1px solid var(--bs-border-color-translucent);
}

.doc-sheet-avatar {
    width: 4.5rem;
    height: 4.5rem;
    border-radius: 9999px;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
    background-color: var(--bs-primary-bg-subtle);
    border: 2px solid var(--bs-primary-border-subtle);
}

.doc-sheet-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center top;
}

.doc-sheet-initials {
    font-size: 1.35rem;
    font-weight: 700;
    color: var(--bs-primary-text-emphasis);
}

.doc-sheet-status {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.18rem 0.6rem;
    border-radius: 9999px;
    font-weight: 600;
    border: 1px solid transparent;
}

.doc-sheet-status.is-available {
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
    border-color: var(--bs-success-border-subtle);
}

.doc-sheet-status.is-unavailable {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border-color: var(--bs-border-color);
}

.doc-sheet-status-dot {
    width: 0.42rem;
    height: 0.42rem;
    border-radius: 9999px;
    background-color: currentColor;
}

.doc-sheet-star {
    color: var(--bs-border-color);
}

.doc-sheet-star.is-filled {
    color: var(--clinic-star-filled);
    fill: var(--clinic-star-filled);
}

.doc-sheet-scroll {
    padding: 1.25rem 1.35rem;
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}

.doc-sheet-section {
    padding: 0.9rem 1rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color-translucent);
}

.doc-sheet-block {
    display: flex;
    flex-direction: column;
    gap: 0.6rem;
}

.doc-sheet-heading {
    margin: 0;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--bs-secondary-color);
}

.doc-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.25rem 0.65rem;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
    font-weight: 600;
}

.doc-chip-subtle {
    display: inline-flex;
    align-items: center;
    padding: 0.16rem 0.55rem;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
    border: 1px solid var(--bs-border-color);
    font-weight: 600;
}

.doc-spec-tag {
    display: inline-flex;
    align-items: center;
    padding: 0.22rem 0.65rem;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
    color: var(--bs-body-color);
    border: 1px solid var(--bs-border-color);
    font-weight: 500;
}

.doc-schedule-item,
.doc-title-item {
    padding: 0.75rem 0.85rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color-translucent);
    background-color: color-mix(
        in srgb,
        var(--bs-secondary-bg) 36%,
        transparent
    );
}

.doc-bio-text {
    line-height: 1.6;
}

.doc-verified-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.12rem 0.5rem;
    border-radius: 9999px;
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
    border: 1px solid var(--bs-success-border-subtle);
    font-weight: 600;
}

.doc-sheet-footer {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1.35fr);
    gap: 0.7rem;
    padding: 1rem 1.35rem max(1rem, env(safe-area-inset-bottom));
    border-top: 1px solid var(--bs-border-color-translucent);
    background-color: color-mix(
        in srgb,
        var(--bs-body-bg) 60%,
        transparent
    );
}

.doc-sheet-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 2.75rem;
    border-radius: var(--bs-border-radius-lg);
    font-weight: 600;
    text-decoration: none;
}

.doc-sheet-btn-primary {
    color: var(--clinic-primary-fg);
}

.doc-sheet-btn-disabled {
    background-color: var(--bs-secondary-bg);
    border: 1px solid var(--bs-border-color);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
    opacity: 1;
}
</style>
