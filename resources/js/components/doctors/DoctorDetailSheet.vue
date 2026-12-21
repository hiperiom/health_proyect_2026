<script setup lang="ts">
import {
    Building2,
    CalendarDays,
    Check,
    Clock,
    Hospital,
    PenTool,
    SquarePen,
    Stamp,
} from '@lucide/vue';
import { computed } from 'vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { RichTextContent } from '@/components/ui/rich-text';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type {
    DoctorAttentionDaySummary,
    DoctorModel,
} from '@/types/doctors';
import type {
    UserGenderOption,
    UserNacionalityOption,
} from '@/types/users';

const props = withDefaults(
    defineProps<{
        open: boolean;
        item: DoctorModel | null;
        canEdit?: boolean;
        canManageAgenda?: boolean;
        availableNacionalities?: UserNacionalityOption[];
        availableGenders?: UserGenderOption[];
    }>(),
    {
        canEdit: true,
        canManageAgenda: false,
        availableNacionalities: () => [],
        availableGenders: () => [],
    },
);

const emit = defineEmits<{
    'update:open': [value: boolean];
    edit: [item: DoctorModel];
    manageAgenda: [item: DoctorModel];
}>();

const MONTHS_ES = [
    'enero',
    'febrero',
    'marzo',
    'abril',
    'mayo',
    'junio',
    'julio',
    'agosto',
    'septiembre',
    'octubre',
    'noviembre',
    'diciembre',
];

function initials(name: string): string {
    return name
        .split(' ')
        .filter(Boolean)
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
}

function formatLongDate(iso: string | null | undefined): string {
    if (!iso) {
        return 'No registrada';
    }

    const [year, month, day] = iso.split('-').map(Number);
    if (!year || !month || !day || month < 1 || month > 12) {
        return iso;
    }

    return `${day} de ${MONTHS_ES[month - 1]} de ${year}`;
}

function formatBirthDateWithAge(iso: string | null | undefined): string {
    if (!iso) {
        return 'No registrada';
    }

    const [year, month, day] = iso.split('-').map(Number);
    if (!year || !month || !day) {
        return iso;
    }

    const paddedDay = String(day).padStart(2, '0');
    const paddedMonth = String(month).padStart(2, '0');
    const today = new Date();
    let age = today.getFullYear() - year;
    const monthDiff = today.getMonth() + 1 - month;
    if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < day)) {
        age -= 1;
    }

    const ageLabel = age >= 0 ? ` (${age} años)` : '';

    return `${paddedDay}/${paddedMonth}/${year}${ageLabel}`;
}

const specialtySubtitle = computed<string>(() => {
    const names = props.item?.specialties.map((s) => s.name) ?? [];
    if (names.length === 0) {
        return 'Sin especialidades asignadas';
    }

    if (names.length === 1) {
        return `Especialista en ${names[0]}`;
    }

    if (names.length === 2) {
        return `Especialista en ${names[0]} y ${names[1]}`;
    }

    return `Especialista en ${names.slice(0, 2).join(', ')} (+${names.length - 2})`;
});

const documentDisplay = computed<string>(() => {
    if (!props.item?.dni) {
        return 'No registrado';
    }

    return `${props.item.nacionality ?? 'V'}-${props.item.dni}`;
});

const genderLabel = computed<string>(() => {
    const code = props.item?.gender;
    if (!code) {
        return 'No especificado';
    }

    return (
        props.availableGenders.find((g) => g.value === code)?.label ?? code
    );
});

const nacionalityLabel = computed<string>(() => {
    const code = props.item?.nacionality;
    if (!code) {
        return 'No especificada';
    }

    return (
        props.availableNacionalities.find((n) => n.value === code)?.label ??
        code
    );
});

const fullLocation = computed<string>(() => {
    if (!props.item) {
        return 'No registrada';
    }

    const parts = [
        props.item.address?.trim(),
        props.item.parishName,
        props.item.municipalityName,
        props.item.stateName,
    ].filter((part): part is string => Boolean(part && part.length > 0));

    return parts.length > 0 ? parts.join(', ') : 'No registrada';
});

