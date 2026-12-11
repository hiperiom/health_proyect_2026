<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    Activity,
    AlertCircle,
    Baby,
    Bone,
    Building2,
    CalendarDays,
    Check,
    CheckCircle2,
    Eye,
    FileText,
    Heart,
    HeartPulse,
    Hospital,
    RotateCcw,
    Search,
    ShieldPlus,
    Sparkles,
    Stethoscope,
    Users,
    X,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import Heading from '@/components/Heading.vue';
import AppointmentHorizontalCarousel from '@/components/new_appointment/AppointmentHorizontalCarousel.vue';
import AppointmentSummaryDialog from '@/components/new_appointment/AppointmentSummaryDialog.vue';
import DoctorAvailabilityCalendar from '@/components/new_appointment/DoctorAvailabilityCalendar.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import {
    index as newAppointmentIndexRoute,
    store as newAppointmentStoreRoute,
} from '@/routes/new-appointment';
import type {
    AppointmentDoctorOption,
    AppointmentSpecialtyOption,
    AppointmentSummaryPayload,
    BranchOption,
    DoctorAvailabilityResponse,
    DoctorAvailableSlot,
    HealthCenterOption,
} from '@/types/new_appointment';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Nueva Cita', href: newAppointmentIndexRoute().url },
        ],
    }),
});

const props = defineProps<{
    healthCenters: HealthCenterOption[];
    branches: BranchOption[];
    specialties: AppointmentSpecialtyOption[];
    doctors: AppointmentDoctorOption[];
    consultationReasons: string[];
    featuredReasons: string[];
    today: string;
    canCreate: boolean;
    initialSelection: {
        health_center_id: number | null;
        ambulatory_id: number | null;
        medical_specialty_id: number | null;
        doctor_id: number | null;
    };
}>();

const initialHealthCenter =
    props.healthCenters.find(
        (center) => center.id === props.initialSelection.health_center_id,
    ) ?? null;
const initialBranch = initialHealthCenter
    ? (props.branches.find(
          (branch) =>
              branch.id === props.initialSelection.ambulatory_id &&
              branch.health_center_id === initialHealthCenter.id,
      ) ?? null)
    : null;
const initialDoctor = initialBranch
    ? (props.doctors.find(
          (doctor) =>
              doctor.id === props.initialSelection.doctor_id &&
              doctor.health_center_ids.includes(
                  initialBranch.health_center_id,
              ) &&
              doctor.ambulatory_ids.includes(initialBranch.id),
      ) ?? null)
    : null;
const branchSpecialties = initialBranch
    ? props.specialties.filter((specialty) =>
          specialty.ambulatory_ids.includes(initialBranch.id),
      )
    : [];
const initialSpecialty =
    branchSpecialties.find(
        (specialty) =>
            specialty.id === props.initialSelection.medical_specialty_id &&
            (!initialDoctor ||
                initialDoctor.specialty_ids.includes(specialty.id)),
    ) ??
    (initialDoctor
        ? (branchSpecialties.find((specialty) =>
              initialDoctor.specialty_ids.includes(specialty.id),
          ) ?? null)
        : null);

const selectedHealthCenterId = ref<number | null>(
    initialHealthCenter?.id ?? null,
);
const selectedBranchId = ref<number | null>(initialBranch?.id ?? null);
const selectedSpecialtyId = ref<number | null>(initialSpecialty?.id ?? null);
const selectedDoctorId = ref<number | null>(
    initialDoctor && initialSpecialty ? initialDoctor.id : null,
);

const activeMonth = ref<string>(props.today.slice(0, 7));
const availability = ref<DoctorAvailabilityResponse | null>(null);
const availabilityLoading = ref(false);
const selectedDate = ref<string>('');
const selectedSlot = ref<DoctorAvailableSlot | null>(null);

const consultationReason = ref<string>('');
const healthCenterSearch = ref<string>('');
const branchSearch = ref<string>('');
const specialtySearch = ref<string>('');
const doctorSearch = ref<string>('');
const failedImages = reactive<Record<string, boolean>>({});
const validationErrors = ref<Record<string, string>>({});
const summaryOpen = ref(false);
const isSubmitting = ref(false);

// Autocomplete state for consultation reason
const autocompleteOpen = ref(false);
const highlightedReasonIndex = ref(-1);
let blurCloseTimer: ReturnType<typeof setTimeout> | null = null;
let availabilityAbort: AbortController | null = null;

const SPECIALTY_ICONS: Record<string, Component> = {
    heart: Heart,
    sparkles: Sparkles,
    baby: Baby,
    bone: Bone,
    eye: Eye,
    brain: Activity,
    'heart-pulse': HeartPulse,
    'shield-plus': ShieldPlus,
    activity: Activity,
    stethoscope: Stethoscope,
};

const SPECIALTY_TONE_CLASSES: Record<string, string> = {
    rose: 'bg-rose-500/10 text-rose-600 dark:bg-rose-500/15 dark:text-rose-400',
    amber: 'bg-amber-500/10 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400',
    sky: 'bg-sky-500/10 text-sky-600 dark:bg-sky-500/15 dark:text-sky-400',
    purple: 'bg-purple-500/10 text-purple-600 dark:bg-purple-500/15 dark:text-purple-400',
    teal: 'bg-primary/12 text-primary',
    indigo: 'bg-indigo-500/10 text-indigo-600 dark:bg-indigo-500/15 dark:text-indigo-400',
    pink: 'bg-pink-500/10 text-pink-600 dark:bg-pink-500/15 dark:text-pink-400',
    blue: 'bg-blue-500/10 text-blue-600 dark:bg-blue-500/15 dark:text-blue-400',
    emerald:
        'bg-emerald-500/10 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400',
};

function normalizeSearch(value: string): string {
    return value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
}

const filteredHealthCenters = computed(() => {
    const query = normalizeSearch(healthCenterSearch.value);
    if (query === '') {
        return props.healthCenters;
    }

    return props.healthCenters.filter((center) =>
        normalizeSearch(`${center.name} ${center.subtitle ?? ''}`).includes(
            query,
        ),
    );
});

const selectedHealthCenter = computed(
    () =>
        props.healthCenters.find(
            (c) => c.id === selectedHealthCenterId.value,
        ) ?? null,
);