const accountStatusDotClass = computed<string>(() => {
    switch (props.item?.status) {
        case 'active':
            return 'is-active';
        case 'pending':
            return 'is-pending';
        case 'suspended':
        case 'inactive':
            return 'is-inactive';
        default:
            return 'is-muted';
    }
});

const specialtyNameMap = computed<Map<number, string>>(() => {
    const map = new Map<number, string>();
    for (const spec of props.item?.specialties ?? []) {
        map.set(spec.id, spec.name);
    }

    return map;
});

function branchSpecialtyNames(branchSpecialtyIds?: number[]): string[] {
    if (!branchSpecialtyIds || branchSpecialtyIds.length === 0) {
        return (props.item?.specialties ?? []).map((s) => s.name);
    }

    return branchSpecialtyIds
        .map((id) => specialtyNameMap.value.get(id))
        .filter((name): name is string => Boolean(name));
}

function dayPillClass(day: DoctorAttentionDaySummary): string {
    if (day.attends && day.bookingsCount > 0) {
        return 'is-booked';
    }

    if (day.attends) {
        return 'is-open';
    }

    if (day.bookingsCount > 0) {
        return 'is-extra';
    }

    return 'is-off';
}

function handleEdit(): void {
    if (!props.item) {
        return;
    }

    emit('update:open', false);
    emit('edit', props.item);
}
</script>

<template>
    <Sheet :open="open" @update:open="(value) => emit('update:open', value)">
        <SheetContent class="doctor-detail-sheet p-0 d-flex flex-column overflow-hidden">
            <SheetHeader class="border-bottom px-4 py-3">
                <div class="d-flex align-items-center gap-2 pe-5">
                    <SheetTitle class="clinic-text-base fw-semibold mb-0">
                        Detalles del Doctor
                    </SheetTitle>
                    <span class="doctor-readonly-badge">
                        Solo lectura
                    </span>
                </div>
                <SheetDescription class="clinic-text-xs mb-0">
                    Información y credenciales del profesional médico
                    registrado.
                </SheetDescription>
            </SheetHeader>

            <div
                v-if="item"
                class="flex-grow-1 overflow-y-auto px-4 py-4 d-flex flex-column gap-4"
            >
                <!-- Cabecera de identidad -->
                <div class="d-flex align-items-center gap-3 border-bottom pb-4">
                    <Avatar class="doctor-detail-avatar flex-shrink-0">
                        <AvatarImage
                            v-if="item.photoUrl"
                            :src="item.photoUrl"
                            :alt="item.name"
                        />
                        <AvatarFallback class="doctor-detail-avatar-fallback">
                            {{ initials(item.name || 'DR') }}
                        </AvatarFallback>
                    </Avatar>

                    <div class="min-w-0 flex-grow-1 d-flex flex-column gap-1">
                        <h3 class="clinic-text-base fw-semibold text-body text-truncate mb-0">
                            {{ item.name }}
                        </h3>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <p class="clinic-text-xs text-body-secondary mb-0">
                                {{ specialtySubtitle }}
                            </p>
                            <span
                                class="doctor-status-badge"
                                :class="item.isActive ? 'is-active' : 'is-inactive'"
                            >
                                {{ item.isActive ? 'Activo' : 'Inactivo' }}
                            </span>
                        </div>
                        <p class="clinic-text-xs text-body-secondary clinic-tabular mb-0">
                            ID: {{ documentDisplay }}
                            <template v-if="item.licenseNumber">
                                &nbsp;|&nbsp; {{ item.licenseNumber }}
                            </template>
                        </p>
                    </div>
                </div>

                <!-- Resumen de Atención y Completitud de Perfil -->
                <section
                    v-if="item.attentionSummary || item.profileCompletion"
                    class="doctor-summary-card d-flex flex-column gap-3 p-3 rounded-3"
                >
                    <div v-if="item.attentionSummary">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                            <span class="clinic-text-xs fw-semibold text-body">
                                Atención / Pacientes vigentes
                            </span>
                            <span class="clinic-text-xs text-body-secondary clinic-tabular">
                                {{ item.attentionSummary.totalUpcomingBookings }} cita(s)
                            </span>
                        </div>
                        <div
                            v-if="item.attentionSummary.hasActiveSchedule || item.attentionSummary.totalUpcomingBookings > 0"
                            class="doctor-detail-days"
                        >
                            <div
                                v-for="day in item.attentionSummary.days"
                                :key="day.day"
                                class="doctor-detail-day clinic-tabular"
                                :class="dayPillClass(day)"
                                :title="`${day.label}: ${day.attends ? `${day.bookingsCount} cita(s)` : 'no atiende'}`"
                            >
                                <span class="doctor-day-short">{{ day.short }}</span>
                                <span class="doctor-day-num">
                                    {{ day.bookingsCount > 0 ? day.bookingsCount : day.attends ? '0' : '—' }}
                                </span>
                            </div>
                        </div>
                        <p v-else class="clinic-text-xs text-body-secondary mb-0">
                            Sin agenda activa registrada.
                        </p>
                    </div>

                    <div v-if="item.profileCompletion">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                            <span class="clinic-text-xs fw-semibold text-body">
                                Completitud del perfil
                            </span>
                            <span class="clinic-text-xs fw-semibold text-body clinic-tabular">
                                {{ item.profileCompletion.percentage }}%
                                ({{ item.profileCompletion.completed }}/{{ item.profileCompletion.total }})
                            </span>
                        </div>
                        <div
                            class="doctor-detail-progress"
                            role="progressbar"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            :aria-valuenow="item.profileCompletion.percentage"
                        >
                            <span
                                class="doctor-detail-progress-fill"
                                :style="{ width: `${item.profileCompletion.percentage}%` }"
                            />
                        </div>
                    </div>
                </section>

                <!-- Datos de Cuenta y Contacto -->
                <section class="d-flex flex-column gap-3">
                    <h4 class="clinic-text-sm fw-semibold text-body mb-0">
                        Datos de Cuenta y Contacto
                    </h4>
                    <dl class="row g-3 mb-0">
                        <div class="col-12 col-sm-6">
                            <dt class="clinic-text-xs fw-normal text-body-secondary">
                                Correo electrónico
                            </dt>
                            <dd class="clinic-text-sm fw-medium text-body text-truncate mt-1 mb-0">
                                {{ item.email }}
                            </dd>
                        </div>
                        <div class="col-12 col-sm-6">
                            <dt class="clinic-text-xs fw-normal text-body-secondary">
                                Matrícula / MPPS
                            </dt>
                            <dd class="clinic-text-sm fw-medium text-body clinic-tabular mt-1 mb-0">
                                {{ item.licenseNumber || 'No registrada' }}
                            </dd>
                        </div>
                        <div class="col-12 col-sm-6">
                            <dt class="clinic-text-xs fw-normal text-body-secondary">
                                Documento de Identidad
                            </dt>
                            <dd class="clinic-text-sm fw-medium text-body clinic-tabular mt-1 mb-0">
                                {{ documentDisplay }}
                            </dd>
                        </div>
                        <div class="col-12 col-sm-6">
                            <dt class="clinic-text-xs fw-normal text-body-secondary">
                                Teléfono móvil
                            </dt>
                            <dd class="clinic-text-sm fw-medium text-body clinic-tabular mt-1 mb-0">
                                {{ item.phoneMobile || 'No registrado' }}
                            </dd>
                        </div>
                        <div v-if="item.phoneLandline" class="col-12 col-sm-6">
                            <dt class="clinic-text-xs fw-normal text-body-secondary">
                                Teléfono local
                            </dt>
                            <dd class="clinic-text-sm fw-medium text-body clinic-tabular mt-1 mb-0">
                                {{ item.phoneLandline }}
                            </dd>
                        </div>
                        <div class="col-12 col-sm-6">
                            <dt class="clinic-text-xs fw-normal text-body-secondary">
                                Fecha de ingreso
                            </dt>
                            <dd class="clinic-text-sm fw-medium text-body clinic-tabular mt-1 mb-0">
                                {{ formatLongDate(item.hireDate) }}
                            </dd>
                        </div>
                        <div class="col-12 col-sm-6">
                            <dt class="clinic-text-xs fw-normal text-body-secondary">
                                Estatus de cuenta
                            </dt>
                            <dd class="clinic-text-sm fw-medium text-body d-flex align-items-center gap-2 mt-1 mb-0">
                                <span
                                    class="doctor-account-dot"
                                    :class="accountStatusDotClass"
                                />
                                <span>
                                    {{
                                        item.statusLabel ||
                                        (item.isActive ? 'Activo' : 'Inactivo')
                                    }}
                                </span>
                            </dd>
                        </div>
                    </dl>
                </section>

                <!-- Datos Personales y Ubicación -->
                <section class="d-flex flex-column gap-3 border-top pt-4">
                    <h4 class="clinic-text-sm fw-semibold text-body mb-0">
                        Datos Personales y Ubicación
                    </h4>
                    <dl class="row g-3 mb-0">
                        <div class="col-12 col-sm-4">
                            <dt class="clinic-text-xs fw-normal text-body-secondary">
                                Fecha de nacimiento
                            </dt>
                            <dd class="clinic-text-sm fw-medium text-body clinic-tabular mt-1 mb-0">
                                {{ formatBirthDateWithAge(item.birthDate) }}
                            </dd>
                        </div>
                        <div class="col-12 col-sm-4">
                            <dt class="clinic-text-xs fw-normal text-body-secondary">
                                Género
                            </dt>
                            <dd class="clinic-text-sm fw-medium text-body mt-1 mb-0">
                                {{ genderLabel }}
                            </dd>
                        </div>
                        <div class="col-12 col-sm-4">
                            <dt class="clinic-text-xs fw-normal text-body-secondary">
                                Nacionalidad
                            </dt>
                            <dd class="clinic-text-sm fw-medium text-body mt-1 mb-0">
                                {{ nacionalityLabel }}
                            </dd>
                        </div>
                    </dl>
                    <div>
                        <p class="clinic-text-xs text-body-secondary mb-1">Dirección</p>
                        <p class="clinic-text-sm fw-medium text-body mb-0">
                            {{ fullLocation }}
                        </p>
                    </div>
                </section>

                <!-- Perfil Profesional y Especialidades -->
                <section class="d-flex flex-column gap-3 border-top pt-4">
                    <h4 class="clinic-text-sm fw-semibold text-body mb-0">
                        Perfil Profesional y Especialidades
                    </h4>

                    <div>
                        <p class="clinic-text-xs text-body-secondary mb-2">
                            Especialidades médicas
                        </p>
                        <div
                            v-if="item.specialties.length > 0"
                            class="d-flex flex-wrap gap-2"
                        >
                            <span
                                v-for="spec in item.specialties"
                                :key="spec.id"
                                class="doctor-spec-pill"
                            >
                                {{ spec.name }}
                            </span>
                        </div>
                        <p v-else class="clinic-text-sm text-body-secondary mb-0">
                            Sin especialidades registradas.
                        </p>
                    </div>

                    <div>
                        <p class="clinic-text-xs text-body-secondary mb-2">
                            Centros de salud y sucursales habilitadas
                        </p>
                        <div
                            v-if="item.practiceLocations.length > 0"
                            class="d-flex flex-column gap-2"
                        >
                            <div
                                v-for="loc in item.practiceLocations"
                                :key="loc.id"
                                class="doctor-location-card rounded-3 p-3"
                            >
                                <div class="d-flex flex-wrap align-items-center gap-2 clinic-text-xs fw-medium text-body">
                                    <Hospital :size="14" class="text-primary" aria-hidden="true" />
                                    <span>{{ loc.healthCenterName ?? 'Centro asignado' }}</span>
                                    <span class="text-body-secondary">·</span>
                                    <Building2 :size="14" class="text-body-secondary" aria-hidden="true" />
                                    <span>{{ loc.name }}</span>
                                </div>
                                <div
                                    v-if="branchSpecialtyNames(loc.specialtyIds).length > 0"
                                    class="d-flex flex-wrap gap-1 mt-2"
                                >
                                    <span
                                        v-for="specName in branchSpecialtyNames(loc.specialtyIds)"
                                        :key="`${loc.id}-${specName}`"
                                        class="doctor-spec-pill is-compact"
                                    >
                                        {{ specName }}
                                    </span>
                                </div>
                            </div>
                        </div>
                        <p v-else class="clinic-text-sm text-body-secondary mb-0">
                            Sin centros de salud ni sucursales asignadas.
                        </p>
                    </div>

                    <div>
                        <p class="clinic-text-xs text-body-secondary mb-2">
                            Descripción / Biografía
                        </p>
                        <blockquote
                            v-if="item.bio"
                            class="doctor-bio-quote clinic-text-sm mb-0"
                        >
                            <RichTextContent :content="item.bio" compact />
                        </blockquote>
                        <p v-else class="clinic-text-sm text-body-secondary mb-0">
                            Sin descripción personal registrada.
                        </p>
                    </div>

                    <div>
                        <p class="clinic-text-xs text-body-secondary mb-2">
                            Títulos profesionales
                        </p>
                        <ul
                            v-if="item.titles.length > 0"
                            class="list-unstyled d-flex flex-column gap-2 mb-0"
                        >
                            <li
                                v-for="(title, index) in item.titles"
                                :key="title.id ?? index"
                                class="d-flex align-items-start gap-2"
                            >
                                <span
                                    class="doctor-title-icon flex-shrink-0 mt-1"
                                    :class="title.is_verified ? 'is-verified' : 'is-pending'"
                                >
                                    <Check v-if="title.is_verified" :size="15" aria-hidden="true" />
                                    <Clock v-else :size="14" aria-hidden="true" />
                                </span>
                                <div class="min-w-0">
                                    <p class="clinic-text-sm fw-medium text-body mb-0">
                                        {{ title.title }}
                                    </p>
                                    <p class="clinic-text-xs text-body-secondary clinic-tabular mb-0">
                                        <template v-if="title.institution">
                                            {{ title.institution }}
                                        </template>
                                        <template v-if="title.institution && title.year">
                                            ·
                                        </template>
                                        <template v-if="title.year">
                                            {{ title.year }}
                                        </template>
                                        <template v-if="title.institution || title.year">
                                            &nbsp;
                                        </template>
                                        <span>
                                            ({{ title.is_verified ? 'Verificado' : 'Por verificar' }})
                                        </span>
                                    </p>
                                </div>
                            </li>
                        </ul>
                        <p v-else class="clinic-text-sm text-body-secondary mb-0">
                            Sin títulos profesionales registrados.
                        </p>
                    </div>
                </section>

                <!-- Firma y Sello Digital -->
                <section class="d-flex flex-column gap-3 border-top pt-4">
                    <h4 class="clinic-text-sm fw-semibold text-body mb-0">
                        Firma y Sello Digital
                    </h4>
                    <div class="row g-3">
                        <div class="col-12 col-sm-6">
                            <p class="clinic-text-xs text-body-secondary mb-2">
                                Firma registrada
                            </p>
                            <div class="doctor-media-box rounded-3 p-3">
                                <img
                                    v-if="item.signatureUrl"
                                    :src="item.signatureUrl"
                                    :alt="`Firma de ${item.name}`"
                                    class="doctor-media-img"
                                />
                                <div
                                    v-else
                                    class="d-flex flex-column align-items-center gap-1 clinic-text-xs text-body-secondary"
                                >
                                    <PenTool :size="16" aria-hidden="true" />
                                    <span>Sin firma</span>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 col-sm-6">
                            <p class="clinic-text-xs text-body-secondary mb-2">
                                Sello médico registrado
                            </p>
                            <div class="doctor-media-box rounded-3 p-3">
                                <img
                                    v-if="item.stampUrl"
                                    :src="item.stampUrl"
                                    :alt="`Sello de ${item.name}`"
                                    class="doctor-media-img"
                                />
                                <div
                                    v-else
                                    class="d-flex flex-column align-items-center gap-1 clinic-text-xs text-body-secondary"
                                >
                                    <Stamp :size="16" aria-hidden="true" />
                                    <span>Sin sello</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <SheetFooter class="doctor-detail-footer border-top px-4 py-3 d-flex flex-row align-items-center justify-content-between">
                <SheetClose as-child>
                    <Button type="button" variant="outline">Cerrar</Button>
                </SheetClose>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <Button
                        v-if="item && canManageAgenda"
                        type="button"
                        variant="outline"
                        @click="item && emit('manageAgenda', item)"
                    >
                        <CalendarDays :size="15" aria-hidden="true" />
                        Gestionar agenda
                    </Button>
                    <Button v-if="item && canEdit" type="button" @click="handleEdit">
                        <SquarePen :size="15" aria-hidden="true" />
                        Editar
                    </Button>
                </div>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>