const availableBranches = computed(() => {
    if (selectedHealthCenterId.value === null) {
        return [];
    }

    return props.branches.filter(
        (b) => b.health_center_id === selectedHealthCenterId.value,
    );
});

const filteredBranches = computed(() => {
    const query = normalizeSearch(branchSearch.value);
    if (query === '') {
        return availableBranches.value;
    }

    return availableBranches.value.filter((branch) =>
        normalizeSearch(`${branch.name} ${branch.subtitle ?? ''}`).includes(
            query,
        ),
    );
});

const selectedBranch = computed(
    () =>
        availableBranches.value.find((b) => b.id === selectedBranchId.value) ??
        null,
);

const availableSpecialties = computed(() => {
    if (selectedBranchId.value === null) {
        return [];
    }

    return props.specialties.filter((spec) =>
        spec.ambulatory_ids.includes(selectedBranchId.value!),
    );
});

const filteredSpecialties = computed(() => {
    const query = normalizeSearch(specialtySearch.value);
    if (query === '') {
        return availableSpecialties.value;
    }

    return availableSpecialties.value.filter((spec) =>
        normalizeSearch(`${spec.name} ${spec.subtitle ?? ''}`).includes(query),
    );
});

const selectedSpecialty = computed(
    () =>
        availableSpecialties.value.find(
            (s) => s.id === selectedSpecialtyId.value,
        ) ?? null,
);

const availableDoctors = computed(() => {
    if (
        selectedHealthCenterId.value === null ||
        selectedBranchId.value === null ||
        selectedSpecialtyId.value === null
    ) {
        return [];
    }

    return props.doctors.filter(
        (doc) =>
            doc.health_center_ids.includes(selectedHealthCenterId.value!) &&
            doc.ambulatory_ids.includes(selectedBranchId.value!) &&
            doc.specialty_ids.includes(selectedSpecialtyId.value!),
    );
});

const filteredDoctors = computed(() => {
    const query = normalizeSearch(doctorSearch.value);
    if (query === '') {
        return availableDoctors.value;
    }

    return availableDoctors.value.filter((doc) =>
        normalizeSearch(
            `${doc.name} ${doc.subtitle ?? ''} ${doc.license_number ?? ''}`,
        ).includes(query),
    );
});

const selectedDoctor = computed(
    () =>
        availableDoctors.value.find((d) => d.id === selectedDoctorId.value) ??
        null,
);

const completedRequiredSteps = computed(() => {
    let count = 0;
    if (selectedHealthCenter.value) count += 1;
    if (selectedBranch.value) count += 1;
    if (selectedSpecialty.value) count += 1;
    if (selectedDoctor.value) count += 1;
    if (selectedDate.value && selectedSlot.value) count += 1;
    if (consultationReason.value.trim().length >= 3) count += 1;
    return count;
});

const hasDraftData = computed(
    () =>
        selectedHealthCenterId.value !== null ||
        selectedBranchId.value !== null ||
        selectedSpecialtyId.value !== null ||
        selectedDoctorId.value !== null ||
        selectedDate.value !== '' ||
        selectedSlot.value !== null ||
        consultationReason.value.trim() !== '',
);

const filteredReasons = computed(() => {
    const query = consultationReason.value.trim().toLowerCase();
    if (query === '') {
        return props.consultationReasons.slice(0, 8);
    }

    return props.consultationReasons.filter((reason) =>
        reason.toLowerCase().includes(query),
    );
});

const summaryPayload = computed<AppointmentSummaryPayload>(() => ({
    healthCenter: selectedHealthCenter.value,
    branch: selectedBranch.value,
    specialty: selectedSpecialty.value,
    doctor: selectedDoctor.value,
    appointmentDate: selectedDate.value,
    slot: selectedSlot.value,
    consultationReason: consultationReason.value.trim(),
}));

async function fetchDoctorAvailability(month?: string): Promise<void> {
    if (selectedDoctorId.value === null) {
        availability.value = null;
        return;
    }

    if (availabilityAbort) {
        availabilityAbort.abort();
    }
    availabilityAbort = new AbortController();
    availabilityLoading.value = true;

    try {
        const params = new URLSearchParams({
            doctor_id: String(selectedDoctorId.value),
        });
        if (selectedSpecialtyId.value !== null) {
            params.set(
                'medical_specialty_id',
                String(selectedSpecialtyId.value),
            );
        }
        if (month) {
            params.set('month', month);
        }

        const response = await fetch(
            `/new-appointment/availability?${params.toString()}`,
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: availabilityAbort.signal,
            },
        );

        if (!response.ok) {
            availability.value = null;
            return;
        }

        const data = (await response.json()) as DoctorAvailabilityResponse;
        availability.value = data;
        activeMonth.value = data.month;

        // Auto-select first available date in the loaded month when none is picked yet
        const monthDates = Object.keys(data.days);
        if (!selectedDate.value || !data.days[selectedDate.value]) {
            selectedDate.value = monthDates[0] ?? '';
            selectedSlot.value = null;
        }
    } catch (error) {
        if ((error as Error).name !== 'AbortError') {
            availability.value = null;
        }
    } finally {
        availabilityLoading.value = false;
    }
}

watch(
    selectedDoctorId,
    (doctorId) => {
        selectedDate.value = '';
        selectedSlot.value = null;
        availability.value = null;
        activeMonth.value = props.today.slice(0, 7);

        if (doctorId !== null) {
            void fetchDoctorAvailability();
        }
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    if (blurCloseTimer) {
        clearTimeout(blurCloseTimer);
    }
    if (availabilityAbort) {
        availabilityAbort.abort();
    }
});

function specialtyIcon(iconKey: string): Component {
    return SPECIALTY_ICONS[iconKey] ?? Stethoscope;
}

function specialtyToneClass(tone: string): string {
    return SPECIALTY_TONE_CLASSES[tone] ?? 'bg-primary/12 text-primary';
}

function selectHealthCenter(center: HealthCenterOption): void {
    if (selectedHealthCenterId.value !== center.id) {
        selectedHealthCenterId.value = center.id;
        selectedBranchId.value = null;
        selectedSpecialtyId.value = null;
        selectedDoctorId.value = null;
        branchSearch.value = '';
        specialtySearch.value = '';
        doctorSearch.value = '';
        selectedDate.value = '';
        selectedSlot.value = null;
        availability.value = null;
    }
    delete validationErrors.value.health_center_id;
}