<style scoped>
:deep(.doctor-detail-sheet) {
    width: 100%;
    max-width: 36rem;
    height: 100%;
}

.doctor-readonly-badge {
    display: inline-flex;
    align-items: center;
    padding: 0.15rem 0.55rem;
    border-radius: 9999px;
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
    color: var(--bs-secondary-color);
    font-size: 0.7rem;
    font-weight: 500;
}

:deep(.doctor-detail-avatar) {
    width: 4rem;
    height: 4rem;
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

:deep(.doctor-detail-avatar-fallback) {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    font-weight: 700;
}

.doctor-status-badge {
    display: inline-flex;
    align-items: center;
    padding: 0.14rem 0.5rem;
    border-radius: 9999px;
    font-size: 0.7rem;
    font-weight: 600;
}

.doctor-status-badge.is-active {
    background-color: var(--bs-success-bg-subtle);
    color: var(--bs-success-text-emphasis);
}

.doctor-status-badge.is-inactive {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-secondary-color);
}

.doctor-summary-card {
    background-color: var(--bs-tertiary-bg);
    border: 1px solid var(--bs-border-color);
}

.doctor-detail-days {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 0.35rem;
}

.doctor-detail-day {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 0.32rem 0.2rem;
    border-radius: 0.45rem;
    border: 1px solid transparent;
    line-height: 1.1;
}