function selectBranch(branch: BranchOption): void {
    if (selectedBranchId.value !== branch.id) {
        selectedBranchId.value = branch.id;
        selectedSpecialtyId.value = null;
        selectedDoctorId.value = null;
        specialtySearch.value = '';
        doctorSearch.value = '';
        selectedDate.value = '';
        selectedSlot.value = null;
        availability.value = null;
    }
    delete validationErrors.value.ambulatory_id;
}

function selectSpecialty(spec: AppointmentSpecialtyOption): void {
    if (selectedSpecialtyId.value !== spec.id) {
        selectedSpecialtyId.value = spec.id;
        selectedDoctorId.value = null;
        doctorSearch.value = '';
        selectedDate.value = '';
        selectedSlot.value = null;
        availability.value = null;
    }
    delete validationErrors.value.medical_specialty_id;
}

function selectDoctor(doc: AppointmentDoctorOption): void {
    selectedDoctorId.value = doc.id;
    delete validationErrors.value.doctor_id;
}

function handleMonthChange(nextMonth: string): void {
    activeMonth.value = nextMonth;
    selectedDate.value = '';
    selectedSlot.value = null;
    void fetchDoctorAvailability(nextMonth);
}

function handleDateSelect(date: string): void {
    selectedDate.value = date;
    selectedSlot.value = null;
    delete validationErrors.value.appointment_date;
}

function handleSlotSelect(slot: DoctorAvailableSlot): void {
    selectedSlot.value = slot;
    delete validationErrors.value.appointment_time;
}

function selectReasonOption(reason: string): void {
    consultationReason.value = reason;
    autocompleteOpen.value = false;
    highlightedReasonIndex.value = -1;
    delete validationErrors.value.consultation_reason;
}

function handleReasonInput(): void {
    autocompleteOpen.value = true;
    highlightedReasonIndex.value = -1;
    delete validationErrors.value.consultation_reason;
}

function handleReasonFocus(): void {
    if (blurCloseTimer) {
        clearTimeout(blurCloseTimer);
    }
    autocompleteOpen.value = true;
}

function handleReasonBlur(): void {
    blurCloseTimer = setTimeout(() => {
        autocompleteOpen.value = false;
    }, 150);
}

function handleReasonKeydown(event: KeyboardEvent): void {
    if (!autocompleteOpen.value) {
        return;
    }

    if (event.key === 'Escape') {
        autocompleteOpen.value = false;
        return;
    }

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        if (filteredReasons.value.length > 0) {
            highlightedReasonIndex.value =
                (highlightedReasonIndex.value + 1) %
                filteredReasons.value.length;
        }
        return;
    }

    if (event.key === 'ArrowUp') {
        event.preventDefault();
        if (filteredReasons.value.length > 0) {
            highlightedReasonIndex.value =
                (highlightedReasonIndex.value -
                    1 +
                    filteredReasons.value.length) %
                filteredReasons.value.length;
        }
        return;
    }

    if (event.key === 'Enter' && highlightedReasonIndex.value >= 0) {
        event.preventDefault();
        const reason = filteredReasons.value[highlightedReasonIndex.value];
        if (reason) {
            selectReasonOption(reason);
        }
    }
}