.doctor-day-short {
    font-size: 0.65rem;
    font-weight: 700;
}

.doctor-day-num {
    font-size: 0.7rem;
    font-weight: 600;
    margin-top: 0.12rem;
}

.doctor-detail-day.is-booked {
    background-color: var(--bs-primary);
    color: var(--clinic-primary-fg, #fff);
    border-color: var(--bs-primary);
}

.doctor-detail-day.is-open {
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border-color: var(--bs-primary-border-subtle);
}

.doctor-detail-day.is-extra {
    background-color: var(--bs-secondary-bg);
    color: var(--bs-body-color);
    border-color: var(--bs-border-color);
}

.doctor-detail-day.is-off {
    background-color: var(--bs-body-bg);
    color: var(--bs-secondary-color);
    border-color: var(--bs-border-color-translucent);
    opacity: 0.72;
}

.doctor-detail-progress {
    width: 100%;
    height: 0.48rem;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
    overflow: hidden;
}

.doctor-detail-progress-fill {
    display: block;
    height: 100%;
    border-radius: 9999px;
    background-color: var(--bs-primary);
    transition: width var(--clinic-duration-normal, 220ms) var(--clinic-ease-out, ease-out);
}

.doctor-account-dot {
    width: 0.5rem;
    height: 0.5rem;
    border-radius: 9999px;
    display: inline-block;
    background-color: var(--bs-secondary-color);
}

.doctor-account-dot.is-active {
    background-color: var(--bs-success);
}

.doctor-account-dot.is-pending {
    background-color: var(--bs-warning);
}

.doctor-account-dot.is-inactive {
    background-color: var(--bs-danger);
}

.doctor-spec-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.2rem 0.65rem;
    border-radius: 9999px;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
    border: 1px solid var(--bs-primary-border-subtle);
    font-size: 0.75rem;
    font-weight: 600;
}

.doctor-spec-pill.is-compact {
    padding: 0.14rem 0.5rem;
    font-size: 0.7rem;
}

.doctor-location-card {
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
}

.doctor-bio-quote {
    border-left: 2px solid var(--bs-primary-border-subtle);
    padding-left: 0.85rem;
    color: var(--bs-body-color);
    line-height: 1.55;
}

.doctor-title-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.1rem;
    height: 1.1rem;
    color: var(--bs-secondary-color);
}

.doctor-title-icon.is-verified {
    color: var(--bs-success-text-emphasis);
}

.doctor-media-box {
    height: 7rem;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-tertiary-bg);
    overflow: hidden;
}

.doctor-media-img {
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
}

.doctor-detail-footer {
    background-color: var(--clinic-surface, var(--bs-body-bg));
}

@media (prefers-reduced-motion: reduce) {
    .doctor-detail-progress-fill {
        transition: none;
    }
}
</style>