function validateBeforeSummary(): boolean {
    const errors: Record<string, string> = {};

    if (!selectedHealthCenter.value) {
        errors.health_center_id = 'Selecciona un centro de salud.';
    }
    if (!selectedBranch.value) {
        errors.ambulatory_id = 'Selecciona una sucursal del centro de salud.';
    }
    if (!selectedSpecialty.value) {
        errors.medical_specialty_id =
            'Selecciona una especialidad disponible en la sucursal.';
    }
    if (!selectedDoctor.value) {
        errors.doctor_id = 'Selecciona un médico disponible.';
    }
    if (!selectedDate.value) {
        errors.appointment_date =
            'Selecciona una fecha disponible en el calendario.';
    }
    if (!selectedSlot.value) {
        errors.appointment_time = 'Selecciona una hora disponible.';
    }
    if (consultationReason.value.trim().length < 3) {
        errors.consultation_reason =
            'Indica el motivo de consulta (mínimo 3 caracteres).';
    }

    validationErrors.value = errors;

    if (Object.keys(errors).length > 0) {
        toast.error('Faltan datos obligatorios', {
            description:
                'Completa todos los pasos requeridos antes de confirmar la cita.',
        });

        const sectionByKey: Record<string, string> = {
            health_center_id: 'step-centro-salud',
            ambulatory_id: 'step-sucursal',
            medical_specialty_id: 'step-especialidad',
            doctor_id: 'step-medico',
            appointment_date: 'step-horario',
            appointment_time: 'step-horario',
            consultation_reason: 'step-motivo',
        };
        const firstKey = Object.keys(errors)[0];
        const targetId = sectionByKey[firstKey];
        if (targetId) {
            document
                .getElementById(targetId)
                ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        return false;
    }

    return true;
}

function openSummary(): void {
    if (!validateBeforeSummary()) {
        return;
    }
    summaryOpen.value = true;
}

function resetWizard(): void {
    selectedHealthCenterId.value = null;
    selectedBranchId.value = null;
    selectedSpecialtyId.value = null;
    selectedDoctorId.value = null;
    healthCenterSearch.value = '';
    branchSearch.value = '';
    specialtySearch.value = '';
    doctorSearch.value = '';
    selectedDate.value = '';
    selectedSlot.value = null;
    availability.value = null;
    activeMonth.value = props.today.slice(0, 7);
    consultationReason.value = '';
    validationErrors.value = {};
}

function confirmAppointment(): void {
    if (
        !selectedHealthCenter.value ||
        !selectedBranch.value ||
        !selectedSpecialty.value ||
        !selectedDoctor.value ||
        !selectedSlot.value
    ) {
        return;
    }

    isSubmitting.value = true;

    router.post(
        newAppointmentStoreRoute.url(),
        {
            health_center_id: selectedHealthCenter.value.id,
            ambulatory_id: selectedBranch.value.id,
            medical_specialty_id: selectedSpecialty.value.id,
            doctor_id: selectedDoctor.value.id,
            appointment_slot_id: selectedSlot.value.slot_id,
            appointment_date: selectedDate.value,
            appointment_time: selectedSlot.value.value,
            consultation_reason: consultationReason.value.trim(),
        },
        {
            preserveScroll: false,
            onSuccess: () => {
                summaryOpen.value = false;
                resetWizard();
            },
            onError: (errors) => {
                summaryOpen.value = false;
                validationErrors.value = errors;
                const firstMessage =
                    Object.values(errors)[0] ??
                    'No se pudo agendar la cita. Verifica la disponibilidad.';
                toast.error('No se pudo agendar la cita', {
                    description: firstMessage,
                });
                // Refresh calendar in case slot was taken concurrently
                if (selectedDoctorId.value !== null) {
                    void fetchDoctorAvailability(activeMonth.value);
                }
            },
            onFinish: () => {
                isSubmitting.value = false;
            },
        },
    );
}
</script>

<template>
    <div class="crud-page pb-10">
        <Head title="Nueva Cita" />

        <!-- Cabecera alineada al eje del asistente -->
        <div
            class="mx-auto flex w-full max-w-[880px] flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
        >
            <Heading
                variant="page"
                title="Nueva Cita"
                description="Agenda tu consulta seleccionando centro de salud, sucursal, especialidad, médico, horario disponible y motivo."
            />

            <div class="flex flex-wrap items-center gap-2">
                <Badge
                    variant="outline"
                    class="h-8 gap-1.5 px-3 text-xs tabular-nums"
                >
                    <CheckCircle2 class="size-3.5 text-primary" />
                    <span>{{ completedRequiredSteps }} de 6 pasos</span>
                </Badge>

                <Button
                    v-if="hasDraftData"
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="h-8 gap-1.5 text-xs text-muted-foreground"
                    @click="resetWizard"
                >
                    <RotateCcw class="size-3.5" />
                    <span>Limpiar</span>
                </Button>
            </div>
        </div>

        <!-- Flujo guiado de 6 pasos -->
        <div class="mx-auto w-full max-w-[880px] space-y-5">
            <!-- =============================================================== -->
            <!-- PASO 1: CENTRO DE SALUD (estilo card de sucursal)               -->
            <!-- =============================================================== -->
            <section
                id="step-centro-salud"
                class="app-surface-card overflow-hidden transition-shadow duration-200 hover:shadow-md"
                :class="
                    validationErrors.health_center_id
                        ? 'border-destructive/60'
                        : ''
                "
            >
                <header
                    class="flex items-center gap-2.5 border-b border-border bg-card px-5 py-4"
                >
                    <Hospital class="size-5 shrink-0 text-primary" />
                    <h2 class="text-sm font-bold text-foreground">
                        1. Centro de Salud
                    </h2>
                    <span
                        class="ml-auto text-xs font-medium text-muted-foreground tabular-nums"
                    >
                        (1 de 6)
                    </span>
                </header>

                <div class="space-y-3 p-5">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-semibold text-foreground">
                            Selecciona un centro de salud
                            <span class="text-destructive">*</span>
                        </p>
                        <span
                            v-if="selectedHealthCenter"
                            class="text-xs font-medium text-primary"
                        >
                            {{ selectedHealthCenter.name }}
                        </span>
                    </div>

                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-3.5 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            id="filter-health-center"
                            v-model="healthCenterSearch"
                            type="text"
                            autocomplete="off"
                            :disabled="healthCenters.length === 0"
                            placeholder="Filtrar centro de salud..."
                            aria-label="Filtrar centro de salud"
                            class="h-9 bg-muted/40 pr-8 pl-8.5 text-xs focus:bg-background"
                        />
                        <button
                            v-if="healthCenterSearch !== ''"
                            type="button"
                            aria-label="Limpiar filtro de centro de salud"
                            class="absolute top-1/2 right-2.5 -translate-y-1/2 rounded-sm p-0.5 text-muted-foreground transition-colors hover:text-foreground"
                            @click="healthCenterSearch = ''"
                        >
                            <X class="size-3.5" />
                        </button>
                    </div>

                    <AppointmentHorizontalCarousel
                        v-if="filteredHealthCenters.length > 0"
                        label="Seleccionar centro de salud"
                    >
                        <button
                            v-for="center in filteredHealthCenters"
                            :key="center.id"
                            type="button"
                            role="option"
                            :aria-selected="
                                selectedHealthCenterId === center.id
                            "
                            class="relative flex w-[148px] shrink-0 snap-start flex-col overflow-hidden rounded-xl border-2 text-left transition-[transform,border-color,background-color,box-shadow] duration-200 hover:-translate-y-0.5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                selectedHealthCenterId === center.id
                                    ? 'border-primary bg-primary/10 shadow-sm'
                                    : 'border-transparent bg-muted/50 hover:border-border hover:bg-card'
                            "
                            @click="selectHealthCenter(center)"
                        >
                            <span
                                class="absolute top-2 right-2 z-10 flex size-5 items-center justify-center rounded-full bg-primary text-primary-foreground shadow-xs transition-[opacity,transform] duration-200"
                                :class="
                                    selectedHealthCenterId === center.id
                                        ? 'scale-100 opacity-100'
                                        : 'scale-50 opacity-0'
                                "
                            >
                                <Check class="size-3 stroke-[3]" />
                            </span>

                            <div
                                class="flex h-[76px] w-full items-center justify-center overflow-hidden bg-muted"
                            >
                                <img
                                    v-if="
                                        center.image &&
                                        !failedImages[`hc-${center.id}`]
                                    "
                                    :src="center.image"
                                    :alt="center.name"
                                    loading="lazy"
                                    class="size-full object-cover"
                                    @error="
                                        failedImages[`hc-${center.id}`] = true
                                    "
                                />
                                <Hospital
                                    v-else
                                    class="size-7 text-primary/70"
                                />
                            </div>

                            <div class="w-full px-2.5 py-2.5 text-center">
                                <p
                                    class="truncate text-[11px] font-bold text-foreground"
                                >
                                    {{ center.name }}
                                </p>
                                <p
                                    class="mt-0.5 truncate text-[10px] text-muted-foreground"
                                >
                                    {{ center.subtitle }}
                                </p>
                            </div>
                        </button>
                    </AppointmentHorizontalCarousel>

                    <div
                        v-else-if="healthCenters.length > 0"
                        class="flex flex-col items-center gap-1.5 rounded-lg bg-muted/40 px-4 py-5 text-center text-xs text-muted-foreground"
                    >
                        <span>
                            No se encontraron centros de salud para «{{
                                healthCenterSearch
                            }}».
                        </span>
                        <button
                            type="button"
                            class="font-medium text-primary hover:underline"
                            @click="healthCenterSearch = ''"
                        >
                            Limpiar filtro
                        </button>
                    </div>

                    <div
                        v-else
                        class="rounded-lg bg-muted/40 px-4 py-6 text-center text-xs text-muted-foreground"
                    >
                        No hay centros de salud activos registrados en el
                        sistema.
                    </div>

                    <p
                        v-if="validationErrors.health_center_id"
                        class="flex items-center gap-1.5 text-xs text-destructive"
                    >
                        <AlertCircle class="size-3.5 shrink-0" />
                        <span>{{ validationErrors.health_center_id }}</span>
                    </p>
                </div>
            </section>

            <!-- =============================================================== -->
            <!-- PASO 2: SUCURSAL (dependiente del Centro de Salud)              -->
            <!-- =============================================================== -->
            <section
                id="step-sucursal"
                class="app-surface-card overflow-hidden transition-shadow duration-200 hover:shadow-md"
                :class="
                    validationErrors.ambulatory_id
                        ? 'border-destructive/60'
                        : ''
                "
            >
                <header
                    class="flex items-center gap-2.5 border-b border-border bg-card px-5 py-4"
                >
                    <Building2 class="size-5 shrink-0 text-primary" />
                    <h2 class="text-sm font-bold text-foreground">
                        2. Sucursal
                    </h2>
                    <span
                        class="ml-auto text-xs font-medium text-muted-foreground tabular-nums"
                    >
                        (2 de 6)
                    </span>
                </header>

                <div class="space-y-3 p-5">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-semibold text-foreground">
                            Selecciona una sucursal
                            <span class="text-destructive">*</span>
                        </p>
                        <span
                            v-if="selectedBranch"
                            class="text-xs font-medium text-primary"
                        >
                            {{ selectedBranch.name }}
                        </span>
                    </div>

                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-3.5 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            id="filter-branch"
                            v-model="branchSearch"
                            type="text"
                            autocomplete="off"
                            :disabled="
                                selectedHealthCenterId === null ||
                                availableBranches.length === 0
                            "
                            placeholder="Filtrar sucursal..."
                            aria-label="Filtrar sucursal"
                            class="h-9 bg-muted/40 pr-8 pl-8.5 text-xs focus:bg-background"
                        />
                        <button
                            v-if="branchSearch !== ''"
                            type="button"
                            aria-label="Limpiar filtro de sucursal"
                            class="absolute top-1/2 right-2.5 -translate-y-1/2 rounded-sm p-0.5 text-muted-foreground transition-colors hover:text-foreground"
                            @click="branchSearch = ''"
                        >
                            <X class="size-3.5" />
                        </button>
                    </div>

                    <div
                        v-if="selectedHealthCenterId === null"
                        class="rounded-lg bg-muted/40 px-4 py-6 text-center text-xs text-muted-foreground"
                    >
                        Selecciona primero un <strong>Centro de Salud</strong>
                        para ver sus sucursales disponibles.
                    </div>

                    <AppointmentHorizontalCarousel
                        v-else-if="filteredBranches.length > 0"
                        label="Seleccionar sucursal"
                    >
                        <button
                            v-for="branch in filteredBranches"
                            :key="branch.id"
                            type="button"
                            role="option"
                            :aria-selected="selectedBranchId === branch.id"
                            class="relative flex w-[148px] shrink-0 snap-start flex-col overflow-hidden rounded-xl border-2 text-left transition-[transform,border-color,background-color,box-shadow] duration-200 hover:-translate-y-0.5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                selectedBranchId === branch.id
                                    ? 'border-primary bg-primary/10 shadow-sm'
                                    : 'border-transparent bg-muted/50 hover:border-border hover:bg-card'
                            "
                            @click="selectBranch(branch)"
                        >
                            <span
                                class="absolute top-2 right-2 z-10 flex size-5 items-center justify-center rounded-full bg-primary text-primary-foreground shadow-xs transition-[opacity,transform] duration-200"
                                :class="
                                    selectedBranchId === branch.id
                                        ? 'scale-100 opacity-100'
                                        : 'scale-50 opacity-0'
                                "
                            >
                                <Check class="size-3 stroke-[3]" />
                            </span>

                            <div
                                class="flex h-[76px] w-full items-center justify-center overflow-hidden bg-muted"
                            >
                                <img
                                    v-if="
                                        branch.image &&
                                        !failedImages[`br-${branch.id}`]
                                    "
                                    :src="branch.image"
                                    :alt="branch.name"
                                    loading="lazy"
                                    class="size-full object-cover"
                                    @error="
                                        failedImages[`br-${branch.id}`] = true
                                    "
                                />
                                <Building2
                                    v-else
                                    class="size-7 text-muted-foreground/70"
                                />
                            </div>

                            <div class="w-full px-2.5 py-2.5 text-center">
                                <p
                                    class="truncate text-[11px] font-bold text-foreground"
                                >
                                    {{ branch.name }}
                                </p>
                                <p
                                    class="mt-0.5 truncate text-[10px] text-muted-foreground"
                                >
                                    {{ branch.subtitle }}
                                </p>
                            </div>
                        </button>
                    </AppointmentHorizontalCarousel>

                    <div
                        v-else-if="availableBranches.length > 0"
                        class="flex flex-col items-center gap-1.5 rounded-lg bg-muted/40 px-4 py-5 text-center text-xs text-muted-foreground"
                    >
                        <span>
                            No se encontraron sucursales para «{{
                                branchSearch
                            }}».
                        </span>
                        <button
                            type="button"
                            class="font-medium text-primary hover:underline"
                            @click="branchSearch = ''"
                        >
                            Limpiar filtro
                        </button>
                    </div>

                    <div
                        v-else
                        class="rounded-lg bg-muted/40 px-4 py-6 text-center text-xs text-muted-foreground"
                    >
                        Este centro de salud aún no tiene sucursales activas
                        vinculadas.
                    </div>

                    <p
                        v-if="validationErrors.ambulatory_id"
                        class="flex items-center gap-1.5 text-xs text-destructive"
                    >
                        <AlertCircle class="size-3.5 shrink-0" />
                        <span>{{ validationErrors.ambulatory_id }}</span>
                    </p>
                </div>
            </section>

            <!-- =============================================================== -->
            <!-- PASO 3: ESPECIALIDAD (propia de la Sucursal seleccionada)       -->
            <!-- =============================================================== -->
            <section
                id="step-especialidad"
                class="app-surface-card overflow-hidden transition-shadow duration-200 hover:shadow-md"
                :class="
                    validationErrors.medical_specialty_id
                        ? 'border-destructive/60'
                        : ''
                "
            >
                <header
                    class="flex items-center gap-2.5 border-b border-border bg-card px-5 py-4"
                >
                    <Activity class="size-5 shrink-0 text-primary" />
                    <h2 class="text-sm font-bold text-foreground">
                        3. Especialidad
                    </h2>
                    <span
                        class="ml-auto text-xs font-medium text-muted-foreground tabular-nums"
                    >
                        (3 de 6)
                    </span>
                </header>

                <div class="space-y-3 p-5">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-semibold text-foreground">
                            Selecciona una especialidad de esta sucursal
                            <span class="text-destructive">*</span>
                        </p>
                        <span
                            v-if="selectedSpecialty"
                            class="text-xs font-medium text-primary"
                        >
                            {{ selectedSpecialty.name }}
                        </span>
                    </div>

                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-3.5 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            id="filter-specialty"
                            v-model="specialtySearch"
                            type="text"
                            autocomplete="off"
                            :disabled="
                                selectedBranchId === null ||
                                availableSpecialties.length === 0
                            "
                            placeholder="Filtrar especialidad..."
                            aria-label="Filtrar especialidad"
                            class="h-9 bg-muted/40 pr-8 pl-8.5 text-xs focus:bg-background"
                        />
                        <button
                            v-if="specialtySearch !== ''"
                            type="button"
                            aria-label="Limpiar filtro de especialidad"
                            class="absolute top-1/2 right-2.5 -translate-y-1/2 rounded-sm p-0.5 text-muted-foreground transition-colors hover:text-foreground"
                            @click="specialtySearch = ''"
                        >
                            <X class="size-3.5" />
                        </button>
                    </div>

                    <div
                        v-if="selectedBranchId === null"
                        class="rounded-lg bg-muted/40 px-4 py-6 text-center text-xs text-muted-foreground"
                    >
                        Selecciona primero una <strong>Sucursal</strong> para
                        ver sus especialidades disponibles.
                    </div>

                    <AppointmentHorizontalCarousel
                        v-else-if="filteredSpecialties.length > 0"
                        label="Seleccionar especialidad médica"
                    >
                        <button
                            v-for="spec in filteredSpecialties"
                            :key="spec.id"
                            type="button"
                            role="option"
                            :aria-selected="selectedSpecialtyId === spec.id"
                            class="relative flex w-[132px] shrink-0 snap-start flex-col overflow-hidden rounded-xl border-2 text-left transition-[transform,border-color,background-color,box-shadow] duration-200 hover:-translate-y-0.5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                selectedSpecialtyId === spec.id
                                    ? 'border-primary bg-primary/10 shadow-sm'
                                    : 'border-transparent bg-muted/50 hover:border-border hover:bg-card'
                            "
                            @click="selectSpecialty(spec)"
                        >
                            <span
                                class="absolute top-2 right-2 z-10 flex size-5 items-center justify-center rounded-full bg-primary text-primary-foreground shadow-xs transition-[opacity,transform] duration-200"
                                :class="
                                    selectedSpecialtyId === spec.id
                                        ? 'scale-100 opacity-100'
                                        : 'scale-50 opacity-0'
                                "
                            >
                                <Check class="size-3 stroke-[3]" />
                            </span>

                            <div
                                class="flex h-[68px] w-full items-center justify-center border-b border-border/60"
                                :class="specialtyToneClass(spec.tone)"
                            >
                                <component
                                    :is="specialtyIcon(spec.icon)"
                                    class="size-7"
                                />
                            </div>

                            <div class="w-full px-2 py-2.5 text-center">
                                <p
                                    class="truncate text-[11px] font-bold text-foreground"
                                >
                                    {{ spec.name }}
                                </p>
                                <p
                                    class="mt-0.5 truncate text-[10px] text-muted-foreground"
                                >
                                    {{ spec.subtitle }}
                                </p>
                            </div>
                        </button>
                    </AppointmentHorizontalCarousel>

                    <div
                        v-else-if="availableSpecialties.length > 0"
                        class="flex flex-col items-center gap-1.5 rounded-lg bg-muted/40 px-4 py-5 text-center text-xs text-muted-foreground"
                    >
                        <span>
                            No se encontraron especialidades para «{{
                                specialtySearch
                            }}».
                        </span>
                        <button
                            type="button"
                            class="font-medium text-primary hover:underline"
                            @click="specialtySearch = ''"
                        >
                            Limpiar filtro
                        </button>
                    </div>

                    <div
                        v-else
                        class="rounded-lg bg-muted/40 px-4 py-6 text-center text-xs text-muted-foreground"
                    >
                        Esta sucursal no tiene especialidades asociadas todavía.
                    </div>

                    <p
                        v-if="validationErrors.medical_specialty_id"
                        class="flex items-center gap-1.5 text-xs text-destructive"
                    >
                        <AlertCircle class="size-3.5 shrink-0" />
                        <span>{{ validationErrors.medical_specialty_id }}</span>
                    </p>
                </div>
            </section>

            <!-- =============================================================== -->
            <!-- PASO 4: MÉDICO (asociado a Especialidad + Sucursal + Centro)    -->
            <!-- =============================================================== -->
            <section
                id="step-medico"
                class="app-surface-card overflow-hidden transition-shadow duration-200 hover:shadow-md"
                :class="
                    validationErrors.doctor_id ? 'border-destructive/60' : ''
                "
            >
                <header
                    class="flex items-center gap-2.5 border-b border-border bg-card px-5 py-4"
                >
                    <Users class="size-5 shrink-0 text-primary" />
                    <h2 class="text-sm font-bold text-foreground">4. Médico</h2>
                    <span
                        class="ml-auto text-xs font-medium text-muted-foreground tabular-nums"
                    >
                        (4 de 6)
                    </span>
                </header>

                <div class="space-y-3 p-5">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-semibold text-foreground">
                            Selecciona un médico disponible
                            <span class="text-destructive">*</span>
                        </p>
                        <span
                            v-if="selectedDoctor"
                            class="text-xs font-medium text-primary"
                        >
                            {{ selectedDoctor.name }}
                        </span>
                    </div>

                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-3.5 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            id="filter-doctor"
                            v-model="doctorSearch"
                            type="text"
                            autocomplete="off"
                            :disabled="
                                selectedSpecialtyId === null ||
                                availableDoctors.length === 0
                            "
                            placeholder="Filtrar médico por nombre o matrícula..."
                            aria-label="Filtrar médico"
                            class="h-9 bg-muted/40 pr-8 pl-8.5 text-xs focus:bg-background"
                        />
                        <button
                            v-if="doctorSearch !== ''"
                            type="button"
                            aria-label="Limpiar filtro de médico"
                            class="absolute top-1/2 right-2.5 -translate-y-1/2 rounded-sm p-0.5 text-muted-foreground transition-colors hover:text-foreground"
                            @click="doctorSearch = ''"
                        >
                            <X class="size-3.5" />
                        </button>
                    </div>

                    <div
                        v-if="selectedSpecialtyId === null"
                        class="rounded-lg bg-muted/40 px-4 py-6 text-center text-xs text-muted-foreground"
                    >
                        Selecciona primero una <strong>Especialidad</strong>
                        para ver los médicos disponibles en esta sucursal.
                    </div>

                    <div
                        v-else-if="filteredDoctors.length > 0"
                        role="listbox"
                        aria-label="Seleccionar médico"
                        class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4"
                    >
                        <button
                            v-for="doc in filteredDoctors"
                            :key="doc.id"
                            type="button"
                            role="option"
                            :aria-selected="selectedDoctorId === doc.id"
                            class="relative flex flex-col overflow-hidden rounded-xl border-2 text-center transition-[transform,border-color,background-color,box-shadow] duration-200 hover:-translate-y-0.5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                selectedDoctorId === doc.id
                                    ? 'border-primary bg-primary/10 shadow-sm'
                                    : 'border-transparent bg-muted/50 hover:border-border hover:bg-card'
                            "
                            @click="selectDoctor(doc)"
                        >
                            <span
                                class="absolute top-2 right-2 z-10 flex size-5 items-center justify-center rounded-full bg-primary text-primary-foreground shadow-xs transition-[opacity,transform] duration-200"
                                :class="
                                    selectedDoctorId === doc.id
                                        ? 'scale-100 opacity-100'
                                        : 'scale-50 opacity-0'
                                "
                            >
                                <Check class="size-3 stroke-[3]" />
                            </span>

                            <div
                                class="flex h-[78px] w-full items-center justify-center overflow-hidden bg-muted"
                            >
                                <span
                                    class="flex size-12 items-center justify-center rounded-full bg-primary/15 text-sm font-bold text-primary"
                                >
                                    {{ doc.initials }}
                                </span>
                            </div>

                            <div class="w-full px-2.5 py-2.5">
                                <p
                                    class="truncate text-[11px] font-bold text-foreground"
                                >
                                    {{ doc.name }}
                                </p>
                                <p
                                    class="mt-0.5 truncate text-[10px] text-muted-foreground"
                                >
                                    {{
                                        selectedSpecialty?.name ?? doc.subtitle
                                    }}
                                </p>
                                <p
                                    v-if="doc.license_number"
                                    class="mt-0.5 truncate font-mono text-[10px] text-muted-foreground tabular-nums"
                                >
                                    {{ doc.license_number }}
                                </p>
                            </div>
                        </button>
                    </div>

                    <div
                        v-else-if="availableDoctors.length > 0"
                        class="flex flex-col items-center gap-1.5 rounded-lg bg-muted/40 px-4 py-5 text-center text-xs text-muted-foreground"
                    >
                        <span>
                            No se encontraron médicos para «{{ doctorSearch }}».
                        </span>
                        <button
                            type="button"
                            class="font-medium text-primary hover:underline"
                            @click="doctorSearch = ''"
                        >
                            Limpiar filtro
                        </button>
                    </div>

                    <div
                        v-else
                        class="rounded-lg bg-muted/40 px-4 py-6 text-center text-xs text-muted-foreground"
                    >
                        No hay médicos activos asignados a esta especialidad en
                        la sucursal seleccionada.
                    </div>

                    <p
                        v-if="validationErrors.doctor_id"
                        class="flex items-center gap-1.5 text-xs text-destructive"
                    >
                        <AlertCircle class="size-3.5 shrink-0" />
                        <span>{{ validationErrors.doctor_id }}</span>
                    </p>
                </div>
            </section>

            <!-- =============================================================== -->
            <!-- PASO 5: FECHA Y HORA (Calendario con planificación del médico)  -->
            <!-- =============================================================== -->
            <section
                id="step-horario"
                class="app-surface-card overflow-hidden transition-shadow duration-200 hover:shadow-md"
                :class="
                    validationErrors.appointment_date ||
                    validationErrors.appointment_time
                        ? 'border-destructive/60'
                        : ''
                "
            >
                <header
                    class="flex items-center gap-2.5 border-b border-border bg-card px-5 py-4"
                >
                    <CalendarDays class="size-5 shrink-0 text-primary" />
                    <h2 class="text-sm font-bold text-foreground">
                        5. Fecha y Hora de la Cita
                    </h2>
                    <span
                        class="ml-auto text-xs font-medium text-muted-foreground tabular-nums"
                    >
                        (5 de 6)
                    </span>
                </header>

                <div class="space-y-3 p-5">
                    <div
                        v-if="selectedDoctorId === null"
                        class="rounded-lg bg-muted/40 px-4 py-8 text-center text-xs text-muted-foreground"
                    >
                        Selecciona primero un <strong>Médico</strong> para
                        cargar su calendario de días y horas disponibles.
                    </div>

                    <DoctorAvailabilityCalendar
                        v-else
                        :availability="availability"
                        :loading="availabilityLoading"
                        :active-month="activeMonth"
                        :selected-date="selectedDate"
                        :selected-slot-id="selectedSlot?.slot_id ?? null"
                        :today="today"
                        @change-month="handleMonthChange"
                        @select-date="handleDateSelect"
                        @select-slot="handleSlotSelect"
                    />

                    <p
                        v-if="
                            validationErrors.appointment_date ||
                            validationErrors.appointment_time
                        "
                        class="flex items-center gap-1.5 text-xs text-destructive"
                    >
                        <AlertCircle class="size-3.5 shrink-0" />
                        <span>
                            {{
                                validationErrors.appointment_date ||
                                validationErrors.appointment_time
                            }}
                        </span>
                    </p>
                </div>
            </section>

            <!-- =============================================================== -->
            <!-- PASO 6: MOTIVO DE CONSULTA (Sugerencias frecuentes + libre)     -->
            <!-- =============================================================== -->
            <section
                id="step-motivo"
                class="app-surface-card transition-shadow duration-200 hover:shadow-md"
                :class="
                    validationErrors.consultation_reason
                        ? 'border-destructive/60'
                        : ''
                "
            >
                <header
                    class="flex items-center gap-2.5 rounded-t-xl border-b border-border bg-card px-5 py-4"
                >
                    <FileText class="size-5 shrink-0 text-primary" />
                    <h2 class="text-sm font-bold text-foreground">
                        6. Motivo de Consulta
                    </h2>
                    <span
                        class="ml-auto text-xs font-medium text-muted-foreground tabular-nums"
                    >
                        (6 de 6)
                    </span>
                </header>

                <div class="space-y-4 p-5">
                    <!-- Sugerencias frecuentes clicables -->
                    <div class="space-y-2">
                        <p class="text-xs font-medium text-muted-foreground">
                            Sugerencias más frecuentes
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="reason in featuredReasons"
                                :key="reason"
                                type="button"
                                class="rounded-full border px-3 py-1.5 text-xs font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :class="
                                    consultationReason.trim().toLowerCase() ===
                                    reason.toLowerCase()
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-muted/40 text-foreground hover:border-primary/40 hover:bg-primary/10 hover:text-primary'
                                "
                                @click="selectReasonOption(reason)"
                            >
                                {{ reason }}
                            </button>
                        </div>
                    </div>

                    <!-- Campo personalizado con autocompletado -->
                    <div class="space-y-1.5">
                        <Label
                            for="new-appointment-reason"
                            class="text-xs font-semibold text-foreground"
                        >
                            O escribe un motivo personalizado
                            <span class="text-destructive">*</span>
                        </Label>

                        <div class="relative">
                            <Input
                                id="new-appointment-reason"
                                v-model="consultationReason"
                                name="consultation_reason"
                                type="text"
                                autocomplete="off"
                                placeholder="Describe brevemente el motivo de tu consulta..."
                                class="h-11 bg-muted/40 text-sm focus:bg-background"
                                @input="handleReasonInput"
                                @focus="handleReasonFocus"
                                @blur="handleReasonBlur"
                                @keydown="handleReasonKeydown"
                            />

                            <div
                                v-if="autocompleteOpen"
                                role="listbox"
                                aria-label="Sugerencias de motivo de consulta"
                                class="absolute right-0 left-0 z-30 mt-1.5 max-h-56 overflow-y-auto rounded-lg border border-border bg-popover py-1 shadow-lg"
                            >
                                <template v-if="filteredReasons.length > 0">
                                    <button
                                        v-for="(reason, idx) in filteredReasons"
                                        :key="reason"
                                        type="button"
                                        role="option"
                                        :aria-selected="
                                            idx === highlightedReasonIndex
                                        "
                                        class="flex w-full items-center gap-2.5 px-3.5 py-2 text-left text-xs transition-colors"
                                        :class="
                                            idx === highlightedReasonIndex
                                                ? 'bg-primary/12 text-primary'
                                                : 'text-foreground hover:bg-primary/10 hover:text-primary'
                                        "
                                        @mousedown.prevent="
                                            selectReasonOption(reason)
                                        "
                                    >
                                        <Search
                                            class="size-3.5 shrink-0 text-muted-foreground"
                                        />
                                        <span>{{ reason }}</span>
                                    </button>
                                </template>
                                <div
                                    v-else
                                    class="flex items-center gap-2 px-3.5 py-2.5 text-xs text-muted-foreground"
                                >
                                    <AlertCircle class="size-3.5 shrink-0" />
                                    <span>
                                        Motivo personalizado listo para
                                        registrar.
                                    </span>
                                </div>
                            </div>
                        </div>

                        <p
                            v-if="validationErrors.consultation_reason"
                            class="flex items-center gap-1.5 text-xs text-destructive"
                        >
                            <AlertCircle class="size-3.5 shrink-0" />
                            <span>{{
                                validationErrors.consultation_reason
                            }}</span>
                        </p>
                    </div>
                </div>
            </section>

            <!-- =============================================================== -->
            <!-- ACCIÓN FINAL: CONFIRMAR CITA (abre modal de resumen)            -->
            <!-- =============================================================== -->
            <div class="pt-1">
                <Button
                    type="button"
                    size="lg"
                    class="h-12 w-full gap-2 text-sm font-semibold shadow-sm"
                    :disabled="!canCreate || isSubmitting"
                    @click="openSummary"
                >
                    <Check class="size-4" />
                    <span>Confirmar Cita</span>
                </Button>
            </div>
        </div>

        <!-- Modal de resumen completo antes de confirmar definitivamente -->
        <AppointmentSummaryDialog
            v-model:open="summaryOpen"
            :summary="summaryPayload"
            :submitting="isSubmitting"
            :can-create="canCreate"
            @confirm="confirmAppointment"
        />
    </div>
</template>
